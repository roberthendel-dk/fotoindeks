<?php
declare(strict_types=1);

namespace Fotoindeks\Domain;

use Fotoindeks\Database\Db;
use Fotoindeks\Support\Settings;
use Fotoindeks\Support\Input;
use Fotoindeks\Support\Text;
use Fotoindeks\Support\Ulid;

/** Organisationer: klubber, landshold, partier, virksomheder, institutioner, medier m.m. (type er redigerbar, U9). */
final class Organizations
{
    public const SORTS = [
        'navn' => 'o.sort_name %s',
        'type' => 'o.type_id %s, o.sort_name ASC',
        'oprettet' => 'o.created_at %s, o.id %s',
        'aendret' => 'o.updated_at %s, o.id %s',
    ];

    /** @param array<string,mixed> $f q, type, category, letter, visibility, trash, sort, order, page, per_page */
    public static function list(array $f): array
    {
        $o = Db::t('organizations');
        $m = Db::t('organization_memberships');
        $where = [!empty($f['trash']) ? 'o.deleted_at IS NOT NULL' : 'o.deleted_at IS NULL'];
        $args = [];
        $perPage = max(1, min(200, (int) ($f['per_page'] ?? 50)));
        $page = max(1, (int) ($f['page'] ?? 1));
        $matches = null;
        $q = Text::clean((string) ($f['q'] ?? ''));
        $empty = ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => $perPage, 'letters' => [], 'sort' => 'navn', 'order' => 'asc'];
        if ($q !== '') {
            $matches = SearchIndex::find('organization', $q, 500);
            if ($matches === []) {
                return $empty;
            }
            $ids = array_keys($matches);
            $where[] = 'o.id IN (' . Db::placeholders($ids) . ')';
            array_push($args, ...$ids);
        }
        if (!empty($f['type'])) {
            $where[] = 'o.type_id = %d';
            $args[] = (int) $f['type'];
        }
        if (!empty($f['category'])) {
            $cid = Categories::idForUid((string) $f['category']);
            if ($cid === null) {
                return $empty;
            }
            $cids = Categories::withChildren($cid);
            $where[] = 'EXISTS (SELECT 1 FROM ' . Db::t('organization_categories') . ' x WHERE x.organization_id = o.id AND x.category_id IN (' . Db::placeholders($cids) . '))';
            array_push($args, ...$cids);
        }
        if (!empty($f['visibility']) && in_array($f['visibility'], Input::VISIBILITY, true)) {
            $where[] = 'o.visibility = %s';
            $args[] = $f['visibility'];
        }
        $letters = Bands::letterCounts($o, 'o', $where, $args);
        if (!empty($f['letter'])) {
            $where[] = 'o.sort_letter = %s';
            $args[] = mb_strtoupper((string) $f['letter']);
        }
        $sort = isset(self::SORTS[$f['sort'] ?? '']) ? (string) $f['sort'] : ($matches !== null ? 'relevans' : 'navn');
        $desc = strtolower((string) ($f['order'] ?? '')) === 'desc';
        $cols = 'o.id, o.uid, o.name, o.sort_name, o.sort_letter, o.type_id, o.country_code, o.city, o.visibility,
                 (SELECT t.name FROM ' . Db::t('organization_types') . " t WHERE t.id = o.type_id) AS type_name,
                 (SELECT COUNT(DISTINCT m.person_id) FROM {$m} m WHERE m.organization_id = o.id AND m.is_current = 1) AS current_members,
                 (SELECT COUNT(*) FROM " . Db::t('event_organizations') . ' x JOIN ' . Db::t('events') . ' e ON e.id = x.event_id AND e.deleted_at IS NULL WHERE x.organization_id = o.id) AS events';
        [$rows, $total] = Bands::fetch($o, 'o', $cols, implode(' AND ', $where), $args, $sort, $desc, $page, $perPage, $matches, self::SORTS);

        $items = array_map(static function (array $r) use ($matches, $q): array {
            $item = [
                'uid' => $r['uid'], 'name' => $r['name'], 'type' => $r['type_name'], 'country' => $r['country_code'], 'city' => $r['city'],
                'members_current' => (int) $r['current_members'], 'event_count' => (int) $r['events'], 'visibility' => $r['visibility'], 'letter' => $r['sort_letter'],
            ];
            if ($matches !== null) {
                $field = $matches[(int) $r['id']]['field'] ?? '';
                $item['match'] = match ($field) { 'navn' => 'Navn', 'alias' => 'Andet navn', 'kontekst' => 'Type, by, kategori eller tag', 'stavning' => 'Ligner søgningen', default => 'Flere felter' };
            }
            return $item;
        }, $rows);
        return ['items' => $items, 'total' => $total, 'page' => $page, 'per_page' => $perPage, 'letters' => $letters, 'sort' => $sort, 'order' => $desc ? 'desc' : 'asc'];
    }

    /** @return list<array{id:int,name:string}> */
    public static function types(): array
    {
        global $wpdb;
        return array_map(static fn(array $r): array => ['id' => (int) $r['id'], 'name' => $r['name']], $wpdb->get_results('SELECT id, name FROM ' . Db::t('organization_types') . ' WHERE is_active = 1 ORDER BY sort_order, name', ARRAY_A) ?: []);
    }

    public static function get(string $uid): array
    {
        global $wpdb;
        $o = $wpdb->get_row($wpdb->prepare('SELECT o.*, t.name AS type_name FROM ' . Db::t('organizations') . ' o LEFT JOIN ' . Db::t('organization_types') . ' t ON t.id = o.type_id WHERE o.uid = %s', $uid), ARRAY_A);
        if (!$o) {
            throw new ValidationError('Organisationen findes ikke.', [], 404);
        }
        $id = (int) $o['id'];
        $aliases = $wpdb->get_col($wpdb->prepare('SELECT alias FROM ' . Db::t('organization_aliases') . ' WHERE organization_id = %d ORDER BY id', $id)) ?: [];
        $tags = $wpdb->get_col($wpdb->prepare('SELECT t.name FROM ' . Db::t('organization_tags') . ' x JOIN ' . Db::t('tags') . ' t ON t.id = x.tag_id WHERE x.organization_id = %d ORDER BY t.name', $id)) ?: [];
        $cats = $wpdb->get_results($wpdb->prepare('SELECT c.uid, c.name FROM ' . Db::t('organization_categories') . ' x JOIN ' . Db::t('categories') . ' c ON c.id = x.category_id WHERE x.organization_id = %d ORDER BY c.parent_id IS NULL DESC, c.sort_order', $id), ARRAY_A) ?: [];
        return [
            'uid' => $o['uid'], 'slug' => $o['slug'], 'name' => $o['name'],
            'type' => $o['type_id'] === null ? null : ['id' => (int) $o['type_id'], 'name' => $o['type_name']],
            'country' => $o['country_code'], 'city' => $o['city'],
            'aliases' => $aliases, 'categories' => $cats, 'tags' => $tags,
            'description_public' => $o['description_public'], 'description_visible' => (bool) (int) $o['description_visible'],
            'notes_internal' => $o['notes_internal'], 'visibility' => $o['visibility'], 'basic_only' => (bool) (int) $o['basic_only'],
            'members' => Memberships::forGroup('organization', $id),
            'events' => Participation::eventsForOrganization($id),
            'archive_links' => ArchiveLinks::forTarget('organization', $id),
            'deleted' => $o['deleted_at'] !== null, 'created_at' => $o['created_at'], 'updated_at' => $o['updated_at'],
        ];
    }

    public static function create(array $data): array
    {
        $clean = self::validate($data, true);
        $uid = Db::transaction(static function () use ($clean): string {
            global $wpdb;
            $uid = Ulid::generate();
            $wpdb->insert(Db::t('organizations'), $clean['row'] + ['visibility' => Settings::defaultVisibility()] + ['uid' => $uid, 'slug' => Places::uniqueSlug('organizations', $clean['row']['name']), 'created_at' => Db::now(), 'updated_at' => Db::now()]);
            Db::check('Organisationen kunne ikke oprettes');
            $id = (int) $wpdb->insert_id;
            self::writeRelations($id, $clean);
            SearchIndex::syncOrganization($id);
            return $uid;
        });
        AuditLog::log('opret', 'organization', $uid, 'Organisation oprettet: ' . $clean['row']['name']);
        return ['uid' => $uid];
    }

    public static function update(string $uid, array $data): void
    {
        $id = self::idForUid($uid);
        $clean = self::validate($data, false);
        Db::transaction(static function () use ($id, $clean): void {
            global $wpdb;
            $wpdb->update(Db::t('organizations'), $clean['row'] + ['updated_at' => Db::now()], ['id' => $id]);
            Db::check('Organisationen kunne ikke gemmes');
            self::writeRelations($id, $clean);
            SearchIndex::syncOrganization($id);
            if (isset($clean['row']['name'])) {
                SearchIndex::syncEventsFor('organization', $id);
                foreach (Memberships::personIds('organization', $id) as $pid) {
                    SearchIndex::syncPerson($pid);
                }
            }
        });
        AuditLog::log('ret', 'organization', $uid, 'Organisation ændret: ' . ($clean['row']['name'] ?? $uid), ['felter' => array_keys($data)]);
    }

    public static function trash(string $uid): void
    {
        global $wpdb;
        $id = self::idForUid($uid);
        $wpdb->update(Db::t('organizations'), ['deleted_at' => Db::now(), 'updated_at' => Db::now()], ['id' => $id]);
        SearchIndex::remove('organization', $id);
        foreach (Memberships::personIds('organization', $id) as $pid) {
            SearchIndex::syncPerson($pid);
        }
        AuditLog::log('slet', 'organization', $uid, 'Organisation lagt i papirkurven');
    }

    public static function restore(string $uid): void
    {
        global $wpdb;
        $id = self::idForUid($uid, true);
        $wpdb->update(Db::t('organizations'), ['deleted_at' => null, 'updated_at' => Db::now()], ['id' => $id]);
        SearchIndex::syncOrganization($id);
        foreach (Memberships::personIds('organization', $id) as $pid) {
            SearchIndex::syncPerson($pid);
        }
        AuditLog::log('gendan', 'organization', $uid, 'Organisation gendannet fra papirkurven');
    }

    public static function idForUid(string $uid, bool $includeTrash = false): int
    {
        global $wpdb;
        $id = $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . Db::t('organizations') . ' WHERE uid = %s' . ($includeTrash ? '' : ' AND deleted_at IS NULL'), $uid));
        if ($id === null) {
            throw new ValidationError('Organisationen findes ikke.', [], 404);
        }
        return (int) $id;
    }

    private static function validate(array $d, bool $creating): array
    {
        global $wpdb;
        $in = new Input($d);
        $row = [];
        if ($creating || $in->has('name')) {
            $row['name'] = $in->name('name', 'Skriv organisationens navn.');
            $row['sort_name'] = Text::sortKey($row['name']);
            $row['sort_letter'] = Text::letter($row['sort_name']);
        }
        if ($in->has('type')) {
            $t = $d['type'];
            if ($t === null || $t === '') {
                $row['type_id'] = null;
            } elseif ($wpdb->get_var($wpdb->prepare('SELECT id FROM ' . Db::t('organization_types') . ' WHERE id = %d', (int) $t)) === null) {
                $in->errors['type'] = 'Ukendt organisationstype.';
            } else {
                $row['type_id'] = (int) $t;
            }
        }
        if ($in->has('country')) {
            $row['country_code'] = $in->country('country');
        }
        if ($in->has('city')) {
            $row['city'] = $in->text('city', 120);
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
        $out = ['row' => $row];
        if ($in->has('aliases')) {
            $out['aliases'] = array_column($in->aliases('aliases', ['andet']), 'alias');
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
            $wpdb->delete(Db::t('organization_aliases'), ['organization_id' => $id]);
            foreach ($clean['aliases'] as $a) {
                $wpdb->insert(Db::t('organization_aliases'), ['organization_id' => $id, 'alias' => $a]);
            }
        }
        if (isset($clean['categories'])) {
            $wpdb->delete(Db::t('organization_categories'), ['organization_id' => $id]);
            foreach (array_unique($clean['categories']) as $cid) {
                $wpdb->insert(Db::t('organization_categories'), ['organization_id' => $id, 'category_id' => $cid]);
            }
        }
        if (isset($clean['tags'])) {
            $wpdb->delete(Db::t('organization_tags'), ['organization_id' => $id]);
            foreach ($clean['tags'] as $name) {
                $wpdb->insert(Db::t('organization_tags'), ['organization_id' => $id, 'tag_id' => Tags::ensure($name)]);
            }
        }
        Db::check('Organisationens oplysninger kunne ikke gemmes');
    }

    public static function duplicates(string $name, ?string $exceptUid = null): array
    {
        return Duplicates::find('organization', $name, $exceptUid);
    }
}
