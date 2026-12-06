<?php
declare(strict_types=1);

namespace Fotoindeks\Domain;

use Fotoindeks\Database\Db;
use Fotoindeks\Support\Settings;
use Fotoindeks\Support\Input;
use Fotoindeks\Support\Text;
use Fotoindeks\Support\Ulid;

/** Bandregistret. Medlemmer er selvstændige personer, knyttet via medlemskaber med perioder. */
final class Bands
{
    public const ALIAS_TYPES = ['tidligere_navn', 'stavemaade', 'andet'];
    public const SORTS = [
        'navn' => 'b.sort_name %s',
        'seneste' => 'b.last_photo_date %s, b.sort_name ASC',
        'foerste' => 'b.first_photo_date %s, b.sort_name ASC',
        'begivenheder' => 'b.event_count %s, b.sort_name ASC',
        'billeder' => 'b.image_count %s, b.sort_name ASC',
        'dannet' => 'b.founded_year %s, b.sort_name ASC',
        'oprettet' => 'b.created_at %s, b.id %s',
        'aendret' => 'b.updated_at %s, b.id %s',
    ];

    /** @param array<string,mixed> $f q, category, letter, visibility, trash, sort, order, page, per_page */
    public static function list(array $f): array
    {
        global $wpdb;
        $b = Db::t('bands');
        $m = Db::t('band_memberships');
        $where = [!empty($f['trash']) ? 'b.deleted_at IS NOT NULL' : 'b.deleted_at IS NULL'];
        $args = [];
        $perPage = max(1, min(200, (int) ($f['per_page'] ?? 50)));
        $page = max(1, (int) ($f['page'] ?? 1));
        $matches = null;
        $q = Text::clean((string) ($f['q'] ?? ''));
        $empty = ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => $perPage, 'letters' => [], 'sort' => 'navn', 'order' => 'asc'];
        if ($q !== '') {
            $matches = SearchIndex::find('band', $q, 500);
            if ($matches === []) {
                return $empty;
            }
            $ids = array_keys($matches);
            $where[] = 'b.id IN (' . Db::placeholders($ids) . ')';
            array_push($args, ...$ids);
        }
        if (!empty($f['category'])) {
            $cid = Categories::idForUid((string) $f['category']);
            if ($cid === null) {
                return $empty;
            }
            $cids = Categories::withChildren($cid);
            $where[] = 'EXISTS (SELECT 1 FROM ' . Db::t('band_categories') . ' x WHERE x.band_id = b.id AND x.category_id IN (' . Db::placeholders($cids) . '))';
            array_push($args, ...$cids);
        }
        if (!empty($f['visibility']) && in_array($f['visibility'], Input::VISIBILITY, true)) {
            $where[] = 'b.visibility = %s';
            $args[] = $f['visibility'];
        }
        if (!empty($f['active'])) {
            $where[] = $f['active'] === 'oploest' ? 'b.dissolved_year IS NOT NULL' : 'b.dissolved_year IS NULL';
        }
        $letters = self::letterCounts($b, 'b', $where, $args);
        if (!empty($f['letter'])) {
            $where[] = 'b.sort_letter = %s';
            $args[] = mb_strtoupper((string) $f['letter']);
        }
        $whereSql = implode(' AND ', $where);
        $sort = isset(self::SORTS[$f['sort'] ?? '']) ? (string) $f['sort'] : ($matches !== null ? 'relevans' : 'navn');
        $desc = strtolower((string) ($f['order'] ?? '')) === 'desc';
        $cols = "b.id, b.uid, b.name, b.sort_name, b.sort_letter, b.genre, b.country_code, b.founded_year, b.dissolved_year, b.event_count, b.image_count, b.last_photo_date, b.visibility,
                 (SELECT COUNT(DISTINCT m.person_id) FROM {$m} m WHERE m.band_id = b.id AND m.is_current = 1) AS current_members,
                 (SELECT COUNT(DISTINCT m.person_id) FROM {$m} m WHERE m.band_id = b.id) AS all_members";
        [$rows, $total] = self::fetch($b, 'b', $cols, $whereSql, $args, $sort, $desc, $page, $perPage, $matches);

        $items = array_map(static function (array $r) use ($matches, $q): array {
            $item = [
                'uid' => $r['uid'], 'name' => $r['name'], 'genre' => $r['genre'], 'country' => $r['country_code'],
                'founded_year' => $r['founded_year'] === null ? null : (int) $r['founded_year'],
                'dissolved_year' => $r['dissolved_year'] === null ? null : (int) $r['dissolved_year'],
                'members_current' => (int) $r['current_members'], 'members_former' => (int) $r['all_members'] - (int) $r['current_members'],
                'event_count' => (int) $r['event_count'], 'image_count' => (int) $r['image_count'], 'last_photo_date' => $r['last_photo_date'],
                'visibility' => $r['visibility'], 'letter' => $r['sort_letter'],
            ];
            if ($matches !== null) {
                $item['match'] = self::explain((int) $r['id'], $matches[(int) $r['id']]['field'] ?? '', $q);
            }
            return $item;
        }, $rows);
        return ['items' => $items, 'total' => $total, 'page' => $page, 'per_page' => $perPage, 'letters' => $letters, 'sort' => $sort, 'order' => $desc ? 'desc' : 'asc'];
    }

    /** Fælles: antal pr. bogstav før bogstavfilteret. */
    public static function letterCounts(string $table, string $alias, array $where, array $args): array
    {
        global $wpdb;
        $sql = "SELECT {$alias}.sort_letter AS l, COUNT(*) AS n FROM {$table} {$alias} WHERE " . implode(' AND ', $where) . " GROUP BY {$alias}.sort_letter";
        $out = [];
        foreach ($wpdb->get_results($args ? $wpdb->prepare($sql, ...$args) : $sql, ARRAY_A) ?: [] as $r) {
            $out[$r['l']] = (int) $r['n'];
        }
        return $out;
    }

    /**
     * Fælles: sideopdelt hentning med sortering i SQL – eller efter relevans i PHP ved søgning.
     * @return array{0:list<array<string,string>>,1:int}
     */
    public static function fetch(string $table, string $alias, string $cols, string $whereSql, array $args, string $sort, bool $desc, int $page, int $perPage, ?array $matches, array $sorts = self::SORTS): array
    {
        global $wpdb;
        if ($sort === 'relevans') {
            $sql = "SELECT {$cols} FROM {$table} {$alias} WHERE {$whereSql}";
            $rows = $wpdb->get_results($args ? $wpdb->prepare($sql, ...$args) : $sql, ARRAY_A) ?: [];
            usort($rows, static function (array $a, array $b) use ($matches): int {
                $c = ($matches[(int) $b['id']]['score'] ?? 0) <=> ($matches[(int) $a['id']]['score'] ?? 0);
                return $c !== 0 ? $c : Persons::collate((string) ($a['sort_name'] ?? $a['name']), (string) ($b['sort_name'] ?? $b['name']));
            });
            Db::check('Listen kunne ikke hentes');
            return [array_slice($rows, ($page - 1) * $perPage, $perPage), count($rows)];
        }
        $dir = $desc ? 'DESC' : 'ASC';
        $order = sprintf($sorts[$sort], $dir, $dir);
        $countSql = "SELECT COUNT(*) FROM {$table} {$alias} WHERE {$whereSql}";
        $total = (int) $wpdb->get_var($args ? $wpdb->prepare($countSql, ...$args) : $countSql);
        $sql = "SELECT {$cols} FROM {$table} {$alias} WHERE {$whereSql} ORDER BY {$order} LIMIT %d OFFSET %d";
        $rows = $wpdb->get_results($wpdb->prepare($sql, ...array_merge($args, [$perPage, ($page - 1) * $perPage])), ARRAY_A) ?: [];
        Db::check('Listen kunne ikke hentes');
        return [$rows, $total];
    }

    private static function explain(int $id, string $field, string $q): string
    {
        global $wpdb;
        if ($field === 'alias') {
            $items = array_map(static fn(array $a): array => [$a['alias'], ($a['alias_type'] === 'tidligere_navn' ? 'Tidligere navn: ' : 'Også kendt som: ') . $a['alias']], $wpdb->get_results($wpdb->prepare('SELECT alias, alias_type FROM ' . Db::t('band_aliases') . ' WHERE band_id = %d', $id), ARRAY_A) ?: []);
            return SearchIndex::firstMatch($q, $items) ?? 'Alias';
        }
        if ($field === 'kontekst') {
            $members = $wpdb->get_results($wpdb->prepare('SELECT p.display_name, MAX(m.is_current) AS cur FROM ' . Db::t('band_memberships') . ' m JOIN ' . Db::t('persons') . ' p ON p.id = m.person_id WHERE m.band_id = %d GROUP BY p.id, p.display_name', $id), ARRAY_A) ?: [];
            $items = array_map(static fn(array $r): array => [$r['display_name'], ((int) $r['cur'] ? 'Medlem: ' : 'Tidligere medlem: ') . $r['display_name']], $members);
            return SearchIndex::firstMatch($q, $items) ?? 'Genre, kategori eller tag';
        }
        return match ($field) {
            'navn' => 'Navn',
            'stavning' => 'Ligner søgningen',
            default => 'Flere felter',
        };
    }

    /** @return array<string,mixed> */
    public static function get(string $uid): array
    {
        global $wpdb;
        $b = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . Db::t('bands') . ' WHERE uid = %s', $uid), ARRAY_A);
        if (!$b) {
            throw new ValidationError('Bandet findes ikke.', [], 404);
        }
        $id = (int) $b['id'];
        $aliases = $wpdb->get_results($wpdb->prepare('SELECT alias, alias_type FROM ' . Db::t('band_aliases') . ' WHERE band_id = %d ORDER BY id', $id), ARRAY_A) ?: [];
        $tags = $wpdb->get_col($wpdb->prepare('SELECT t.name FROM ' . Db::t('band_tags') . ' x JOIN ' . Db::t('tags') . ' t ON t.id = x.tag_id WHERE x.band_id = %d ORDER BY t.name', $id)) ?: [];
        $cats = $wpdb->get_results($wpdb->prepare('SELECT c.uid, c.name FROM ' . Db::t('band_categories') . ' x JOIN ' . Db::t('categories') . ' c ON c.id = x.category_id WHERE x.band_id = %d ORDER BY c.parent_id IS NULL DESC, c.sort_order', $id), ARRAY_A) ?: [];
        $int = static fn($v): ?int => $v === null || $v === '' ? null : (int) $v;

        return [
            'uid' => $b['uid'], 'slug' => $b['slug'], 'name' => $b['name'], 'genre' => $b['genre'], 'country' => $b['country_code'],
            'founded_year' => $int($b['founded_year']), 'dissolved_year' => $int($b['dissolved_year']),
            'aliases' => array_map(static fn(array $a): array => ['alias' => $a['alias'], 'type' => $a['alias_type']], $aliases),
            'categories' => $cats, 'tags' => $tags,
            'description_public' => $b['description_public'], 'description_visible' => (bool) (int) $b['description_visible'],
            'notes_internal' => $b['notes_internal'],
            'image_limit' => ['mode' => $b['image_limit_mode'], 'value' => $int($b['image_limit'])],
            'visibility' => $b['visibility'], 'basic_only' => (bool) (int) $b['basic_only'],
            'members' => Memberships::forGroup('band', $id),
            'events' => Participation::eventsForBand($id),
            'images' => Images::forTarget('band', $id),
            'archive_links' => ArchiveLinks::forTarget('band', $id),
            'counts' => self::counts($b),
            'deleted' => $b['deleted_at'] !== null, 'created_at' => $b['created_at'], 'updated_at' => $b['updated_at'],
        ];
    }

    /** Tal set fra administrationen, af godkendte og af offentligheden. */
    public static function counts(array $row): array
    {
        $out = [];
        foreach (['admin' => '', 'gk' => 'gk_', 'pub' => 'pub_'] as $k => $pre) {
            $out[$k] = ['events' => (int) $row[$pre . 'event_count'], 'images' => (int) $row[$pre . 'image_count'], 'first_photo' => $row[$pre . 'first_photo_date'] ?? null, 'last_photo' => $row[$pre . 'last_photo_date'] ?? null];
        }
        return $out;
    }

    /** @param array<string,mixed> $data */
    public static function create(array $data): array
    {
        $clean = self::validate($data, true);
        $uid = Db::transaction(static function () use ($clean): string {
            global $wpdb;
            $uid = Ulid::generate();
            $row = $clean['row'] + ['uid' => $uid, 'slug' => Places::uniqueSlug('bands', $clean['row']['name']), 'created_at' => Db::now(), 'updated_at' => Db::now()];
            $wpdb->insert(Db::t('bands'), $row + ['visibility' => Settings::defaultVisibility()]);
            Db::check('Bandet kunne ikke oprettes');
            $id = (int) $wpdb->insert_id;
            self::writeRelations($id, $clean);
            SearchIndex::syncBand($id);
            return $uid;
        });
        AuditLog::log('opret', 'band', $uid, 'Band oprettet: ' . $clean['row']['name']);
        return ['uid' => $uid];
    }

    /** @param array<string,mixed> $data */
    public static function update(string $uid, array $data): void
    {
        $id = self::idForUid($uid);
        $clean = self::validate($data, false);
        Db::transaction(static function () use ($id, $clean): void {
            global $wpdb;
            $wpdb->update(Db::t('bands'), $clean['row'] + ['updated_at' => Db::now()], ['id' => $id]);
            Db::check('Bandet kunne ikke gemmes');
            self::writeRelations($id, $clean);
            SearchIndex::syncBand($id);
            if (isset($clean['row']['name'])) {
                SearchIndex::syncEventsFor('band', $id);
                foreach (Memberships::personIds('band', $id) as $pid) {
                    SearchIndex::syncPerson($pid);
                }
            }
        });
        AuditLog::log('ret', 'band', $uid, 'Band ændret: ' . ($clean['row']['name'] ?? $uid), ['felter' => array_keys($data)]);
    }

    /** Papirkurv. Medlemmer (personer), begivenheder og billeder slettes aldrig. */
    public static function trash(string $uid): void
    {
        global $wpdb;
        $id = self::idForUid($uid);
        $wpdb->update(Db::t('bands'), ['deleted_at' => Db::now(), 'updated_at' => Db::now()], ['id' => $id]);
        SearchIndex::remove('band', $id);
        foreach (Memberships::personIds('band', $id) as $pid) {
            SearchIndex::syncPerson($pid);
        }
        SearchIndex::syncEventsFor('band', $id);
        AuditLog::log('slet', 'band', $uid, 'Band lagt i papirkurven');
    }

    public static function restore(string $uid): void
    {
        global $wpdb;
        $id = self::idForUid($uid, true);
        $wpdb->update(Db::t('bands'), ['deleted_at' => null, 'updated_at' => Db::now()], ['id' => $id]);
        SearchIndex::syncBand($id);
        foreach (Memberships::personIds('band', $id) as $pid) {
            SearchIndex::syncPerson($pid);
        }
        SearchIndex::syncEventsFor('band', $id);
        Status::refreshBand($id);
        AuditLog::log('gendan', 'band', $uid, 'Band gendannet fra papirkurven');
    }

    public static function idForUid(string $uid, bool $includeTrash = false): int
    {
        global $wpdb;
        $id = $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . Db::t('bands') . ' WHERE uid = %s' . ($includeTrash ? '' : ' AND deleted_at IS NULL'), $uid));
        if ($id === null) {
            throw new ValidationError('Bandet findes ikke.', [], 404);
        }
        return (int) $id;
    }

    /** @param array<string,mixed> $d */
    private static function validate(array $d, bool $creating): array
    {
        $in = new Input($d);
        $row = [];
        if ($creating || $in->has('name')) {
            $row['name'] = $in->name('name', 'Skriv bandets navn.');
            $row['sort_name'] = Text::sortKey($row['name']);
            $row['sort_letter'] = Text::letter($row['sort_name']);
        }
        if ($in->has('genre')) {
            $row['genre'] = $in->text('genre', 120);
        }
        if ($in->has('country')) {
            $row['country_code'] = $in->country('country');
        }
        foreach (['founded_year', 'dissolved_year'] as $k) {
            if ($in->has($k)) {
                $row[$k] = $in->year($d[$k], $k);
            }
        }
        if (isset($row['founded_year'], $row['dissolved_year']) && $row['dissolved_year'] < $row['founded_year']) {
            $in->errors['dissolved_year'] = 'Bandet kan ikke være opløst, før det blev dannet.';
        }
        foreach (['description_public', 'notes_internal'] as $k) {
            if ($in->has($k)) {
                $row[$k] = $in->longText($k);
            }
        }
        foreach (['description_visible', 'basic_only'] as $k) {
            if ($in->has($k)) {
                $row[$k] = $in->bool($k);
            }
        }
        if ($in->has('visibility')) {
            $row['visibility'] = $in->visibility();
        }
        if ($in->has('image_limit_mode')) {
            $row += $in->imageLimit();
        }
        $out = ['row' => $row];
        if ($in->has('aliases')) {
            $out['aliases'] = $in->aliases('aliases', self::ALIAS_TYPES);
        }
        if ($in->has('categories')) {
            $out['categories'] = $in->categories();
        }
        if ($in->has('tags')) {
            $out['tags'] = $in->tags();
        }
        $in->throwIfErrors();
        return $out;
    }

    private static function writeRelations(int $id, array $clean): void
    {
        global $wpdb;
        if (isset($clean['aliases'])) {
            $wpdb->delete(Db::t('band_aliases'), ['band_id' => $id]);
            foreach ($clean['aliases'] as $a) {
                $wpdb->insert(Db::t('band_aliases'), ['band_id' => $id, 'alias' => $a['alias'], 'alias_type' => $a['type']]);
            }
        }
        if (isset($clean['categories'])) {
            $wpdb->delete(Db::t('band_categories'), ['band_id' => $id]);
            foreach (array_unique($clean['categories']) as $cid) {
                $wpdb->insert(Db::t('band_categories'), ['band_id' => $id, 'category_id' => $cid]);
            }
        }
        if (isset($clean['tags'])) {
            $wpdb->delete(Db::t('band_tags'), ['band_id' => $id]);
            foreach ($clean['tags'] as $name) {
                $wpdb->insert(Db::t('band_tags'), ['band_id' => $id, 'tag_id' => Tags::ensure($name)]);
            }
        }
        Db::check('Bandets oplysninger kunne ikke gemmes');
    }

    /** Mulige dubletter (navn eller alias, ≥ 80 % ens). */
    public static function duplicates(string $name, ?string $exceptUid = null): array
    {
        return Duplicates::find('band', $name, $exceptUid);
    }
}
