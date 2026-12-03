<?php
declare(strict_types=1);

namespace Fotoindeks\Domain;

use Fotoindeks\Database\Db;

/**
 * Fotograferingsstatus og cachede tal for en person.
 * Beregnet status: individuel (markeret på billede eller deltaget individuelt) → gruppe → relateret.
 * Manuel overstyring vinder, men den beregnede værdi returneres også, så UI'et kan foreslå at fjerne overstyringen.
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

    public static function computed(int $personId): string
    {
        global $wpdb;
        $ep = Db::t('event_persons');
        $e = Db::t('events');
        $pp = Db::t('photoshoot_persons');
        $ps = Db::t('photoshoots');
        $ip = Db::t('image_persons');
        $i = Db::t('images');

        $individual = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT
               (SELECT COUNT(*) FROM {$ip} x JOIN {$i} img ON img.id = x.image_id AND img.deleted_at IS NULL WHERE x.person_id = %d)
             + (SELECT COUNT(*) FROM {$ep} x JOIN {$e} ev ON ev.id = x.event_id AND ev.deleted_at IS NULL WHERE x.person_id = %d AND x.participation = 'individuel')
             + (SELECT COUNT(*) FROM {$pp} x JOIN {$ps} s ON s.id = x.photoshoot_id AND s.deleted_at IS NULL WHERE x.person_id = %d AND x.participation = 'individuel')",
            $personId,
            $personId,
            $personId
        ));
        if ($individual > 0) {
            return 'individuel';
        }
        $group = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT
               (SELECT COUNT(*) FROM {$ep} x JOIN {$e} ev ON ev.id = x.event_id AND ev.deleted_at IS NULL WHERE x.person_id = %d AND x.participation = 'gruppe')
             + (SELECT COUNT(*) FROM {$pp} x JOIN {$ps} s ON s.id = x.photoshoot_id AND s.deleted_at IS NULL WHERE x.person_id = %d AND x.participation = 'gruppe')",
            $personId,
            $personId
        ));
        return $group > 0 ? 'gruppe' : 'relateret';
    }

    /** Opdaterer status_cached og de cachede tal (begivenheder, billeder, første/seneste fotografering). */
    public static function refresh(int $personId): void
    {
        global $wpdb;
        $p = Db::t('persons');
        $override = $wpdb->get_var($wpdb->prepare("SELECT status_override FROM {$p} WHERE id = %d", $personId));
        $computed = self::computed($personId);
        $final = $override ?: $computed;

        $ep = Db::t('event_persons');
        $e = Db::t('events');
        $stats = $wpdb->get_row($wpdb->prepare(
            "SELECT COUNT(*) AS n, MIN(ev.sort_date) AS first_date, MAX(ev.sort_date) AS last_date
             FROM {$ep} x JOIN {$e} ev ON ev.id = x.event_id AND ev.deleted_at IS NULL
             WHERE x.person_id = %d AND x.participation IN ('individuel','gruppe')",
            $personId
        ), ARRAY_A) ?: ['n' => 0, 'first_date' => null, 'last_date' => null];
        $images = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM ' . Db::t('image_persons') . ' x JOIN ' . Db::t('images') . ' i ON i.id = x.image_id AND i.deleted_at IS NULL WHERE x.person_id = %d',
            $personId
        ));
        $wpdb->update($p, [
            'status_cached' => $final,
            'event_count' => (int) $stats['n'],
            'image_count' => $images,
            'first_photo_date' => $stats['first_date'],
            'last_photo_date' => $stats['last_date'],
        ], ['id' => $personId]);
        Db::check('Status kunne ikke opdateres');
    }
}
