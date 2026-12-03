<?php
declare(strict_types=1);

namespace Fotoindeks\Security;

use Fotoindeks\Database\Migrator;
use Fotoindeks\Support\Settings;

/**
 * Begrænser loginforsøg på WordPress-login: efter N mislykkede forsøg pr. IP+brugernavn låses i M minutter.
 * Nøglen gemmes som SHA-256, så hverken IP-adresse eller brugernavn står i klartekst.
 */
final class LoginLimiter
{
    public function register(): void
    {
        add_filter('authenticate', [$this, 'blockIfLocked'], 30, 2);
        add_action('wp_login_failed', [$this, 'recordFailure']);
        add_action('wp_login', [$this, 'recordSuccess']);
    }

    public static function key(string $username, string $scope = 'wp_login'): string
    {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
        return hash('sha256', $scope . '|' . $ip . '|' . mb_strtolower(trim($username)) . '|' . wp_salt('auth'));
    }

    public static function isLocked(string $key, string $scope = 'wp_login'): bool
    {
        global $wpdb;
        $p = Migrator::prefix();
        $minutes = (int) Settings::get('login_lock_minutes');
        $max = (int) Settings::get('login_max_attempts');
        $since = gmdate('Y-m-d H:i:s', time() - $minutes * 60);
        $lastSuccess = $wpdb->get_var($wpdb->prepare(
            "SELECT MAX(attempted_at) FROM {$p}login_attempts WHERE key_hash = %s AND scope = %s AND success = 1",
            $key,
            $scope
        ));
        $from = ($lastSuccess && $lastSuccess > $since) ? $lastSuccess : $since;
        $failures = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$p}login_attempts WHERE key_hash = %s AND scope = %s AND success = 0 AND attempted_at > %s",
            $key,
            $scope,
            $from
        ));
        return $failures >= $max;
    }

    public static function record(string $key, bool $success, string $scope = 'wp_login'): void
    {
        global $wpdb;
        $p = Migrator::prefix();
        $wpdb->insert("{$p}login_attempts", [
            'key_hash' => $key,
            'scope' => $scope,
            'success' => $success ? 1 : 0,
            'attempted_at' => gmdate('Y-m-d H:i:s'),
        ]);
        // Ryd gamle forsøg (over et døgn) løbende.
        if (wp_rand(1, 50) === 1) {
            $wpdb->query($wpdb->prepare("DELETE FROM {$p}login_attempts WHERE attempted_at < %s", gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS)));
        }
    }

    /** @param mixed $user */
    public function blockIfLocked($user, $username)
    {
        if (!is_string($username) || $username === '') {
            return $user;
        }
        if (self::isLocked(self::key($username))) {
            $minutes = (int) Settings::get('login_lock_minutes');
            return new \WP_Error('fotoindeks_locked', sprintf('For mange mislykkede forsøg. Prøv igen om %d minutter.', $minutes));
        }
        return $user;
    }

    public function recordFailure(string $username): void
    {
        self::record(self::key($username), false);
    }

    public function recordSuccess(string $username): void
    {
        self::record(self::key($username), true);
    }
}
