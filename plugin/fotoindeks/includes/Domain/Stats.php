<?php
declare(strict_types=1);

namespace Fotoindeks\Domain;

use Fotoindeks\Database\Db;

/**
 * Statistik til administrationen (kravspecifikationens afsnit 36). Skelner mellem
 *  - registrerede personer (alle i registret),
 *  - unikke personer ved begivenheder (knyttet til mindst én begivenhed, også "ikke bekræftet"),
 *  - faktisk fotograferede (individuelt eller i gruppe),
 * og mellem deltagelser (person × begivenhed) og unikke personer pr. år. Ingen person eller begivenhed tælles to gange.
 *
 * Filtre: periode (fra/til år), kategori (med underkategorier), band og person (begrænser til begivenheder,
 * hvor bandet/personen deltog) samt begivenhedsserie. Uden filtre bruges personernes samlede status (inkl. manuel status
 * og billeder uden begivenhed); med filtre tælles kun deltagelser i de valgte begivenheder.
 */
final class Stats
{
    public static function all(array $f = []): array
    {
        global $wpdb;
        $p = Db::t('persons');
        $ev = Db::t('events');
        $ep = Db::t('event_persons');
        $one = static fn(string $sql, array $args = []): int => (int) ($args ? $wpdb->get_var($wpdb->prepare($sql, ...$args)) : $wpdb->get_var($sql));
        $rows = static fn(string $sql, array $args = []): array => ($args ? $wpdb->get_results($wpdb->prepare($sql, ...$args), ARRAY_N) : $wpdb->get_results($sql, ARRAY_N)) ?: [];

        // Begivenhedsmængden E og personmængden P som SQL-betingelser.
        $evW = ['v.deleted_at IS NULL'];
        $evA = [];
        $from = isset($f['from']) && preg_match('/^\d{4}$/', (string) $f['from']) ? (string) $f['from'] : null;
        $to = isset($f['to']) && preg_match('/^\d{4}$/', (string) $f['to']) ? (string) $f['to'] : null;
        if ($from !== null) {
            $evW[] = 'v.sort_date >= %s';
            $evA[] = $from . '-00-00';
        }
        if ($to !== null) {
            $evW[] = 'v.sort_date <= %s';
            $evA[] = $to . '-12-31';
        }
        $labels = [];
        if (!empty($f['band'])) {
            $bid = Bands::idForUid((string) $f['band']);
            $evW[] = 'EXISTS (SELECT 1 FROM ' . Db::t('event_bands') . ' fb WHERE fb.event_id = v.id AND fb.band_id = %d)';
            $evA[] = $bid;
            $labels['band'] = (string) $wpdb->get_var($wpdb->prepare('SELECT name FROM ' . Db::t('bands') . ' WHERE id = %d', $bid));
        }
        if (!empty($f['person'])) {
            $pid = Persons::idForUid((string) $f['person']);
            $evW[] = 'EXISTS (SELECT 1 FROM ' . $ep . ' fp WHERE fp.event_id = v.id AND fp.person_id = %d)';
            $evA[] = $pid;
            $labels['person'] = (string) $wpdb->get_var($wpdb->prepare("SELECT display_name FROM {$p} WHERE id = %d", $pid));
        }
        if (!empty($f['series'])) {
            $sid = (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . Db::t('event_series') . ' WHERE uid = %s', (string) $f['series']));
            $evW[] = 'v.series_id = %d';
            $evA[] = $sid;
            $labels['series'] = (string) $wpdb->get_var($wpdb->prepare('SELECT name FROM ' . Db::t('event_series') . ' WHERE id = %d', $sid));
        }
        $eventFiltered = count($evW) > 1;
        $E = implode(' AND ', $evW);

        $pW = ['x.deleted_at IS NULL'];
        $pA = [];
        if (!empty($f['category'])) {
            $cid = Categories::idForUid((string) $f['category']);
            if ($cid === null) {
                throw new ValidationError('Kategorien findes ikke.', ['category' => 'ukendt'], 404);
            }
            $ids = Categories::withChildren($cid);
            $pW[] = 'EXISTS (SELECT 1 FROM ' . Db::t('person_categories') . ' fc WHERE fc.person_id = x.id AND fc.category_id IN (' . implode(',', array_map('intval', $ids)) . '))';
            $labels['category'] = (string) $wpdb->get_var($wpdb->prepare('SELECT name FROM ' . Db::t('categories') . ' WHERE id = %d', $cid));
        }
        $P = implode(' AND ', $pW);

        // Deltagelse i E for en person-alias x (individuel/gruppe = faktisk fotograferet).
        $inE = static fn(string $parts): string => "EXISTS (SELECT 1 FROM {$ep} y JOIN {$ev} v ON v.id = y.event_id WHERE y.person_id = x.id AND y.participation IN ({$parts}) AND {$E})";
        $photographedCond = $eventFiltered ? $inE("'individuel','gruppe'") : "x.status_cached IN ('individuel','gruppe')";
        $individualCond = $eventFiltered ? $inE("'individuel'") : "x.status_cached = 'individuel'";
        $uniqueCond = $inE("'individuel','gruppe','relateret'") . ($eventFiltered ? '' : ' OR EXISTS (SELECT 1 FROM ' . Db::t('photoshoot_persons') . ' s WHERE s.person_id = x.id) OR EXISTS (SELECT 1 FROM ' . Db::t('image_persons') . ' i JOIN ' . Db::t('images') . ' im ON im.id = i.image_id AND im.deleted_at IS NULL WHERE i.person_id = x.id)');
        $evArgs = static fn(int $times) => array_merge(...array_fill(0, max(1, $times), $evA));

        $count = static fn(string $cond, int $eUses = 0): int => $one("SELECT COUNT(*) FROM {$p} x WHERE {$P} AND ({$cond})", $eUses ? $evArgs($eUses) : []);
        $status = array_fill_keys(Status::VALUES, 0);
        foreach ($rows("SELECT status_cached, COUNT(*) FROM {$p} x WHERE {$P} GROUP BY status_cached") as [$s, $n]) {
            $status[$s] = (int) $n;
        }
        $useE = $eventFiltered ? 1 : 0;
        $imgsInE = $eventFiltered ? "AND im.event_id IN (SELECT v.id FROM {$ev} v WHERE {$E})" : '';
        $totals = [
            'persons_registered' => array_sum($status),
            'persons_status' => $status,
            'persons_unique' => $count($uniqueCond, 1),
            'persons_photographed' => $count($photographedCond, $useE),
            'persons_individual' => $count($individualCond, $useE),
            'persons_with_images' => $one("SELECT COUNT(*) FROM {$p} x WHERE {$P} AND EXISTS (SELECT 1 FROM " . Db::t('image_persons') . ' i JOIN ' . Db::t('images') . " im ON im.id = i.image_id AND im.deleted_at IS NULL {$imgsInE} WHERE i.person_id = x.id)", $eventFiltered ? $evA : []),
            'persons_with_links' => $one("SELECT COUNT(*) FROM {$p} x WHERE {$P} AND EXISTS (SELECT 1 FROM " . Db::t('archive_link_targets') . " t WHERE t.target_type = 'person' AND t.target_id = x.id)"),
            'bands_registered' => $one('SELECT COUNT(*) FROM ' . Db::t('bands') . ' WHERE deleted_at IS NULL'),
            'bands_photographed' => $one('SELECT COUNT(DISTINCT b.band_id) FROM ' . Db::t('event_bands') . ' b JOIN ' . Db::t('bands') . " bb ON bb.id = b.band_id AND bb.deleted_at IS NULL JOIN {$ev} v ON v.id = b.event_id WHERE {$E}", $evA),
            'organizations' => $one('SELECT COUNT(*) FROM ' . Db::t('organizations') . ' WHERE deleted_at IS NULL'),
            'events' => $one("SELECT COUNT(*) FROM {$ev} v WHERE {$E}", $evA),
            'events_unknown_year' => $one("SELECT COUNT(*) FROM {$ev} v WHERE {$E} AND v.sort_date IS NULL", $evA),
            'photoshoots' => $one('SELECT COUNT(*) FROM ' . Db::t('photoshoots') . " s JOIN {$ev} v ON v.id = s.event_id WHERE s.deleted_at IS NULL AND {$E}", $evA),
            'participations' => $one("SELECT COUNT(*) FROM {$ep} y JOIN {$ev} v ON v.id = y.event_id JOIN {$p} x ON x.id = y.person_id WHERE y.participation <> 'relateret' AND {$E} AND {$P}", $evA),
            'images' => $one('SELECT COUNT(*) FROM ' . Db::t('images') . " im WHERE im.deleted_at IS NULL {$imgsInE}", $eventFiltered ? $evA : []),
            'archive_links' => $one('SELECT COUNT(*) FROM ' . Db::t('archive_links') . ' WHERE deleted_at IS NULL'),
            'public_persons' => $one("SELECT COUNT(*) FROM {$p} x WHERE {$P} AND x.visibility = 'offentlig'"),
            'public_bands' => $one('SELECT COUNT(*) FROM ' . Db::t('bands') . " WHERE deleted_at IS NULL AND visibility = 'offentlig'"),
            'public_events' => $one("SELECT COUNT(*) FROM {$ev} v WHERE {$E} AND v.visibility = 'offentlig'", $evA),
        ];
        $totals['persons_without_images'] = $totals['persons_registered'] - $totals['persons_with_images'];
        $totals['persons_without_links'] = $totals['persons_registered'] - $totals['persons_with_links'];

        // Pr. år (begivenhedens år). Ukendt år samles for sig.
        $years = [];
        $yr = static function (?string $y) use (&$years): string {
            $k = $y === null || $y === '' || $y === '0000' ? 'ukendt' : $y;
            $years[$k] ??= ['year' => $k, 'events' => 0, 'photoshoots' => 0, 'images' => 0, 'participations' => 0, 'persons' => 0, 'persons_new' => 0, 'bands' => 0];
            return $k;
        };
        foreach ($rows("SELECT SUBSTR(v.sort_date, 1, 4), COUNT(*) FROM {$ev} v WHERE {$E} GROUP BY SUBSTR(v.sort_date, 1, 4)", $evA) as [$y, $n]) {
            $years[$yr($y)]['events'] += (int) $n;
        }
        foreach ($rows('SELECT SUBSTR(v.sort_date, 1, 4), COUNT(*) FROM ' . Db::t('photoshoots') . " s JOIN {$ev} v ON v.id = s.event_id WHERE s.deleted_at IS NULL AND {$E} GROUP BY SUBSTR(v.sort_date, 1, 4)", $evA) as [$y, $n]) {
            $years[$yr($y)]['photoshoots'] += (int) $n;
        }
        foreach ($rows('SELECT SUBSTR(im.sort_date, 1, 4), COUNT(*) FROM ' . Db::t('images') . " im WHERE im.deleted_at IS NULL {$imgsInE} GROUP BY SUBSTR(im.sort_date, 1, 4)", $eventFiltered ? $evA : []) as [$y, $n]) {
            $years[$yr($y)]['images'] += (int) $n;
        }
        foreach ($rows("SELECT SUBSTR(v.sort_date, 1, 4), COUNT(*), COUNT(DISTINCT y.person_id) FROM {$ep} y JOIN {$ev} v ON v.id = y.event_id JOIN {$p} x ON x.id = y.person_id WHERE y.participation <> 'relateret' AND {$E} AND {$P} GROUP BY SUBSTR(v.sort_date, 1, 4)", $evA) as [$y, $n, $u]) {
            $k = $yr($y);
            $years[$k]['participations'] += (int) $n;
            $years[$k]['persons'] += (int) $u;
        }
        // Nye fotograferede personer: året for personens første deltagelse (individuelt eller i gruppe) i E.
        foreach ($rows("SELECT first_year, COUNT(*) FROM (SELECT y.person_id, MIN(SUBSTR(v.sort_date, 1, 4)) AS first_year FROM {$ep} y JOIN {$ev} v ON v.id = y.event_id JOIN {$p} x ON x.id = y.person_id
                WHERE y.participation <> 'relateret' AND v.sort_date IS NOT NULL AND {$E} AND {$P} GROUP BY y.person_id) f GROUP BY first_year", $evA) as [$y, $n]) {
            $years[$yr($y)]['persons_new'] += (int) $n;
        }
        foreach ($rows('SELECT SUBSTR(v.sort_date, 1, 4), COUNT(DISTINCT b.band_id) FROM ' . Db::t('event_bands') . " b JOIN {$ev} v ON v.id = b.event_id WHERE {$E} GROUP BY SUBSTR(v.sort_date, 1, 4)", $evA) as [$y, $n]) {
            $years[$yr($y)]['bands'] += (int) $n;
        }
        uksort($years, static fn($a, $b): int => $a === 'ukendt' ? 1 : ($b === 'ukendt' ? -1 : strcmp((string) $b, (string) $a)));

        // Pr. hovedkategori: en person med flere kategorier tælles i hver, men én gang i totalen.
        $cats = [];
        foreach ($rows('SELECT COALESCE(pc.name, c.name), COUNT(DISTINCT x.id), COUNT(DISTINCT CASE WHEN ' . $photographedCond . ' THEN x.id END)
             FROM ' . Db::t('person_categories') . ' pcx JOIN ' . Db::t('categories') . ' c ON c.id = pcx.category_id LEFT JOIN ' . Db::t('categories') . " pc ON pc.id = c.parent_id
             JOIN {$p} x ON x.id = pcx.person_id WHERE {$P} GROUP BY COALESCE(pc.name, c.name) ORDER BY 3 DESC, 2 DESC", $useE ? $evA : []) as [$n, $r, $ph]) {
            $cats[] = ['name' => $n, 'registered' => (int) $r, 'photographed' => (int) $ph];
        }

        $types = [];
        foreach ($rows('SELECT COALESCE(t.name, \'Uden type\'), COUNT(*) FROM ' . $ev . ' v LEFT JOIN ' . Db::t('event_types') . " t ON t.id = v.event_type_id WHERE {$E} GROUP BY COALESCE(t.name, 'Uden type') ORDER BY 2 DESC", $evA) as [$n, $c]) {
            $types[] = ['name' => $n, 'count' => (int) $c];
        }
        $top = static fn(string $sql, array $args): array => array_map(static fn(array $r): array => ['uid' => $r[0], 'name' => $r[1], 'events' => (int) $r[2]], $rows($sql, $args));
        $topPersons = $top("SELECT x.uid, x.display_name, COUNT(DISTINCT y.event_id) AS n FROM {$ep} y JOIN {$ev} v ON v.id = y.event_id JOIN {$p} x ON x.id = y.person_id WHERE y.participation <> 'relateret' AND {$E} AND {$P} GROUP BY x.id, x.uid, x.display_name, x.sort_name ORDER BY n DESC, x.sort_name LIMIT 10", $evA);
        $topBands = $top('SELECT bb.uid, bb.name, COUNT(DISTINCT b.event_id) AS n FROM ' . Db::t('event_bands') . ' b JOIN ' . Db::t('bands') . " bb ON bb.id = b.band_id AND bb.deleted_at IS NULL JOIN {$ev} v ON v.id = b.event_id WHERE {$E} GROUP BY bb.id, bb.uid, bb.name, bb.sort_name ORDER BY n DESC, bb.sort_name LIMIT 10", $evA);
        $topSeries = $top('SELECT s.uid, s.name, COUNT(*) AS n FROM ' . Db::t('event_series') . " s JOIN {$ev} v ON v.series_id = s.id WHERE s.deleted_at IS NULL AND {$E} GROUP BY s.id, s.uid, s.name ORDER BY n DESC, s.name LIMIT 10", $evA);

        return ['computed_at' => Db::now(), 'filters' => ['from' => $from, 'to' => $to, 'category' => $f['category'] ?? null, 'band' => $f['band'] ?? null, 'person' => $f['person'] ?? null, 'series' => $f['series'] ?? null], 'labels' => $labels, 'event_filtered' => $eventFiltered,
            'totals' => $totals, 'years' => array_values($years), 'categories' => $cats, 'event_types' => $types, 'top_persons' => $topPersons, 'top_bands' => $topBands, 'top_series' => $topSeries];
    }
}
