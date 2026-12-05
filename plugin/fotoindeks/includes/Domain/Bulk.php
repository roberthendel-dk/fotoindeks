<?php
declare(strict_types=1);

namespace Fotoindeks\Domain;

use Fotoindeks\Database\Db;
use Fotoindeks\Support\Text;

/**
 * Masseredigering med forhåndsvisning af konsekvenser.
 *
 * Forhåndsvisningen udfører ændringen i en transaktion, måler før og efter og ruller tilbage.
 * Så viser den præcis det, der ville ske – også afledte følger som at en person mister sin sidste
 * offentlige begivenhed eller ikke længere står som fotograferet udefra.
 */
final class Bulk
{
    private const SUPPORTS = [
        'persons' => ['visibility', 'categories', 'tags', 'status_override', 'basic_only', 'image_limit'],
        'bands' => ['visibility', 'categories', 'tags', 'basic_only', 'image_limit'],
        'organizations' => ['visibility', 'categories', 'tags', 'basic_only'],
        'events' => ['visibility', 'tags', 'image_limit'],
        'images' => ['visibility', 'tags'],
    ];
    private const TAG_REL = [
        'persons' => ['person_tags', 'person_id'], 'bands' => ['band_tags', 'band_id'], 'organizations' => ['organization_tags', 'organization_id'],
        'events' => ['event_tags', 'event_id'], 'images' => ['image_tags', 'image_id'],
    ];
    private const CAT_REL = ['persons' => ['person_categories', 'person_id'], 'bands' => ['band_categories', 'band_id'], 'organizations' => ['organization_categories', 'organization_id']];
    public const MAX = 2000;

    /** @param array<string,mixed> $d type, uids[] eller query{}, ops{} */
    public static function preview(array $d): array
    {
        [$type, $ids, $ops] = self::input($d);
        try {
            Db::transaction(static function () use ($type, $ids, $ops): void {
                $before = self::snapshot($type, $ids);
                self::apply($type, $ids, $ops);
                $after = self::snapshot($type, $ids);
                throw new PreviewDone(self::compare($type, $ids, $ops, $before, $after));
            });
        } catch (PreviewDone $done) {
            return $done->result;
        }
        return [];
    }

    public static function run(array $d): array
    {
        [$type, $ids, $ops] = self::input($d);
        $result = Db::transaction(static function () use ($type, $ids, $ops): array {
            $before = self::snapshot($type, $ids);
            self::apply($type, $ids, $ops);
            $after = self::snapshot($type, $ids);
            return self::compare($type, $ids, $ops, $before, $after);
        });
        AuditLog::log('masseret', rtrim($type, 's'), null, sprintf('Masseredigering af %d %s: %s', $result['changed'], Overview::TYPES[$type] ?? $type, implode(', ', $result['operations'])), ['ops' => $ops, 'antal' => $result['changed']]);
        return $result;
    }

    /** @return array{0:string,1:list<int>,2:array<string,mixed>} */
    private static function input(array $d): array
    {
        global $wpdb;
        $type = (string) ($d['type'] ?? '');
        if (!isset(self::SUPPORTS[$type])) {
            throw new ValidationError('Ukendt type.', ['type' => 'ugyldig']);
        }
        if (isset($d['query']) && is_array($d['query'])) {
            $ids = Overview::ids(['type' => $type] + $d['query']);
        } else {
            $uids = array_values(array_unique(array_map('strval', (array) ($d['uids'] ?? []))));
            $ids = $uids === [] ? [] : array_map('intval', $wpdb->get_col($wpdb->prepare('SELECT id FROM ' . Db::t($type) . ' WHERE deleted_at IS NULL AND uid IN (' . Db::placeholders($uids, '%s') . ')', ...$uids)) ?: []);
        }
        if ($ids === []) {
            throw new ValidationError('Vælg mindst én række.', ['uids' => 'mangler']);
        }
        if (count($ids) > self::MAX) {
            throw new ValidationError(sprintf('Masseredigering kan højst omfatte %d rækker ad gangen. Indsnævr filteret.', self::MAX), ['uids' => 'for_mange']);
        }
        $ops = [];
        $raw = (array) ($d['ops'] ?? []);
        $allowed = self::SUPPORTS[$type];
        if (isset($raw['visibility']) && $raw['visibility'] !== '') {
            if (!in_array($raw['visibility'], Persons::VISIBILITY, true)) {
                throw new ValidationError('Ugyldig synlighed.', ['visibility' => 'ugyldig']);
            }
            $ops['visibility'] = $raw['visibility'];
        }
        foreach (['categories_add', 'categories_remove'] as $k) {
            if (!empty($raw[$k]) && in_array('categories', $allowed, true)) {
                $ops[$k] = Categories::idsForUids((array) $raw[$k]);
            }
        }
        foreach (['tags_add', 'tags_remove'] as $k) {
            if (!empty($raw[$k])) {
                $tags = [];
                foreach ((array) $raw[$k] as $t) {
                    $t = Text::clean((string) $t);
                    if ($t !== '') {
                        $tags[Text::fold($t)] = mb_substr($t, 0, 80);
                    }
                }
                if ($tags !== []) {
                    $ops[$k] = array_values($tags);
                }
            }
        }
        if (array_key_exists('status_override', $raw) && $raw['status_override'] !== '__uaendret__' && in_array('status_override', $allowed, true)) {
            $s = $raw['status_override'];
            if ($s !== null && $s !== '' && !in_array($s, Status::VALUES, true)) {
                throw new ValidationError('Ugyldig status.', ['status_override' => 'ugyldig']);
            }
            $ops['status_override'] = $s === '' ? null : $s;
        }
        if (isset($raw['basic_only']) && $raw['basic_only'] !== '' && in_array('basic_only', $allowed, true)) {
            $ops['basic_only'] = $raw['basic_only'] ? 1 : 0;
        }
        if (!empty($raw['image_limit_mode']) && in_array('image_limit', $allowed, true)) {
            $in = new \Fotoindeks\Support\Input($raw);
            $ops['image_limit'] = $in->imageLimit();
            $in->throwIfErrors();
        }
        foreach (array_keys($ops) as $k) {
            $base = preg_replace('/_(add|remove)$/', '', $k);
            if (!in_array($base === 'image_limit' ? 'image_limit' : $base, $allowed, true)) {
                unset($ops[$k]);
            }
        }
        if ($ops === []) {
            throw new ValidationError('Vælg mindst én ændring.', ['ops' => 'mangler']);
        }
        return [$type, $ids, $ops];
    }

    private static function apply(string $type, array $ids, array $ops): void
    {
        global $wpdb;
        $table = Db::t($type);
        $ph = Db::placeholders($ids);
        $set = [];
        if (isset($ops['visibility'])) {
            $set['visibility'] = $ops['visibility'];
        }
        if (array_key_exists('status_override', $ops)) {
            $set['status_override'] = $ops['status_override'];
        }
        if (isset($ops['basic_only'])) {
            $set['basic_only'] = $ops['basic_only'];
        }
        if (isset($ops['image_limit'])) {
            $set += $ops['image_limit'];
        }
        if ($set !== []) {
            $cols = [];
            $args = [];
            $args2 = [];
            foreach ($set as $c => $v) {
                if ($v === null) {
                    $cols[] = "{$c} = NULL";
                } else {
                    $cols[] = "{$c} = " . (is_int($v) ? '%d' : '%s');
                    $args[] = $v;
                }
            }
            // Kun rækker, der faktisk ændres, får ny "senest ændret".
            $diff = [];
            foreach ($set as $c => $v) {
                $diff[] = $v === null ? "{$c} IS NOT NULL" : "({$c} IS NULL OR {$c} <> " . (is_int($v) ? '%d' : '%s') . ')';
                if ($v !== null) {
                    $args2[] = $v;
                }
            }
            $wpdb->query($wpdb->prepare("UPDATE {$table} SET " . implode(', ', $cols) . ", updated_at = %s WHERE id IN ({$ph}) AND (" . implode(' OR ', $diff) . ')', ...array_merge($args, [Db::now()], $ids, $args2)));
            Db::check('Ændringen kunne ikke gemmes');
        }
        if (isset(self::CAT_REL[$type])) {
            [$rel, $fk] = self::CAT_REL[$type];
            foreach ($ops['categories_add'] ?? [] as $cid) {
                foreach ($ids as $id) {
                    if ($wpdb->get_var($wpdb->prepare('SELECT 1 FROM ' . Db::t($rel) . " WHERE {$fk} = %d AND category_id = %d", $id, $cid)) === null) {
                        $wpdb->insert(Db::t($rel), [$fk => $id, 'category_id' => $cid]);
                    }
                }
            }
            if (!empty($ops['categories_remove'])) {
                $wpdb->query($wpdb->prepare('DELETE FROM ' . Db::t($rel) . " WHERE {$fk} IN ({$ph}) AND category_id IN (" . Db::placeholders($ops['categories_remove']) . ')', ...array_merge($ids, $ops['categories_remove'])));
            }
        }
        [$rel, $fk] = self::TAG_REL[$type];
        foreach ($ops['tags_add'] ?? [] as $name) {
            $tid = Tags::ensure($name);
            foreach ($ids as $id) {
                if ($wpdb->get_var($wpdb->prepare('SELECT 1 FROM ' . Db::t($rel) . " WHERE {$fk} = %d AND tag_id = %d", $id, $tid)) === null) {
                    $wpdb->insert(Db::t($rel), [$fk => $id, 'tag_id' => $tid]);
                }
            }
        }
        foreach ($ops['tags_remove'] ?? [] as $name) {
            $tid = $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . Db::t('tags') . ' WHERE name = %s', $name));
            if ($tid !== null) {
                $wpdb->query($wpdb->prepare('DELETE FROM ' . Db::t($rel) . " WHERE {$fk} IN ({$ph}) AND tag_id = %d", ...array_merge($ids, [(int) $tid])));
            }
        }
        Db::check('Ændringen kunne ikke gemmes');

        // Afledte tal og søgeindeks.
        $statusRelevant = isset($ops['visibility']) || array_key_exists('status_override', $ops);
        if ($statusRelevant || isset($ops['categories_add']) || isset($ops['categories_remove'])) {
            foreach ($ids as $id) {
                match ($type) {
                    'persons' => (static function () use ($id, $statusRelevant): void {
                        if ($statusRelevant) {
                            Status::refresh($id);
                        }
                        SearchIndex::syncPerson($id);
                    })(),
                    'bands' => (static function () use ($id, $statusRelevant): void {
                        if ($statusRelevant) {
                            Status::refreshBand($id);
                        }
                        SearchIndex::syncBand($id);
                    })(),
                    'organizations' => SearchIndex::syncOrganization($id),
                    'events' => $statusRelevant ? Status::refreshEvent($id) : null,
                    'images' => null,
                };
            }
            if ($type === 'images' && $statusRelevant) {
                foreach (array_map('intval', $wpdb->get_col($wpdb->prepare('SELECT DISTINCT person_id FROM ' . Db::t('image_persons') . " WHERE image_id IN ({$ph})", ...$ids)) ?: []) as $pid) {
                    Status::refresh($pid);
                }
                foreach (array_map('intval', $wpdb->get_col($wpdb->prepare('SELECT DISTINCT band_id FROM ' . Db::t('image_bands') . " WHERE image_id IN ({$ph})", ...$ids)) ?: []) as $bid) {
                    Status::refreshBand($bid);
                }
            }
        }
    }

    /** Øjebliksbillede: de valgte rækkers egne værdier + alle personers og bands' tal udefra. */
    private static function snapshot(string $type, array $ids): array
    {
        global $wpdb;
        $ph = Db::placeholders($ids);
        $own = [];
        $cols = 'id, visibility' . ($type === 'persons' ? ', status_override' : '') . (in_array($type, ['persons', 'bands', 'organizations'], true) ? ', basic_only' : '') . (in_array($type, ['persons', 'bands', 'events'], true) ? ', image_limit_mode, image_limit' : '');
        foreach ($wpdb->get_results($wpdb->prepare("SELECT {$cols} FROM " . Db::t($type) . " WHERE id IN ({$ph})", ...$ids), ARRAY_A) ?: [] as $r) {
            $own[(int) $r['id']] = $r;
        }
        [$rel, $fk] = self::TAG_REL[$type];
        foreach ($wpdb->get_results($wpdb->prepare("SELECT x.{$fk}, g.name FROM " . Db::t($rel) . ' x JOIN ' . Db::t('tags') . " g ON g.id = x.tag_id WHERE x.{$fk} IN ({$ph}) ORDER BY g.name", ...$ids), ARRAY_N) ?: [] as [$id, $n]) {
            $own[(int) $id]['tags'][] = $n;
        }
        if (isset(self::CAT_REL[$type])) {
            [$rel, $fk] = self::CAT_REL[$type];
            foreach ($wpdb->get_results($wpdb->prepare("SELECT {$fk}, category_id FROM " . Db::t($rel) . " WHERE {$fk} IN ({$ph}) ORDER BY category_id", ...$ids), ARRAY_N) ?: [] as [$id, $c]) {
                $own[(int) $id]['cats'][] = (int) $c;
            }
        }
        $outward = [];
        foreach (['persons' => 'display_name', 'bands' => 'name'] as $t => $nameCol) {
            $statusCols = $t === 'persons' ? ', pub_status, gk_status' : '';
            foreach ($wpdb->get_results("SELECT id, uid, {$nameCol} AS name, visibility, pub_event_count, pub_image_count, gk_event_count, gk_image_count{$statusCols} FROM " . Db::t($t) . ' WHERE deleted_at IS NULL', ARRAY_A) ?: [] as $r) {
                $outward[$t][(int) $r['id']] = $r;
            }
        }
        $images = [];
        foreach (['pub', 'gk'] as $p) {
            $images[$p] = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . Db::t('images') . ' i LEFT JOIN ' . Db::t('events') . ' e ON e.id = i.event_id WHERE i.deleted_at IS NULL AND ' . Status::visSql($p, 'i.visibility') . ' AND (i.event_id IS NULL OR ' . Status::visSql($p, 'e.visibility') . ')');
        }
        return ['own' => $own, 'out' => $outward, 'images' => $images];
    }

    private static function compare(string $type, array $ids, array $ops, array $before, array $after): array
    {
        $changed = 0;
        foreach ($ids as $id) {
            if (($before['own'][$id] ?? null) != ($after['own'][$id] ?? null)) {
                $changed++;
            }
        }
        $effects = [];
        $labels = ['pub' => 'offentligt', 'gk' => 'for godkendte'];
        foreach (['persons' => 'personer', 'bands' => 'bands'] as $t => $word) {
            foreach (['pub', 'gk'] as $p) {
                $lost = $gained = $fewer = $more = $hiddenEmpty = [];
                foreach ($after['out'][$t] ?? [] as $id => $a) {
                    $b = $before['out'][$t][$id] ?? null;
                    if ($b === null) {
                        continue;
                    }
                    $bv = self::visibleIn($p, $b['visibility']);
                    $av = self::visibleIn($p, $a['visibility']);
                    if ($bv && !$av) {
                        $lost[] = $a['name'];
                    } elseif (!$bv && $av) {
                        $gained[] = $a['name'];
                        if ((int) $a[$p . '_event_count'] === 0 && (int) $a[$p . '_image_count'] === 0) {
                            $hiddenEmpty[] = $a['name'];
                        }
                    } elseif ($av) {
                        $db = (int) $b[$p . '_event_count'] + (int) $b[$p . '_image_count'];
                        $da = (int) $a[$p . '_event_count'] + (int) $a[$p . '_image_count'];
                        if ($da < $db) {
                            $fewer[] = $a['name'] . ' (' . self::countText($b, $p) . ' → ' . self::countText($a, $p) . ')';
                        } elseif ($da > $db) {
                            $more[] = $a['name'] . ' (' . self::countText($b, $p) . ' → ' . self::countText($a, $p) . ')';
                        }
                    }
                }
                $add = static function (string $kind, string $text, array $names) use (&$effects): void {
                    if ($names !== []) {
                        sort($names);
                        $effects[] = ['kind' => $kind, 'text' => $text, 'count' => count($names), 'names' => array_slice($names, 0, 12)];
                    }
                };
                $add('warn', sprintf('%d %s forsvinder %s', count($lost), $word, $labels[$p]), $lost);
                $add('info', sprintf('%d %s bliver synlige %s', count($gained), $word, $labels[$p]), $gained);
                $add('warn', sprintf('%d af dem har intet synligt %s og vises kun med navn', count($hiddenEmpty), $labels[$p]), $hiddenEmpty);
                $add('warn', sprintf('%d %s viser færre begivenheder eller billeder %s', count($fewer), $word, $labels[$p]), $fewer);
                $add('info', sprintf('%d %s viser flere begivenheder eller billeder %s', count($more), $word, $labels[$p]), $more);
            }
        }
        foreach (['pub', 'gk'] as $p) {
            $d = $after['images'][$p] - $before['images'][$p];
            if ($d !== 0) {
                $effects[] = ['kind' => $d < 0 ? 'warn' : 'info', 'text' => sprintf('%d billeder bliver %s %s', abs($d), $d < 0 ? 'skjult' : 'synlige', $labels[$p]), 'count' => abs($d), 'names' => []];
            }
        }
        return ['type' => $type, 'selected' => count($ids), 'changed' => $changed, 'unchanged' => count($ids) - $changed, 'operations' => self::describe($ops), 'effects' => $effects];
    }

    private static function visibleIn(string $p, string $vis): bool
    {
        return $p === 'pub' ? $vis === 'offentlig' : in_array($vis, ['godkendte', 'offentlig'], true);
    }

    private static function countText(array $r, string $p): string
    {
        return sprintf('%d beg., %d bill.', (int) $r[$p . '_event_count'], (int) $r[$p . '_image_count']);
    }

    /** @return list<string> */
    private static function describe(array $ops): array
    {
        global $wpdb;
        $cat = static fn(array $ids): string => implode(', ', array_map(static fn(int $id): string => (string) $wpdb->get_var($wpdb->prepare('SELECT name FROM ' . Db::t('categories') . ' WHERE id = %d', $id)), $ids));
        $out = [];
        if (isset($ops['visibility'])) {
            $out[] = 'Synlighed: ' . ['ikke_offentlig' => 'Ikke-offentlig', 'godkendte' => 'Kun godkendte', 'offentlig' => 'Offentlig'][$ops['visibility']];
        }
        if (!empty($ops['categories_add'])) {
            $out[] = 'Tilføj kategori: ' . $cat($ops['categories_add']);
        }
        if (!empty($ops['categories_remove'])) {
            $out[] = 'Fjern kategori: ' . $cat($ops['categories_remove']);
        }
        if (!empty($ops['tags_add'])) {
            $out[] = 'Tilføj tag: ' . implode(', ', $ops['tags_add']);
        }
        if (!empty($ops['tags_remove'])) {
            $out[] = 'Fjern tag: ' . implode(', ', $ops['tags_remove']);
        }
        if (array_key_exists('status_override', $ops)) {
            $out[] = 'Status: ' . ($ops['status_override'] === null ? 'beregnes automatisk' : Status::LABELS[$ops['status_override']] . ' (manuel)');
        }
        if (isset($ops['basic_only'])) {
            $out[] = $ops['basic_only'] ? 'Vis kun grundoplysninger' : 'Vis alle oplysninger';
        }
        if (isset($ops['image_limit'])) {
            $l = $ops['image_limit'];
            $out[] = 'Billedgrænse: ' . match ($l['image_limit_mode']) { 'arv' => 'arv', 'ubegraenset' => 'ubegrænset', default => (string) $l['image_limit'] };
        }
        return $out;
    }
}
