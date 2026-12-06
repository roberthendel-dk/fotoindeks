<?php
declare(strict_types=1);

namespace Fotoindeks\Domain;

use Fotoindeks\Database\Db;
use Fotoindeks\Support\Text;

/** Hurtigt opslag til vælgere ("Tilføj deltager", "Tilføj til band" m.m.) og den globale søgning. */
final class Lookup
{
    private const TYPES = [
        'person' => ['persons', 'display_name', 'p.profession', 'p.sort_name'],
        'band' => ['bands', 'name', 'p.genre', 'p.sort_name'],
        'organization' => ['organizations', 'name', 'p.city', 'p.sort_name'],
        'event' => ['events', 'name', 'p.sort_date', 'p.sort_date DESC'],
        'archive_link' => ['archive_links', 'title', 'p.url', 'p.title'],
        'motif' => ['motifs', 'name', 'p.place', 'p.sort_name'],
    ];

    /** @return list<array{uid:string,name:string,sub:?string,type:string,exact:bool}> */
    public static function find(string $type, string $q, int $limit = 8): array
    {
        if (!isset(self::TYPES[$type])) {
            throw new ValidationError('Ukendt type.', ['type' => 'ugyldig']);
        }
        $q = Text::clean($q);
        if ($q === '') {
            return [];
        }
        global $wpdb;
        [$table, $nameCol, $subCol] = self::TYPES[$type];
        $matches = SearchIndex::find($type, $q, 60);
        if ($matches === []) {
            return [];
        }
        $ids = array_keys($matches);
        $extra = $type === 'person' ? ', p.artist_name' : '';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT p.id, p.uid, p.{$nameCol} AS name, {$subCol} AS sub{$extra} FROM " . Db::t($table) . ' p WHERE p.deleted_at IS NULL AND p.id IN (' . Db::placeholders($ids) . ')',
            ...$ids
        ), ARRAY_A) ?: [];
        usort($rows, static function (array $a, array $b) use ($matches): int {
            $c = ($matches[(int) $b['id']]['score'] ?? 0) <=> ($matches[(int) $a['id']]['score'] ?? 0);
            return $c !== 0 ? $c : Persons::collate((string) $a['name'], (string) $b['name']);
        });
        $fold = Text::fold($q);
        return array_map(static function (array $r) use ($type, $fold): array {
            $sub = $r['sub'];
            if ($type === 'archive_link' && $sub !== null) {
                $sub = (string) parse_url((string) $sub, PHP_URL_HOST);
            }
            if ($type === 'event' && $sub !== null) {
                $sub = substr((string) $sub, 0, 4);
            }
            if ($type === 'person' && ($sub === null || $sub === '')) {
                // Uden profession: vis bandet eller organisationen, så personer med samme navn kan skelnes.
                $groups = SearchIndex::personGroups((int) $r['id']);
                $sub = $groups[0][0] ?? null;
            }
            if ($type === 'band') {
                global $wpdb;
                $n = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(DISTINCT person_id) FROM ' . Db::t('band_memberships') . ' WHERE band_id = %d AND is_current = 1', (int) $r['id']));
                $sub = trim(($sub ? $sub . ', ' : '') . $n . ' medlemmer');
            }
            return ['uid' => $r['uid'], 'name' => $r['name'], 'sub' => $sub ?: null, 'type' => $type, 'exact' => Text::fold((string) $r['name']) === $fold];
        }, array_slice($rows, 0, $limit));
    }

    /** Global søgning: de bedste match af hver type. */
    public static function everything(string $q): array
    {
        $out = [];
        foreach (['person', 'band', 'organization', 'event', 'motif'] as $type) {
            $out[$type] = self::find($type, $q, 6);
        }
        return $out;
    }

    /** Tal til overblikket. */
    public static function counts(): array
    {
        global $wpdb;
        $n = static fn(string $t): int => (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . Db::t($t) . ' WHERE deleted_at IS NULL');
        return [
            'bands' => $n('bands'),
            'organizations' => $n('organizations'),
            'events' => $n('events'),
            'photoshoots' => $n('photoshoots'),
            'motifs' => $n('motifs'),
            'loose_images' => (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . Db::t('images') . ' i WHERE i.deleted_at IS NULL AND i.event_id IS NULL AND NOT EXISTS (SELECT 1 FROM ' . Db::t('image_persons') . ' x WHERE x.image_id = i.id) AND NOT EXISTS (SELECT 1 FROM ' . Db::t('image_bands') . ' x WHERE x.image_id = i.id) AND NOT EXISTS (SELECT 1 FROM ' . Db::t('image_motifs') . ' x WHERE x.image_id = i.id)'),
            'events_without_participants' => (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . Db::t('events') . ' e WHERE e.deleted_at IS NULL AND NOT EXISTS (SELECT 1 FROM ' . Db::t('event_persons') . ' x WHERE x.event_id = e.id) AND NOT EXISTS (SELECT 1 FROM ' . Db::t('event_bands') . ' x WHERE x.event_id = e.id)'),
            'events_without_date' => (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . Db::t('events') . ' WHERE deleted_at IS NULL AND start_year IS NULL'),
            'recent_events' => array_map(static fn(array $r): array => ['uid' => $r['uid'], 'name' => $r['name'], 'sort_date' => $r['sort_date'], 'visibility' => $r['visibility']], $wpdb->get_results('SELECT uid, name, sort_date, visibility FROM ' . Db::t('events') . ' WHERE deleted_at IS NULL ORDER BY COALESCE(sort_date, \'0000\') DESC, id DESC LIMIT 6', ARRAY_A) ?: []),
        ];
    }
}
