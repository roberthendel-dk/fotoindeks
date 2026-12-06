<?php
declare(strict_types=1);

namespace Fotoindeks\Domain;

use Fotoindeks\Database\Db;
use Fotoindeks\Support\Settings;
use Fotoindeks\Support\Input;
use Fotoindeks\Support\Text;
use Fotoindeks\Support\Ulid;

/**
 * Deltagelse i begivenheder (personer, bands, organisationer) og fotograferinger under en begivenhed.
 * Hver relation har sin egen synlighed. Den effektive synlighed er den mest begrænsende af begivenheden, relationen og profilen.
 * Ændringer genberegner status og tal for de berørte personer og bands.
 */
final class Participation
{
    public const KINDS = ['individuel', 'gruppe', 'relateret'];
    public const SHOOT_TYPES = ['portraet', 'koncert', 'gruppe', 'presse', 'sport', 'reportage', 'andet'];
    private const RANK = ['ikke_offentlig' => 0, 'godkendte' => 1, 'offentlig' => 2];

    /** Den mest begrænsende synlighed. */
    public static function effective(?string ...$values): string
    {
        $min = 'offentlig';
        foreach ($values as $v) {
            if ($v !== null && self::RANK[$v] < self::RANK[$min]) {
                $min = $v;
            }
        }
        return $min;
    }

    private static function limit(array $r): array
    {
        return ['mode' => $r['image_limit_mode'], 'value' => $r['image_limit'] === null ? null : (int) $r['image_limit']];
    }

    // ------------------------------------------------------------------ Læsning

    /** Deltagere i en begivenhed med effektiv synlighed og antal billeder ved begivenheden. */
    public static function forEvent(int $eventId): array
    {
        global $wpdb;
        $ev = $wpdb->get_row($wpdb->prepare('SELECT visibility FROM ' . Db::t('events') . ' WHERE id = %d', $eventId), ARRAY_A);
        $evVis = (string) ($ev['visibility'] ?? 'ikke_offentlig');
        $i = Db::t('images');

        $persons = $wpdb->get_results($wpdb->prepare(
            'SELECT x.*, p.id AS pid, p.uid, p.display_name, p.status_cached, p.visibility AS pvis, p.deleted_at,
                    (SELECT COUNT(*) FROM ' . Db::t('image_persons') . " ip JOIN {$i} i ON i.id = ip.image_id AND i.deleted_at IS NULL WHERE ip.person_id = p.id AND i.event_id = x.event_id) AS images
             FROM " . Db::t('event_persons') . ' x JOIN ' . Db::t('persons') . ' p ON p.id = x.person_id WHERE x.event_id = %d ORDER BY p.sort_name',
            $eventId
        ), ARRAY_A) ?: [];
        $bands = $wpdb->get_results($wpdb->prepare(
            'SELECT x.*, b.id AS bid, b.uid, b.name, b.visibility AS bvis, b.deleted_at,
                    (SELECT COUNT(*) FROM ' . Db::t('image_bands') . " ib JOIN {$i} i ON i.id = ib.image_id AND i.deleted_at IS NULL WHERE ib.band_id = b.id AND i.event_id = x.event_id) AS images
             FROM " . Db::t('event_bands') . ' x JOIN ' . Db::t('bands') . ' b ON b.id = x.band_id WHERE x.event_id = %d ORDER BY b.sort_name',
            $eventId
        ), ARRAY_A) ?: [];
        $orgs = $wpdb->get_results($wpdb->prepare(
            'SELECT x.*, o.uid, o.name, o.visibility AS ovis, o.deleted_at FROM ' . Db::t('event_organizations') . ' x JOIN ' . Db::t('organizations') . ' o ON o.id = x.organization_id WHERE x.event_id = %d ORDER BY o.sort_name',
            $eventId
        ), ARRAY_A) ?: [];

        // Hvilke deltagende personer er medlemmer af hvilke deltagende bands (til visning under bandet).
        $byPerson = [];
        foreach ($persons as $p) {
            $byPerson[$p['uid']] = $p;
        }
        $outBands = [];
        foreach ($bands as $b) {
            $members = [];
            foreach (Memberships::forGroup('band', (int) $b['bid']) as $m) {
                $at = $byPerson[$m['person']['uid']] ?? null;
                if ($m['person']['deleted'] || (!$m['is_current'] && $at === null)) {
                    continue; // tidligere medlemmer vises kun, hvis de faktisk deltog
                }
                $members[$m['person']['uid']] ??= ['uid' => $m['person']['uid'], 'name' => $m['person']['name'], 'role' => $m['detail'] ?: $m['role'], 'is_current' => $m['is_current'], 'participation' => $at['participation'] ?? null];
            }
            $outBands[] = [
                'band' => ['uid' => $b['uid'], 'name' => $b['name'], 'visibility' => $b['bvis'], 'deleted' => $b['deleted_at'] !== null],
                'visibility' => $b['visibility'], 'effective' => self::effective($evVis, $b['visibility'], $b['bvis']),
                'image_limit' => self::limit($b), 'images' => (int) $b['images'],
                'limit' => Limits::status('band', (int) $b['bid'], $eventId),
                'members' => array_values($members),
            ];
        }
        $summary = ['individuel' => 0, 'gruppe' => 0, 'relateret' => 0, 'bands' => count($bands), 'organizations' => count($orgs)];
        foreach ($persons as $p) {
            $summary[$p['participation']]++;
        }
        $summary['images'] = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$i} WHERE event_id = %d AND deleted_at IS NULL", $eventId));

        return [
            'persons' => array_map(static fn(array $p): array => [
                'person' => ['uid' => $p['uid'], 'name' => $p['display_name'], 'status' => $p['status_cached'], 'visibility' => $p['pvis'], 'deleted' => $p['deleted_at'] !== null],
                'participation' => $p['participation'], 'visibility' => $p['visibility'], 'effective' => self::effective($evVis, $p['visibility'], $p['pvis']),
                'image_limit' => self::limit($p), 'images' => (int) $p['images'], 'notes' => $p['notes'],
                'limit' => Limits::status('person', (int) $p['pid'], $eventId),
            ], $persons),
            'bands' => $outBands,
            'organizations' => array_map(static fn(array $o): array => [
                'organization' => ['uid' => $o['uid'], 'name' => $o['name'], 'visibility' => $o['ovis'], 'deleted' => $o['deleted_at'] !== null],
                'visibility' => $o['visibility'], 'effective' => self::effective($evVis, $o['visibility'], $o['ovis']),
            ], $orgs),
            'summary' => $summary,
        ];
    }

    /** Fotograferinger under en begivenhed med deltagere. */
    public static function photoshoots(int $eventId): array
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . Db::t('photoshoots') . ' WHERE event_id = %d AND deleted_at IS NULL ORDER BY COALESCE(shoot_year, 9999), shoot_month, shoot_day, id', $eventId), ARRAY_A) ?: [];
        $out = [];
        foreach ($rows as $s) {
            $sid = (int) $s['id'];
            $persons = $wpdb->get_results($wpdb->prepare('SELECT p.uid, p.display_name AS name, x.participation, x.visibility FROM ' . Db::t('photoshoot_persons') . ' x JOIN ' . Db::t('persons') . ' p ON p.id = x.person_id WHERE x.photoshoot_id = %d ORDER BY p.sort_name', $sid), ARRAY_A) ?: [];
            $bands = $wpdb->get_results($wpdb->prepare('SELECT b.uid, b.name, x.visibility FROM ' . Db::t('photoshoot_bands') . ' x JOIN ' . Db::t('bands') . ' b ON b.id = x.band_id WHERE x.photoshoot_id = %d ORDER BY b.sort_name', $sid), ARRAY_A) ?: [];
            $orgs = $wpdb->get_results($wpdb->prepare('SELECT o.uid, o.name, x.visibility FROM ' . Db::t('photoshoot_organizations') . ' x JOIN ' . Db::t('organizations') . ' o ON o.id = x.organization_id WHERE x.photoshoot_id = %d ORDER BY o.sort_name', $sid), ARRAY_A) ?: [];
            $int = static fn($v): ?int => $v === null || $v === '' ? null : (int) $v;
            $out[] = [
                'uid' => $s['uid'], 'name' => $s['name'], 'shoot_type' => $s['shoot_type'],
                'date' => ['year' => $int($s['shoot_year']), 'month' => $int($s['shoot_month']), 'day' => $int($s['shoot_day'])],
                'notes_internal' => $s['notes_internal'], 'visibility' => $s['visibility'],
                'persons' => $persons, 'bands' => $bands, 'organizations' => $orgs,
            ];
        }
        return $out;
    }

    /** En persons begivenheder: direkte deltagelse og deltagelse kun via en fotografering. */
    public static function eventsForPerson(int $personId): array
    {
        global $wpdb;
        $e = Db::t('events');
        $direct = $wpdb->get_results($wpdb->prepare(
            "SELECT e.id, e.uid, e.name, e.sort_date, e.start_year, e.start_month, e.start_day, e.end_year, e.end_month, e.end_day, e.visibility AS evis, e.deleted_at,
                    x.participation, x.visibility, x.image_limit_mode, x.image_limit
             FROM " . Db::t('event_persons') . " x JOIN {$e} e ON e.id = x.event_id WHERE x.person_id = %d",
            $personId
        ), ARRAY_A) ?: [];
        $byEvent = [];
        foreach ($direct as $r) {
            $byEvent[(int) $r['id']] = $r + ['shoots' => []];
        }
        foreach ($wpdb->get_results($wpdb->prepare(
            "SELECT e.id, e.uid, e.name, e.sort_date, e.start_year, e.start_month, e.start_day, e.end_year, e.end_month, e.end_day, e.visibility AS evis, e.deleted_at,
                    x.participation, x.visibility, s.name AS shoot, s.visibility AS svis
             FROM " . Db::t('photoshoot_persons') . ' x JOIN ' . Db::t('photoshoots') . " s ON s.id = x.photoshoot_id AND s.deleted_at IS NULL JOIN {$e} e ON e.id = s.event_id WHERE x.person_id = %d",
            $personId
        ), ARRAY_A) ?: [] as $r) {
            $id = (int) $r['id'];
            if (!isset($byEvent[$id])) {
                $byEvent[$id] = $r + ['shoots' => [], 'image_limit_mode' => 'arv', 'image_limit' => null, 'via_shoot_only' => true];
            }
            $byEvent[$id]['shoots'][] = $r['shoot'];
        }
        return self::shapeEvents($byEvent, static fn(array $r): array => [
            'participation' => $r['participation'],
            'image_limit' => self::limit($r),
            'photoshoots' => $r['shoots'],
            'via_shoot_only' => !empty($r['via_shoot_only']),
        ]);
    }

    public static function eventsForBand(int $bandId): array
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT e.id, e.uid, e.name, e.sort_date, e.start_year, e.start_month, e.start_day, e.end_year, e.end_month, e.end_day, e.visibility AS evis, e.deleted_at,
                    x.visibility, x.image_limit_mode, x.image_limit, l.name AS loc_name, l.city AS loc_city
             FROM ' . Db::t('event_bands') . ' x JOIN ' . Db::t('events') . ' e ON e.id = x.event_id LEFT JOIN ' . Db::t('locations') . ' l ON l.id = e.location_id WHERE x.band_id = %d',
            $bandId
        ), ARRAY_A) ?: [];
        $byEvent = [];
        foreach ($rows as $r) {
            $byEvent[(int) $r['id']] = $r;
        }
        $memberIds = Memberships::personIds('band', $bandId);
        return self::shapeEvents($byEvent, static function (array $r) use ($wpdb, $memberIds): array {
            $individual = [];
            if ($memberIds !== []) {
                $individual = $wpdb->get_col($wpdb->prepare(
                    'SELECT p.display_name FROM ' . Db::t('event_persons') . ' x JOIN ' . Db::t('persons') . " p ON p.id = x.person_id WHERE x.event_id = %d AND x.participation = 'individuel' AND x.person_id IN (" . Db::placeholders($memberIds) . ') ORDER BY p.sort_name',
                    (int) $r['id'],
                    ...$memberIds
                )) ?: [];
            }
            return ['image_limit' => self::limit($r), 'location' => Events::placeLabel($r['loc_name'], $r['loc_city']), 'individual_members' => $individual];
        });
    }

    public static function eventsForOrganization(int $orgId): array
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT e.id, e.uid, e.name, e.sort_date, e.start_year, e.start_month, e.start_day, e.end_year, e.end_month, e.end_day, e.visibility AS evis, e.deleted_at, x.visibility
             FROM ' . Db::t('event_organizations') . ' x JOIN ' . Db::t('events') . ' e ON e.id = x.event_id WHERE x.organization_id = %d',
            $orgId
        ), ARRAY_A) ?: [];
        $byEvent = [];
        foreach ($rows as $r) {
            $byEvent[(int) $r['id']] = $r;
        }
        return self::shapeEvents($byEvent, static fn(array $r): array => []);
    }

    /** @param array<int,array<string,mixed>> $byEvent */
    private static function shapeEvents(array $byEvent, callable $extra): array
    {
        $int = static fn($v): ?int => $v === null || $v === '' ? null : (int) $v;
        uasort($byEvent, static fn(array $a, array $b): int => strcmp((string) $b['sort_date'], (string) $a['sort_date']));
        $out = [];
        foreach ($byEvent as $r) {
            $out[] = [
                'event' => [
                    'uid' => $r['uid'], 'name' => $r['name'], 'sort_date' => $r['sort_date'], 'visibility' => $r['evis'], 'deleted' => $r['deleted_at'] !== null,
                    'date_label' => Events::dateLabel([$int($r['start_year']), $int($r['start_month']), $int($r['start_day'])], [$int($r['end_year']), $int($r['end_month']), $int($r['end_day'])]),
                ],
                'visibility' => $r['visibility'],
                'effective' => self::effective($r['evis'], $r['visibility']),
            ] + $extra($r);
        }
        return $out;
    }

    // ------------------------------------------------------------------ Skrivning: deltagere

    /**
     * Tilføjer eller opdaterer en person ved en begivenhed. Kun de felter, der sendes, ændres.
     * @param array<string,mixed> $d person (uid), participation, visibility, image_limit_mode, image_limit, notes
     */
    public static function setPerson(int $eventId, array $d): void
    {
        global $wpdb;
        $personId = Persons::idForUid((string) ($d['person'] ?? ''));
        $in = new Input($d);
        $row = [];
        if ($in->has('participation')) {
            $row['participation'] = $in->enum('participation', self::KINDS, 'individuel', 'Ukendt type deltagelse.');
        }
        if ($in->has('visibility')) {
            $row['visibility'] = $in->visibility();
        }
        if ($in->has('image_limit_mode')) {
            $row += $in->imageLimit();
        }
        if ($in->has('notes')) {
            $row['notes'] = $in->longText('notes');
        }
        $in->throwIfErrors();
        Db::transaction(static function () use ($wpdb, $eventId, $personId, $row): void {
            $t = Db::t('event_persons');
            $exists = $wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$t} WHERE event_id = %d AND person_id = %d", $eventId, $personId));
            if ($exists) {
                if ($row !== []) {
                    $wpdb->update($t, $row, ['event_id' => $eventId, 'person_id' => $personId]);
                }
            } else {
                $wpdb->insert($t, $row + ['event_id' => $eventId, 'person_id' => $personId, 'participation' => 'individuel', 'visibility' => Settings::defaultVisibility()]);
            }
            Db::check('Deltagelsen kunne ikke gemmes');
            Status::refresh($personId);
            SearchIndex::syncEvent($eventId);
        });
    }

    /** Fjerner en person fra begivenheden og dens fotograferinger. Personen selv røres ikke. */
    public static function removePerson(int $eventId, string $personUid): void
    {
        global $wpdb;
        $personId = Persons::idForUid($personUid, true);
        Db::transaction(static function () use ($wpdb, $eventId, $personId): void {
            $wpdb->delete(Db::t('event_persons'), ['event_id' => $eventId, 'person_id' => $personId]);
            $wpdb->query($wpdb->prepare('DELETE FROM ' . Db::t('photoshoot_persons') . ' WHERE person_id = %d AND photoshoot_id IN (SELECT id FROM ' . Db::t('photoshoots') . ' WHERE event_id = %d)', $personId, $eventId));
            Db::check('Deltageren kunne ikke fjernes');
            Status::refresh($personId);
            SearchIndex::syncEvent($eventId);
        });
    }

    /**
     * Tilføjer eller opdaterer et band ved en begivenhed – og eventuelt udvalgte medlemmer.
     * members: [{person, participation: individuel|gruppe|relateret|ikke_med}]. "ikke_med" ændrer intet for personen.
     * At bandet deltager, gør aldrig medlemmerne fotograferede af sig selv.
     */
    public static function setBand(int $eventId, array $d): void
    {
        global $wpdb;
        $bandId = Bands::idForUid((string) ($d['band'] ?? ''));
        $in = new Input($d);
        $row = [];
        if ($in->has('visibility')) {
            $row['visibility'] = $in->visibility();
        }
        if ($in->has('image_limit_mode')) {
            $row += $in->imageLimit();
        }
        $in->throwIfErrors();
        $members = [];
        foreach ((array) ($d['members'] ?? []) as $m) {
            $p = (string) ($m['participation'] ?? 'ikke_med');
            if ($p === 'ikke_med') {
                continue;
            }
            if (!in_array($p, self::KINDS, true)) {
                throw new ValidationError('Ukendt type deltagelse for et medlem.', ['members' => 'ugyldig']);
            }
            $members[] = ['person' => (string) ($m['person'] ?? ''), 'participation' => $p, 'visibility' => $m['visibility'] ?? ($row['visibility'] ?? Settings::defaultVisibility())];
        }
        Db::transaction(static function () use ($wpdb, $eventId, $bandId, $row, $members): void {
            $t = Db::t('event_bands');
            $exists = $wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$t} WHERE event_id = %d AND band_id = %d", $eventId, $bandId));
            if ($exists) {
                if ($row !== []) {
                    $wpdb->update($t, $row, ['event_id' => $eventId, 'band_id' => $bandId]);
                }
            } else {
                $wpdb->insert($t, $row + ['event_id' => $eventId, 'band_id' => $bandId, 'visibility' => Settings::defaultVisibility()]);
            }
            Db::check('Bandets deltagelse kunne ikke gemmes');
            foreach ($members as $m) {
                $existing = $wpdb->get_var($wpdb->prepare('SELECT 1 FROM ' . Db::t('event_persons') . ' WHERE event_id = %d AND person_id = (SELECT id FROM ' . Db::t('persons') . ' WHERE uid = %s)', $eventId, $m['person']));
                // En eksisterende deltagelse beholder sin synlighed; kun typen opdateres.
                self::setPerson($eventId, $existing ? ['person' => $m['person'], 'participation' => $m['participation']] : $m);
            }
            Status::refreshBand($bandId);
            SearchIndex::syncEvent($eventId);
        });
    }

    public static function removeBand(int $eventId, string $bandUid): void
    {
        global $wpdb;
        $bandId = Bands::idForUid($bandUid, true);
        Db::transaction(static function () use ($wpdb, $eventId, $bandId): void {
            $wpdb->delete(Db::t('event_bands'), ['event_id' => $eventId, 'band_id' => $bandId]);
            $wpdb->query($wpdb->prepare('DELETE FROM ' . Db::t('photoshoot_bands') . ' WHERE band_id = %d AND photoshoot_id IN (SELECT id FROM ' . Db::t('photoshoots') . ' WHERE event_id = %d)', $bandId, $eventId));
            Db::check('Bandet kunne ikke fjernes fra begivenheden');
            Status::refreshBand($bandId);
            SearchIndex::syncEvent($eventId);
        });
    }

    public static function setOrganization(int $eventId, array $d): void
    {
        global $wpdb;
        $orgId = Organizations::idForUid((string) ($d['organization'] ?? ''));
        $in = new Input($d);
        $vis = $in->visibility();
        $in->throwIfErrors();
        $t = Db::t('event_organizations');
        if ($wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$t} WHERE event_id = %d AND organization_id = %d", $eventId, $orgId))) {
            if ($in->has('visibility')) {
                $wpdb->update($t, ['visibility' => $vis], ['event_id' => $eventId, 'organization_id' => $orgId]);
            }
        } else {
            $wpdb->insert($t, ['event_id' => $eventId, 'organization_id' => $orgId, 'visibility' => $vis]);
        }
        Db::check('Organisationens deltagelse kunne ikke gemmes');
        SearchIndex::syncEvent($eventId);
    }

    public static function removeOrganization(int $eventId, string $orgUid): void
    {
        global $wpdb;
        $orgId = Organizations::idForUid($orgUid, true);
        $wpdb->delete(Db::t('event_organizations'), ['event_id' => $eventId, 'organization_id' => $orgId]);
        $wpdb->query($wpdb->prepare('DELETE FROM ' . Db::t('photoshoot_organizations') . ' WHERE organization_id = %d AND photoshoot_id IN (SELECT id FROM ' . Db::t('photoshoots') . ' WHERE event_id = %d)', $orgId, $eventId));
        SearchIndex::syncEvent($eventId);
    }

    /** Sætter samme synlighed på alle relationer i begivenheden (deltagere, fotograferinger og deres deltagere). */
    public static function setAllVisibility(int $eventId, string $visibility): int
    {
        if (!in_array($visibility, Input::VISIBILITY, true)) {
            throw new ValidationError('Ukendt synlighed.', ['visibility' => 'ugyldig']);
        }
        return Db::transaction(static function () use ($eventId, $visibility): int {
            global $wpdb;
            $n = 0;
            foreach (['event_persons', 'event_bands', 'event_organizations', 'photoshoots'] as $t) {
                $n += (int) $wpdb->query($wpdb->prepare('UPDATE ' . Db::t($t) . ' SET visibility = %s WHERE event_id = %d', $visibility, $eventId));
            }
            foreach (['photoshoot_persons', 'photoshoot_bands', 'photoshoot_organizations'] as $t) {
                $n += (int) $wpdb->query($wpdb->prepare('UPDATE ' . Db::t($t) . ' SET visibility = %s WHERE photoshoot_id IN (SELECT id FROM ' . Db::t('photoshoots') . ' WHERE event_id = %d)', $visibility, $eventId));
            }
            Db::check('Synligheden kunne ikke ændres');
            Status::refreshEvent($eventId);
            return $n;
        });
    }

    // ------------------------------------------------------------------ Skrivning: fotograferinger

    /**
     * Opretter en fotografering under en begivenhed. Deltagere, der ikke allerede deltager i begivenheden, tilføjes også dér.
     * @param array<string,mixed> $d name, shoot_type, date, notes_internal, visibility, persons [{person, participation}], bands [uid], organizations [uid]
     */
    public static function createShoot(int $eventId, array $d): string
    {
        $clean = self::validateShoot($d, true);
        $uid = Db::transaction(static function () use ($eventId, $clean): string {
            global $wpdb;
            $uid = Ulid::generate();
            $row = $clean['row'];
            if (($row['name'] ?? null) === null) {
                $n = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . Db::t('photoshoots') . ' WHERE event_id = %d', $eventId)) + 1;
                $row['name'] = 'Fotografering ' . $n;
            }
            $wpdb->insert(Db::t('photoshoots'), $row + ['visibility' => Settings::defaultVisibility()] + ['uid' => $uid, 'event_id' => $eventId, 'created_at' => Db::now(), 'updated_at' => Db::now()]);
            Db::check('Fotograferingen kunne ikke oprettes');
            self::writeShootRelations((int) $wpdb->insert_id, $eventId, $clean);
            Status::refreshEvent($eventId);
            SearchIndex::syncEvent($eventId);
            return $uid;
        });
        AuditLog::log('opret', 'photoshoot', $uid, 'Fotografering oprettet: ' . ($clean['row']['name'] ?? ''));
        return $uid;
    }

    public static function updateShoot(string $uid, array $d): void
    {
        [$id, $eventId] = self::shootIds($uid);
        $clean = self::validateShoot($d, false);
        Db::transaction(static function () use ($id, $eventId, $clean): void {
            global $wpdb;
            $wpdb->update(Db::t('photoshoots'), $clean['row'] + ['updated_at' => Db::now()], ['id' => $id]);
            Db::check('Fotograferingen kunne ikke gemmes');
            self::writeShootRelations($id, $eventId, $clean);
            Status::refreshEvent($eventId);
            SearchIndex::syncEvent($eventId);
        });
        AuditLog::log('ret', 'photoshoot', $uid, 'Fotografering ændret', ['felter' => array_keys($d)]);
    }

    /** Fjerner fotograferingen (papirkurv). Deltagelse i selve begivenheden bevares. */
    public static function trashShoot(string $uid): void
    {
        [$id, $eventId] = self::shootIds($uid);
        Db::transaction(static function () use ($id, $eventId): void {
            global $wpdb;
            $wpdb->update(Db::t('photoshoots'), ['deleted_at' => Db::now(), 'updated_at' => Db::now()], ['id' => $id]);
            Status::refreshEvent($eventId);
        });
        AuditLog::log('slet', 'photoshoot', $uid, 'Fotografering fjernet');
    }

    /** @return array{0:int,1:int} */
    private static function shootIds(string $uid): array
    {
        global $wpdb;
        $r = $wpdb->get_row($wpdb->prepare('SELECT id, event_id FROM ' . Db::t('photoshoots') . ' WHERE uid = %s AND deleted_at IS NULL', $uid), ARRAY_A);
        if (!$r) {
            throw new ValidationError('Fotograferingen findes ikke.', [], 404);
        }
        return [(int) $r['id'], (int) $r['event_id']];
    }

    private static function validateShoot(array $d, bool $creating): array
    {
        $in = new Input($d);
        $row = [];
        if ($in->has('name') || $creating) {
            $row['name'] = $in->text('name');
            if (!$creating && $row['name'] === null) {
                $in->errors['name'] = 'Skriv fotograferingens navn.';
            }
        }
        if ($in->has('shoot_type')) {
            $row['shoot_type'] = $in->enum('shoot_type', self::SHOOT_TYPES, null, 'Ukendt type fotografering.');
        }
        if ($in->has('date')) {
            [$row['shoot_year'], $row['shoot_month'], $row['shoot_day']] = $in->date('date', 'Datoen');
        }
        if ($in->has('notes_internal')) {
            $row['notes_internal'] = $in->longText('notes_internal');
        }
        if ($in->has('visibility') || $creating) {
            $row['visibility'] = $in->visibility();
        }
        $out = ['row' => $row, 'visibility' => $row['visibility'] ?? null];
        if ($in->has('persons')) {
            $out['persons'] = [];
            foreach ((array) $d['persons'] as $p) {
                $part = (string) ($p['participation'] ?? 'individuel');
                if (!in_array($part, self::KINDS, true)) {
                    $in->errors['persons'] = 'Ukendt type deltagelse.';
                    continue;
                }
                $out['persons'][(string) ($p['person'] ?? '')] = $part;
            }
        }
        foreach (['bands', 'organizations'] as $k) {
            if ($in->has($k)) {
                $out[$k] = array_values(array_unique(array_map(static fn($v): string => is_array($v) ? (string) ($v['uid'] ?? '') : (string) $v, (array) $d[$k])));
            }
        }
        $in->throwIfErrors();
        return $out;
    }

    private static function writeShootRelations(int $shootId, int $eventId, array $clean): void
    {
        global $wpdb;
        $vis = $clean['visibility'] ?? (string) $wpdb->get_var($wpdb->prepare('SELECT visibility FROM ' . Db::t('photoshoots') . ' WHERE id = %d', $shootId));
        if (isset($clean['persons'])) {
            $old = array_map('intval', $wpdb->get_col($wpdb->prepare('SELECT person_id FROM ' . Db::t('photoshoot_persons') . ' WHERE photoshoot_id = %d', $shootId)) ?: []);
            $wpdb->delete(Db::t('photoshoot_persons'), ['photoshoot_id' => $shootId]);
            foreach ($clean['persons'] as $uid => $part) {
                $pid = Persons::idForUid((string) $uid);
                $wpdb->insert(Db::t('photoshoot_persons'), ['photoshoot_id' => $shootId, 'person_id' => $pid, 'participation' => $part, 'visibility' => $vis]);
                if (!$wpdb->get_var($wpdb->prepare('SELECT 1 FROM ' . Db::t('event_persons') . ' WHERE event_id = %d AND person_id = %d', $eventId, $pid))) {
                    $wpdb->insert(Db::t('event_persons'), ['event_id' => $eventId, 'person_id' => $pid, 'participation' => $part, 'visibility' => $vis]);
                }
            }
            // Personer, der blev fjernet fra fotograferingen, skal også genberegnes.
            foreach ($old as $pid) {
                Status::refresh($pid);
            }
        }
        if (isset($clean['bands'])) {
            $old = array_map('intval', $wpdb->get_col($wpdb->prepare('SELECT band_id FROM ' . Db::t('photoshoot_bands') . ' WHERE photoshoot_id = %d', $shootId)) ?: []);
            $wpdb->delete(Db::t('photoshoot_bands'), ['photoshoot_id' => $shootId]);
            foreach ($clean['bands'] as $uid) {
                $bid = Bands::idForUid($uid);
                $wpdb->insert(Db::t('photoshoot_bands'), ['photoshoot_id' => $shootId, 'band_id' => $bid, 'visibility' => $vis]);
                if (!$wpdb->get_var($wpdb->prepare('SELECT 1 FROM ' . Db::t('event_bands') . ' WHERE event_id = %d AND band_id = %d', $eventId, $bid))) {
                    $wpdb->insert(Db::t('event_bands'), ['event_id' => $eventId, 'band_id' => $bid, 'visibility' => $vis]);
                }
            }
            foreach ($old as $bid) {
                Status::refreshBand($bid);
            }
        }
        if (isset($clean['organizations'])) {
            $wpdb->delete(Db::t('photoshoot_organizations'), ['photoshoot_id' => $shootId]);
            foreach ($clean['organizations'] as $uid) {
                $oid = Organizations::idForUid($uid);
                $wpdb->insert(Db::t('photoshoot_organizations'), ['photoshoot_id' => $shootId, 'organization_id' => $oid, 'visibility' => $vis]);
                if (!$wpdb->get_var($wpdb->prepare('SELECT 1 FROM ' . Db::t('event_organizations') . ' WHERE event_id = %d AND organization_id = %d', $eventId, $oid))) {
                    $wpdb->insert(Db::t('event_organizations'), ['event_id' => $eventId, 'organization_id' => $oid, 'visibility' => $vis]);
                }
            }
        }
        // Ændres fotograferingens synlighed, følger dens deltagere med.
        if ($clean['visibility'] !== null && !isset($clean['persons'])) {
            $wpdb->update(Db::t('photoshoot_persons'), ['visibility' => $vis], ['photoshoot_id' => $shootId]);
        }
        if ($clean['visibility'] !== null && !isset($clean['bands'])) {
            $wpdb->update(Db::t('photoshoot_bands'), ['visibility' => $vis], ['photoshoot_id' => $shootId]);
        }
        Db::check('Fotograferingens deltagere kunne ikke gemmes');
    }

    // ------------------------------------------------------------------ Registrér koncert

    /**
     * Arbejdsgangen "Registrér koncert" (trin 1, 2 og 5) som én transaktion. Fejler noget, gemmes intet.
     * Arkivlink og billeder (trin 3 og 4) kommer i fase 4.
     * @param array<string,mixed> $d band {uid}|{name}, event {uid}|{name,start,location,series}, members [{person|name, participation, role}], visibility
     * @return array{event:string,band:string,created:array<string,int>}
     */
    public static function registerConcert(array $d): array
    {
        $vis = (string) ($d['visibility'] ?? Settings::defaultVisibility());
        if (!in_array($vis, Input::VISIBILITY, true)) {
            throw new ValidationError('Ukendt synlighed.', ['visibility' => 'ugyldig']);
        }
        $bandIn = (array) ($d['band'] ?? []);
        $eventIn = (array) ($d['event'] ?? []);
        if (empty($bandIn['uid']) && Text::clean((string) ($bandIn['name'] ?? '')) === '') {
            throw new ValidationError('Vælg eller opret bandet.', ['band' => 'mangler']);
        }
        if (empty($eventIn['uid']) && Text::clean((string) ($eventIn['name'] ?? '')) === '') {
            throw new ValidationError('Vælg eller opret begivenheden.', ['event' => 'mangler']);
        }
        $result = Db::transaction(static function () use ($bandIn, $eventIn, $d, $vis): array {
            $created = ['bands' => 0, 'events' => 0, 'persons' => 0, 'memberships' => 0];
            if (!empty($bandIn['uid'])) {
                $bandUid = (string) $bandIn['uid'];
                Bands::idForUid($bandUid);
            } else {
                $bandUid = Bands::create(['name' => $bandIn['name'], 'visibility' => $vis] + array_intersect_key($bandIn, array_flip(['genre', 'country', 'categories'])))['uid'];
                $created['bands']++;
            }
            if (!empty($eventIn['uid'])) {
                $eventUid = (string) $eventIn['uid'];
            } else {
                $eventUid = Events::create(array_intersect_key($eventIn, array_flip(['name', 'start', 'end', 'location', 'series', 'organizer'])) + ['type' => Events::typeIdByName('Koncert'), 'visibility' => $vis])['uid'];
                $created['events']++;
            }
            $eventId = Events::idForUid($eventUid);

            $members = [];
            foreach ((array) ($d['members'] ?? []) as $m) {
                $part = (string) ($m['participation'] ?? 'ikke_med');
                $personUid = (string) ($m['person'] ?? '');
                if ($personUid === '') {
                    $name = Text::clean((string) ($m['name'] ?? ''));
                    if ($name === '') {
                        continue;
                    }
                    // Nyt medlem: opret personen og medlemskabet i bandet.
                    $personUid = Persons::create(['display_name' => $name, 'visibility' => $vis])['uid'];
                    $created['persons']++;
                    Memberships::add('band', ['person' => $personUid, 'group' => $bandUid, 'detail' => $m['role'] ?? null, 'visibility' => $vis]);
                    $created['memberships']++;
                }
                $members[] = ['person' => $personUid, 'participation' => $part, 'visibility' => $vis];
            }
            self::setBand($eventId, ['band' => $bandUid, 'visibility' => $vis, 'members' => $members]);
            return ['event' => $eventUid, 'band' => $bandUid, 'created' => $created];
        });
        AuditLog::log('opret', 'event', $result['event'], 'Koncert registreret', $result['created']);
        return $result;
    }
}
