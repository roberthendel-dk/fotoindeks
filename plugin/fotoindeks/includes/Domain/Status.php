<?php
declare(strict_types=1);

namespace Fotoindeks\Domain;

use Fotoindeks\Database\Db;

/**
 * Fotograferingsstatus og cachede tal for personer og bands – set fra tre perspektiver:
 *   admin – alt, der ikke ligger i papirkurven
 *   gk    – kun det, godkendte brugere må se (synlighed "godkendte" eller "offentlig" på begivenhed, relation og billede)
 *   pub   – kun det offentlige
 * Ikke-offentlige begivenheder bidrager derfor aldrig til tal, datoer eller status udadtil.
 *
 * Beregnet status: individuel (markeret på billede eller deltaget individuelt) → gruppe → relateret.
 * Manuel overstyring vinder i alle perspektiver, men den beregnede værdi returneres også.
 * At et band er fotograferet, ændrer aldrig medlemmernes status.
 */
final class Status
{
    public const VALUES = ['individuel', 'gruppe', 'relateret', 'ukendt_begivenhed'];

    public const LABELS = [
        'individuel' => 'Individuelt fotograferet',
        'gruppe' => 'Fotograferet i gruppe',
        'relateret' => 'Ikke bekræftet fotograferet',
        'ukendt_begivenhed' => 'Fotograferet, begivenhed ukendt',
    ];

    public const PERSPECTIVES = ['admin', 'gk', 'pub'];

    /** SQL-betingelse for, at alle de nævnte synlighedskolonner er synlige i perspektivet. */
    public static function visSql(string $perspective, string ...$cols): string
    {
        if ($perspective === 'admin' || $cols === []) {
            return '1=1';
        }
        $allowed = $perspective === 'pub' ? "('offentlig')" : "('godkendte','offentlig')";
        return implode(' AND ', array_map(static fn(string $c): string => "{$c} IN {$allowed}", $cols));
    }

    /**
     * Rækker med (event_id, sort_date, participation) for en person eller et band i et perspektiv,
     * plus antal billeder. Billeder uden begivenhed tæller som billeder og som individuel fotografering.
     * @return array{rows:list<array{e:?int,d:?string,p:string}>,images:int}
     */
    private static function facts(string $kind, int $id, string $perspective): array
    {
        global $wpdb;
        $ev = Db::t('events');
        if ($kind === 'person') {
            [$rel, $col, $ps, $psCol, $img] = [Db::t('event_persons'), 'person_id', Db::t('photoshoot_persons'), 'person_id', Db::t('image_persons')];
            $part = 'x.participation';
        } else {
            [$rel, $col, $ps, $psCol, $img] = [Db::t('event_bands'), 'band_id', Db::t('photoshoot_bands'), 'band_id', Db::t('image_bands')];
            $part = "'individuel'";
        }
        $s = Db::t('photoshoots');
        $i = Db::t('images');
        if (\Fotoindeks\Support\Perspective::groupId($perspective) !== null) {
            // Adgangsgruppe: "Kun godkendte" tæller kun, når det er delt med gruppen (begivenheden eller selve personen/bandet).
            $g = static fn(string $col, array $u): string => \Fotoindeks\Support\Perspective::sql($perspective, $col, $u);
            $v1 = $g('ev.visibility', [['event', 'ev.id']]) . ' AND ' . $g('x.visibility', [['event', 'x.event_id'], [$kind, "x.{$col}"]]);
            $v2 = $g('ev.visibility', [['event', 'ev.id']]) . ' AND ' . $g('s.visibility', [['event', 's.event_id']]) . ' AND ' . $g('x.visibility', [['event', 's.event_id'], [$kind, "x.{$psCol}"]]);
            $v3 = $g('i.visibility', \Fotoindeks\Support\Perspective::imageUnlock($perspective));
            $v3e = $g('ev.visibility', [['event', 'ev.id']]) . ' AND EXISTS (SELECT 1 FROM ' . $rel . " r WHERE r.event_id = i.event_id AND r.{$col} = x.{$col} AND " . $g('r.visibility', [['event', 'r.event_id'], [$kind, "r.{$col}"]]) . ')';
        } else {
            $v1 = self::visSql($perspective, 'ev.visibility', 'x.visibility');
            $v2 = self::visSql($perspective, 'ev.visibility', 's.visibility', 'x.visibility');
            $v3 = self::visSql($perspective, 'i.visibility');
            $v3e = self::visSql($perspective, 'ev.visibility');
            // Udadtil tæller et billede fra en begivenhed kun, hvis også deltagelsen i begivenheden er synlig –
            // ellers kunne antallet afsløre en skjult deltagelse.
            if ($perspective !== 'admin') {
                $v3e .= ' AND EXISTS (SELECT 1 FROM ' . $rel . " r WHERE r.event_id = i.event_id AND r.{$col} = x.{$col} AND " . self::visSql($perspective, 'r.visibility') . ')';
            }
        }
        $sql = "SELECT ev.id AS e, ev.sort_date AS d, {$part} AS p FROM {$rel} x JOIN {$ev} ev ON ev.id = x.event_id AND ev.deleted_at IS NULL WHERE x.{$col} = %d AND {$v1}
          UNION ALL
          SELECT ev.id AS e, ev.sort_date AS d, {$part} AS p FROM {$ps} x JOIN {$s} s ON s.id = x.photoshoot_id AND s.deleted_at IS NULL JOIN {$ev} ev ON ev.id = s.event_id AND ev.deleted_at IS NULL WHERE x.{$psCol} = %d AND {$v2}
          UNION ALL
          SELECT ev.id AS e, COALESCE(i.sort_date, ev.sort_date) AS d, 'individuel' AS p FROM {$img} x JOIN {$i} i ON i.id = x.image_id AND i.deleted_at IS NULL LEFT JOIN {$ev} ev ON ev.id = i.event_id
            WHERE x.{$col} = %d AND {$v3} AND (i.event_id IS NULL OR (ev.deleted_at IS NULL AND {$v3e}))";
        $rows = $wpdb->get_results($wpdb->prepare($sql, $id, $id, $id), ARRAY_A) ?: [];
        Db::check('Status kunne ikke beregnes');

        $images = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$img} x JOIN {$i} i ON i.id = x.image_id AND i.deleted_at IS NULL LEFT JOIN {$ev} ev ON ev.id = i.event_id
             WHERE x.{$col} = %d AND {$v3} AND (i.event_id IS NULL OR (ev.deleted_at IS NULL AND {$v3e}))",
            $id
        ));
        return [
            'rows' => array_map(static fn(array $r): array => ['e' => $r['e'] === null ? null : (int) $r['e'], 'd' => $r['d'], 'p' => (string) $r['p']], $rows),
            'images' => $images,
        ];
    }

    /** @return array{status:string,events:int,images:int,first:?string,last:?string} */
    private static function summarize(array $facts): array
    {
        $status = 'relateret';
        $events = [];
        $dates = [];
        foreach ($facts['rows'] as $r) {
            if ($r['p'] === 'individuel') {
                $status = 'individuel';
            } elseif ($r['p'] === 'gruppe' && $status !== 'individuel') {
                $status = 'gruppe';
            }
            if ($r['p'] === 'relateret') {
                continue; // ikke bekræftet fotograferet – tæller ikke som fotografering
            }
            if ($r['e'] !== null) {
                $events[$r['e']] = true;
            }
            if ($r['d'] !== null && $r['d'] !== '' && !str_starts_with($r['d'], '0000')) {
                $dates[] = $r['d'];
            }
        }
        if ($facts['images'] > 0) {
            $status = 'individuel';
        }
        sort($dates);
        return ['status' => $status, 'events' => count($events), 'images' => $facts['images'], 'first' => $dates[0] ?? null, 'last' => $dates === [] ? null : $dates[count($dates) - 1]];
    }

    /**
     * Tal og status beregnet live for et perspektiv uden cache (adgangsgrupper). Manuel overstyring vinder for personer.
     * @return array{status:string,events:int,images:int,first:?string,last:?string}
     */
    public static function live(string $kind, int $id, string $perspective): array
    {
        $s = self::summarize(self::facts($kind, $id, $perspective));
        if ($kind === 'person') {
            global $wpdb;
            $override = $wpdb->get_var($wpdb->prepare('SELECT status_override FROM ' . Db::t('persons') . ' WHERE id = %d', $id));
            if ($override) {
                $s['status'] = (string) $override;
            }
        }
        return $s;
    }

    public static function computed(int $personId, string $perspective = 'admin'): string
    {
        return self::summarize(self::facts('person', $personId, $perspective))['status'];
    }

    /** Opdaterer status og tal for en person i alle tre perspektiver. */
    public static function refresh(int $personId): void
    {
        global $wpdb;
        $p = Db::t('persons');
        $override = $wpdb->get_var($wpdb->prepare("SELECT status_override FROM {$p} WHERE id = %d", $personId));
        $row = [];
        foreach (self::PERSPECTIVES as $persp) {
            $s = self::summarize(self::facts('person', $personId, $persp));
            $pre = $persp === 'admin' ? '' : $persp . '_';
            $row[$persp === 'admin' ? 'status_cached' : $pre . 'status'] = $override ?: $s['status'];
            $row[$pre . 'event_count'] = $s['events'];
            $row[$pre . 'image_count'] = $s['images'];
            $row[$pre . 'first_photo_date'] = $s['first'];
            $row[$pre . 'last_photo_date'] = $s['last'];
        }
        $wpdb->update($p, $row, ['id' => $personId]);
        Db::check('Status kunne ikke opdateres');
    }

    /** Opdaterer et bands tal (begivenheder, billeder, første/seneste) i alle tre perspektiver. */
    public static function refreshBand(int $bandId): void
    {
        global $wpdb;
        $row = [];
        foreach (self::PERSPECTIVES as $persp) {
            $s = self::summarize(self::facts('band', $bandId, $persp));
            $pre = $persp === 'admin' ? '' : $persp . '_';
            $row[$pre . 'event_count'] = $s['events'];
            $row[$pre . 'image_count'] = $s['images'];
            $row[$pre . 'first_photo_date'] = $s['first'];
            $row[$pre . 'last_photo_date'] = $s['last'];
        }
        $wpdb->update(Db::t('bands'), $row, ['id' => $bandId]);
        Db::check('Bandets tal kunne ikke opdateres');
    }

    /** Opdaterer alle personer og bands, der er knyttet til en begivenhed (deltagelse, fotograferinger og billeder). */
    public static function refreshEvent(int $eventId): void
    {
        global $wpdb;
        $s = Db::t('photoshoots');
        $i = Db::t('images');
        $persons = $wpdb->get_col($wpdb->prepare(
            'SELECT person_id FROM ' . Db::t('event_persons') . ' WHERE event_id = %d
             UNION SELECT x.person_id FROM ' . Db::t('photoshoot_persons') . " x JOIN {$s} s ON s.id = x.photoshoot_id WHERE s.event_id = %d
             UNION SELECT x.person_id FROM " . Db::t('image_persons') . " x JOIN {$i} i ON i.id = x.image_id WHERE i.event_id = %d",
            $eventId, $eventId, $eventId
        )) ?: [];
        $bands = $wpdb->get_col($wpdb->prepare(
            'SELECT band_id FROM ' . Db::t('event_bands') . ' WHERE event_id = %d
             UNION SELECT x.band_id FROM ' . Db::t('photoshoot_bands') . " x JOIN {$s} s ON s.id = x.photoshoot_id WHERE s.event_id = %d
             UNION SELECT x.band_id FROM " . Db::t('image_bands') . " x JOIN {$i} i ON i.id = x.image_id WHERE i.event_id = %d",
            $eventId, $eventId, $eventId
        )) ?: [];
        foreach (array_unique(array_map('intval', $persons)) as $pid) {
            self::refresh($pid);
        }
        foreach (array_unique(array_map('intval', $bands)) as $bid) {
            self::refreshBand($bid);
        }
    }
}
