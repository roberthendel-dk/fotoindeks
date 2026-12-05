<?php
declare(strict_types=1);

namespace Fotoindeks\Domain;

use Fotoindeks\Database\Db;
use Fotoindeks\Support\Text;

/**
 * Dubletter og sammenlægning af personer og bands uden datatab.
 *
 * Alt flyttes til den post, der beholdes: aliaser, nationaliteter, kategorier, tags, medlemskaber,
 * deltagelser, fotograferinger, billedmarkeringer og arkivlinks. Den anden post lægges i papirkurven
 * med merged_into, så den kan findes igen, og dens navn bliver et alias på den beholdte.
 */
final class Merge
{
    private const CFG = [
        'persons' => [
            'kind' => 'person', 'name' => 'display_name', 'fk' => 'person_id', 'alias' => 'person_aliases',
            'fields' => ['first_name', 'middle_name', 'last_name', 'artist_name', 'profession', 'birth_year', 'birth_month', 'birth_day', 'death_year', 'description_public', 'status_override', 'primary_image_id'],
            'union' => [['person_categories', 'category_id'], ['person_tags', 'tag_id'], ['person_nationalities', 'country_code']],
            'move' => ['person_external_links', 'band_memberships', 'organization_memberships'],
            'pairs' => [['event_persons', 'event_id', 'participation'], ['photoshoot_persons', 'photoshoot_id', 'participation'], ['image_persons', 'image_id', null]],
        ],
        'bands' => [
            'kind' => 'band', 'name' => 'name', 'fk' => 'band_id', 'alias' => 'band_aliases',
            'fields' => ['genre', 'country_code', 'founded_year', 'dissolved_year', 'description_public', 'primary_image_id'],
            'union' => [['band_categories', 'category_id'], ['band_tags', 'tag_id']],
            'move' => ['band_memberships'],
            'pairs' => [['event_bands', 'event_id', null], ['photoshoot_bands', 'photoshoot_id', null], ['image_bands', 'image_id', null]],
        ],
    ];
    private const STRENGTH = ['individuel' => 3, 'gruppe' => 2, 'relateret' => 1];
    private const IGNORE_OPTION = 'fotoindeks_not_duplicates';

    // ------------------------------------------------------------------ Find dubletter

    /** Mulige dubletter i hele registret (navne og aliaser, der ligner hinanden ≥ 85 %). */
    public static function scan(string $type): array
    {
        $cfg = self::cfg($type);
        global $wpdb;
        $t = Db::t($type);
        $rows = $wpdb->get_results("SELECT id, uid, {$cfg['name']} AS name FROM {$t} WHERE deleted_at IS NULL", ARRAY_A) ?: [];
        $names = [];
        foreach ($rows as $r) {
            $names[(int) $r['id']] = [(string) $r['name']];
        }
        foreach ($wpdb->get_results('SELECT a.' . $cfg['fk'] . ', a.alias FROM ' . Db::t($cfg['alias']) . " a JOIN {$t} x ON x.id = a.{$cfg['fk']} AND x.deleted_at IS NULL", ARRAY_N) ?: [] as [$id, $alias]) {
            $names[(int) $id][] = (string) $alias;
        }
        // Blokering: sammenlign kun navne, der deler et ord-præfiks på tre bogstaver.
        $buckets = [];
        foreach ($names as $id => $ns) {
            foreach ($ns as $n) {
                foreach (array_unique(explode(' ', Text::fold($n))) as $w) {
                    if (strlen($w) >= 2) {
                        $buckets[substr($w, 0, 3)][$id] = true;
                    }
                }
            }
        }
        $ignored = array_flip((array) get_option(self::IGNORE_OPTION, []));
        $uidOf = array_column($rows, 'uid', 'id');
        $nameOf = array_column($rows, 'name', 'id');
        $pairs = [];
        foreach ($buckets as $ids) {
            $ids = array_keys($ids);
            if (count($ids) > 400) {
                continue; // meget almindeligt præfiks; de andre ord fanger det
            }
            $n = count($ids);
            for ($i = 0; $i < $n; $i++) {
                for ($j = $i + 1; $j < $n; $j++) {
                    [$a, $b] = $ids[$i] < $ids[$j] ? [$ids[$i], $ids[$j]] : [$ids[$j], $ids[$i]];
                    $key = $a . ':' . $b;
                    if (isset($pairs[$key])) {
                        continue;
                    }
                    $best = 0.0;
                    foreach ($names[$a] as $na) {
                        foreach ($names[$b] as $nb) {
                            $best = max($best, Text::similarity($na, $nb));
                        }
                    }
                    if ($best >= 0.85) {
                        $pk = self::pairKey((string) $uidOf[$a], (string) $uidOf[$b]);
                        if (!isset($ignored[$pk])) {
                            $pairs[$key] = ['a' => ['uid' => $uidOf[$a], 'name' => $nameOf[$a]], 'b' => ['uid' => $uidOf[$b], 'name' => $nameOf[$b]], 'score' => (int) round($best * 100)];
                        }
                    }
                }
            }
        }
        $out = array_values($pairs);
        usort($out, static fn(array $x, array $y): int => [$y['score'], $x['a']['name']] <=> [$x['score'], $y['a']['name']]);
        foreach ($out as &$p) {
            $p['a'] += self::brief($type, (string) $p['a']['uid']);
            $p['b'] += self::brief($type, (string) $p['b']['uid']);
        }
        return ['type' => $type, 'pairs' => array_slice($out, 0, 300), 'total' => count($out), 'ignored' => count($ignored)];
    }

    public static function ignore(string $type, string $a, string $b): void
    {
        self::cfg($type);
        $list = (array) get_option(self::IGNORE_OPTION, []);
        $list[] = self::pairKey($a, $b);
        update_option(self::IGNORE_OPTION, array_values(array_unique($list)), false);
    }

    private static function pairKey(string $a, string $b): string
    {
        return strcmp($a, $b) < 0 ? "{$a}|{$b}" : "{$b}|{$a}";
    }

    private static function brief(string $type, string $uid): array
    {
        global $wpdb;
        $cfg = self::cfg($type);
        $r = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . Db::t($type) . ' WHERE uid = %s', $uid), ARRAY_A);
        $id = (int) $r['id'];
        $count = static fn(string $tbl): int => (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . Db::t($tbl) . " WHERE {$cfg['fk']} = %d", $id));
        return [
            'sub' => $type === 'persons' ? $r['profession'] : $r['genre'],
            'events' => $count($cfg['pairs'][0][0]), 'images' => $count($cfg['pairs'][2][0]),
            'memberships' => $count('band_memberships'), 'visibility' => $r['visibility'], 'created_at' => $r['created_at'],
        ];
    }

    // ------------------------------------------------------------------ Læg sammen

    /** Hvad der vil ske, hvis $sourceUid lægges ind i $targetUid. */
    public static function preview(string $type, string $targetUid, string $sourceUid): array
    {
        try {
            Db::transaction(static function () use ($type, $targetUid, $sourceUid): void {
                throw new PreviewDone(self::doMerge($type, $targetUid, $sourceUid));
            });
        } catch (PreviewDone $d) {
            return $d->result + ['preview' => true];
        }
        return [];
    }

    public static function merge(string $type, string $targetUid, string $sourceUid): array
    {
        $result = Db::transaction(static fn(): array => self::doMerge($type, $targetUid, $sourceUid));
        $cfg = self::cfg($type);
        AuditLog::log('saml', $cfg['kind'], $targetUid, sprintf('%s lagt sammen med %s', $result['source']['name'], $result['target']['name']), ['kilde' => $sourceUid, 'flyttet' => $result['moved'], 'konflikter' => $result['conflicts']]);
        return $result;
    }

    private static function doMerge(string $type, string $targetUid, string $sourceUid): array
    {
        global $wpdb;
        $cfg = self::cfg($type);
        if ($targetUid === $sourceUid) {
            throw new ValidationError('Vælg to forskellige poster.', ['source' => 'samme']);
        }
        $t = Db::t($type);
        $target = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t} WHERE uid = %s AND deleted_at IS NULL", $targetUid), ARRAY_A);
        $source = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t} WHERE uid = %s AND deleted_at IS NULL", $sourceUid), ARRAY_A);
        if (!$target || !$source) {
            throw new ValidationError('En af posterne findes ikke længere.', [], 404);
        }
        $tid = (int) $target['id'];
        $sid = (int) $source['id'];
        $fk = $cfg['fk'];
        $moved = [];
        $conflicts = [];

        // Felter: tomme felter på den beholdte udfyldes; forskelle noteres (den beholdte vinder).
        $fill = [];
        foreach ($cfg['fields'] as $f) {
            if (($target[$f] === null || $target[$f] === '') && $source[$f] !== null && $source[$f] !== '') {
                $fill[$f] = $source[$f];
            } elseif ($target[$f] !== null && $source[$f] !== null && (string) $target[$f] !== (string) $source[$f] && $f !== 'primary_image_id') {
                $conflicts[] = ['field' => $f, 'kept' => (string) $target[$f], 'dropped' => (string) $source[$f]];
            }
        }
        if (!empty($source['notes_internal'])) {
            $fill['notes_internal'] = trim(($target['notes_internal'] ? $target['notes_internal'] . "\n\n" : '') . 'Fra sammenlagt post (' . $source[$cfg['name']] . '): ' . $source['notes_internal']);
        }
        if ($source['visibility'] !== $target['visibility']) {
            $conflicts[] = ['field' => 'visibility', 'kept' => $target['visibility'], 'dropped' => $source['visibility']];
        }
        if ($fill !== []) {
            $wpdb->update($t, $fill + ['updated_at' => Db::now()], ['id' => $tid]);
        }
        $moved['felter'] = count($fill);

        // Navn og aliaser.
        $aliasTable = Db::t($cfg['alias']);
        $existing = array_map([Text::class, 'fold'], array_merge([(string) $target[$cfg['name']]], $wpdb->get_col($wpdb->prepare("SELECT alias FROM {$aliasTable} WHERE {$fk} = %d", $tid)) ?: []));
        $newAliases = [[(string) $source[$cfg['name']], 'andet']];
        if ($type === 'persons' && !empty($source['artist_name']) && !isset($fill['artist_name'])) {
            $newAliases[] = [(string) $source['artist_name'], 'kunstnernavn'];
        }
        foreach ($wpdb->get_results($wpdb->prepare("SELECT alias, alias_type FROM {$aliasTable} WHERE {$fk} = %d", $sid), ARRAY_N) ?: [] as [$a, $at]) {
            $newAliases[] = [(string) $a, (string) $at];
        }
        $moved['aliaser'] = 0;
        foreach ($newAliases as [$a, $at]) {
            if (!in_array(Text::fold($a), $existing, true)) {
                $wpdb->insert($aliasTable, [$fk => $tid, 'alias' => $a, 'alias_type' => $at]);
                $existing[] = Text::fold($a);
                $moved['aliaser']++;
            }
        }
        $wpdb->delete($aliasTable, [$fk => $sid]);

        foreach ($cfg['union'] as [$tbl, $col]) {
            $have = $wpdb->get_col($wpdb->prepare('SELECT ' . $col . ' FROM ' . Db::t($tbl) . " WHERE {$fk} = %d", $tid)) ?: [];
            $n = 0;
            foreach ($wpdb->get_col($wpdb->prepare('SELECT ' . $col . ' FROM ' . Db::t($tbl) . " WHERE {$fk} = %d", $sid)) ?: [] as $v) {
                if (!in_array($v, $have, false)) {
                    $wpdb->insert(Db::t($tbl), [$fk => $tid, $col => $v]);
                    $n++;
                }
            }
            $wpdb->delete(Db::t($tbl), [$fk => $sid]);
            $moved[$tbl] = $n;
        }
        foreach ($cfg['move'] as $tbl) {
            $moved[$tbl] = (int) $wpdb->query($wpdb->prepare('UPDATE ' . Db::t($tbl) . " SET {$fk} = %d WHERE {$fk} = %d", $tid, $sid));
        }
        foreach ($cfg['pairs'] as [$tbl, $col, $part]) {
            $n = 0;
            $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . Db::t($tbl) . " WHERE {$fk} = %d", $sid), ARRAY_A) ?: [];
            foreach ($rows as $r) {
                $mine = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . Db::t($tbl) . " WHERE {$fk} = %d AND {$col} = %d", $tid, (int) $r[$col]), ARRAY_A);
                if ($mine === null) {
                    $wpdb->query($wpdb->prepare('UPDATE ' . Db::t($tbl) . " SET {$fk} = %d WHERE {$fk} = %d AND {$col} = %d", $tid, $sid, (int) $r[$col]));
                    $n++;
                    continue;
                }
                // Begge var med: behold den stærkeste deltagelse.
                if ($part !== null && (self::STRENGTH[$r[$part]] ?? 0) > (self::STRENGTH[$mine[$part]] ?? 0)) {
                    $wpdb->query($wpdb->prepare('UPDATE ' . Db::t($tbl) . " SET {$part} = %s WHERE {$fk} = %d AND {$col} = %d", $r[$part], $tid, (int) $r[$col]));
                }
                $wpdb->query($wpdb->prepare('DELETE FROM ' . Db::t($tbl) . " WHERE {$fk} = %d AND {$col} = %d", $sid, (int) $r[$col]));
            }
            $moved[$tbl] = $n;
        }
        $at = Db::t('archive_link_targets');
        $n = 0;
        foreach ($wpdb->get_col($wpdb->prepare("SELECT archive_link_id FROM {$at} WHERE target_type = %s AND target_id = %d", $cfg['kind'], $sid)) ?: [] as $lid) {
            $has = $wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$at} WHERE archive_link_id = %d AND target_type = %s AND target_id = %d", (int) $lid, $cfg['kind'], $tid));
            if ($has === null) {
                $wpdb->query($wpdb->prepare("UPDATE {$at} SET target_id = %d WHERE archive_link_id = %d AND target_type = %s AND target_id = %d", $tid, (int) $lid, $cfg['kind'], $sid));
                $n++;
            } else {
                $wpdb->query($wpdb->prepare("DELETE FROM {$at} WHERE archive_link_id = %d AND target_type = %s AND target_id = %d", (int) $lid, $cfg['kind'], $sid));
            }
        }
        $moved['arkivlinks'] = $n;
        Db::check('Sammenlægningen kunne ikke gennemføres');

        $wpdb->update($t, ['deleted_at' => Db::now(), 'updated_at' => Db::now(), 'merged_into' => $tid, 'primary_image_id' => null], ['id' => $sid]);
        if ($type === 'persons') {
            SearchIndex::remove('person', $sid);
            Status::refresh($tid);
            Status::refresh($sid);
            SearchIndex::syncPerson($tid);
            SearchIndex::syncEventsFor('person', $tid);
            foreach ($wpdb->get_col($wpdb->prepare('SELECT DISTINCT band_id FROM ' . Db::t('band_memberships') . ' WHERE person_id = %d', $tid)) ?: [] as $bid) {
                SearchIndex::syncBand((int) $bid);
            }
        } else {
            SearchIndex::remove('band', $sid);
            Status::refreshBand($tid);
            Status::refreshBand($sid);
            SearchIndex::syncBand($tid);
            SearchIndex::syncEventsFor('band', $tid);
            foreach ($wpdb->get_col($wpdb->prepare('SELECT DISTINCT person_id FROM ' . Db::t('band_memberships') . ' WHERE band_id = %d', $tid)) ?: [] as $pid) {
                SearchIndex::syncPerson((int) $pid);
            }
        }
        Db::check('Sammenlægningen kunne ikke gennemføres');
        return [
            'target' => ['uid' => $targetUid, 'name' => $target[$cfg['name']]],
            'source' => ['uid' => $sourceUid, 'name' => $source[$cfg['name']]],
            'moved' => $moved, 'conflicts' => $conflicts,
        ];
    }

    private static function cfg(string $type): array
    {
        return self::CFG[$type] ?? throw new ValidationError('Sammenlægning findes kun for personer og bands.', ['type' => 'ugyldig']);
    }
}
