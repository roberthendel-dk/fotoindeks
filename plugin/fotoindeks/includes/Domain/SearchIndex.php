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
        $context = array_merge($cats, $tags, [(string) $p['profession']], array_column(self::personGroups($personId), 0));

        $wpdb->insert(Db::t('search_index'), [
            'entity_type' => 'person',
            'entity_id'   => $personId,
            'name'        => self::flatten($names),
            'aliases'     => self::flatten($aliases),
            'context'     => self::flatten($context),
        ]);
        Db::check('Søgeindeks kunne ikke opdateres');
    }

    /**
     * Bands og organisationer, en person er eller har været knyttet til: [navn, forklaring].
     * @return list<array{0:string,1:string}>
     */
    public static function personGroups(int $personId): array
    {
        global $wpdb;
        $out = [];
        foreach ($wpdb->get_results($wpdb->prepare('SELECT b.name, MAX(m.is_current) AS cur FROM ' . Db::t('band_memberships') . ' m JOIN ' . Db::t('bands') . ' b ON b.id = m.band_id AND b.deleted_at IS NULL WHERE m.person_id = %d GROUP BY b.id, b.name', $personId), ARRAY_A) ?: [] as $r) {
            $out[] = [(string) $r['name'], ((int) $r['cur'] ? 'Medlem af ' : 'Tidligere medlem af ') . $r['name']];
        }
        foreach ($wpdb->get_results($wpdb->prepare('SELECT o.name, MAX(m.is_current) AS cur FROM ' . Db::t('organization_memberships') . ' m JOIN ' . Db::t('organizations') . ' o ON o.id = m.organization_id AND o.deleted_at IS NULL WHERE m.person_id = %d GROUP BY o.id, o.name', $personId), ARRAY_A) ?: [] as $r) {
            $out[] = [(string) $r['name'], ((int) $r['cur'] ? 'Tilknyttet ' : 'Tidligere tilknyttet ') . $r['name']];
        }
        return $out;
    }

    /**
     * Den første forklaring, hvis tekst indeholder alle søgeordene.
     * @param list<array{0:string,1:string}> $items [tekst, forklaring]
     */
    public static function firstMatch(string $q, array $items): ?string
    {
        $tokens = array_values(array_filter(explode(' ', Text::fold($q))));
        foreach ($items as [$text, $label]) {
            $hay = implode(' ', Text::variants($text));
            if ($tokens !== [] && self::containsAll($hay, $tokens)) {
                return $label;
            }
        }
        return null;
    }

    public static function syncBand(int $bandId): void
    {
        global $wpdb;
        $b = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . Db::t('bands') . ' WHERE id = %d', $bandId), ARRAY_A);
        self::remove('band', $bandId);
        if (!$b || $b['deleted_at'] !== null) {
            return;
        }
        $aliases = $wpdb->get_col($wpdb->prepare('SELECT alias FROM ' . Db::t('band_aliases') . ' WHERE band_id = %d', $bandId)) ?: [];
        $cats = $wpdb->get_col($wpdb->prepare('SELECT c.name FROM ' . Db::t('band_categories') . ' x JOIN ' . Db::t('categories') . ' c ON c.id = x.category_id WHERE x.band_id = %d', $bandId)) ?: [];
        $tags = $wpdb->get_col($wpdb->prepare('SELECT t.name FROM ' . Db::t('band_tags') . ' x JOIN ' . Db::t('tags') . ' t ON t.id = x.tag_id WHERE x.band_id = %d', $bandId)) ?: [];
        $members = $wpdb->get_col($wpdb->prepare('SELECT DISTINCT p.display_name FROM ' . Db::t('band_memberships') . ' m JOIN ' . Db::t('persons') . ' p ON p.id = m.person_id AND p.deleted_at IS NULL WHERE m.band_id = %d', $bandId)) ?: [];
        self::insert('band', $bandId, [$b['name']], $aliases, array_merge($cats, $tags, [(string) $b['genre']], $members));
    }

    public static function syncOrganization(int $orgId): void
    {
        global $wpdb;
        $o = $wpdb->get_row($wpdb->prepare('SELECT o.*, t.name AS type_name FROM ' . Db::t('organizations') . ' o LEFT JOIN ' . Db::t('organization_types') . ' t ON t.id = o.type_id WHERE o.id = %d', $orgId), ARRAY_A);
        self::remove('organization', $orgId);
        if (!$o || $o['deleted_at'] !== null) {
            return;
        }
        $aliases = $wpdb->get_col($wpdb->prepare('SELECT alias FROM ' . Db::t('organization_aliases') . ' WHERE organization_id = %d', $orgId)) ?: [];
        $cats = $wpdb->get_col($wpdb->prepare('SELECT c.name FROM ' . Db::t('organization_categories') . ' x JOIN ' . Db::t('categories') . ' c ON c.id = x.category_id WHERE x.organization_id = %d', $orgId)) ?: [];
        $tags = $wpdb->get_col($wpdb->prepare('SELECT t.name FROM ' . Db::t('organization_tags') . ' x JOIN ' . Db::t('tags') . ' t ON t.id = x.tag_id WHERE x.organization_id = %d', $orgId)) ?: [];
        self::insert('organization', $orgId, [$o['name']], $aliases, array_merge($cats, $tags, [(string) $o['type_name'], (string) $o['city']]));
    }

    /** Begivenheder: navn; serien som alias; type, sted, by, år, arrangør og deltagere som kontekst. */
    public static function syncMotif(int $motifId): void
    {
        global $wpdb;
        $m = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . Db::t('motifs') . ' WHERE id = %d', $motifId), ARRAY_A);
        self::remove('motif', $motifId);
        if (!$m || $m['deleted_at'] !== null) {
            return;
        }
        $aliases = $wpdb->get_col($wpdb->prepare('SELECT alias FROM ' . Db::t('motif_aliases') . ' WHERE motif_id = %d', $motifId)) ?: [];
        $tags = $wpdb->get_col($wpdb->prepare('SELECT t.name FROM ' . Db::t('motif_tags') . ' x JOIN ' . Db::t('tags') . ' t ON t.id = x.tag_id WHERE x.motif_id = %d', $motifId)) ?: [];
        self::insert('motif', $motifId, [$m['name']], $aliases, array_merge($tags, [(string) (Motifs::TYPES[$m['motif_type']] ?? ''), (string) $m['place']]));
    }

    public static function syncEvent(int $eventId): void
    {
        global $wpdb;
        $e = $wpdb->get_row($wpdb->prepare(
            'SELECT e.*, s.name AS series_name, t.name AS type_name, l.name AS loc_name, l.city AS loc_city FROM ' . Db::t('events') . ' e
             LEFT JOIN ' . Db::t('event_series') . ' s ON s.id = e.series_id LEFT JOIN ' . Db::t('event_types') . ' t ON t.id = e.event_type_id
             LEFT JOIN ' . Db::t('locations') . ' l ON l.id = e.location_id WHERE e.id = %d',
            $eventId
        ), ARRAY_A);
        self::remove('event', $eventId);
        if (!$e || $e['deleted_at'] !== null) {
            return;
        }
        $people = $wpdb->get_col($wpdb->prepare('SELECT p.display_name FROM ' . Db::t('event_persons') . ' x JOIN ' . Db::t('persons') . ' p ON p.id = x.person_id AND p.deleted_at IS NULL WHERE x.event_id = %d', $eventId)) ?: [];
        $bands = $wpdb->get_col($wpdb->prepare('SELECT b.name FROM ' . Db::t('event_bands') . ' x JOIN ' . Db::t('bands') . ' b ON b.id = x.band_id AND b.deleted_at IS NULL WHERE x.event_id = %d', $eventId)) ?: [];
        $orgs = $wpdb->get_col($wpdb->prepare('SELECT o.name FROM ' . Db::t('event_organizations') . ' x JOIN ' . Db::t('organizations') . ' o ON o.id = x.organization_id AND o.deleted_at IS NULL WHERE x.event_id = %d', $eventId)) ?: [];
        $tags = $wpdb->get_col($wpdb->prepare('SELECT t.name FROM ' . Db::t('event_tags') . ' x JOIN ' . Db::t('tags') . ' t ON t.id = x.tag_id WHERE x.event_id = %d', $eventId)) ?: [];
        $context = array_merge([(string) $e['type_name'], (string) $e['loc_name'], (string) $e['loc_city'], (string) $e['organizer'], (string) $e['start_year']], $bands, $people, $orgs, $tags);
        self::insert('event', $eventId, [$e['name']], array_filter([$e['series_name']]), $context);
    }

    public static function syncSeries(int $seriesId): void
    {
        global $wpdb;
        $s = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . Db::t('event_series') . ' WHERE id = %d', $seriesId), ARRAY_A);
        self::remove('series', $seriesId);
        if ($s && $s['deleted_at'] === null) {
            self::insert('series', $seriesId, [$s['name']], [], []);
        }
    }

    /** Begivenheder, hvor en person eller et band deltager – genindekseres, når navnet ændres. */
    public static function syncEventsFor(string $kind, int $id): void
    {
        global $wpdb;
        $table = ['person' => ['event_persons', 'person_id'], 'band' => ['event_bands', 'band_id'], 'organization' => ['event_organizations', 'organization_id']][$kind];
        foreach ($wpdb->get_col($wpdb->prepare('SELECT event_id FROM ' . Db::t($table[0]) . " WHERE {$table[1]} = %d", $id)) ?: [] as $eid) {
            self::syncEvent((int) $eid);
        }
    }

    /** @param list<string|null> $names @param list<string|null> $aliases @param list<string|null> $context */
    public static function insert(string $type, int $id, array $names, array $aliases, array $context): void
    {
        global $wpdb;
        $wpdb->insert(Db::t('search_index'), [
            'entity_type' => $type,
            'entity_id' => $id,
            'name' => self::flatten($names),
            'aliases' => self::flatten($aliases),
            'context' => self::flatten($context),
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
        foreach ($wpdb->get_col($wpdb->prepare('SELECT band_id FROM ' . Db::t('band_categories') . ' WHERE category_id = %d', $categoryId)) ?: [] as $id) {
            self::syncBand((int) $id);
        }
        foreach ($wpdb->get_col($wpdb->prepare('SELECT organization_id FROM ' . Db::t('organization_categories') . ' WHERE category_id = %d', $categoryId)) ?: [] as $id) {
            self::syncOrganization((int) $id);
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
