<?php
declare(strict_types=1);

namespace Fotoindeks\Domain;

use Fotoindeks\Database\Db;
use Fotoindeks\Media\ImageEndpoint;
use Fotoindeks\Media\Storage;
use Fotoindeks\Support\Input;
use Fotoindeks\Support\Settings;
use Fotoindeks\Support\Text;
use Fotoindeks\Support\Ulid;

/**
 * Billeder: upload, markeringer af personer og bands, billedgrænse, rækkefølge og primære billeder.
 * Et billede uploades én gang og kan markeres med mange personer og bands.
 * Alle ændringer af markeringer går gennem apply(), som låser, tjekker grænsen og gemmer alt eller intet.
 */
final class Images
{
    private const TAG = ['person' => ['image_persons', 'person_id', 'persons'], 'band' => ['image_bands', 'band_id', 'bands'], 'motif' => ['image_motifs', 'motif_id', 'motifs']];

    // ------------------------------------------------------------------ Oprettelse

    /**
     * Uploader et billede og markerer det. Afvises markeringerne (fx billedgrænsen), slettes filen igen.
     * @param array<string,mixed> $d event, photoshoot, persons[], bands[], motifs[] (ingen billedgrænse), caption, date, location, visibility, archive_link, tags[], notes_internal
     */
    public static function create(string $tmpPath, string $originalName, array $d): array
    {
        $clean = self::validate($d, true);
        $uid = Ulid::generate();
        $attId = Storage::import($tmpPath, $originalName, $uid);
        try {
            Db::transaction(static function () use ($uid, $attId, $clean): void {
                global $wpdb;
                $row = self::resolveRow($clean) + ['uid' => $uid, 'attachment_id' => $attId, 'created_at' => Db::now(), 'updated_at' => Db::now()];
                $row['visibility'] ??= Settings::defaultVisibility();
                // Grænsen tjekkes, før billedet findes (id 0 = det nye billede).
                self::apply([0 => ['event' => $row['event_id'] ?? null, 'person' => $clean['persons'] ?? [], 'band' => $clean['bands'] ?? [], 'deleted' => false]], static function () use ($wpdb, $row, $clean): array {
                    $wpdb->insert(Db::t('images'), $row);
                    Db::check('Billedet kunne ikke gemmes');
                    $id = (int) $wpdb->insert_id;
                    self::writeTags($id, $clean);
                    return [0 => $id];
                });
            });
        } catch (\Throwable $e) {
            Storage::delete($attId);
            throw $e;
        }
        AuditLog::log('opret', 'image', $uid, 'Billede uploadet', ['personer' => count($clean['persons'] ?? []), 'bands' => count($clean['bands'] ?? [])]);
        return self::get($uid);
    }

    // ------------------------------------------------------------------ Ændringer

    /** @param array<string,mixed> $d */
    public static function update(string $uid, array $d): array
    {
        self::batch([['uid' => $uid] + $d]);
        return self::get($uid);
    }

    /**
     * Flere billeder ændres samlet. Fejler én regel (fx billedgrænsen), gemmes intet.
     * @param list<array<string,mixed>> $items hver med uid og de felter, der ændres
     */
    public static function batch(array $items, array $common = []): int
    {
        global $wpdb;
        $plans = [];
        foreach ($items as $item) {
            $id = self::idForUid((string) ($item['uid'] ?? ''), true);
            $plans[$id] = self::validate($common + $item, false);
        }
        if ($plans === []) {
            return 0;
        }
        Db::transaction(static function () use ($wpdb, $plans): void {
            $states = [];
            $rows = [];
            foreach ($plans as $id => $clean) {
                $cur = self::current($id);
                $row = self::resolveRow($clean);
                $rows[$id] = $row;
                $states[$id] = [
                    'event' => array_key_exists('event_id', $row) ? $row['event_id'] : $cur['event'],
                    'person' => $clean['persons'] ?? $cur['person'],
                    'band' => $clean['bands'] ?? $cur['band'],
                    'deleted' => $cur['deleted'],
                ];
            }
            self::apply($states, static function () use ($wpdb, $plans, $rows): array {
                foreach ($plans as $id => $clean) {
                    if ($rows[$id] !== []) {
                        $wpdb->update(Db::t('images'), $rows[$id] + ['updated_at' => Db::now()], ['id' => $id]);
                    }
                    self::writeTags($id, $clean);
                }
                Db::check('Billederne kunne ikke gemmes');
                return [];
            });
        });
        AuditLog::log('ret', 'image', count($plans) === 1 ? (string) $items[0]['uid'] : null, count($plans) === 1 ? 'Billede ændret' : count($plans) . ' billeder ændret');
        return count($plans);
    }

    public static function trash(string $uid): void
    {
        $id = self::idForUid($uid);
        Db::transaction(static function () use ($id): void {
            global $wpdb;
            $cur = self::current($id);
            self::apply([$id => ['deleted' => true] + $cur], static function () use ($wpdb, $id): array {
                $wpdb->update(Db::t('images'), ['deleted_at' => Db::now(), 'updated_at' => Db::now()], ['id' => $id]);
                // Et billede i papirkurven kan ikke være primært.
                $wpdb->update(Db::t('persons'), ['primary_image_id' => null], ['primary_image_id' => $id]);
                $wpdb->update(Db::t('bands'), ['primary_image_id' => null], ['primary_image_id' => $id]);
                $wpdb->update(Db::t('motifs'), ['primary_image_id' => null], ['primary_image_id' => $id]);
                return [];
            });
        });
        AuditLog::log('slet', 'image', $uid, 'Billede lagt i papirkurven');
    }

    /** Gendannelse tæller med i billedgrænsen igen og afvises, hvis grænsen er nået. */
    public static function restore(string $uid): void
    {
        $id = self::idForUid($uid, true);
        Db::transaction(static function () use ($id): void {
            global $wpdb;
            $cur = self::current($id);
            self::apply([$id => ['deleted' => false] + $cur], static function () use ($wpdb, $id): array {
                $wpdb->update(Db::t('images'), ['deleted_at' => null, 'updated_at' => Db::now()], ['id' => $id]);
                return [];
            });
        });
        AuditLog::log('gendan', 'image', $uid, 'Billede gendannet fra papirkurven');
    }

    /** @return array{event:?int,person:list<int>,band:list<int>,deleted:bool} */
    private static function current(int $id): array
    {
        global $wpdb;
        $r = $wpdb->get_row($wpdb->prepare('SELECT event_id, deleted_at FROM ' . Db::t('images') . ' WHERE id = %d', $id), ARRAY_A);
        return [
            'event' => $r['event_id'] === null ? null : (int) $r['event_id'],
            'person' => array_map('intval', $wpdb->get_col($wpdb->prepare('SELECT person_id FROM ' . Db::t('image_persons') . ' WHERE image_id = %d', $id)) ?: []),
            'band' => array_map('intval', $wpdb->get_col($wpdb->prepare('SELECT band_id FROM ' . Db::t('image_bands') . ' WHERE image_id = %d', $id)) ?: []),
            'deleted' => $r['deleted_at'] !== null,
        ];
    }

    /**
     * Kernen: låser de berørte personer/bands, tjekker billedgrænsen for tilstanden efter ændringen,
     * udfører ændringen og opdaterer deltagelse, status og tal. Skal kaldes inde i en transaktion.
     * @param array<int,array{event:?int,person:list<int>,band:list<int>,deleted:bool}> $after billed-id → tilstand efter
     * @param callable(): array<int,int> $write udfører skrivningen; kan returnere [midlertidigt id => rigtigt id]
     */
    private static function apply(array $after, callable $write): void
    {
        $ids = array_values(array_filter(array_keys($after), static fn(int $i): bool => $i > 0));
        $before = [];
        foreach ($ids as $id) {
            $before[$id] = self::current($id);
        }
        // Berørte (type, mål, begivenhed) før og efter.
        $affected = [];
        foreach ([$before, $after] as $set) {
            foreach ($set as $s) {
                if ($s['event'] === null || $s['deleted']) {
                    continue;
                }
                foreach (['person', 'band'] as $kind) {
                    foreach ($s[$kind] as $t) {
                        $affected[$kind][(int) $t][(int) $s['event']] = true;
                    }
                }
            }
        }
        Limits::lock(['person' => array_keys($affected['person'] ?? []), 'band' => array_keys($affected['band'] ?? [])]);
        $changes = [];
        foreach ($affected as $kind => $byTarget) {
            foreach ($byTarget as $t => $byEvent) {
                foreach (array_keys($byEvent) as $e) {
                    $others = Limits::count($kind, $t, $e, $ids);
                    $was = 0;
                    $will = 0;
                    foreach ($before as $s) {
                        $was += (int) (!$s['deleted'] && $s['event'] === $e && in_array($t, $s[$kind], true));
                    }
                    foreach ($after as $s) {
                        $will += (int) (!$s['deleted'] && $s['event'] === $e && in_array($t, array_map('intval', $s[$kind]), true));
                    }
                    $changes[$kind][$t][$e] = ['before' => $others + $was, 'after' => $others + $will];
                }
            }
        }
        Limits::assert($changes);
        $write();

        // Deltagelse i begivenheden følger markeringerne; status og tal genberegnes.
        global $wpdb;
        foreach ($after as $s) {
            if ($s['event'] === null || $s['deleted']) {
                continue;
            }
            foreach ($s['person'] as $pid) {
                if (!$wpdb->get_var($wpdb->prepare('SELECT 1 FROM ' . Db::t('event_persons') . ' WHERE event_id = %d AND person_id = %d', $s['event'], $pid))) {
                    $wpdb->insert(Db::t('event_persons'), ['event_id' => $s['event'], 'person_id' => $pid, 'participation' => 'individuel', 'visibility' => Settings::defaultVisibility()]);
                }
            }
            foreach ($s['band'] as $bid) {
                if (!$wpdb->get_var($wpdb->prepare('SELECT 1 FROM ' . Db::t('event_bands') . ' WHERE event_id = %d AND band_id = %d', $s['event'], $bid))) {
                    $wpdb->insert(Db::t('event_bands'), ['event_id' => $s['event'], 'band_id' => $bid, 'visibility' => Settings::defaultVisibility()]);
                }
            }
        }
        $persons = [];
        $bands = [];
        foreach (array_merge(array_values($before), array_values($after)) as $s) {
            foreach ($s['person'] as $p) {
                $persons[(int) $p] = true;
            }
            foreach ($s['band'] as $b) {
                $bands[(int) $b] = true;
            }
        }
        // Primært billede, som personen/bandet ikke længere er markeret på, nulstilles.
        foreach ($ids as $id) {
            foreach (['person', 'band'] as $kind) {
                $gone = array_diff($before[$id][$kind], array_map('intval', $after[$id][$kind]));
                foreach ($gone as $t) {
                    $wpdb->update(Db::t(self::TAG[$kind][2]), ['primary_image_id' => null], ['id' => $t, 'primary_image_id' => $id]);
                }
            }
        }
        foreach (array_keys($persons) as $p) {
            Status::refresh($p);
        }
        foreach (array_keys($bands) as $b) {
            Status::refreshBand($b);
        }
    }

    // ------------------------------------------------------------------ Validering

    /** @param array<string,mixed> $d */
    private static function validate(array $d, bool $creating): array
    {
        global $wpdb;
        $in = new Input($d);
        $out = ['row' => []];
        if ($in->has('caption')) {
            $out['row']['caption'] = $in->text('caption', 500);
        }
        if ($in->has('notes_internal')) {
            $out['row']['notes_internal'] = $in->longText('notes_internal');
        }
        if ($in->has('visibility')) {
            $out['row']['visibility'] = $in->visibility();
        }
        if ($in->has('date')) {
            $out['date'] = $in->date('date', 'Billedets dato');
        }
        if ($in->has('location')) {
            $out['location'] = is_array($d['location']) ? $d['location'] : null;
        }
        if ($in->has('photoshoot')) {
            $s = (string) ($d['photoshoot'] ?? '');
            if ($s === '') {
                $out['photoshoot'] = null;
            } else {
                $r = $wpdb->get_row($wpdb->prepare('SELECT id, event_id FROM ' . Db::t('photoshoots') . ' WHERE uid = %s AND deleted_at IS NULL', $s), ARRAY_A);
                if (!$r) {
                    throw new ValidationError('Fotograferingen findes ikke.', ['photoshoot' => 'ukendt'], 404);
                }
                $out['photoshoot'] = (int) $r['id'];
                // En fotografering hører altid til én begivenhed – så billedet gør det også.
                $out['event'] = (int) $r['event_id'];
            }
        }
        if ($in->has('event') && !array_key_exists('event', $out)) {
            $e = (string) ($d['event'] ?? '');
            $out['event'] = $e === '' ? null : Events::idForUid($e);
            if (!$in->has('photoshoot')) {
                $out['photoshoot'] = null; // ny begivenhed: fotograferingen hører til den gamle
            }
        }
        if ($in->has('archive_link')) {
            $a = (string) ($d['archive_link'] ?? '');
            $out['row']['archive_link_id'] = $a === '' ? null : ArchiveLinks::idForUid($a);
        }
        foreach (['persons' => 'person', 'bands' => 'band', 'motifs' => 'motif'] as $key => $kind) {
            if ($in->has($key)) {
                $ids = [];
                foreach ((array) $d[$key] as $u) {
                    $u = is_array($u) ? (string) ($u['uid'] ?? '') : (string) $u;
                    $ids[] = match ($kind) { 'person' => Persons::idForUid($u), 'band' => Bands::idForUid($u), default => Motifs::idForUid($u) };
                }
                $out[$key] = array_values(array_unique($ids));
            }
        }
        if ($in->has('tags')) {
            $out['tags'] = $in->tags();
        }
        if ($creating) {
            $out['row']['visibility'] ??= Settings::defaultVisibility();
        }
        $in->throwIfErrors();
        return $out;
    }

    /** Række til images-tabellen; dato og sted arves fra begivenheden, når de ikke er sat. */
    private static function resolveRow(array $clean): array
    {
        global $wpdb;
        $row = $clean['row'];
        if (array_key_exists('event', $clean)) {
            $row['event_id'] = $clean['event'];
        }
        if (array_key_exists('photoshoot', $clean)) {
            $row['photoshoot_id'] = $clean['photoshoot'];
        }
        if (isset($clean['date'])) {
            [$row['photo_year'], $row['photo_month'], $row['photo_day']] = $clean['date'];
        }
        if (array_key_exists('location', $clean)) {
            $row['location_id'] = Places::ensureLocation($clean['location']);
        }
        if (isset($clean['date']) || array_key_exists('event', $clean)) {
            $own = isset($clean['date']) ? Input::sortDate(...$clean['date']) : null;
            $eventId = $row['event_id'] ?? null;
            $row['sort_date'] = $own ?? ($eventId ? $wpdb->get_var($wpdb->prepare('SELECT sort_date FROM ' . Db::t('events') . ' WHERE id = %d', $eventId)) : null);
        }
        return $row;
    }

    private static function writeTags(int $id, array $clean): void
    {
        global $wpdb;
        foreach (['persons' => 'person', 'bands' => 'band', 'motifs' => 'motif'] as $key => $kind) {
            if (!isset($clean[$key])) {
                continue;
            }
            [$table, $fk] = self::TAG[$kind];
            $existing = array_map('intval', $wpdb->get_col($wpdb->prepare("SELECT {$fk} FROM " . Db::t($table) . ' WHERE image_id = %d', $id)) ?: []);
            foreach (array_diff($existing, $clean[$key]) as $t) {
                $wpdb->delete(Db::t($table), ['image_id' => $id, $fk => $t]);
            }
            foreach (array_diff($clean[$key], $existing) as $t) {
                // Nye markeringer lægges sidst i personens/bandets rækkefølge.
                $max = (int) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(MAX(sort_order), 0) FROM " . Db::t($table) . " WHERE {$fk} = %d", $t));
                $wpdb->insert(Db::t($table), ['image_id' => $id, $fk => $t, 'sort_order' => $max + 1]);
            }
        }
        if (isset($clean['tags'])) {
            $wpdb->delete(Db::t('image_tags'), ['image_id' => $id]);
            foreach ($clean['tags'] as $name) {
                $wpdb->insert(Db::t('image_tags'), ['image_id' => $id, 'tag_id' => Tags::ensure($name)]);
            }
        }
        Db::check('Markeringerne kunne ikke gemmes');
    }

    // ------------------------------------------------------------------ Rækkefølge og primært billede

    /** Sætter rækkefølgen på en persons eller et bands billeder (de nævnte først, i den givne orden). */
    public static function order(string $kind, string $targetUid, array $imageUids): void
    {
        global $wpdb;
        [$table, $fk] = self::TAG[$kind] ?? throw new ValidationError('Ukendt type.', [], 404);
        $tid = self::targetId($kind, $targetUid);
        Db::transaction(static function () use ($wpdb, $table, $fk, $tid, $imageUids): void {
            $n = 0;
            foreach ($imageUids as $u) {
                $iid = self::idForUid((string) $u, true);
                $wpdb->update(Db::t($table), ['sort_order' => ++$n], ['image_id' => $iid, $fk => $tid]);
            }
        });
    }

    public static function setPrimary(string $kind, string $targetUid, ?string $imageUid): void
    {
        global $wpdb;
        [$table, $fk, $owner] = self::TAG[$kind] ?? throw new ValidationError('Ukendt type.', [], 404);
        $tid = self::targetId($kind, $targetUid);
        $iid = null;
        if ($imageUid !== null && $imageUid !== '') {
            $iid = self::idForUid($imageUid);
            if (!$wpdb->get_var($wpdb->prepare('SELECT 1 FROM ' . Db::t($table) . " WHERE image_id = %d AND {$fk} = %d", $iid, $tid))) {
                throw new ValidationError('Det primære billede skal være et billede, som ' . ['person' => 'personen', 'band' => 'bandet', 'motif' => 'motivet'][$kind] . ' er markeret på.', ['image' => 'ikke_markeret']);
            }
        }
        $wpdb->update(Db::t($owner), ['primary_image_id' => $iid, 'updated_at' => Db::now()], ['id' => $tid]);
        AuditLog::log('ret', $kind, $targetUid, $iid ? 'Primært billede valgt' : 'Primært billede fjernet');
    }

    private static function targetId(string $kind, string $uid): int
    {
        return match ($kind) { 'person' => Persons::idForUid($uid), 'band' => Bands::idForUid($uid), default => Motifs::idForUid($uid) };
    }

    // ------------------------------------------------------------------ Læsning

    public static function idForUid(string $uid, bool $includeTrash = false): int
    {
        global $wpdb;
        $id = $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . Db::t('images') . ' WHERE uid = %s' . ($includeTrash ? '' : ' AND deleted_at IS NULL'), $uid));
        if ($id === null) {
            throw new ValidationError('Billedet findes ikke.', [], 404);
        }
        return (int) $id;
    }

    public static function get(string $uid): array
    {
        $id = self::idForUid($uid, true);
        return self::shapeMany([$id])[0];
    }

    /**
     * Billeder pr. id i en form, admin-appen kan bruge.
     * @param list<int> $ids
     * @return list<array<string,mixed>>
     */
    public static function shapeMany(array $ids, ?array $orderFor = null): array
    {
        if ($ids === []) {
            return [];
        }
        global $wpdb;
        $ph = Db::placeholders($ids);
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT i.*, e.uid AS event_uid, e.name AS event_name, e.visibility AS evis, e.location_id AS event_loc, s.uid AS shoot_uid, s.name AS shoot_name, s.visibility AS svis,
                    a.uid AS link_uid, a.title AS link_title, a.url AS link_url
             FROM ' . Db::t('images') . ' i LEFT JOIN ' . Db::t('events') . ' e ON e.id = i.event_id LEFT JOIN ' . Db::t('photoshoots') . ' s ON s.id = i.photoshoot_id
             LEFT JOIN ' . Db::t('archive_links') . " a ON a.id = i.archive_link_id WHERE i.id IN ({$ph})",
            ...$ids
        ), ARRAY_A) ?: [];
        $persons = [];
        foreach ($wpdb->get_results($wpdb->prepare('SELECT x.image_id, p.uid, p.display_name AS name FROM ' . Db::t('image_persons') . ' x JOIN ' . Db::t('persons') . " p ON p.id = x.person_id WHERE x.image_id IN ({$ph}) ORDER BY p.sort_name", ...$ids), ARRAY_A) ?: [] as $r) {
            $persons[(int) $r['image_id']][] = ['uid' => $r['uid'], 'name' => $r['name']];
        }
        $bands = [];
        foreach ($wpdb->get_results($wpdb->prepare('SELECT x.image_id, b.uid, b.name FROM ' . Db::t('image_bands') . ' x JOIN ' . Db::t('bands') . " b ON b.id = x.band_id WHERE x.image_id IN ({$ph}) ORDER BY b.sort_name", ...$ids), ARRAY_A) ?: [] as $r) {
            $bands[(int) $r['image_id']][] = ['uid' => $r['uid'], 'name' => $r['name']];
        }
        $motifs = [];
        foreach ($wpdb->get_results($wpdb->prepare('SELECT x.image_id, m.uid, m.name FROM ' . Db::t('image_motifs') . ' x JOIN ' . Db::t('motifs') . " m ON m.id = x.motif_id WHERE x.image_id IN ({$ph}) ORDER BY m.sort_name", ...$ids), ARRAY_A) ?: [] as $r) {
            $motifs[(int) $r['image_id']][] = ['uid' => $r['uid'], 'name' => $r['name']];
        }
        $tags = [];
        foreach ($wpdb->get_results($wpdb->prepare('SELECT x.image_id, t.name FROM ' . Db::t('image_tags') . ' x JOIN ' . Db::t('tags') . " t ON t.id = x.tag_id WHERE x.image_id IN ({$ph}) ORDER BY t.name", ...$ids), ARRAY_A) ?: [] as $r) {
            $tags[(int) $r['image_id']][] = $r['name'];
        }
        $byId = [];
        $int = static fn($v): ?int => $v === null || $v === '' ? null : (int) $v;
        foreach ($rows as $r) {
            $id = (int) $r['id'];
            $meta = wp_get_attachment_metadata((int) $r['attachment_id']) ?: [];
            $locId = $r['location_id'] ?? $r['event_loc'];
            $loc = $locId ? $wpdb->get_row($wpdb->prepare('SELECT name, city FROM ' . Db::t('locations') . ' WHERE id = %d', (int) $locId), ARRAY_A) : null;
            $byId[$id] = [
                'uid' => $r['uid'],
                'url' => array_combine(array_keys(Storage::SIZES), array_map(static fn(string $s): string => wp_make_link_relative(ImageEndpoint::url($r['uid'], $s)), array_keys(Storage::SIZES))),
                'width' => (int) ($meta['width'] ?? 0), 'height' => (int) ($meta['height'] ?? 0),
                'caption' => $r['caption'],
                'date' => ['year' => $int($r['photo_year']), 'month' => $int($r['photo_month']), 'day' => $int($r['photo_day'])],
                'sort_date' => $r['sort_date'],
                'location' => $loc ? Events::placeLabel($loc['name'], $loc['city']) : null,
                'location_inherited' => $r['location_id'] === null && $locId !== null,
                'event' => $r['event_id'] === null ? null : ['uid' => $r['event_uid'], 'name' => $r['event_name'], 'visibility' => $r['evis']],
                'photoshoot' => $r['photoshoot_id'] === null ? null : ['uid' => $r['shoot_uid'], 'name' => $r['shoot_name']],
                'archive_link' => $r['archive_link_id'] === null ? null : ['uid' => $r['link_uid'], 'title' => $r['link_title'], 'url' => $r['link_url']],
                'persons' => $persons[$id] ?? [], 'bands' => $bands[$id] ?? [], 'motifs' => $motifs[$id] ?? [], 'tags' => $tags[$id] ?? [],
                'notes_internal' => $r['notes_internal'],
                'visibility' => $r['visibility'],
                'effective' => Participation::effective($r['visibility'], $r['event_id'] !== null ? $r['evis'] : null, $r['photoshoot_id'] !== null ? $r['svis'] : null),
                'deleted' => $r['deleted_at'] !== null,
                'created_at' => $r['created_at'],
            ];
        }
        $out = [];
        foreach ($ids as $id) {
            if (isset($byId[$id])) {
                $out[] = $byId[$id];
            }
        }
        return $out;
    }

    /**
     * En persons eller et bands billeder, grupperet pr. begivenhed (nyeste først), i profilens rækkefølge,
     * med billedgrænsen pr. begivenhed. Admin får alle; profilen viser de første N ("Vis alle" for resten).
     */
    public static function forTarget(string $kind, int $targetId): array
    {
        global $wpdb;
        [$table, $fk, $owner] = self::TAG[$kind];
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT i.id, i.event_id, x.sort_order, e.sort_date AS esd FROM ' . Db::t($table) . ' x JOIN ' . Db::t('images') . ' i ON i.id = x.image_id AND i.deleted_at IS NULL
             LEFT JOIN ' . Db::t('events') . " e ON e.id = i.event_id WHERE x.{$fk} = %d ORDER BY e.sort_date IS NULL, e.sort_date DESC, i.event_id, x.sort_order, i.id",
            $targetId
        ), ARRAY_A) ?: [];
        $primary = $wpdb->get_var($wpdb->prepare('SELECT primary_image_id FROM ' . Db::t($owner) . ' WHERE id = %d', $targetId));
        $groups = [];
        foreach ($rows as $r) {
            $groups[(string) ($r['event_id'] ?? '0')][] = (int) $r['id'];
        }
        // Begivenheder, hvor personen/bandet deltager, men endnu ikke har billeder, vises også (til upload).
        $rel = $kind === 'person' ? 'event_persons' : 'event_bands';
        foreach ($wpdb->get_col($wpdb->prepare('SELECT x.event_id FROM ' . Db::t($rel) . ' x JOIN ' . Db::t('events') . " e ON e.id = x.event_id AND e.deleted_at IS NULL WHERE x.{$fk} = %d ORDER BY e.sort_date DESC", $targetId)) ?: [] as $eid) {
            $groups[(string) $eid] ??= [];
        }
        $out = [];
        foreach ($groups as $eid => $imageIds) {
            $event = null;
            if ($eid !== '0') {
                $e = $wpdb->get_row($wpdb->prepare('SELECT uid, name, sort_date, visibility, start_year, start_month, start_day, end_year, end_month, end_day FROM ' . Db::t('events') . ' WHERE id = %d', (int) $eid), ARRAY_A);
                $int = static fn($v): ?int => $v === null ? null : (int) $v;
                $event = ['uid' => $e['uid'], 'name' => $e['name'], 'sort_date' => $e['sort_date'], 'visibility' => $e['visibility'],
                    'date_label' => Events::dateLabel([$int($e['start_year']), $int($e['start_month']), $int($e['start_day'])], [$int($e['end_year']), $int($e['end_month']), $int($e['end_day'])])];
            }
            $out[] = [
                'event' => $event,
                'limit' => $event === null ? null : Limits::status($kind, $targetId, (int) $eid),
                'images' => self::shapeMany($imageIds),
            ];
        }
        usort($out, static fn(array $a, array $b): int => strcmp((string) ($b['event']['sort_date'] ?? ''), (string) ($a['event']['sort_date'] ?? '')) ?: (($a['event'] === null) <=> ($b['event'] === null)));
        return ['groups' => $out, 'primary' => $primary === null ? null : (string) $wpdb->get_var($wpdb->prepare('SELECT uid FROM ' . Db::t('images') . ' WHERE id = %d', (int) $primary)), 'shown_per_event' => (int) Settings::get('images_shown_per_event')];
    }

    /** Et motivs billeder i motivets rækkefølge (ingen billedgrænse) og det primære billede. */
    public static function forMotif(int $motifId): array
    {
        global $wpdb;
        $ids = array_map('intval', $wpdb->get_col($wpdb->prepare('SELECT i.id FROM ' . Db::t('image_motifs') . ' x JOIN ' . Db::t('images') . ' i ON i.id = x.image_id AND i.deleted_at IS NULL WHERE x.motif_id = %d ORDER BY x.sort_order, i.id', $motifId)) ?: []);
        $primary = $wpdb->get_var($wpdb->prepare('SELECT primary_image_id FROM ' . Db::t('motifs') . ' WHERE id = %d', $motifId));
        return ['items' => self::shapeMany($ids), 'primary' => $primary === null ? null : (string) $wpdb->get_var($wpdb->prepare('SELECT uid FROM ' . Db::t('images') . ' WHERE id = %d', (int) $primary))];
    }

    /** Alle billeder ved en begivenhed, med grænsestatus for hver markeret person og hvert band. */
    public static function forEvent(int $eventId): array
    {
        global $wpdb;
        $ids = array_map('intval', $wpdb->get_col($wpdb->prepare('SELECT id FROM ' . Db::t('images') . ' WHERE event_id = %d AND deleted_at IS NULL ORDER BY COALESCE(sort_date, \'\'), id', $eventId)) ?: []);
        return self::shapeMany($ids);
    }

    /** Grænsestatus for en person eller et band ved en begivenhed (til visning). */
    public static function limitStatus(string $kind, string $targetUid, string $eventUid): array
    {
        $tid = $kind === 'person' ? Persons::idForUid($targetUid) : Bands::idForUid($targetUid);
        return Limits::status($kind, $tid, Events::idForUid($eventUid));
    }

    /**
     * @param array<string,mixed> $f event, person, band, motif, unassigned (uden begivenhed), loose (uden begivenhed, person, band og motiv),
     *   q (billedtekst, emneord og sted), tag, year, visibility, trash, page, per_page
     */
    public static function list(array $f): array
    {
        global $wpdb;
        $where = [!empty($f['trash']) ? 'i.deleted_at IS NOT NULL' : 'i.deleted_at IS NULL'];
        $args = [];
        if (!empty($f['event'])) {
            $where[] = 'i.event_id = %d';
            $args[] = Events::idForUid((string) $f['event'], true);
        }
        if (!empty($f['unassigned'])) {
            $where[] = 'i.event_id IS NULL';
        }
        if (!empty($f['person'])) {
            $where[] = 'EXISTS (SELECT 1 FROM ' . Db::t('image_persons') . ' x WHERE x.image_id = i.id AND x.person_id = %d)';
            $args[] = Persons::idForUid((string) $f['person'], true);
        }
        if (!empty($f['band'])) {
            $where[] = 'EXISTS (SELECT 1 FROM ' . Db::t('image_bands') . ' x WHERE x.image_id = i.id AND x.band_id = %d)';
            $args[] = Bands::idForUid((string) $f['band'], true);
        }
        if (!empty($f['motif'])) {
            $where[] = 'EXISTS (SELECT 1 FROM ' . Db::t('image_motifs') . ' x WHERE x.image_id = i.id AND x.motif_id = %d)';
            $args[] = Motifs::idForUid((string) $f['motif'], true);
        }
        if (!empty($f['loose'])) {
            $where[] = 'i.event_id IS NULL';
            foreach (['image_persons', 'image_bands', 'image_motifs'] as $t) {
                $where[] = 'NOT EXISTS (SELECT 1 FROM ' . Db::t($t) . ' x WHERE x.image_id = i.id)';
            }
        }
        $tagsT = Db::t('image_tags') . ' it JOIN ' . Db::t('tags') . ' t ON t.id = it.tag_id';
        if (!empty($f['tag'])) {
            $where[] = "EXISTS (SELECT 1 FROM {$tagsT} WHERE it.image_id = i.id AND t.name = %s)";
            $args[] = Text::clean((string) $f['tag']);
        }
        $q = Text::clean((string) ($f['q'] ?? ''));
        if ($q !== '') {
            // Alle ord skal findes i billedtekst, emneord, sted eller motiv.
            foreach (array_slice(array_filter(explode(' ', $q)), 0, 6) as $word) {
                $like = '%' . $wpdb->esc_like($word) . '%';
                $where[] = "(i.caption LIKE %s OR EXISTS (SELECT 1 FROM {$tagsT} WHERE it.image_id = i.id AND t.name LIKE %s)
                    OR EXISTS (SELECT 1 FROM " . Db::t('locations') . ' l WHERE l.id = i.location_id AND (l.name LIKE %s OR l.city LIKE %s))
                    OR EXISTS (SELECT 1 FROM ' . Db::t('image_motifs') . ' x JOIN ' . Db::t('motifs') . ' m ON m.id = x.motif_id WHERE x.image_id = i.id AND m.name LIKE %s))';
                array_push($args, $like, $like, $like, $like, $like);
            }
        }
        if (!empty($f['year'])) {
            $where[] = 'i.sort_date LIKE %s';
            $args[] = sprintf('%04d', (int) $f['year']) . '%';
        }
        if (!empty($f['visibility']) && in_array($f['visibility'], Input::VISIBILITY, true)) {
            $where[] = 'i.visibility = %s';
            $args[] = $f['visibility'];
        }
        $perPage = max(1, min(200, (int) ($f['per_page'] ?? 60)));
        $page = max(1, (int) ($f['page'] ?? 1));
        $w = implode(' AND ', $where);
        $countSql = 'SELECT COUNT(*) FROM ' . Db::t('images') . " i WHERE {$w}";
        $total = (int) $wpdb->get_var($args ? $wpdb->prepare($countSql, ...$args) : $countSql);
        $ids = array_map('intval', $wpdb->get_col($wpdb->prepare('SELECT i.id FROM ' . Db::t('images') . " i WHERE {$w} ORDER BY i.created_at DESC, i.id DESC LIMIT %d OFFSET %d", ...array_merge($args, [$perPage, ($page - 1) * $perPage]))) ?: []);
        return ['items' => self::shapeMany($ids), 'total' => $total, 'page' => $page, 'per_page' => $perPage];
    }
}
