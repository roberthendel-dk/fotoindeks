<?php
declare(strict_types=1);

namespace Fotoindeks\Domain;

use Fotoindeks\Database\Db;

/** Datakvalitet: huller og uoverensstemmelser, der er værd at rydde op i. Kun til administrationen. */
final class Quality
{
    private const LIMIT = 50;

    public static function report(): array
    {
        global $wpdb;
        $p = Db::t('persons');
        $b = Db::t('bands');
        $e = Db::t('events');
        $i = Db::t('images');
        $ep = Db::t('event_persons');
        $checks = [
            ['persons_no_category', 'person', 'Personer uden kategori', 'Kategorien styrer oversigter, filtre og statistik.', 'warn',
                "SELECT x.uid, x.display_name AS name FROM {$p} x WHERE x.deleted_at IS NULL AND NOT EXISTS (SELECT 1 FROM " . Db::t('person_categories') . ' c WHERE c.person_id = x.id) ORDER BY x.sort_name'],
            ['persons_registered_only', 'person', 'Personer uden begivenheder og billeder', 'Står kun som registreret. Tilføj en begivenhed, eller lad dem stå som kontakter.', 'info',
                "SELECT x.uid, x.display_name AS name FROM {$p} x WHERE x.deleted_at IS NULL AND NOT EXISTS (SELECT 1 FROM {$ep} y WHERE y.person_id = x.id) AND NOT EXISTS (SELECT 1 FROM " . Db::t('image_persons') . ' y WHERE y.person_id = x.id) AND NOT EXISTS (SELECT 1 FROM ' . Db::t('photoshoot_persons') . ' y WHERE y.person_id = x.id) ORDER BY x.sort_name'],
            ['persons_no_nationality', 'person', 'Personer uden nationalitet', 'Bruges i filtre og i den offentlige visning.', 'info',
                "SELECT x.uid, x.display_name AS name FROM {$p} x WHERE x.deleted_at IS NULL AND NOT EXISTS (SELECT 1 FROM " . Db::t('person_nationalities') . ' n WHERE n.person_id = x.id) ORDER BY x.sort_name'],
            ['persons_public_empty', 'person', 'Offentlige personer, der står tomme udefra', 'Personen er offentlig, men alle begivenheder og billeder er skjult. Udefra vises kun navnet.', 'warn',
                "SELECT x.uid, x.display_name AS name FROM {$p} x WHERE x.deleted_at IS NULL AND x.visibility = 'offentlig' AND x.event_count + x.image_count > 0 AND x.pub_event_count = 0 AND x.pub_image_count = 0 ORDER BY x.sort_name"],
            ['persons_manual_status', 'person', 'Personer med manuel status', 'Status beregnes ikke automatisk for dem. Tjek, at den stadig passer.', 'info',
                "SELECT x.uid, x.display_name AS name FROM {$p} x WHERE x.deleted_at IS NULL AND x.status_override IS NOT NULL ORDER BY x.sort_name"],
            ['bands_no_members', 'band', 'Bands uden medlemmer', 'Uden medlemmer kan bandets begivenheder ikke kobles til personer.', 'info',
                "SELECT x.uid, x.name FROM {$b} x WHERE x.deleted_at IS NULL AND NOT EXISTS (SELECT 1 FROM " . Db::t('band_memberships') . ' m WHERE m.band_id = x.id) ORDER BY x.sort_name'],
            ['bands_no_events', 'band', 'Bands uden begivenheder', '', 'info',
                "SELECT x.uid, x.name FROM {$b} x WHERE x.deleted_at IS NULL AND NOT EXISTS (SELECT 1 FROM " . Db::t('event_bands') . ' y WHERE y.band_id = x.id) ORDER BY x.sort_name'],
            ['events_no_date', 'event', 'Begivenheder uden år', 'Uden år kan de ikke sorteres eller grupperes efter tid.', 'warn',
                "SELECT x.uid, x.name FROM {$e} x WHERE x.deleted_at IS NULL AND x.start_year IS NULL ORDER BY x.name"],
            ['events_partial_date', 'event', 'Begivenheder med usikker dato', 'Kun år eller år og måned er kendt.', 'info',
                "SELECT x.uid, x.name FROM {$e} x WHERE x.deleted_at IS NULL AND x.start_year IS NOT NULL AND (x.start_month IS NULL OR x.start_day IS NULL) ORDER BY x.sort_date DESC"],
            ['events_no_location', 'event', 'Begivenheder uden sted', '', 'info',
                "SELECT x.uid, x.name FROM {$e} x WHERE x.deleted_at IS NULL AND x.location_id IS NULL ORDER BY x.sort_date DESC"],
            ['events_no_type', 'event', 'Begivenheder uden type', '', 'info',
                "SELECT x.uid, x.name FROM {$e} x WHERE x.deleted_at IS NULL AND x.event_type_id IS NULL ORDER BY x.sort_date DESC"],
            ['events_no_participants', 'event', 'Begivenheder uden deltagere', 'Ingen personer, bands eller organisationer er knyttet til dem.', 'warn',
                "SELECT x.uid, x.name FROM {$e} x WHERE x.deleted_at IS NULL AND NOT EXISTS (SELECT 1 FROM {$ep} y WHERE y.event_id = x.id) AND NOT EXISTS (SELECT 1 FROM " . Db::t('event_bands') . ' y WHERE y.event_id = x.id) AND NOT EXISTS (SELECT 1 FROM ' . Db::t('event_organizations') . ' y WHERE y.event_id = x.id) ORDER BY x.sort_date DESC'],
            ['images_unmarked', 'image', 'Billeder uden personer eller bands', 'Billedet vises ikke på nogen person- eller bandside.', 'warn',
                "SELECT x.uid, COALESCE(x.caption, '') AS name FROM {$i} x WHERE x.deleted_at IS NULL AND NOT EXISTS (SELECT 1 FROM " . Db::t('image_persons') . ' y WHERE y.image_id = x.id) AND NOT EXISTS (SELECT 1 FROM ' . Db::t('image_bands') . ' y WHERE y.image_id = x.id) ORDER BY x.created_at DESC'],
            ['images_no_event', 'image', 'Billeder uden begivenhed', 'Står under "Uden begivenhed" på personsiderne.', 'info',
                "SELECT x.uid, COALESCE(x.caption, '') AS name FROM {$i} x WHERE x.deleted_at IS NULL AND x.event_id IS NULL ORDER BY x.created_at DESC"],
            ['images_hidden_by_event', 'image', 'Offentlige billeder fra skjulte begivenheder', 'Billedet er markeret offentligt, men begivenheden er ikke. Det vises derfor ikke udefra.', 'info',
                "SELECT x.uid, COALESCE(x.caption, v.name) AS name FROM {$i} x JOIN {$e} v ON v.id = x.event_id WHERE x.deleted_at IS NULL AND x.visibility = 'offentlig' AND v.visibility <> 'offentlig' ORDER BY x.created_at DESC"],
            ['links_unused', 'archive_link', 'Arkivlinks, der ikke bruges', 'Linket er ikke knyttet til noget eller nogen.', 'info',
                'SELECT l.uid, COALESCE(l.title, l.url) AS name FROM ' . Db::t('archive_links') . ' l WHERE l.deleted_at IS NULL AND NOT EXISTS (SELECT 1 FROM ' . Db::t('archive_link_targets') . " t WHERE t.archive_link_id = l.id) AND NOT EXISTS (SELECT 1 FROM {$i} y WHERE y.archive_link_id = l.id) ORDER BY l.created_at DESC"],
        ];
        $out = [];
        foreach ($checks as [$key, $kind, $title, $help, $level, $sql]) {
            $rows = $wpdb->get_results($sql, ARRAY_A) ?: [];
            Db::check('Datakvaliteten kunne ikke beregnes');
            $out[] = ['key' => $key, 'kind' => $kind, 'title' => $title, 'help' => $help, 'level' => $level, 'count' => count($rows),
                'items' => array_map(static fn(array $r): array => ['uid' => $r['uid'], 'name' => $r['name'] !== '' ? $r['name'] : 'Billede uden billedtekst'], array_slice($rows, 0, self::LIMIT))];
        }
        foreach (['persons' => 'Mulige dubletter blandt personer', 'bands' => 'Mulige dubletter blandt bands'] as $type => $title) {
            $scan = Merge::scan($type);
            $out[] = ['key' => 'duplicates_' . $type, 'kind' => 'duplicates', 'title' => $title, 'help' => 'Se dem under Dubletter, og læg dem sammen eller markér dem som forskellige.', 'level' => 'warn', 'count' => $scan['total'], 'items' => [], 'type' => $type];
        }
        return ['checks' => $out, 'problems' => array_sum(array_map(static fn(array $c): int => $c['level'] === 'warn' ? $c['count'] : 0, $out))];
    }
}
