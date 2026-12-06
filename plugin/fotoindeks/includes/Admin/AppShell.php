<?php
declare(strict_types=1);

namespace Fotoindeks\Admin;

use Fotoindeks\Security\Capabilities;
use Fotoindeks\Support\Settings;

/**
 * Leverer admin-appen på /admin (fuld skærm, uden WordPress' egen menu).
 * Rettigheden tjekkes på serveren, før noget sendes. Ikke-indloggede sendes til WordPress-login.
 */
final class AppShell
{
    public const QUERY_VAR = 'fotoindeks_admin';

    public function register(): void
    {
        add_action('init', [self::class, 'addRewriteRules']);
        add_filter('query_vars', static function (array $vars): array {
            $vars[] = self::QUERY_VAR;
            return $vars;
        });
        add_action('template_redirect', [$this, 'maybeRender'], 0);
        add_filter('login_redirect', [$this, 'loginRedirect'], 10, 3);
    }

    public static function addRewriteRules(): void
    {
        add_rewrite_rule('^admin/?$', 'index.php?' . self::QUERY_VAR . '=1', 'top');
        add_rewrite_rule('^admin/(.+)$', 'index.php?' . self::QUERY_VAR . '=1', 'top');
    }

    public static function url(string $path = ''): string
    {
        return home_url('/admin/' . ltrim($path, '/'));
    }

    /** Efter login: Fotoindeks-administratorer lander i appen, hvis de ikke bad om en bestemt side. */
    public function loginRedirect(string $redirect, string $requested, $user): string
    {
        if ($user instanceof \WP_User && ($user->has_cap(Capabilities::ADMIN) || $user->has_cap(Capabilities::ACCESS)) && ($requested === '' || str_ends_with($requested, '/wp-admin/'))) {
            return self::url();
        }
        return $redirect;
    }

    public function maybeRender(): void
    {
        if (!get_query_var(self::QUERY_VAR)) {
            return;
        }
        nocache_headers();
        header('X-Robots-Tag: noindex, nofollow');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: same-origin');
        header('X-Content-Type-Options: nosniff');

        if (!is_user_logged_in()) {
            $requested = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(home_url(wp_unslash((string) $_SERVER['REQUEST_URI']))) : self::url();
            wp_safe_redirect(wp_login_url($requested));
            exit;
        }
        if (!Capabilities::canAccess()) {
            status_header(403);
            header('Content-Type: text/html; charset=utf-8');
            echo '<!DOCTYPE html><html lang="da"><meta charset="utf-8"><title>Ingen adgang</title><body style="font-family:system-ui;padding:40px"><h1>Ingen adgang</h1><p>Din bruger har ikke adgang til Fotoindeks-administrationen.</p><p><a href="' . esc_url(wp_logout_url(self::url())) . '">Log ud</a></p></body></html>';
            exit;
        }

        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self'; connect-src 'self'; frame-ancestors 'self'; base-uri 'self'; form-action 'self'");
        header('Content-Type: text/html; charset=utf-8');
        status_header(200);

        $user = wp_get_current_user();
        $config = [
            'restRoot' => esc_url_raw(rest_url('fotoindeks/v1/admin')),
            'nonce' => wp_create_nonce('wp_rest'),
            'base' => wp_make_link_relative(self::url()),
            'user' => ['name' => $user->display_name, 'admin' => Capabilities::canAdmin()],
            'rights' => Capabilities::rights(),
            'logoutUrl' => wp_logout_url(home_url('/')),
            'wpAdminUrl' => admin_url(),
            'systemName' => (string) Settings::get('system_name'),
            'defaultVisibility' => Settings::defaultVisibility(),
            'version' => FOTOINDEKS_VERSION,
            'downloadUrl' => esc_url_raw(\Fotoindeks\Tools\Downloads::url()),
            'downloadNonce' => wp_create_nonce(\Fotoindeks\Tools\Downloads::ACTION),
        ];
        $asset = static fn(string $file): string => esc_url(FOTOINDEKS_URL . 'assets/admin/' . $file . '?v=' . rawurlencode(FOTOINDEKS_VERSION . '-' . (string) @filemtime(FOTOINDEKS_DIR . 'assets/admin/' . $file)));
        ?><!DOCTYPE html>
<html lang="da">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html((string) Settings::get('system_name')); ?> – administration</title>
<link rel="stylesheet" href="<?php echo $asset('app.css'); ?>">
<script type="application/json" id="fi-config"><?php echo wp_json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?></script>
<script type="module" src="<?php echo $asset('main.js'); ?>"></script>
</head>
<body>
<div id="app" class="app" aria-busy="true"><noscript>Fotoindeks kræver JavaScript.</noscript></div>
</body>
</html><?php
        exit;
    }
}
