<?php
declare(strict_types=1);

namespace Fotoindeks\Domain;

use Fotoindeks\Database\Db;
use Fotoindeks\Support\Settings;
use Fotoindeks\Support\Input;
use Fotoindeks\Support\Text;
use Fotoindeks\Support\Ulid;

/**
 * Begivenheder er det bærende niveau (U3). En fotografering er en valgfri underopdeling af en begivenhed.
 * Billedgrænsen gælder pr. begivenhed. Ændres synlighed eller papirkurv, genberegnes deltagernes tal i alle perspektiver.
 */
final class Events
{
    public const SORTS = [
        'dato' => 'e.sort_date %s, e.name ASC',
        'navn' => 'e.name %s',
        'oprettet' => 'e.created_at %s, e.id %s',
        'aendret' => 'e.updated_at %s, e.id %s',
    ];

    /** @param array<string,mixed> $f q, year, type, series, location, visibility, trash, sort, order, page, per_page */
    public static function list(array $f): array
    {
        global $wpdb;
        $e = Db::t('events');
        $where = [!empty($f['trash']) ? 'e.deleted_at IS NOT NULL' : 'e.deleted_at IS NULL'];
        $args = [];
        $perPage = max(1, min(200, (int) ($f['per_page'] ?? 50)));
        $page = max(1, (int) ($f['page'] ?? 1));
        $matches = null;
        $q = Text::clean((string) ($f['q'] ?? ''));
        $empty = ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => $perPage, 'years' => [], 'sort' => 'dato', 'order' => 'desc'];
        if ($q !== '') {
            $matches = SearchIndex::find('event', $q, 500);
            if ($matches === []) {
                return $empty;
            }
            $ids = array_keys($matches);
            $where[] = 'e.id IN (' . Db::placeholders($ids) . ')';
            array_push($args, ...$ids);
        }
        if (!empty($f['type'])) {
            $where[] = 'e.event_type_id = %d';
            $args[] = (int) $f['type'];
        }
        if (!empty($f['series'])) {
            $where[] = 'e.series_id = (SELECT s.id FROM ' . Db::t('event_series') . ' s WHERE s.uid = %s)';
            $args[] = (string) $f['series'];
        }
        if (!empty($f['location'])) {
            $where[] = 'e.location_id = (SELECT l.id FROM ' . Db::t('locations') . ' l WHERE l.uid = %s)';
            $args[] = (string) $f['location'];
        }
        if (!empty($f['visibility']) && in_array($f['visibility'], Input::VISIBILITY, true)) {
            $where[] = 'e.visibility = %s';
            $args[] = $f['visibility'];
        }
        // Antal pr. år (til årsnavigationen) før årsfilteret.
        $years = [];
        $sql = "SELECT COALESCE(e.start_year, 0) AS y, COUNT(*) AS n FROM {$e} e WHERE " . implode(' AND ', $where) . ' GROUP BY COALESCE(e.start_year, 0) ORDER BY y DESC';
        foreach ($wpdb->get_results($args ? $wpdb->prepare($sql, ...$args) : $sql, ARRAY_A) ?: [] as $r) {
            $years[(string) $r['y']] = (int) $r['n'];
        }
        if (isset($f['year']) && $f['year'] !== '') {
            if ((int) $f['year'] === 0) {
                $where[] = 'e.start_year IS NULL';
            } else {
                $where[] = 'e.start_year = %d';
                $args[] = (int) $f['year'];
            }
        }
        $sort = isset(self::SORTS[$f['sort'] ?? '']) ? (string) $f['sort'] : ($matches !== null ? 'relevans' : 'dato');
        $order = strtolower((string) ($f['order'] ?? ''));
        $desc = $order === '' ? $sort === 'dato' : $order === 'desc';
        $cols = 'e.id, e.uid, e.name, e.name AS sort_name, e.sort_date, e.start_year, e.start_month, e.start_day, e.end_year, e.end_month, e.end_day, e.visibility,
                 (SELECT t.name FROM ' . Db::t('event_types') . ' t WHERE t.id = e.event_type_id) AS type_name,
                 (SELECT l.name FROM ' . Db::t('locations') . ' l WHERE l.id = e.location_id) AS loc_name,
                 (SELECT l.city FROM ' . Db::t('locations') . ' l WHERE l.id = e.location_id) AS loc_city,
                 (SELECT s.name FROM ' . Db::t('event_series') . ' s WHERE s.id = e.series_id) AS series_name,
                 (SELECT COUNT(*) FROM ' . Db::t('event_persons') . ' x WHERE x.event_id = e.id) AS persons,
                 (SELECT COUNT(*) FROM ' . Db::t('event_bands') . ' x WHERE x.event_id = e.id) AS bands';
        [$rows, $total] = Bands::fetch($e, 'e', $cols, implode(' AND ', $where), $args, $sort, $desc, $page, $perPage, $matches, self::SORTS);

        $items = array_map(static function (array $r) use ($matches, $q): array {
            $item = [
                'uid' => $r['uid'], 'name' => $r['name'], 'sort_date' => $r['sort_date'],
                'date_label' => self::dateLabel(self::parts($r, 'start'), self::parts($r, 'end')),
                'year' => $r['start_year'] === null ? null : (int) $r['start_year'],
                'type' => $r['type_name'], 'location' => self::placeLabel($r['loc_name'], $r['loc_city']), 'series' => $r['series_name'],
                'persons' => (int) $r['persons'], 'bands' => (int) $r['bands'], 'visibility' => $r['visibility'],
            ];
            if ($matches !== null) {
                $item['match'] = self::explain((int) $r['id'], $matches[(int) $r['id']]['field'] ?? '', $q);
            }
            return $item;
        }, $rows);
        return ['items' => $items, 'total' => $total, 'page' => $page, 'per_page' => $perPage, 'years' => $years, 'sort' => $sort, 'order' => $desc ? 'desc' : 'asc'];
    }

    private static function explain(int $id, string $field, string $q): string
    {
        global $wpdb;
        if ($field === 'alias') {
            return 'Serie';
        }
        if ($field === 'kontekst') {
            $items = [];
            foreach ($wpdb->get_col($wpdb->prepare('SELECT b.name FROM ' . Db::t('event_bands') . ' x JOIN ' . Db::t('bands') . ' b ON b.id = x.band_id WHERE x.event_id = %d', $id)) ?: [] as $n) {
                $items[] = [$n, 'Deltager: ' . $n];
            }
            foreach ($wpdb->get_col($wpdb->prepare('SELECT p.display_name FROM ' . Db::t('event_persons') . ' x JOIN ' . Db::t('persons') . ' p ON p.id = x.person_id WHERE x.event_id = %d', $id)) ?: [] as $n) {
                $items[] = [$n, 'Deltager: ' . $n];
            }
            $loc = $wpdb->get_row($wpdb->prepare('SELECT l.name, l.city FROM ' . Db::t('events') . ' e JOIN ' . Db::t('locations') . ' l ON l.id = e.location_id WHERE e.id = %d', $id), ARRAY_A);
            if ($loc) {
                $items[] = [$loc['name'] . ' ' . $loc['city'], 'Sted: ' . self::placeLabel($loc['name'], $loc['city'])];
            }
            return SearchIndex::firstMatch($q, $items) ?? 'Type, år, arrangør eller tag';
        }
        return match ($field) { 'navn' => 'Navn', 'stavning' => 'Ligner søgningen', default => 'Flere felter' };
    }

    /** @return array{0:?int,1:?int,2:?int} */
    private static function parts(array $r, string $prefix): array
    {
        $int = static fn($v): ?int => $v === null || $v === '' ? null : (int) $v;
        return [$int($r[$prefix . '_year']), $int($r[$prefix . '_month']), $int($r[$prefix . '_day'])];
    }

    public static function placeLabel(?string $name, ?string $city): ?string
    {
        if ($name === null || $name === '') {
            return $city ?: null;
        }
        return $city && Text::fold($city) !== Text::fold($name) ? $name . ', ' . $city : $name;
    }

    /** "3.–5. juli 2025", "4. juli 2025", "juli 2025", "2025" eller null. */
    public static function dateLabel(array $start, array $end): ?string
    {
        $months = ['januar', 'februar', 'marts', 'april', 'maj', 'juni', 'juli', 'august', 'september', 'oktober', 'november', 'december'];
        [$y, $m, $d] = $start;
        if ($y === null) {
            return null;
        }
        $one = static function (?int $y, ?int $m, ?int $d) use ($months): string {
            if ($m === null) {
                return (string) $y;
            }
            return ($d !== null ? $d . '. ' : '') . $months[$m - 1] . ' ' . $y;
        };
        [$ey, $em, $ed] = $end;
        if ($ey === null || [$ey, $em, $ed] === [$y, $m, $d]) {
            return $one($y, $m, $d);
        }
        if ($ey === $y && $em === $m && $m !== null && $d !== null && $ed !== null) {
            return $d . '.–' . $ed . '. ' . $months[$m - 1] . ' ' . $y;
        }
        return $one($y, $m, $d) . ' – ' . $one($ey, $em, $ed);
    }

    /** @return array<string,mixed> */
    public static function get(string $uid): array
    {
        global $wpdb;
        $e = $wpdb->get_row($wpdb->prepare(
            'SELECT e.*, t.name AS type_name, s.uid AS series_uid, s.name AS series_name, l.uid AS loc_uid, l.name AS loc_name, l.city AS loc_city, l.country_code AS loc_country
             FROM ' . Db::t('events') . ' e LEFT JOIN ' . Db::t('event_types') . ' t ON t.id = e.event_type_id
             LEFT JOIN ' . Db::t('event_series') . ' s ON s.id = e.series_id LEFT JOIN ' . Db::t('locations') . ' l ON l.id = e.location_id WHERE e.uid = %s',
            $uid
        ), ARRAY_A);
        if (!$e) {
            throw new ValidationError('Begivenheden findes ikke.', [], 404);
        }
        $id = (int) $e['id'];
        $start = self::parts($e, 'start');
        $end = self::parts($e, 'end');
        $tags = $wpdb->get_col($wpdb->prepare('SELECT t.name FROM ' . Db::t('event_tags') . ' x JOIN ' . Db::t('tags') . ' t ON t.id = x.tag_id WHERE x.event_id = %d ORDER BY t.name', $id)) ?: [];
        $siblings = [];
        if ($e['series_id'] !== null) {
            $siblings = array_map(static fn(array $r): array => ['uid' => $r['uid'], 'name' => $r['name'], 'year' => $r['start_year'] === null ? null : (int) $r['start_year'], 'participants' => (int) $r['n'], 'visibility' => $r['visibility']], $wpdb->get_results($wpdb->prepare(
                'SELECT e.uid, e.name, e.start_year, e.visibility, (SELECT COUNT(*) FROM ' . Db::t('event_persons') . ' x WHERE x.event_id = e.id) + (SELECT COUNT(*) FROM ' . Db::t('event_bands') . ' x WHERE x.event_id = e.id) AS n
                 FROM ' . Db::t('events') . ' e WHERE e.series_id = %d AND e.id <> %d AND e.deleted_at IS NULL ORDER BY e.sort_date DESC',
                (int) $e['series_id'],
                $id
            ), ARRAY_A) ?: []);
        }
        $participants = Participation::forEvent($id);
        return [
            'uid' => $e['uid'], 'slug' => $e['slug'], 'name' => $e['name'],
            'type' => $e['event_type_id'] === null ? null : ['id' => (int) $e['event_type_id'], 'name' => $e['type_name']],
            'series' => $e['series_id'] === null ? null : ['uid' => $e['series_uid'], 'name' => $e['series_name']],
            'start' => ['year' => $start[0], 'month' => $start[1], 'day' => $start[2]],
            'end' => ['year' => $end[0], 'month' => $end[1], 'day' => $end[2]],
            'sort_date' => $e['sort_date'], 'date_label' => self::dateLabel($start, $end),
            'location' => $e['location_id'] === null ? null : ['uid' => $e['loc_uid'], 'name' => $e['loc_name'], 'city' => $e['loc_city'], 'country' => $e['loc_country'], 'label' => self::placeLabel($e['loc_name'], $e['loc_city'])],
            'organizer' => $e['organizer'], 'tags' => $tags,
            'description_public' => $e['description_public'], 'description_visible' => (bool) (int) $e['description_visible'],
            'notes_internal' => $e['notes_internal'],
            'image_limit' => ['mode' => $e['image_limit_mode'], 'value' => $e['image_limit'] === null ? null : (int) $e['image_limit'], 'default' => (int) \Fotoindeks\Support\Settings::get('images_default_limit')],
            'visibility' => $e['visibility'],
            'persons' => $participants['persons'], 'bands' => $participants['bands'], 'organizations' => $participants['organizations'],
            'photoshoots' => Participation::photoshoots($id),
            'images' => Images::forEvent($id),
            'archive_links' => ArchiveLinks::forTarget('event', $id),
            'summary' => $participants['summary'],
            'series_events' => $siblings,
            'deleted' => $e['deleted_at'] !== null, 'created_at' => $e['created_at'], 'updated_at' => $e['updated_at'],
        ];
    }

    public static function create(array $data): array
    {
        $clean = self::validate($data, true);
        $uid = Db::transaction(static function () use ($clean): string {
            global $wpdb;
            $uid = Ulid::generate();
            $row = self::resolveRefs($clean) + ['uid' => $uid, 'slug' => Places::uniqueSlug('events', $clean['row']['name']), 'created_at' => Db::now(), 'updated_at' => Db::now()];
            $wpdb->insert(Db::t('events'), $row + ['visibility' => Settings::defaultVisibility()]);
            Db::check('Begivenheden kunne ikke oprettes');
            $id = (int) $wpdb->insert_id;
            self::writeTags($id, $clean);
            SearchIndex::syncEvent($id);
            return $uid;
        });
        AuditLog::log('opret', 'event', $uid, 'Begivenhed oprettet: ' . $clean['row']['name']);
        return ['uid' => $uid];
    }

    public static function update(string $uid, array $data): void
    {
        $id = self::idForUid($uid);
        $clean = self::validate($data, false, $id);
        Db::transaction(static function () use ($id, $clean): void {
            global $wpdb;
            $wpdb->update(Db::t('events'), self::resolveRefs($clean) + ['updated_at' => Db::now()], ['id' => $id]);
            Db::check('Begivenheden kunne ikke gemmes');
            self::writeTags($id, $clean);
            SearchIndex::syncEvent($id);
            // Synlighed og dato påvirker deltagernes tal, datoer og status set udefra.
            if (array_intersect(['visibility', 'start_year', 'start_month', 'start_day'], array_keys($clean['row'])) !== []) {
                Status::refreshEvent($id);
            }
        });
        AuditLog::log('ret', 'event', $uid, 'Begivenhed ændret: ' . ($clean['row']['name'] ?? $uid), ['felter' => array_keys($data)]);
    }

    /** Papirkurv: deltagelse bevares, men tæller ikke med, før begivenheden er gendannet. */
    public static function trash(string $uid): void
    {
        $id = self::idForUid($uid);
        Db::transaction(static function () use ($id): void {
            global $wpdb;
            $wpdb->update(Db::t('events'), ['deleted_at' => Db::now(), 'updated_at' => Db::now()], ['id' => $id]);
            SearchIndex::remove('event', $id);
            Status::refreshEvent($id);
        });
        AuditLog::log('slet', 'event', $uid, 'Begivenhed lagt i papirkurven');
    }

    public static function restore(string $uid): void
    {
        $id = self::idForUid($uid, true);
        Db::transaction(static function () use ($id): void {
            global $wpdb;
            $wpdb->update(Db::t('events'), ['deleted_at' => null, 'updated_at' => Db::now()], ['id' => $id]);
            SearchIndex::syncEvent($id);
            Status::refreshEvent($id);
        });
        AuditLog::log('gendan', 'event', $uid, 'Begivenhed gendannet fra papirkurven');
    }

    public static function idForUid(string $uid, bool $includeTrash = false): int
    {
        global $wpdb;
        $id = $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . Db::t('events') . ' WHERE uid = %s' . ($includeTrash ? '' : ' AND deleted_at IS NULL'), $uid));
        if ($id === null) {
            throw new ValidationError('Begivenheden findes ikke.', [], 404);
        }
        return (int) $id;
    }

    /** @return list<array{id:int,name:string}> */
    public static function types(): array
    {
        global $wpdb;
        return array_map(static fn(array $r): array => ['id' => (int) $r['id'], 'name' => $r['name']], $wpdb->get_results('SELECT id, name FROM ' . Db::t('event_types') . ' WHERE is_active = 1 ORDER BY sort_order, name', ARRAY_A) ?: []);
    }

    public static function typeIdByName(string $name): ?int
    {
        global $wpdb;
        $id = $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . Db::t('event_types') . ' WHERE name = %s', $name));
        return $id === null ? null : (int) $id;
    }

    /**
     * Mulige dubletter: navn ≥ 80 % ens og samme år (eller ukendt år). Begivenheder i en serie hedder ofte det samme hvert år.
     * Returnerer også et forslag til serie ud fra navnet.
     */
    public static function suggest(string $name, ?int $year, ?string $exceptUid = null): array
    {
        $dups = array_values(array_filter(
            Duplicates::find('event', $name, $exceptUid, 20),
            static fn(array $d): bool => $year === null || $d['date'] === null || (int) substr((string) $d['date'], 0, 4) === $year
        ));
        $series = Places::suggestSeries($name);
        return ['duplicates' => array_slice($dups, 0, 5), 'series' => $series === null ? null : ['uid' => $series['uid'], 'name' => $series['name']]];
    }

    /** @param array<string,mixed> $d */
    private static function validate(array $d, bool $creating, ?int $id = null): array
    {
        global $wpdb;
        $in = new Input($d);
        $row = [];
        if ($creating || $in->has('name')) {
            $row['name'] = $in->name('name', 'Skriv begivenhedens navn.');
        }
        if ($in->has('type')) {
            $t = $d['type'];
            if ($t === null || $t === '') {
                $row['event_type_id'] = null;
            } elseif ($wpdb->get_var($wpdb->prepare('SELECT id FROM ' . Db::t('event_types') . ' WHERE id = %d', (int) $t)) === null) {
                $in->errors['type'] = 'Ukendt begivenhedstype.';
            } else {
                $row['event_type_id'] = (int) $t;
            }
        }
        $start = $end = null;
        if ($in->has('start')) {
            $start = $in->date('start', 'Startdatoen');
            [$row['start_year'], $row['start_month'], $row['start_day']] = $start;
            $row['sort_date'] = Input::sortDate(...$start);
        }
        if ($in->has('end')) {
            $end = $in->date('end', 'Slutdatoen');
            [$row['end_year'], $row['end_month'], $row['end_day']] = $end;
        }
        if ($id !== null && ($start === null) !== ($end === null)) {
            $cur = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . Db::t('events') . ' WHERE id = %d', $id), ARRAY_A);
            $start ??= self::parts($cur, 'start');
            $end ??= self::parts($cur, 'end');
        }
        if ($start !== null && $end !== null) {
            $in->ensureOrder($start, $end, 'end', 'Slutdatoen ligger før startdatoen.');
        }
        if ($in->has('organizer')) {
            $row['organizer'] = $in->text('organizer');
        }
        foreach (['description_public', 'notes_internal'] as $k) {
            if ($in->has($k)) {
                $row[$k] = $in->longText($k);
            }
        }
        if ($in->has('description_visible')) {
            $row['description_visible'] = $in->bool('description_visible');
        }
        if ($in->has('visibility')) {
            $row['visibility'] = $in->visibility();
        }
        if ($in->has('image_limit_mode')) {
            $row += $in->imageLimit();
        }
        $out = ['row' => $row];
        if ($in->has('location')) {
            $out['location'] = is_array($d['location']) ? $d['location'] : null;
        }
        if ($in->has('series')) {
            $out['series'] = $d['series'];
        }
        if ($in->has('tags')) {
            $out['tags'] = $in->tags();
        }
        $in->throwIfErrors();
        return $out;
    }

    /** Sted og serie oprettes først, når resten er valideret (inde i transaktionen). */
    private static function resolveRefs(array $clean): array
    {
        $row = $clean['row'];
        if (array_key_exists('location', $clean)) {
            $loc = $clean['location'];
            $row['location_id'] = is_array($loc) && !empty($loc['uid']) ? Places::locationIdForUid((string) $loc['uid']) : Places::ensureLocation($loc);
        }
        if (array_key_exists('series', $clean)) {
            $row['series_id'] = Places::ensureSeries($clean['series']);
        }
        return $row;
    }

    private static function writeTags(int $id, array $clean): void
    {
        global $wpdb;
        if (isset($clean['tags'])) {
            $wpdb->delete(Db::t('event_tags'), ['event_id' => $id]);
            foreach ($clean['tags'] as $name) {
                $wpdb->insert(Db::t('event_tags'), ['event_id' => $id, 'tag_id' => Tags::ensure($name)]);
            }
            Db::check('Tags kunne ikke gemmes');
        }
    }
}
