<?php
declare(strict_types=1);

namespace Fotoindeks\Domain;

use Fotoindeks\Database\Db;
use Fotoindeks\Support\Settings;
use Fotoindeks\Support\Text;
use Fotoindeks\Support\Ulid;

/** Personregistret: oprettelse, redigering, lister, dubletkontrol og papirkurv. */
final class Persons
{
    public const VISIBILITY = ['ikke_offentlig', 'godkendte', 'offentlig'];
    public const ALIAS_TYPES = ['tidligere_navn', 'stavemaade', 'kunstnernavn', 'andet'];
    public const SORTS = [
        'navn'      => 'p.sort_name %s',
        'efternavn' => "COALESCE(NULLIF(p.last_name, ''), p.sort_name) %s, p.sort_name ASC",
        'seneste'   => 'p.last_photo_date %s, p.sort_name ASC',
        'foerste'   => 'p.first_photo_date %s, p.sort_name ASC',
        'begivenheder' => 'p.event_count %s, p.sort_name ASC',
        'billeder'  => 'p.image_count %s, p.sort_name ASC',
        'oprettet'  => 'p.created_at %s, p.id %s',
        'aendret'   => 'p.updated_at %s, p.id %s',
    ];

    // ------------------------------------------------------------------ Læsning

    /**
     * @param array<string,mixed> $f q, category, uncategorized, status, letter, visibility, trash, sort, order, page, per_page
     * @return array<string,mixed>
     */
    public static function list(array $f): array
    {
        global $wpdb;
        $p = Db::t('persons');
        $where = [(!empty($f['trash'])) ? 'p.deleted_at IS NOT NULL' : 'p.deleted_at IS NULL'];
        $args = [];
        $matches = null;
        $perPage = max(1, min(200, (int) ($f['per_page'] ?? 50)));
        $page = max(1, (int) ($f['page'] ?? 1));

        $q = Text::clean((string) ($f['q'] ?? ''));
        if ($q !== '') {
            $matches = SearchIndex::find('person', $q, 500);
            if ($matches === []) {
                return ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => $perPage, 'letters' => [], 'sort' => 'relevans', 'order' => 'desc'];
            }
            $ids = array_keys($matches);
            $where[] = 'p.id IN (' . Db::placeholders($ids) . ')';
            array_push($args, ...$ids);
        }
        if (!empty($f['category'])) {
            $cid = Categories::idForUid((string) $f['category']);
            if ($cid === null) {
                return ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => $perPage, 'letters' => []];
            }
            $cids = Categories::withChildren($cid);
            $where[] = 'EXISTS (SELECT 1 FROM ' . Db::t('person_categories') . ' pc WHERE pc.person_id = p.id AND pc.category_id IN (' . Db::placeholders($cids) . '))';
            array_push($args, ...$cids);
        }
        if (!empty($f['uncategorized'])) {
            $where[] = 'NOT EXISTS (SELECT 1 FROM ' . Db::t('person_categories') . ' pc WHERE pc.person_id = p.id)';
        }
        if (!empty($f['status']) && in_array($f['status'], Status::VALUES, true)) {
            $where[] = 'p.status_cached = %s';
            $args[] = $f['status'];
        }
        if (!empty($f['visibility']) && in_array($f['visibility'], self::VISIBILITY, true)) {
            $where[] = 'p.visibility = %s';
            $args[] = $f['visibility'];
        }

        // Antal pr. bogstav (til A–Å) beregnes før bogstavfilteret, så hele alfabetet kan vises.
        $baseWhere = implode(' AND ', $where);
        $baseArgs = $args;
        $letters = [];
        $sql = "SELECT p.sort_letter AS l, COUNT(*) AS n FROM {$p} p WHERE {$baseWhere} GROUP BY p.sort_letter";
        foreach ($wpdb->get_results($baseArgs ? $wpdb->prepare($sql, ...$baseArgs) : $sql, ARRAY_A) ?: [] as $r) {
            $letters[$r['l']] = (int) $r['n'];
        }
        if (!empty($f['letter'])) {
            $where[] = 'p.sort_letter = %s';
            $args[] = mb_strtoupper((string) $f['letter']);
        }
        $whereSql = implode(' AND ', $where);

        $sort = isset(self::SORTS[$f['sort'] ?? '']) ? (string) $f['sort'] : ($matches !== null ? 'relevans' : 'navn');
        $desc = strtolower((string) ($f['order'] ?? '')) === 'desc';
        $cols = 'p.id, p.uid, p.display_name, p.artist_name, p.profession, p.sort_name, p.sort_letter, p.status_cached, p.status_override, p.last_photo_date, p.event_count, p.image_count, p.visibility,
                 (SELECT i.uid FROM ' . Db::t('images') . ' i WHERE i.id = p.primary_image_id AND i.deleted_at IS NULL) AS primary_uid';

        if ($sort === 'relevans') {
            // Søgning: højst 500 kandidater sorteres efter relevans i PHP.
            $sql = "SELECT {$cols} FROM {$p} p WHERE {$whereSql}";
            $rows = $wpdb->get_results($wpdb->prepare($sql, ...$args), ARRAY_A) ?: [];
            usort($rows, static function (array $a, array $b) use ($matches): int {
                $c = ($matches[(int) $b['id']]['score'] ?? 0) <=> ($matches[(int) $a['id']]['score'] ?? 0);
                return $c !== 0 ? $c : self::collate((string) $a['sort_name'], (string) $b['sort_name']);
            });
            $total = count($rows);
            $rows = array_slice($rows, ($page - 1) * $perPage, $perPage);
        } else {
            $dir = $desc ? 'DESC' : 'ASC';
            $order = sprintf(self::SORTS[$sort], $dir, $dir);
            $countSql = "SELECT COUNT(*) FROM {$p} p WHERE {$whereSql}";
            $total = (int) $wpdb->get_var($args ? $wpdb->prepare($countSql, ...$args) : $countSql);
            $sql = "SELECT {$cols} FROM {$p} p WHERE {$whereSql} ORDER BY {$order} LIMIT %d OFFSET %d";
            $rows = $wpdb->get_results($wpdb->prepare($sql, ...array_merge($args, [$perPage, ($page - 1) * $perPage])), ARRAY_A) ?: [];
        }
        Db::check('Listen kunne ikke hentes');

        $cats = self::categoriesFor(array_map(static fn(array $r): int => (int) $r['id'], $rows));
        $items = array_map(static function (array $r) use ($matches, $cats, $q): array {
            $item = [
                'uid' => $r['uid'],
                'display_name' => $r['display_name'],
                'artist_name' => $r['artist_name'],
                'profession' => $r['profession'],
                'status' => $r['status_cached'],
                'status_manual' => $r['status_override'] !== null,
                'last_photo_date' => $r['last_photo_date'],
                'event_count' => (int) $r['event_count'],
                'image_count' => (int) $r['image_count'],
                'visibility' => $r['visibility'],
                'letter' => $r['sort_letter'],
                'categories' => $cats[(int) $r['id']] ?? [],
                'primary_image' => $r['primary_uid'] ? wp_make_link_relative(\Fotoindeks\Media\ImageEndpoint::url((string) $r['primary_uid'], 'lille')) : null,
            ];
            if ($matches !== null) {
                $item['match'] = self::explain((int) $r['id'], $matches[(int) $r['id']]['field'] ?? '', $q);
            }
            return $item;
        }, $rows);

        return ['items' => $items, 'total' => $total, 'page' => $page, 'per_page' => $perPage, 'letters' => $letters, 'sort' => $sort, 'order' => $desc ? 'desc' : 'asc'];
    }

    /** Dansk sammenligning (æ, ø, å til sidst; "aa" som å ignoreres bevidst for forudsigelighed). */
    public static function collate(string $a, string $b): int
    {
        static $collator = null;
        if ($collator === null && class_exists(\Collator::class)) {
            $collator = new \Collator('da_DK');
        }
        return $collator ? (int) $collator->compare($a, $b) : strcmp($a, $b);
    }

    /** Forklaring på, hvorfor en person matcher en søgning. */
    private static function explain(int $id, string $field, string $q): string
    {
        global $wpdb;
        if ($field === 'alias') {
            $types = ['tidligere_navn' => 'Tidligere navn', 'stavemaade' => 'Stavemåde', 'kunstnernavn' => 'Kunstnernavn', 'andet' => 'Også kendt som'];
            $tokens = array_filter(explode(' ', Text::fold($q)));
            foreach ($wpdb->get_results($wpdb->prepare('SELECT alias, alias_type FROM ' . Db::t('person_aliases') . ' WHERE person_id = %d', $id), ARRAY_A) ?: [] as $a) {
                $hay = implode(' ', Text::variants($a['alias']));
                if (array_filter($tokens, static fn(string $t): bool => !str_contains($hay, $t)) === []) {
                    return ($types[$a['alias_type']] ?? 'Alias') . ': ' . $a['alias'];
                }
            }
            return 'Alias';
        }
        if ($field === 'kontekst') {
            $group = SearchIndex::firstMatch($q, SearchIndex::personGroups($id));
            if ($group !== null) {
                return $group;
            }
            $tokens = array_filter(explode(' ', Text::fold($q)));
            foreach (self::categoriesFor([$id])[$id] ?? [] as $c) {
                $hay = implode(' ', Text::variants($c['name']));
                if (array_filter($tokens, static fn(string $t): bool => !str_contains($hay, $t)) === []) {
                    return 'Kategori: ' . $c['name'];
                }
            }
            return 'Tag eller profession';
        }
        return match ($field) {
            'navn' => 'Navn',
            'stavning' => 'Ligner søgningen',
            default => 'Flere felter',
        };
    }

    /**
     * @param list<int> $ids
     * @return array<int,list<array{uid:string,name:string}>>
     */
    private static function categoriesFor(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT x.person_id, c.uid, c.name, c.parent_id FROM ' . Db::t('person_categories') . ' x JOIN ' . Db::t('categories') . ' c ON c.id = x.category_id WHERE x.person_id IN (' . Db::placeholders($ids) . ') ORDER BY c.parent_id IS NULL DESC, c.sort_order',
            ...$ids
        ), ARRAY_A) ?: [];
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['person_id']][] = ['uid' => $r['uid'], 'name' => $r['name']];
        }
        return $out;
    }

    /** @return array<string,mixed> */
    public static function get(string $uid): array
    {
        global $wpdb;
        $p = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . Db::t('persons') . ' WHERE uid = %s', $uid), ARRAY_A);
        if (!$p) {
            throw new ValidationError('Personen findes ikke.', [], 404);
        }
        $id = (int) $p['id'];
        $aliases = $wpdb->get_results($wpdb->prepare('SELECT alias, alias_type FROM ' . Db::t('person_aliases') . ' WHERE person_id = %d ORDER BY id', $id), ARRAY_A) ?: [];
        $nat = $wpdb->get_col($wpdb->prepare('SELECT country_code FROM ' . Db::t('person_nationalities') . ' WHERE person_id = %d ORDER BY country_code', $id)) ?: [];
        $tags = $wpdb->get_col($wpdb->prepare('SELECT t.name FROM ' . Db::t('person_tags') . ' x JOIN ' . Db::t('tags') . ' t ON t.id = x.tag_id WHERE x.person_id = %d ORDER BY t.name', $id)) ?: [];
        $links = $wpdb->get_results($wpdb->prepare('SELECT label, url, visibility FROM ' . Db::t('person_external_links') . ' WHERE person_id = %d ORDER BY sort_order, id', $id), ARRAY_A) ?: [];

        return [
            'uid' => $p['uid'],
            'slug' => $p['slug'],
            'display_name' => $p['display_name'],
            'first_name' => $p['first_name'],
            'middle_name' => $p['middle_name'],
            'last_name' => $p['last_name'],
            'artist_name' => $p['artist_name'],
            'profession' => $p['profession'],
            'birth' => ['year' => self::intOrNull($p['birth_year']), 'month' => self::intOrNull($p['birth_month']), 'day' => self::intOrNull($p['birth_day'])],
            'death_year' => self::intOrNull($p['death_year']),
            'nationalities' => $nat,
            'aliases' => array_map(static fn(array $a): array => ['alias' => $a['alias'], 'type' => $a['alias_type']], $aliases),
            'categories' => self::categoriesFor([$id])[$id] ?? [],
            'tags' => $tags,
            'external_links' => $links,
            'description_public' => $p['description_public'],
            'description_visible' => (bool) (int) $p['description_visible'],
            'notes_internal' => $p['notes_internal'],
            'status' => [
                'value' => $p['status_cached'],
                'override' => $p['status_override'],
                'computed' => Status::computed($id),
            ],
            'visibility' => $p['visibility'],
            'basic_only' => (bool) (int) $p['basic_only'],
            'counts' => [
                'events' => (int) $p['event_count'],
                'images' => (int) $p['image_count'],
                'first_photo' => $p['first_photo_date'],
                'last_photo' => $p['last_photo_date'],
            ],
            // Det samme set udefra – ikke-offentlige begivenheder tæller aldrig med her.
            'perspectives' => [
                'gk' => ['status' => $p['gk_status'], 'events' => (int) $p['gk_event_count'], 'images' => (int) $p['gk_image_count'], 'first_photo' => $p['gk_first_photo_date'], 'last_photo' => $p['gk_last_photo_date']],
                'pub' => ['status' => $p['pub_status'], 'events' => (int) $p['pub_event_count'], 'images' => (int) $p['pub_image_count'], 'first_photo' => $p['pub_first_photo_date'], 'last_photo' => $p['pub_last_photo_date']],
            ],
            'bands' => Memberships::forPerson('band', $id),
            'organizations' => Memberships::forPerson('organization', $id),
            'events' => Participation::eventsForPerson($id),
            'images' => Images::forTarget('person', $id),
            'archive_links' => ArchiveLinks::forTarget('person', $id),
            'image_limit' => ['mode' => $p['image_limit_mode'], 'value' => $p['image_limit'] === null ? null : (int) $p['image_limit']],
            'deleted' => $p['deleted_at'] !== null,
            'created_at' => $p['created_at'],
            'updated_at' => $p['updated_at'],
        ];
    }

    private static function intOrNull(mixed $v): ?int
    {
        return $v === null || $v === '' ? null : (int) $v;
    }

    // ------------------------------------------------------------------ Skrivning

    /** @param array<string,mixed> $data @return array{uid:string} */
    public static function create(array $data): array
    {
        $clean = self::validate($data, true);
        $uid = Db::transaction(static function () use ($clean): string {
            global $wpdb;
            $uid = Ulid::generate();
            $row = $clean['row'];
            $row['uid'] = $uid;
            $row['slug'] = self::uniqueSlug($row['display_name']);
            $row['created_at'] = Db::now();
            $row['updated_at'] = Db::now();
            $wpdb->insert(Db::t('persons'), $row + ['visibility' => Settings::defaultVisibility()]);
            Db::check('Personen kunne ikke oprettes');
            $id = (int) $wpdb->insert_id;
            self::writeRelations($id, $clean);
            Status::refresh($id);
            SearchIndex::syncPerson($id);
            return $uid;
        });
        AuditLog::log('opret', 'person', $uid, 'Person oprettet: ' . $clean['row']['display_name']);
        return ['uid' => $uid];
    }

    /** @param array<string,mixed> $data */
    public static function update(string $uid, array $data): void
    {
        global $wpdb;
        $id = self::idForUid($uid);
        $clean = self::validate($data, false);
        Db::transaction(static function () use ($wpdb, $id, $clean): void {
            if ($clean['row'] !== []) {
                $row = $clean['row'];
                $row['updated_at'] = Db::now();
                $wpdb->update(Db::t('persons'), $row, ['id' => $id]);
                Db::check('Personen kunne ikke gemmes');
            } else {
                $wpdb->update(Db::t('persons'), ['updated_at' => Db::now()], ['id' => $id]);
            }
            self::writeRelations($id, $clean);
            Status::refresh($id);
            SearchIndex::syncPerson($id);
            if (isset($clean['row']['display_name'])) {
                SearchIndex::syncEventsFor('person', $id);
                foreach (self::bandIds($id) as $bid) {
                    SearchIndex::syncBand($bid);
                }
            }
        });
        AuditLog::log('ret', 'person', $uid, 'Person ændret: ' . ($clean['row']['display_name'] ?? $uid), ['felter' => array_keys($data)]);
    }

    /** Flytter til papirkurven. Begivenheder, links og billeder, som andre bruger, røres ikke. */
    public static function trash(string $uid): void
    {
        global $wpdb;
        $id = self::idForUid($uid);
        $wpdb->update(Db::t('persons'), ['deleted_at' => Db::now(), 'updated_at' => Db::now()], ['id' => $id]);
        SearchIndex::remove('person', $id);
        AuditLog::log('slet', 'person', $uid, 'Person lagt i papirkurven');
    }

    public static function restore(string $uid): void
    {
        global $wpdb;
        $id = self::idForUid($uid, true);
        $wpdb->update(Db::t('persons'), ['deleted_at' => null, 'updated_at' => Db::now()], ['id' => $id]);
        SearchIndex::syncPerson($id);
        AuditLog::log('gendan', 'person', $uid, 'Person gendannet fra papirkurven');
    }

    /** @return list<int> */
    private static function bandIds(int $personId): array
    {
        global $wpdb;
        return array_map('intval', $wpdb->get_col($wpdb->prepare('SELECT DISTINCT band_id FROM ' . Db::t('band_memberships') . ' WHERE person_id = %d', $personId)) ?: []);
    }

    public static function idForUid(string $uid, bool $includeTrash = false): int
    {
        global $wpdb;
        $sql = 'SELECT id FROM ' . Db::t('persons') . ' WHERE uid = %s' . ($includeTrash ? '' : ' AND deleted_at IS NULL');
        $id = $wpdb->get_var($wpdb->prepare($sql, $uid));
        if ($id === null) {
            throw new ValidationError('Personen findes ikke.', [], 404);
        }
        return (int) $id;
    }

    private static function uniqueSlug(string $name, ?int $exceptId = null): string
    {
        global $wpdb;
        $base = Text::slug($name);
        $slug = $base;
        $n = 2;
        while (true) {
            $found = $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . Db::t('persons') . ' WHERE slug = %s', $slug));
            if ($found === null || (int) $found === $exceptId) {
                return $slug;
            }
            $slug = $base . '-' . $n++;
        }
    }

    /**
     * Validerer og normaliserer input. Kun navnet er obligatorisk.
     * @param array<string,mixed> $d
     * @return array<string,mixed> ['row' => kolonner, 'aliases' => ..., ...] – relationer kun hvis de findes i $d
     */
    public static function validate(array $d, bool $creating): array
    {
        $row = [];
        $errors = [];
        foreach (['first_name', 'middle_name', 'last_name', 'artist_name', 'profession'] as $k) {
            if (array_key_exists($k, $d)) {
                $v = Text::clean((string) $d[$k]);
                $row[$k] = $v === '' ? null : mb_substr($v, 0, 255);
            }
        }
        if (array_key_exists('display_name', $d) || $creating) {
            $display = Text::clean((string) ($d['display_name'] ?? ''));
            if ($display === '') {
                $display = Text::clean(implode(' ', array_filter([$row['first_name'] ?? null, $row['middle_name'] ?? null, $row['last_name'] ?? null])));
            }
            if ($display === '' && !empty($row['artist_name'])) {
                $display = (string) $row['artist_name'];
            }
            if ($display === '') {
                throw new ValidationError('Skriv personens navn.', ['display_name' => 'mangler']);
            }
            $row['display_name'] = mb_substr($display, 0, 255);
            $row['sort_name'] = Text::sortKey($display);
            $row['sort_letter'] = Text::letter($row['sort_name']);
        }
        if (array_key_exists('birth', $d) && is_array($d['birth'])) {
            [$y, $m, $day] = self::dateParts($d['birth'], 'birth', $errors);
            $row['birth_year'] = $y;
            $row['birth_month'] = $m;
            $row['birth_day'] = $day;
        }
        if (array_key_exists('death_year', $d)) {
            $row['death_year'] = self::year($d['death_year'], 'death_year', $errors);
        }
        foreach (['description_public', 'notes_internal'] as $k) {
            if (array_key_exists($k, $d)) {
                $v = trim((string) $d[$k]);
                $row[$k] = $v === '' ? null : wp_kses_post($v);
            }
        }
        if (array_key_exists('description_visible', $d)) {
            $row['description_visible'] = $d['description_visible'] ? 1 : 0;
        }
        if (array_key_exists('basic_only', $d)) {
            $row['basic_only'] = $d['basic_only'] ? 1 : 0;
        }
        if (array_key_exists('image_limit_mode', $d)) {
            $lim = new \Fotoindeks\Support\Input($d);
            $row += $lim->imageLimit();
            foreach ($lim->errors as $k => $v) {
                $errors[$k] = $v;
            }
        }
        if (array_key_exists('visibility', $d)) {
            if (!in_array($d['visibility'], self::VISIBILITY, true)) {
                $errors['visibility'] = 'ugyldig';
            } else {
                $row['visibility'] = $d['visibility'];
            }
        }
        if (array_key_exists('status_override', $d)) {
            $s = $d['status_override'];
            if ($s === null || $s === '') {
                $row['status_override'] = null;
            } elseif (in_array($s, Status::VALUES, true)) {
                $row['status_override'] = $s;
            } else {
                $errors['status_override'] = 'ugyldig';
            }
        }

        $out = ['row' => $row];
        if (array_key_exists('aliases', $d)) {
            $aliases = [];
            foreach ((array) $d['aliases'] as $a) {
                $alias = Text::clean((string) (is_array($a) ? ($a['alias'] ?? '') : $a));
                $type = is_array($a) && in_array($a['type'] ?? '', self::ALIAS_TYPES, true) ? $a['type'] : 'andet';
                if ($alias !== '') {
                    $aliases[Text::fold($alias)] ??= ['alias' => mb_substr($alias, 0, 255), 'type' => $type];
                }
            }
            $out['aliases'] = array_values($aliases);
        }
        if (array_key_exists('nationalities', $d)) {
            $codes = [];
            foreach ((array) $d['nationalities'] as $c) {
                $c = strtoupper(trim((string) $c));
                if ($c === '') {
                    continue;
                }
                if (!preg_match('/^[A-Z]{2}$/', $c)) {
                    $errors['nationalities'] = 'ugyldig landekode';
                    continue;
                }
                $codes[$c] = $c;
            }
            $out['nationalities'] = array_values($codes);
        }
        if (array_key_exists('categories', $d)) {
            $out['categories'] = Categories::idsForUids(array_map(static fn($c): string => is_array($c) ? (string) ($c['uid'] ?? '') : (string) $c, (array) $d['categories']));
        }
        if (array_key_exists('tags', $d)) {
            $tags = [];
            foreach ((array) $d['tags'] as $t) {
                $t = Text::clean((string) $t);
                if ($t !== '') {
                    $tags[Text::fold($t)] ??= mb_substr($t, 0, 80);
                }
            }
            $out['tags'] = array_values($tags);
        }
        if (array_key_exists('external_links', $d)) {
            $links = [];
            foreach ((array) $d['external_links'] as $l) {
                $url = trim((string) ($l['url'] ?? ''));
                if ($url === '') {
                    continue;
                }
                $valid = wp_http_validate_url($url);
                if (!$valid || !preg_match('#^https?://#i', $url)) {
                    $errors['external_links'] = 'Et eksternt link er ikke en gyldig http(s)-adresse.';
                    continue;
                }
                $vis = in_array($l['visibility'] ?? '', self::VISIBILITY, true) ? $l['visibility'] : Settings::defaultVisibility();
                $links[] = ['label' => mb_substr(Text::clean((string) ($l['label'] ?? '')), 0, 120) ?: null, 'url' => esc_url_raw($url, ['http', 'https']), 'visibility' => $vis];
            }
            $out['external_links'] = $links;
        }
        if ($errors !== []) {
            throw new ValidationError(self::errorMessage($errors), $errors);
        }
        return $out;
    }

    /** @param array<string,string> $errors */
    private static function errorMessage(array $errors): string
    {
        $labels = ['birth' => 'Fødselsdatoen er ugyldig.', 'death_year' => 'Dødsåret er ugyldigt.', 'visibility' => 'Ukendt synlighed.', 'status_override' => 'Ukendt fotograferingsstatus.', 'nationalities' => 'Nationalitet skal være en landekode med to bogstaver, fx DK.'];
        $msgs = [];
        foreach ($errors as $k => $v) {
            $msgs[] = $labels[$k] ?? $v;
        }
        return implode(' ', array_unique($msgs));
    }

    /** @param array<string,mixed> $parts @param array<string,string> $errors @return array{0:?int,1:?int,2:?int} */
    private static function dateParts(array $parts, string $field, array &$errors): array
    {
        $y = self::year($parts['year'] ?? null, $field, $errors);
        $m = isset($parts['month']) && $parts['month'] !== '' && $parts['month'] !== null ? (int) $parts['month'] : null;
        $d = isset($parts['day']) && $parts['day'] !== '' && $parts['day'] !== null ? (int) $parts['day'] : null;
        if ($m !== null && ($m < 1 || $m > 12 || $y === null)) {
            $errors[$field] = 'ugyldig';
        }
        if ($d !== null && ($m === null || $y === null || !checkdate((int) $m, $d, (int) $y))) {
            $errors[$field] = 'ugyldig';
        }
        return [$y, $m, $d];
    }

    /** @param array<string,string> $errors */
    private static function year(mixed $v, string $field, array &$errors): ?int
    {
        if ($v === null || $v === '') {
            return null;
        }
        $y = (int) $v;
        if ($y < 1800 || $y > (int) gmdate('Y') + 1) {
            $errors[$field] = 'ugyldig';
            return null;
        }
        return $y;
    }

    /** @param array<string,mixed> $clean */
    private static function writeRelations(int $id, array $clean): void
    {
        global $wpdb;
        if (isset($clean['aliases'])) {
            $wpdb->delete(Db::t('person_aliases'), ['person_id' => $id]);
            foreach ($clean['aliases'] as $a) {
                $wpdb->insert(Db::t('person_aliases'), ['person_id' => $id, 'alias' => $a['alias'], 'alias_type' => $a['type']]);
            }
        }
        if (isset($clean['nationalities'])) {
            $wpdb->delete(Db::t('person_nationalities'), ['person_id' => $id]);
            foreach ($clean['nationalities'] as $c) {
                $wpdb->insert(Db::t('person_nationalities'), ['person_id' => $id, 'country_code' => $c]);
            }
        }
        if (isset($clean['categories'])) {
            $wpdb->delete(Db::t('person_categories'), ['person_id' => $id]);
            foreach (array_unique($clean['categories']) as $cid) {
                $wpdb->insert(Db::t('person_categories'), ['person_id' => $id, 'category_id' => $cid]);
            }
        }
        if (isset($clean['tags'])) {
            $wpdb->delete(Db::t('person_tags'), ['person_id' => $id]);
            foreach ($clean['tags'] as $name) {
                $wpdb->insert(Db::t('person_tags'), ['person_id' => $id, 'tag_id' => Tags::ensure($name)]);
            }
        }
        if (isset($clean['external_links'])) {
            $wpdb->delete(Db::t('person_external_links'), ['person_id' => $id]);
            foreach ($clean['external_links'] as $i => $l) {
                $wpdb->insert(Db::t('person_external_links'), ['person_id' => $id, 'label' => $l['label'], 'url' => $l['url'], 'visibility' => $l['visibility'], 'sort_order' => $i]);
            }
        }
        Db::check('Relationer kunne ikke gemmes');
    }

    // ------------------------------------------------------------------ Dubletter og lister med navne

    /**
     * Mulige dubletter af et navn: eksakte match (navn eller alias) og navne, der ligner (≥ 80 %).
     * @return list<array<string,mixed>>
     */
    public static function duplicates(string $name, ?string $exceptUid = null, int $limit = 5): array
    {
        $name = Text::clean($name);
        if (mb_strlen($name) < 2) {
            return [];
        }
        global $wpdb;
        $candidates = SearchIndex::find('person', $name, 100);
        // Supplér med fuzzy på hele navnet ord for ord (fx "Kasper Wind" ~ "Kasper Vind").
        foreach (explode(' ', Text::fold($name)) as $word) {
            if (strlen($word) >= 3) {
                foreach (SearchIndex::find('person', $word, 50) as $id => $m) {
                    $candidates[$id] ??= $m;
                }
            }
        }
        if ($candidates === []) {
            return [];
        }
        $ids = array_keys($candidates);
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT id, uid, display_name, artist_name, profession FROM ' . Db::t('persons') . ' WHERE deleted_at IS NULL AND id IN (' . Db::placeholders($ids) . ')',
            ...$ids
        ), ARRAY_A) ?: [];
        $out = [];
        foreach ($rows as $r) {
            if ($r['uid'] === $exceptUid) {
                continue;
            }
            $names = array_filter([$r['display_name'], $r['artist_name']]);
            $aliases = $wpdb->get_col($wpdb->prepare('SELECT alias FROM ' . Db::t('person_aliases') . ' WHERE person_id = %d', (int) $r['id'])) ?: [];
            $best = 0.0;
            $via = 'navn';
            foreach ($names as $n) {
                $best = max($best, Text::similarity($name, (string) $n));
            }
            foreach ($aliases as $a) {
                $s = Text::similarity($name, (string) $a);
                if ($s > $best) {
                    $best = $s;
                    $via = 'alias';
                }
            }
            if ($best >= 0.8) {
                $cats = self::categoriesFor([(int) $r['id']])[(int) $r['id']] ?? [];
                $out[] = [
                    'uid' => $r['uid'],
                    'display_name' => $r['display_name'],
                    'profession' => $r['profession'],
                    'categories' => array_column($cats, 'name'),
                    'score' => (int) round($best * 100),
                    'exact' => $best >= 0.999,
                    'via' => $via,
                ];
            }
        }
        usort($out, static fn(array $a, array $b): int => $b['score'] <=> $a['score']);
        return array_slice($out, 0, $limit);
    }

    /**
     * Forhåndsvisning af en indsat liste: ét navn pr. linje → ny, findes eller mulig dublet.
     * @return list<array<string,mixed>>
     */
    public static function bulkPreview(string $text): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $text) ?: [];
        $seen = [];
        $out = [];
        foreach ($lines as $line) {
            $name = Text::clean((string) preg_replace('/^[\-\*\d\.\)\s]+/u', '', $line));
            if ($name === '') {
                continue;
            }
            $key = Text::fold($name);
            if (isset($seen[$key])) {
                $out[] = ['name' => $name, 'status' => 'gentaget', 'matches' => []];
                continue;
            }
            $seen[$key] = true;
            $dups = self::duplicates($name, null, 3);
            $status = $dups === [] ? 'ny' : ($dups[0]['exact'] ? 'findes' : 'mulig');
            $out[] = ['name' => $name, 'status' => $status, 'matches' => $dups];
            if (count($out) >= 500) {
                break;
            }
        }
        return $out;
    }

    /**
     * Opretter flere personer på én gang (alt eller intet).
     * @param list<string> $names
     * @param array<string,mixed> $common categories, status_override
     * @return list<string> uid'er
     */
    public static function bulkCreate(array $names, array $common = []): array
    {
        $names = array_values(array_filter(array_map(static fn($n): string => Text::clean((string) $n), $names)));
        if ($names === []) {
            throw new ValidationError('Der er ingen navne at oprette.');
        }
        if (count($names) > 500) {
            throw new ValidationError('Opret højst 500 personer ad gangen.');
        }
        return Db::transaction(static function () use ($names, $common): array {
            $uids = [];
            foreach ($names as $n) {
                $uids[] = self::create(array_merge($common, ['display_name' => $n]))['uid'];
            }
            return $uids;
        });
    }

    // ------------------------------------------------------------------ Overblik

    /** @return array<string,mixed> */
    public static function overview(): array
    {
        global $wpdb;
        $p = Db::t('persons');
        $byStatus = [];
        foreach ($wpdb->get_results("SELECT status_cached AS s, COUNT(*) AS n FROM {$p} WHERE deleted_at IS NULL GROUP BY status_cached", ARRAY_A) ?: [] as $r) {
            $byStatus[$r['s']] = (int) $r['n'];
        }
        $recent = static fn(string $col): array => $wpdb->get_results(
            "SELECT uid, display_name, profession, status_cached AS status, {$col} AS at FROM {$p} WHERE deleted_at IS NULL ORDER BY {$col} DESC, id DESC LIMIT 6",
            ARRAY_A
        ) ?: [];
        return [
            'persons' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p} WHERE deleted_at IS NULL"),
            'by_status' => $byStatus + array_fill_keys(Status::VALUES, 0),
            'trash' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p} WHERE deleted_at IS NOT NULL"),
            'uncategorized' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p} p WHERE p.deleted_at IS NULL AND NOT EXISTS (SELECT 1 FROM " . Db::t('person_categories') . ' x WHERE x.person_id = p.id)'),
            'categories' => (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . Db::t('categories') . ' WHERE deleted_at IS NULL'),
            'recent_created' => $recent('created_at'),
            'recent_updated' => $recent('updated_at'),
            'activity' => AuditLog::recent(8),
        ];
    }
}
