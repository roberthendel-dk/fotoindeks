<?php
declare(strict_types=1);

namespace Fotoindeks\Domain;

use Fotoindeks\Database\Db;
use Fotoindeks\Support\Input;
use Fotoindeks\Support\Settings;
use Fotoindeks\Support\Text;
use Fotoindeks\Support\Ulid;

/**
 * Motiver: genrefotos og lignende, der ikke handler om en bestemt person – fx "Politibiler", "Næstved bymidte",
 * "Efterår i skoven". Et motiv har en type, billeder (markeret som ved personer) og arkivlinks.
 * Billeder kan også ligge løst uden motiv, person eller begivenhed og findes med emneord, sted og dato.
 */
final class Motifs
{
    public const TYPES = [
        'genre' => 'Genrefoto',
        'sted' => 'Sted og by',
        'bygning' => 'Bygning',
        'natur' => 'Natur og landskab',
        'stemning' => 'Stemning',
        'dyr' => 'Dyr',
        'trafik' => 'Trafik og transport',
        'andet' => 'Andet',
    ];

    public const SORTS = [
        'navn' => 'm.sort_name %s',
        'type' => 'm.motif_type %s, m.sort_name ASC',
        'billeder' => 'images %s, m.sort_name ASC',
        'oprettet' => 'm.created_at %s, m.id %s',
        'aendret' => 'm.updated_at %s, m.id %s',
    ];

    /** @param array<string,mixed> $f q, type, letter, visibility, trash, sort, order, page, per_page */
    public static function list(array $f): array
    {
        $m = Db::t('motifs');
        $where = [!empty($f['trash']) ? 'm.deleted_at IS NOT NULL' : 'm.deleted_at IS NULL'];
        $args = [];
        $perPage = max(1, min(200, (int) ($f['per_page'] ?? 50)));
        $page = max(1, (int) ($f['page'] ?? 1));
        $matches = null;
        $q = Text::clean((string) ($f['q'] ?? ''));
        $empty = ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => $perPage, 'letters' => [], 'sort' => 'navn', 'order' => 'asc'];
        if ($q !== '') {
            $matches = SearchIndex::find('motif', $q, 500);
            if ($matches === []) {
                return $empty;
            }
            $ids = array_keys($matches);
            $where[] = 'm.id IN (' . Db::placeholders($ids) . ')';
            array_push($args, ...$ids);
        }
        if (!empty($f['type']) && isset(self::TYPES[$f['type']])) {
            $where[] = 'm.motif_type = %s';
            $args[] = (string) $f['type'];
        }
        if (!empty($f['visibility']) && in_array($f['visibility'], Input::VISIBILITY, true)) {
            $where[] = 'm.visibility = %s';
            $args[] = $f['visibility'];
        }
        $letters = Bands::letterCounts($m, 'm', $where, $args);
        if (!empty($f['letter'])) {
            $where[] = 'm.sort_letter = %s';
            $args[] = mb_strtoupper((string) $f['letter']);
        }
        $sort = isset(self::SORTS[$f['sort'] ?? '']) ? (string) $f['sort'] : ($matches !== null ? 'relevans' : 'navn');
        $desc = strtolower((string) ($f['order'] ?? '')) === 'desc';
        $cols = 'm.id, m.uid, m.name, m.sort_name, m.sort_letter, m.motif_type, m.place, m.visibility,
                 (SELECT COUNT(*) FROM ' . Db::t('image_motifs') . ' x JOIN ' . Db::t('images') . ' i ON i.id = x.image_id AND i.deleted_at IS NULL WHERE x.motif_id = m.id) AS images';
        [$rows, $total] = Bands::fetch($m, 'm', $cols, implode(' AND ', $where), $args, $sort, $desc, $page, $perPage, $matches, self::SORTS);
        $items = array_map(static function (array $r) use ($matches): array {
            $item = ['uid' => $r['uid'], 'name' => $r['name'], 'type' => $r['motif_type'], 'type_name' => self::TYPES[$r['motif_type']] ?? $r['motif_type'],
                'place' => $r['place'], 'image_count' => (int) $r['images'], 'visibility' => $r['visibility'], 'letter' => $r['sort_letter']];
            if ($matches !== null) {
                $field = $matches[(int) $r['id']]['field'] ?? '';
                $item['match'] = match ($field) { 'navn' => 'Navn', 'alias' => 'Andet navn', 'kontekst' => 'Type, sted eller tag', 'stavning' => 'Ligner søgningen', default => 'Flere felter' };
            }
            return $item;
        }, $rows);
        return ['items' => $items, 'total' => $total, 'page' => $page, 'per_page' => $perPage, 'letters' => $letters, 'sort' => $sort, 'order' => $desc ? 'desc' : 'asc'];
    }

    public static function get(string $uid): array
    {
        global $wpdb;
        $m = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . Db::t('motifs') . ' WHERE uid = %s', $uid), ARRAY_A);
        if (!$m) {
            throw new ValidationError('Motivet findes ikke.', [], 404);
        }
        $id = (int) $m['id'];
        $aliases = $wpdb->get_col($wpdb->prepare('SELECT alias FROM ' . Db::t('motif_aliases') . ' WHERE motif_id = %d ORDER BY id', $id)) ?: [];
        $tags = $wpdb->get_col($wpdb->prepare('SELECT t.name FROM ' . Db::t('motif_tags') . ' x JOIN ' . Db::t('tags') . ' t ON t.id = x.tag_id WHERE x.motif_id = %d ORDER BY t.name', $id)) ?: [];
        return [
            'uid' => $m['uid'], 'slug' => $m['slug'], 'name' => $m['name'],
            'type' => $m['motif_type'], 'type_name' => self::TYPES[$m['motif_type']] ?? $m['motif_type'],
            'place' => $m['place'], 'aliases' => $aliases, 'tags' => $tags,
            'description_public' => $m['description_public'], 'description_visible' => (bool) (int) $m['description_visible'],
            'notes_internal' => $m['notes_internal'], 'visibility' => $m['visibility'],
            'images' => Images::forMotif($id),
            'archive_links' => ArchiveLinks::forTarget('motif', $id),
            'deleted' => $m['deleted_at'] !== null, 'created_at' => $m['created_at'], 'updated_at' => $m['updated_at'],
        ];
    }

    public static function create(array $data): array
    {
        $clean = self::validate($data, true);
        $uid = Db::transaction(static function () use ($clean): string {
            global $wpdb;
            $uid = Ulid::generate();
            $wpdb->insert(Db::t('motifs'), $clean['row'] + ['visibility' => Settings::defaultVisibility(), 'motif_type' => 'genre']
                + ['uid' => $uid, 'slug' => Places::uniqueSlug('motifs', $clean['row']['name']), 'created_at' => Db::now(), 'updated_at' => Db::now()]);
            Db::check('Motivet kunne ikke oprettes');
            $id = (int) $wpdb->insert_id;
            self::writeRelations($id, $clean);
            SearchIndex::syncMotif($id);
            return $uid;
        });
        AuditLog::log('opret', 'motif', $uid, 'Motiv oprettet: ' . $clean['row']['name']);
        return ['uid' => $uid];
    }

    public static function update(string $uid, array $data): void
    {
        $id = self::idForUid($uid);
        $clean = self::validate($data, false);
        Db::transaction(static function () use ($id, $clean): void {
            global $wpdb;
            $wpdb->update(Db::t('motifs'), $clean['row'] + ['updated_at' => Db::now()], ['id' => $id]);
            Db::check('Motivet kunne ikke gemmes');
            self::writeRelations($id, $clean);
            SearchIndex::syncMotif($id);
        });
        AuditLog::log('ret', 'motif', $uid, 'Motiv ændret: ' . ($clean['row']['name'] ?? $uid), ['felter' => array_keys($data)]);
    }

    public static function trash(string $uid): void
    {
        global $wpdb;
        $id = self::idForUid($uid);
        $wpdb->update(Db::t('motifs'), ['deleted_at' => Db::now(), 'updated_at' => Db::now()], ['id' => $id]);
        SearchIndex::remove('motif', $id);
        AuditLog::log('slet', 'motif', $uid, 'Motiv lagt i papirkurven');
    }

    public static function restore(string $uid): void
    {
        global $wpdb;
        $id = self::idForUid($uid, true);
        $wpdb->update(Db::t('motifs'), ['deleted_at' => null, 'updated_at' => Db::now()], ['id' => $id]);
        SearchIndex::syncMotif($id);
        AuditLog::log('gendan', 'motif', $uid, 'Motiv gendannet fra papirkurven');
    }

    public static function idForUid(string $uid, bool $includeTrash = false): int
    {
        global $wpdb;
        $id = $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . Db::t('motifs') . ' WHERE uid = %s' . ($includeTrash ? '' : ' AND deleted_at IS NULL'), $uid));
        if ($id === null) {
            throw new ValidationError('Motivet findes ikke.', [], 404);
        }
        return (int) $id;
    }

    /** @return list<array{id:string,name:string}> */
    public static function types(): array
    {
        return array_map(static fn(string $k, string $v): array => ['id' => $k, 'name' => $v], array_keys(self::TYPES), self::TYPES);
    }

    private static function validate(array $d, bool $creating): array
    {
        $in = new Input($d);
        $row = [];
        if ($creating || $in->has('name')) {
            $row['name'] = $in->name('name', 'Skriv motivets navn, fx "Politibiler" eller "Næstved bymidte".');
            $row['sort_name'] = Text::sortKey($row['name']);
            $row['sort_letter'] = Text::letter($row['sort_name']);
        }
        if ($in->has('type')) {
            $t = (string) $d['type'];
            if (!isset(self::TYPES[$t])) {
                $in->errors['type'] = 'Ukendt motivtype.';
            } else {
                $row['motif_type'] = $t;
            }
        }
        if ($in->has('place')) {
            $row['place'] = $in->text('place', 190);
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
        $out = ['row' => $row];
        if ($in->has('aliases')) {
            $out['aliases'] = array_column($in->aliases('aliases', ['andet']), 'alias');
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
            $wpdb->delete(Db::t('motif_aliases'), ['motif_id' => $id]);
            foreach ($clean['aliases'] as $a) {
                $wpdb->insert(Db::t('motif_aliases'), ['motif_id' => $id, 'alias' => $a]);
            }
        }
        if (isset($clean['tags'])) {
            $wpdb->delete(Db::t('motif_tags'), ['motif_id' => $id]);
            foreach ($clean['tags'] as $name) {
                $wpdb->insert(Db::t('motif_tags'), ['motif_id' => $id, 'tag_id' => Tags::ensure($name)]);
            }
        }
        Db::check('Motivets oplysninger kunne ikke gemmes');
    }

    public static function duplicates(string $name, ?string $exceptUid = null): array
    {
        return Duplicates::find('motif', $name, $exceptUid);
    }
}
