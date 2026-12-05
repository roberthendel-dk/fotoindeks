<?php
declare(strict_types=1);

namespace Fotoindeks\Tools;

use Fotoindeks\Database\Db;
use Fotoindeks\Database\Migrator;
use Fotoindeks\Media\Storage;
use Fotoindeks\Support\Settings;

/**
 * Systemtjek: kontrollerer på den rigtige server (Simply.com) det, der ikke kan testes i udviklingsmiljøet –
 * PHP og MySQL, dansk sortering, FULLTEXT ngram, fremmednøgler, https, at billedmappen er lukket,
 * billedbehandling, grænser, cron og backup. Hvert punkt: ok, advarsel eller fejl, med et råd.
 */
final class SystemCheck
{
    /** @return array{checks:list<array<string,string>>,summary:array<string,int>,checked_at:string} */
    public static function run(): array
    {
        global $wpdb;
        $c = [];
        $add = static function (string $group, string $label, string $status, string $value, string $advice = '') use (&$c): void {
            $c[] = ['group' => $group, 'label' => $label, 'status' => $status, 'value' => $value, 'advice' => $advice];
        };

        // ---- Server
        $add('Server', 'PHP-version', version_compare(PHP_VERSION, '8.2', '>=') ? 'ok' : 'fejl', PHP_VERSION, 'Kræver PHP 8.2 eller nyere. Vælg version i Simply.com\'s kontrolpanel.');
        global $wp_version;
        $add('Server', 'WordPress-version', version_compare((string) $wp_version, '6.8', '>=') ? 'ok' : 'advarsel', (string) $wp_version, 'Opdatér WordPress til 6.8 eller nyere.');
        $https = str_starts_with(home_url('/'), 'https://');
        $add('Server', 'https', $https && (is_ssl() || PHP_SAPI === 'cli' || wp_doing_cron()) ? 'ok' : ($https ? 'advarsel' : 'fejl'), $https ? home_url('/') : home_url('/'), 'Slå SSL til hos Simply.com, og sæt WordPress-adressen og webstedsadressen til https:// under Indstillinger → Generelt. Uden https sendes login og cookies ukrypteret.');
        foreach (['intl' => 'dansk sortering og bogstaver uden accenter (der bruges en reserve uden)', 'zip' => 'Excel-eksport og backup med billeder', 'mbstring' => 'tekstbehandling', 'gd' => 'billedskalering (eller imagick)'] as $ext => $why) {
            $ok = extension_loaded($ext) || ($ext === 'gd' && extension_loaded('imagick'));
            $add('Server', 'PHP-udvidelse ' . $ext, $ok ? 'ok' : ($ext === 'mbstring' || $ext === 'gd' ? 'fejl' : 'advarsel'), $ok ? 'findes' : 'mangler', 'Bruges til ' . $why . '.');
        }
        $editor = _wp_image_editor_choose(['mime_type' => 'image/webp']);
        $add('Server', 'Billedbehandling (WebP)', $editor ? 'ok' : 'advarsel', $editor ? preg_replace('/^WP_Image_Editor_/', '', (string) $editor) : 'ingen', 'Uden WebP-understøttelse kan WebP-billeder ikke skaleres. JPEG og PNG virker stadig.');
        $bytes = static fn(string $v): int => (int) wp_convert_hr_to_bytes($v);
        $up = min($bytes((string) ini_get('upload_max_filesize')), $bytes((string) ini_get('post_max_size')));
        $add('Server', 'Største upload', $up >= 10 * MB_IN_BYTES ? 'ok' : 'advarsel', size_format($up), 'Mindst 10 MB anbefales til billeder og backupfiler. Kan hæves i PHP-indstillingerne hos Simply.com.');
        $mem = $bytes((string) ini_get('memory_limit'));
        $add('Server', 'Hukommelse til PHP', $mem < 0 || $mem >= 256 * MB_IN_BYTES ? 'ok' : 'advarsel', (string) ini_get('memory_limit'), '256 MB anbefales til skalering af store billeder og backup.');
        $time = (int) ini_get('max_execution_time');
        $add('Server', 'Maks. kørselstid', $time === 0 || $time >= 60 ? 'ok' : 'advarsel', $time === 0 ? 'ubegrænset' : $time . ' sek.', 'Mindst 60 sekunder anbefales til masseredigering, import og backup med billeder.');
        $display = (bool) ini_get('display_errors') || (defined('WP_DEBUG_DISPLAY') && WP_DEBUG_DISPLAY && defined('WP_DEBUG') && WP_DEBUG);
        $add('Server', 'Fejlmeddelelser skjult for besøgende', $display ? 'advarsel' : 'ok', $display ? 'vises' : 'skjult', 'Sæt define(\'WP_DEBUG_DISPLAY\', false); i wp-config.php, så fejl ikke vises på siden.');

        // ---- Database
        $mysql = Db::isMysql();
        $ver = (string) $wpdb->get_var('SELECT VERSION()');
        $add('Database', 'Databaseserver', $mysql ? (version_compare(preg_replace('/[^0-9.].*$/', '', $ver) ?: '0', '8.0', '>=') && !str_contains(strtolower($ver), 'mariadb') ? 'ok' : 'advarsel') : 'advarsel',
            $mysql ? 'MySQL ' . $ver : 'SQLite (udviklingsmiljø)', 'Kræver MySQL 8.0. MariaDB mangler den danske sortering utf8mb4_da_0900_ai_ci og ngram-søgning.');
        $add('Database', 'Databaseversion (migrationer)', Migrator::isPending() ? 'fejl' : 'ok', (string) Migrator::current(), 'Migrationerne kører automatisk ved næste sidevisning. Står den stadig her, så se fejlloggen.');
        if ($mysql) {
            $coll = $wpdb->get_var("SHOW COLLATION LIKE 'utf8mb4_da_0900_ai_ci'");
            $add('Database', 'Dansk sortering (utf8mb4_da_0900_ai_ci)', $coll ? 'ok' : 'fejl', $coll ? 'findes' : 'mangler', 'Kræver MySQL 8.0.');
            $engines = $wpdb->get_col($wpdb->prepare('SELECT DISTINCT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE %s', $wpdb->esc_like(Db::t('')) . '%')) ?: [];
            $add('Database', 'Tabeltype', $engines === ['InnoDB'] ? 'ok' : 'fejl', implode(', ', $engines) ?: 'ingen', 'Alle tabeller skal være InnoDB (transaktioner og låsning ved billedgrænsen).');
            $fk = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_TYPE = 'FOREIGN KEY' AND TABLE_NAME LIKE %s", $wpdb->esc_like(Db::t('')) . '%'));
            $add('Database', 'Fremmednøgler', $fk >= 40 ? 'ok' : 'advarsel', (string) $fk, 'Fremmednøglerne beskytter relationerne. Færre end forventet kan betyde, at en migration ikke kørte helt.');
            $ft = $wpdb->get_row($wpdb->prepare('SHOW INDEX FROM ' . Db::t('search_index') . ' WHERE Key_name = %s', 'ft_all'), ARRAY_A);
            $add('Database', 'Søgeindeks (FULLTEXT ngram)', $ft ? 'ok' : 'advarsel', $ft ? 'findes' : 'mangler', 'Uden indekset bruges en langsommere søgning. Kør Værktøjer → Systemtjek igen efter opdatering, eller kontakt udvikleren.');
        }
        $tables = count($wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like(Db::t('')) . '%')) ?: []);
        $add('Database', 'Fotoindeks-tabeller', $tables >= 45 ? 'ok' : 'fejl', (string) $tables, 'Der skal være 45 tabeller. Deaktivér og aktivér pluginet for at køre migrationerne.');
        $t0 = microtime(true);
        $wpdb->get_var('SELECT COUNT(*) FROM ' . Db::t('search_index') . ' WHERE name LIKE \'%a%\'');
        $ms = (int) round((microtime(true) - $t0) * 1000);
        $add('Database', 'Svartid (søgeindeks)', $ms < 300 ? 'ok' : 'advarsel', $ms . ' ms', 'Langsom database. Kontakt Simply.com, hvis det fortsætter.');

        // ---- Sikkerhed
        $dir = Storage::dir();
        $ht = is_file($dir . '/.htaccess') && str_contains((string) file_get_contents($dir . '/.htaccess'), 'Require all denied');
        $add('Sikkerhed', 'Billedmappen har .htaccess', $ht ? 'ok' : 'fejl', $ht ? 'ja' : 'nej', 'Åbn Værktøjer → Systemtjek igen; filen genskabes automatisk. Ellers kontakt udvikleren.');
        $closed = self::uploadsClosed();
        $add('Sikkerhed', 'Billedfiler kan ikke hentes direkte', $closed['status'], $closed['value'], 'Serveren skal svare 403 på billedfilernes adresse. Svarer den 200, læser Apache ikke .htaccess: bed Simply.com slå AllowOverride til for mappen, eller kontakt udvikleren.');
        $add('Sikkerhed', 'Loginbegrænsning', 'ok', sprintf('%d forsøg, %d min. lås', (int) Settings::get('login_max_attempts'), (int) Settings::get('login_lock_minutes')), '');
        $add('Sikkerhed', 'XML-RPC slået fra', apply_filters('xmlrpc_enabled', true) ? 'advarsel' : 'ok', apply_filters('xmlrpc_enabled', true) ? 'aktiv' : 'fra', 'Fotoindeks slår XML-RPC fra; et andet plugin har slået det til igen.');
        $admins = count(get_users(['role__in' => ['administrator', 'fotoindeks_administrator'], 'fields' => 'ID']));
        $add('Sikkerhed', 'Administratorer', $admins <= 3 ? 'ok' : 'advarsel', (string) $admins, 'Hold antallet af administratorer lavt. Billedredaktører kan få rollen Fotoindeks-administrator i stedet for WordPress-administrator.');
        $keys = defined('AUTH_KEY') && AUTH_KEY !== '' && !str_contains((string) AUTH_KEY, 'put your unique phrase');
        $add('Sikkerhed', 'Sikkerhedsnøgler i wp-config.php', $keys ? 'ok' : 'fejl', $keys ? 'sat' : 'mangler', 'Generér nye nøgler på https://api.wordpress.org/secret-key/1.1/salt/ og indsæt dem i wp-config.php.');

        // ---- Drift
        $perma = (string) get_option('permalink_structure') !== '';
        $add('Drift', 'Pæne adresser (permalinks)', $perma ? 'ok' : 'fejl', $perma ? (string) get_option('permalink_structure') : 'standard (?p=)', 'Vælg fx "Indlægsnavn" under Indstillinger → Permalinks og tryk Gem. Ellers virker /admin og billedadresserne ikke.');
        $theme = get_stylesheet();
        $add('Drift', 'Tema', $theme === 'fotoindeks-tema' ? 'ok' : 'advarsel', $theme, 'Aktivér Fotoindeks-tema, hvis preview-siderne skal vises.');
        $next = wp_next_scheduled(Maintenance::HOOK);
        $cronOff = defined('DISABLE_WP_CRON') && DISABLE_WP_CRON;
        $add('Drift', 'Daglig oprydning (cron)', $next ? 'ok' : 'fejl', $next ? 'næste ' . wp_date('j. M H:i', $next) . ($cronOff ? ' (server-cron)' : ' (WP-Cron)') : 'ikke planlagt', 'Deaktivér og aktivér pluginet. Se deploymentvejledningen om at køre wp-cron.php fra Simply.com\'s cron.');
        $last = get_option('fotoindeks_last_maintenance');
        if ($next && is_array($last) && strtotime($last['at'] . ' UTC') < time() - 3 * DAY_IN_SECONDS) {
            $add('Drift', 'Oprydningen har kørt', 'advarsel', 'senest ' . $last['at'], 'WP-Cron kører kun, når siden får besøg. Opsæt en cron-job hos Simply.com (se deploymentvejledningen).');
        }
        $lastBackup = $wpdb->get_var('SELECT MAX(created_at) FROM ' . Db::t('audit_log') . " WHERE action = 'backup'");
        $age = $lastBackup ? (int) floor((time() - strtotime($lastBackup . ' UTC')) / DAY_IN_SECONDS) : null;
        $add('Drift', 'Seneste backup hentet', $age === null ? 'advarsel' : ($age <= 31 ? 'ok' : 'advarsel'), $age === null ? 'aldrig' : ($age === 0 ? 'i dag' : $age . ' dage siden'), 'Hent en backup under Værktøjer → Eksport og backup mindst én gang om måneden (revisionsloggen husker 24 måneder).');
        $mailer = has_action('phpmailer_init') || defined('SMTP_HOST');
        $add('Drift', 'Afsendelse af invitationer (mail)', $mailer ? 'ok' : 'advarsel', $mailer ? 'SMTP sat op' : 'standard (PHP mail)', 'Simply.com kan sende med PHP mail, men SMTP giver færre mails i spam. Se deploymentvejledningen.');
        $add('Drift', 'Offentlig del', 'info', Settings::get('public_part_enabled') ? 'slået til' : 'slået fra (alt bag login)', '');

        $summary = ['ok' => 0, 'advarsel' => 0, 'fejl' => 0, 'info' => 0];
        foreach ($c as $x) {
            $summary[$x['status']]++;
        }
        return ['checks' => $c, 'summary' => $summary, 'checked_at' => Db::now()];
    }

    /** Henter en billedfil direkte via webserveren. 403/401/404 er godt; 200 betyder, at .htaccess ikke virker. */
    private static function uploadsClosed(): array
    {
        global $wpdb;
        $file = (string) $wpdb->get_var("SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value LIKE 'fotoindeks/%' LIMIT 1");
        $url = $file !== '' ? wp_get_upload_dir()['baseurl'] . '/' . $file : wp_get_upload_dir()['baseurl'] . '/' . Storage::SUBDIR . '/.htaccess';
        $r = wp_remote_get($url, ['timeout' => 8, 'redirection' => 0, 'sslverify' => false]);
        if (is_wp_error($r)) {
            return ['status' => 'advarsel', 'value' => 'kunne ikke tjekkes (' . $r->get_error_message() . ')'];
        }
        $code = (int) wp_remote_retrieve_response_code($r);
        return ['status' => in_array($code, [401, 403, 404], true) ? 'ok' : 'fejl', 'value' => 'svar ' . $code];
    }
}
