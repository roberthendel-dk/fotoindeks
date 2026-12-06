<?php
declare(strict_types=1);

namespace Fotoindeks\Tools;

use Fotoindeks\Database\Db;

/**
 * Daglig oprydning (WP-Cron): revisionslog ældre end 24 måneder, udløbne sessioner,
 * gamle loginforsøg og importer, der aldrig blev afsluttet.
 */
final class Maintenance
{
    public const HOOK = 'fotoindeks_daily';

    public function register(): void
    {
        add_action(self::HOOK, [self::class, 'run']);
        if (!wp_next_scheduled(self::HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::HOOK);
        }
    }

    public static function unschedule(): void
    {
        wp_clear_scheduled_hook(self::HOOK);
    }

    /** @return array<string,int> antal fjernede rækker pr. område */
    public static function run(): array
    {
        global $wpdb;
        $ago = static fn(string $interval): string => gmdate('Y-m-d H:i:s', strtotime('-' . $interval));
        $out = [];
        $out['audit_log'] = (int) $wpdb->query($wpdb->prepare('DELETE FROM ' . Db::t('audit_log') . ' WHERE created_at < %s', $ago('24 months')));
        $out['preview_sessions'] = (int) $wpdb->query($wpdb->prepare('DELETE FROM ' . Db::t('preview_sessions') . ' WHERE expires_at < %s', Db::now()));
        $out['email_logins'] = (int) $wpdb->query($wpdb->prepare('DELETE FROM ' . Db::t('email_logins') . ' WHERE expires_at < %s', $ago('1 day')));
        $out['login_attempts'] = (int) $wpdb->query($wpdb->prepare('DELETE FROM ' . Db::t('login_attempts') . ' WHERE attempted_at < %s', $ago('30 days')));
        $out['import_history'] = (int) $wpdb->query($wpdb->prepare('UPDATE ' . Db::t('import_history') . " SET status = 'annulleret', finished_at = %s WHERE status IN ('i_gang','forhaandsvisning') AND created_at < %s", Db::now(), $ago('2 days')));
        update_option('fotoindeks_last_maintenance', ['at' => Db::now(), 'result' => $out], false);
        return $out;
    }
}
