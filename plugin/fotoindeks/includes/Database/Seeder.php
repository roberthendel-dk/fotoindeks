<?php
declare(strict_types=1);

namespace Fotoindeks\Database;

use Fotoindeks\Support\Settings;
use Fotoindeks\Support\Ulid;

/** Standarddata fra kravspecifikationen. Idempotent: tilføjer kun det, der mangler, og ændrer aldrig dine rettelser. */
final class Seeder
{
    public const CATEGORIES = [
        'Musik' => ['Solister', 'Sangere', 'Musikere', 'Bands', 'Komponister', 'Sangskrivere', 'DJs', 'Producere'],
        'Sport' => ['Fodbold', 'Håndbold', 'Cykling', 'Tennis', 'Motorsport', 'Atletik', 'Øvrige sportsgrene', 'Trænere', 'Sportsledere'],
        'Politik' => ['Landspolitikere', 'Lokalpolitikere', 'Europa-Parlamentarikere', 'Ministre', 'Borgmestre', 'Tidligere politikere'],
        'Kultur' => ['Skuespillere', 'Instruktører', 'Forfattere', 'Kunstnere', 'Komikere', 'Tv-personligheder', 'Værter', 'Content creators'],
        'Samfund og erhverv' => ['Erhvervspersonligheder', 'Journalister', 'Mediepersonligheder', 'Organisationspersoner', 'Kongehus', 'Forskere', 'Andre offentlige personer'],
    ];

    public const ORGANIZATION_TYPES = ['Sportsklub', 'Landshold', 'Politisk parti', 'Virksomhed', 'Kulturinstitution', 'Medie', 'Forening', 'Organisation'];

    public const EVENT_TYPES = ['Koncert', 'Festival', 'Fodboldkamp', 'Sportsbegivenhed', 'Pressekonference', 'Politisk møde', 'Prisuddeling', 'Filmpremiere', 'Portrætfotografering', 'Interview', 'Reportage', 'Anden opgave'];

    public static function run(): void
    {
        if (get_option('fotoindeks_seeded')) {
            return;
        }
        global $wpdb;
        $p = Migrator::prefix();

        $order = 0;
        foreach (self::CATEGORIES as $top => $subs) {
            $topId = self::ensureCategory(null, $top, $order);
            $order += 100;
            foreach ($subs as $i => $sub) {
                self::ensureCategory($topId, $sub, $order - 100 + $i + 1);
            }
        }
        foreach (self::ORGANIZATION_TYPES as $i => $name) {
            if (!$wpdb->get_var($wpdb->prepare("SELECT id FROM {$p}organization_types WHERE name = %s", $name))) {
                $wpdb->insert("{$p}organization_types", ['name' => $name, 'sort_order' => $i]);
            }
        }
        foreach (self::EVENT_TYPES as $i => $name) {
            if (!$wpdb->get_var($wpdb->prepare("SELECT id FROM {$p}event_types WHERE name = %s", $name))) {
                $wpdb->insert("{$p}event_types", ['name' => $name, 'sort_order' => $i]);
            }
        }
        if (!$wpdb->get_var($wpdb->prepare("SELECT id FROM {$p}archive_providers WHERE name = %s", 'Jottacloud'))) {
            $wpdb->insert("{$p}archive_providers", ['name' => 'Jottacloud', 'hosts' => 'jottacloud.com,www.jottacloud.com,app.jottacloud.com,content.jottacloud.com', 'is_default' => 1]);
            $wpdb->insert("{$p}archive_providers", ['name' => 'Egen hjemmeside', 'is_default' => 0]);
            $wpdb->insert("{$p}archive_providers", ['name' => 'Andet', 'is_default' => 0]);
        }
        if (get_option(Settings::OPTION) === false) {
            add_option(Settings::OPTION, Settings::defaults(), '', false);
        }
        update_option('fotoindeks_seeded', 1, false);
    }

    private static function ensureCategory(?int $parentId, string $name, int $order): int
    {
        global $wpdb;
        $p = Migrator::prefix();
        $id = $parentId === null
            ? $wpdb->get_var($wpdb->prepare("SELECT id FROM {$p}categories WHERE parent_id IS NULL AND name = %s", $name))
            : $wpdb->get_var($wpdb->prepare("SELECT id FROM {$p}categories WHERE parent_id = %d AND name = %s", $parentId, $name));
        if ($id) {
            return (int) $id;
        }
        $wpdb->insert("{$p}categories", ['uid' => Ulid::generate(), 'parent_id' => $parentId, 'name' => $name, 'sort_order' => $order]);
        return (int) $wpdb->insert_id;
    }
}
