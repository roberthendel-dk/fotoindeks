<?php
declare(strict_types=1);

namespace Fotoindeks\Domain;

use Fotoindeks\Database\Db;
use Fotoindeks\Support\Text;

/** Dubletkontrol for bands, organisationer og begivenheder (personer har deres egen i Persons). */
final class Duplicates
{
    private const TABLES = [
        'band' => ['bands', 'band_aliases', 'band_id'],
        'organization' => ['organizations', 'organization_aliases', 'organization_id'],
        'event' => ['events', null, null],
        'motif' => ['motifs', 'motif_aliases', 'motif_id'],
    ];

    /** @return list<array<string,mixed>> */
    public static function find(string $type, string $name, ?string $exceptUid = null, int $limit = 5): array
    {
        $name = Text::clean($name);
        if (mb_strlen($name) < 2) {
            return [];
        }
        global $wpdb;
        [$table, $aliasTable, $fk] = self::TABLES[$type];
        $candidates = SearchIndex::find($type, $name, 100);
        foreach (explode(' ', Text::fold($name)) as $word) {
            if (strlen($word) >= 3) {
                foreach (SearchIndex::find($type, $word, 50) as $id => $m) {
                    $candidates[$id] ??= $m;
                }
            }
        }
        if ($candidates === []) {
            return [];
        }
        $ids = array_keys($candidates);
        $extra = $type === 'event' ? ', sort_date' : '';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, uid, name{$extra} FROM " . Db::t($table) . ' WHERE deleted_at IS NULL AND id IN (' . Db::placeholders($ids) . ')',
            ...$ids
        ), ARRAY_A) ?: [];
        $out = [];
        foreach ($rows as $r) {
            if ($r['uid'] === $exceptUid) {
                continue;
            }
            $best = Text::similarity($name, (string) $r['name']);
            $via = 'navn';
            if ($aliasTable !== null) {
                foreach ($wpdb->get_col($wpdb->prepare('SELECT alias FROM ' . Db::t($aliasTable) . " WHERE {$fk} = %d", (int) $r['id'])) ?: [] as $a) {
                    $s = Text::similarity($name, (string) $a);
                    if ($s > $best) {
                        $best = $s;
                        $via = 'alias';
                    }
                }
            }
            if ($best >= 0.8) {
                $out[] = ['uid' => $r['uid'], 'name' => $r['name'], 'date' => $r['sort_date'] ?? null, 'score' => (int) round($best * 100), 'exact' => $best >= 0.999, 'via' => $via];
            }
        }
        usort($out, static fn(array $a, array $b): int => $b['score'] <=> $a['score']);
        return array_slice($out, 0, $limit);
    }
}
