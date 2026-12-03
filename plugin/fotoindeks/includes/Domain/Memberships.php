<?php
declare(strict_types=1);

namespace Fotoindeks\Domain;

use Fotoindeks\Database\Db;
use Fotoindeks\Support\Input;

/**
 * Medlemskaber i bands og tilknytninger til organisationer – med perioder.
 * Historik overskrives aldrig: Et skift (fx fra bas til guitar) er et nyt medlemskab, og det gamle afsluttes.
 * Den samme person kan have flere perioder i samme band.
 */
final class Memberships
{
    private const KINDS = [
        'band' => ['table' => 'band_memberships', 'fk' => 'band_id', 'group' => 'bands', 'extra' => 'instrument', 'label' => 'band'],
        'organization' => ['table' => 'organization_memberships', 'fk' => 'organization_id', 'group' => 'organizations', 'extra' => 'title', 'label' => 'organisation'],
    ];

    private static function kind(string $kind): array
    {
        if (!isset(self::KINDS[$kind])) {
            throw new ValidationError('Ukendt type medlemskab.', [], 404);
        }
        return self::KINDS[$kind];
    }

    /** Medlemmer af et band eller en organisation, nuværende først. */
    public static function forGroup(string $kind, int $groupId): array
    {
        global $wpdb;
        $k = self::kind($kind);
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT m.*, p.uid AS person_uid, p.display_name, p.status_cached, p.visibility AS person_visibility, p.image_count, p.deleted_at AS person_deleted
             FROM ' . Db::t($k['table']) . ' m JOIN ' . Db::t('persons') . " p ON p.id = m.person_id
             WHERE m.{$k['fk']} = %d ORDER BY m.is_current DESC, COALESCE(m.start_year, 9999), m.start_month, p.sort_name",
            $groupId
        ), ARRAY_A) ?: [];
        return array_map(static fn(array $r): array => self::shape($kind, $r) + [
            'person' => ['uid' => $r['person_uid'], 'name' => $r['display_name'], 'status' => $r['status_cached'], 'visibility' => $r['person_visibility'], 'images' => (int) $r['image_count'], 'deleted' => $r['person_deleted'] !== null],
        ], $rows);
    }

    /** En persons bands eller organisationer. */
    public static function forPerson(string $kind, int $personId): array
    {
        global $wpdb;
        $k = self::kind($kind);
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT m.*, g.uid AS group_uid, g.name AS group_name, g.visibility AS group_visibility, g.deleted_at AS group_deleted
             FROM ' . Db::t($k['table']) . ' m JOIN ' . Db::t($k['group']) . " g ON g.id = m.{$k['fk']}
             WHERE m.person_id = %d ORDER BY m.is_current DESC, COALESCE(m.start_year, 0) DESC, g.sort_name",
            $personId
        ), ARRAY_A) ?: [];
        return array_map(static fn(array $r): array => self::shape($kind, $r) + [
            'group' => ['uid' => $r['group_uid'], 'name' => $r['group_name'], 'visibility' => $r['group_visibility'], 'deleted' => $r['group_deleted'] !== null],
        ], $rows);
    }

    private static function shape(string $kind, array $r): array
    {
        $int = static fn($v): ?int => $v === null || $v === '' ? null : (int) $v;
        return [
            'id' => (int) $r['id'],
            'kind' => $kind,
            'role' => $r['role'],
            'detail' => $r[self::KINDS[$kind]['extra']],
            'start' => ['year' => $int($r['start_year']), 'month' => $int($r['start_month']), 'day' => $int($r['start_day'])],
            'end' => ['year' => $int($r['end_year']), 'month' => $int($r['end_month']), 'day' => $int($r['end_day'])],
            'is_current' => (bool) (int) $r['is_current'],
            'notes' => $r['notes'],
            'visibility' => $r['visibility'],
        ];
    }

    /** @return list<int> */
    public static function personIds(string $kind, int $groupId): array
    {
        global $wpdb;
        $k = self::kind($kind);
        return array_map('intval', $wpdb->get_col($wpdb->prepare('SELECT DISTINCT person_id FROM ' . Db::t($k['table']) . " WHERE {$k['fk']} = %d", $groupId)) ?: []);
    }

    /**
     * Opretter et medlemskab.
     * @param array<string,mixed> $d person (uid), group (uid), role, detail (instrument/titel), start, end, is_current, notes, visibility
     */
    public static function add(string $kind, array $d): int
    {
        $k = self::kind($kind);
        $personId = Persons::idForUid((string) ($d['person'] ?? ''));
        $groupId = $kind === 'band' ? Bands::idForUid((string) ($d['group'] ?? '')) : Organizations::idForUid((string) ($d['group'] ?? ''));
        $row = self::validate($kind, $d, true);
        $id = Db::transaction(static function () use ($k, $row, $personId, $groupId, $kind): int {
            global $wpdb;
            $wpdb->insert(Db::t($k['table']), $row + ['person_id' => $personId, $k['fk'] => $groupId, 'created_at' => Db::now(), 'updated_at' => Db::now()]);
            Db::check('Medlemskabet kunne ikke gemmes');
            $id = (int) $wpdb->insert_id;
            self::afterChange($kind, $personId, $groupId);
            return $id;
        });
        AuditLog::log('opret', $kind . '_membership', null, 'Medlemskab oprettet (' . $k['label'] . ')', ['id' => $id]);
        return $id;
    }

    /** @param array<string,mixed> $d */
    public static function update(string $kind, int $id, array $d): void
    {
        $k = self::kind($kind);
        [$personId, $groupId] = self::owners($kind, $id);
        $row = self::validate($kind, $d, false, $id);
        Db::transaction(static function () use ($k, $row, $id, $kind, $personId, $groupId): void {
            global $wpdb;
            $wpdb->update(Db::t($k['table']), $row + ['updated_at' => Db::now()], ['id' => $id]);
            Db::check('Medlemskabet kunne ikke gemmes');
            self::afterChange($kind, $personId, $groupId);
        });
        AuditLog::log('ret', $kind . '_membership', null, 'Medlemskab ændret (' . $k['label'] . ')', ['id' => $id, 'felter' => array_keys($d)]);
    }

    /** Fjerner et medlemskab helt (til fejlregistreringer). Afslutning sker i stedet med en slutdato. */
    public static function remove(string $kind, int $id): void
    {
        global $wpdb;
        $k = self::kind($kind);
        [$personId, $groupId] = self::owners($kind, $id);
        Db::transaction(static function () use ($wpdb, $k, $id, $kind, $personId, $groupId): void {
            $wpdb->delete(Db::t($k['table']), ['id' => $id]);
            self::afterChange($kind, $personId, $groupId);
        });
        AuditLog::log('slet', $kind . '_membership', null, 'Medlemskab fjernet (' . $k['label'] . ')', ['id' => $id]);
    }

    /** @return array{0:int,1:int} */
    private static function owners(string $kind, int $id): array
    {
        global $wpdb;
        $k = self::kind($kind);
        $r = $wpdb->get_row($wpdb->prepare('SELECT person_id, ' . $k['fk'] . ' AS g FROM ' . Db::t($k['table']) . ' WHERE id = %d', $id), ARRAY_A);
        if (!$r) {
            throw new ValidationError('Medlemskabet findes ikke.', [], 404);
        }
        return [(int) $r['person_id'], (int) $r['g']];
    }

    private static function afterChange(string $kind, int $personId, int $groupId): void
    {
        SearchIndex::syncPerson($personId);
        if ($kind === 'band') {
            SearchIndex::syncBand($groupId);
        } else {
            SearchIndex::syncOrganization($groupId);
        }
    }

    /** @param array<string,mixed> $d */
    private static function validate(string $kind, array $d, bool $creating, ?int $id = null): array
    {
        $in = new Input($d);
        $row = [];
        if ($in->has('role')) {
            $row['role'] = $in->text('role', 120);
        }
        if ($in->has('detail')) {
            $row[self::KINDS[$kind]['extra']] = $in->text('detail', 120);
        }
        $start = $end = null;
        if ($in->has('start')) {
            $start = $in->date('start', 'Startdatoen');
            [$row['start_year'], $row['start_month'], $row['start_day']] = $start;
        }
        if ($in->has('end')) {
            $end = $in->date('end', 'Slutdatoen');
            [$row['end_year'], $row['end_month'], $row['end_day']] = $end;
        }
        if ($start === null || $end === null) {
            // Sammenlign med det gemte, hvis kun den ene dato ændres.
            if ($id !== null && ($start !== null || $end !== null)) {
                global $wpdb;
                $cur = $wpdb->get_row($wpdb->prepare('SELECT start_year, start_month, start_day, end_year, end_month, end_day FROM ' . Db::t(self::KINDS[$kind]['table']) . ' WHERE id = %d', $id), ARRAY_A);
                $int = static fn($v): ?int => $v === null ? null : (int) $v;
                $start ??= [$int($cur['start_year']), $int($cur['start_month']), $int($cur['start_day'])];
                $end ??= [$int($cur['end_year']), $int($cur['end_month']), $int($cur['end_day'])];
            }
        }
        if ($start !== null && $end !== null) {
            $in->ensureOrder($start, $end, 'end', 'Slutdatoen ligger før startdatoen.');
        }
        // Med en slutdato er medlemskabet afsluttet; ellers bruges det angivne (standard: nuværende).
        if ($in->has('is_current')) {
            $row['is_current'] = $in->bool('is_current');
        } elseif ($creating) {
            $row['is_current'] = 1;
        }
        if ($end !== null && $end[0] !== null && $in->has('end')) {
            $row['is_current'] = 0;
        }
        if ($in->has('notes')) {
            $row['notes'] = $in->longText('notes');
        }
        if ($in->has('visibility') || $creating) {
            $row['visibility'] = $in->visibility();
        }
        $in->throwIfErrors();
        return $row;
    }
}
