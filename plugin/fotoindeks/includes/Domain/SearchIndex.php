<?php
declare(strict_types=1);

namespace Fotoindeks\Domain;

use Fotoindeks\Database\Db;
use Fotoindeks\Support\Text;

/**
 * Søgeindekset (wp_fi_search_index). Hver række indeholder normaliserede varianter af navne, aliasser og kontekst.
 * Søgning: FULLTEXT ngram på MySQL; LIKE i udviklingsmiljøet på SQLite. Stavefejl rettes med Levenshtein i PHP.
 */
final class SearchIndex
{
    public static function syncPerson(int $personId): void
    {
        global $wpdb;
        $p = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . Db::t('persons') . ' WHERE id = %d', $personId), ARRAY_A);
        self::remove('person', $personId);
        if (!$p || $p['deleted_at'] !== null) {
            return;
        }
        $names = [$p['display_name'], $p['artist_name'], trim(implode(' ', array_filter([$p['first_name'], $p['middle_name'], $p['last_name']])))];
        $aliases = $wpdb->get_col($wpdb->prepare('SELECT alias FROM ' . Db::t('person_aliases') . ' WHERE person_id = %d', $personId)) ?: [];
        $cats = $wpdb->get_col($wpdb->prepare('SELECT c.name FROM ' . Db::t('person_categories') . ' x JOIN ' . Db::t('categories') . ' c ON c.id = x.category_id WHERE x.person_id = %d', $personId)) ?: [];
        $tags = $wpdb->get_col($wpdb->prepare('SELECT t.name FROM ' . Db::t('person_tags') . ' x JOIN ' . Db::t('tags') . ' t ON t.id = x.tag_id WHERE x.person_id = %d', $personId)) ?: [];
        $context = array_merge($cats, $tags, [(string) $p['profession']]);

        $wpdb->insert(Db::t('search_index'), [
            'entity_type' => 'person',
            'entity_id'   => $personId,
            'name'        => self::flatten($names),
            'aliases'     => self::flatten($aliases),
            'context'     => self::flatten($context),
        ]);
        Db::check('Søgeindeks kunne ikke opdateres');
    }

    public static function remove(string $type, int $id): void
    {
        global $wpdb;
        $wpdb->delete(Db::t('search_index'), ['entity_type' => $type, 'entity_id' => $id]);
    }

    public static function reindexPersonsInCategory(int $categoryId): void
    {
        global $wpdb;
        $ids = $wpdb->get_col($wpdb->prepare('SELECT person_id FROM ' . Db::t('person_categories') . ' WHERE category_id = %d', $categoryId)) ?: [];
        foreach ($ids as $id) {
            self::syncPerson((int) $id);
        }
    }

    /** @param list<string|null> $values */
    private static function flatten(array $values): string
    {
        $all = [];
        foreach ($values as $v) {
            if ($v === null || trim($v) === '') {
                continue;
            }
            foreach (Text::variants($v) as $variant) {
                $all[] = $variant;
            }
        }
        return implode(' | ', array_values(array_unique($all)));
    }

    /**
     * Finder id'er, der matcher søgeordet, med score og hvilket felt der matchede.
     * @return array<int,array{score:int,field:string}> entity_id => match
     */
    public static function find(string $type, string $query, int $limit = 200): array
    {
        global $wpdb;
        $q = Text::fold($query);
        if ($q === '') {
            return [];
        }
        $tokens = array_values(array_filter(explode(' ', $q)));
        $t = Db::t('search_index');

        $rows = [];
        if (Db::isMysql() && min(array_map('strlen', $tokens)) >= 2) {
            $boolean = implode(' ', array_map(static fn(string $tok): string => '+"' . str_replace('"', '', $tok) . '"', $tokens));
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT entity_id, name, aliases, context FROM {$t} WHERE entity_type = %s AND MATCH(name, aliases, context) AGAINST (%s IN BOOLEAN MODE) LIMIT %d",
                $type,
                $boolean,
                $limit * 2
            ), ARRAY_A) ?: [];
        } else {
            $where = [];
            $args = [$type];
            foreach ($tokens as $tok) {
                $like = '%' . $wpdb->esc_like($tok) . '%';
                $where[] = '(name LIKE %s OR aliases LIKE %s OR context LIKE %s)';
                array_push($args, $like, $like, $like);
            }
            $args[] = $limit * 2;
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT entity_id, name, aliases, context FROM {$t} WHERE entity_type = %s AND " . implode(' AND ', $where) . ' LIMIT %d',
                ...$args
            ), ARRAY_A) ?: [];
        }

        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['entity_id']] = self::score($q, $tokens, $r);
        }

        // Stavefejl: kun hvis der er få resultater, og søgeordet er langt nok.
        $tolerance = Text::typoTolerance($q);
        if (count($out) < 5 && $tolerance > 0) {
            foreach (self::fuzzy($type, $tokens, $tolerance, $limit) as $id => $m) {
                $out[$id] ??= $m;
            }
        }
        uasort($out, static fn(array $a, array $b): int => $b['score'] <=> $a['score']);
        return array_slice($out, 0, $limit, true);
    }

    /** @param array<string,string> $row @return array{score:int,field:string} */
    private static function score(string $q, array $tokens, array $row): array
    {
        $names = explode(' | ', (string) $row['name']);
        foreach ($names as $n) {
            if ($n === $q) {
                return ['score' => 100, 'field' => 'navn'];
            }
        }
        foreach ($names as $n) {
            if (str_starts_with($n, $q) || str_contains(' ' . $n, ' ' . $q)) {
                return ['score' => 85, 'field' => 'navn'];
            }
        }
        if (self::containsAll((string) $row['name'], $tokens)) {
            return ['score' => 70, 'field' => 'navn'];
        }
        if (self::containsAll((string) $row['aliases'], $tokens)) {
            return ['score' => 55, 'field' => 'alias'];
        }
        if (self::containsAll((string) $row['context'], $tokens)) {
            return ['score' => 35, 'field' => 'kontekst'];
        }
        return ['score' => 25, 'field' => 'flere'];
    }

    /** @param list<string> $tokens */
    private static function containsAll(string $haystack, array $tokens): bool
    {
        foreach ($tokens as $tok) {
            if (!str_contains($haystack, $tok)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Kandidater, der deler et trebogstavsstykke med søgeordet, vurderes med Levenshtein ord for ord.
     * @param list<string> $tokens
     * @return array<int,array{score:int,field:string}>
     */
    private static function fuzzy(string $type, array $tokens, int $tolerance, int $limit): array
    {
        global $wpdb;
        $grams = [];
        foreach ($tokens as $tok) {
            $len = strlen($tok);
            if ($len < 3) {
                continue;
            }
            $grams[] = substr($tok, 0, 3);
            $grams[] = substr($tok, intdiv($len - 3, 2), 3);
            $grams[] = substr($tok, -3);
        }
        $grams = array_values(array_unique($grams));
        if ($grams === []) {
            return [];
        }
        $where = implode(' OR ', array_fill(0, count($grams), 'name LIKE %s OR aliases LIKE %s'));
        $args = [$type];
        foreach ($grams as $g) {
            $like = '%' . $wpdb->esc_like($g) . '%';
            array_push($args, $like, $like);
        }
        $args[] = 400;
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT entity_id, name, aliases FROM ' . Db::t('search_index') . " WHERE entity_type = %s AND ({$where}) LIMIT %d",
            ...$args
        ), ARRAY_A) ?: [];

        $out = [];
        foreach ($rows as $r) {
            $words = preg_split('/[\s|]+/', $r['name'] . ' ' . $r['aliases']) ?: [];
            $ok = true;
            foreach ($tokens as $tok) {
                $best = PHP_INT_MAX;
                foreach ($words as $w) {
                    if ($w === '') {
                        continue;
                    }
                    $best = min($best, levenshtein($tok, $w));
                }
                if ($best > $tolerance) {
                    $ok = false;
                    break;
                }
            }
            if ($ok) {
                $out[(int) $r['entity_id']] = ['score' => 20, 'field' => 'stavning'];
            }
            if (count($out) >= $limit) {
                break;
            }
        }
        return $out;
    }
}
