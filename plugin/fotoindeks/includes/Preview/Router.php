<?php
declare(strict_types=1);

namespace Fotoindeks\Preview;

use Fotoindeks\Access\Access;
use Fotoindeks\Security\Capabilities;
use Fotoindeks\Support\Perspective;
use Fotoindeks\Support\Settings;

/**
 * Preview-sidernes adresser og adgangskontrol. Temaet får kun det færdige, filtrerede resultat via fotoindeks_view().
 *
 *  /                       arkiv (personer, liste eller galleri)
 *  /bands/, /begivenheder/, /motiver/ lister; /motiv/{slug}/ et motiv (genrefotos m.m.)
 *  /person/{slug}/ m.fl.   profiler
 *  /soeg/?q=               søgning
 *  /kontakt/, /login/, /logout/, /adgang/{token}, /adgang/mail/{token} (login-link fra mail)
 *  /fi-sitemap.xml         offentlige sider (kun når det er tilladt)
 *
 * Offentlig besøgende på en side kun for godkendte → login. Ikke-offentlig eller ukendt → 404 (samme svar).
 * Offentlig del slået fra → alt kræver login.
 */
final class Router
{
    public const VAR_VIEW = 'fi_view';
    public const VAR_SLUG = 'fi_slug';
    public const RULES_VERSION = 5;

    /** @var array<string,mixed>|null */
    private static ?array $current = null;

    public function register(): void
    {
        add_action('init', [self::class, 'addRewriteRules']);
        add_filter('query_vars', static function (array $vars): array {
            array_push($vars, self::VAR_VIEW, self::VAR_SLUG);
            return $vars;
        });
        add_action('template_redirect', [$this, 'route'], 1);
        add_filter('wp_sitemaps_enabled', '__return_false');
        add_filter('robots_txt', [$this, 'robots'], 20, 2);
        add_filter('redirect_canonical', static fn($redirect) => get_query_var(self::VAR_VIEW) ? false : $redirect);
        add_filter('document_title_parts', [$this, 'title']);
        add_filter('wp_robots', static fn(array $r): array => []); // vi sætter selv robots-headeren
        // Seneste login for brugere med egen kode (vises i administrationen).
        add_action('wp_login', static function (string $login, \WP_User $user): void {
            if (array_intersect(\Fotoindeks\Access\Groups::USER_ROLES, (array) $user->roles)) {
                update_user_meta($user->ID, 'fotoindeks_last_login', gmdate('Y-m-d H:i:s'));
            }
        }, 10, 2);
        remove_action('wp_head', 'rest_output_link_wp_head');
        remove_action('wp_head', 'wp_oembed_add_discovery_links');
        remove_action('template_redirect', 'rest_output_link_header', 11);
    }

    public static function addRewriteRules(): void
    {
        $v = self::VAR_VIEW;
        $s = self::VAR_SLUG;
        add_rewrite_rule('^person/([^/]+)/?$', "index.php?{$v}=person&{$s}=\$matches[1]", 'top');
        add_rewrite_rule('^band/([^/]+)/?$', "index.php?{$v}=band&{$s}=\$matches[1]", 'top');
        add_rewrite_rule('^begivenhed/([^/]+)/?$', "index.php?{$v}=begivenhed&{$s}=\$matches[1]", 'top');
        add_rewrite_rule('^motiv/([^/]+)/?$', "index.php?{$v}=motiv&{$s}=\$matches[1]", 'top');
        add_rewrite_rule('^adgang/mail/([A-Za-z0-9_-]{43})/?$', "index.php?{$v}=adgang_mail&{$s}=\$matches[1]", 'top');
        add_rewrite_rule('^adgang/([A-Za-z0-9_-]{43})/?$', "index.php?{$v}=adgang&{$s}=\$matches[1]", 'top');
        foreach (['bands', 'begivenheder', 'motiver', 'kontakt', 'login', 'logout', 'soeg'] as $page) {
            add_rewrite_rule('^' . $page . '/?$', "index.php?{$v}={$page}", 'top');
        }
        add_rewrite_rule('^fi-sitemap\.xml$', "index.php?{$v}=sitemap", 'top');
    }

    /** Den aktuelle preview-side (til temaet). */
    public static function current(): ?array
    {
        return self::$current;
    }

    public function route(): void
    {
        if (get_query_var(\Fotoindeks\Admin\AppShell::QUERY_VAR) || is_admin() || is_robots() || is_favicon() || is_feed() || is_embed()) {
            return;
        }
        // "Vis som …" fra administrationen.
        if (isset($_GET['fi_som']) && current_user_can(Capabilities::ADMIN)) {
            Access::setPreviewAs(sanitize_text_field(wp_unslash((string) $_GET['fi_som'])));
            wp_safe_redirect(remove_query_arg('fi_som'));
            exit;
        }
        $view = (string) get_query_var(self::VAR_VIEW);
        if ($view === '') {
            $view = (is_front_page() || is_home()) && !is_paged() && empty($_GET['p']) && empty($_GET['page_id']) && empty($_GET['attachment_id']) ? 'arkiv' : '404';
        }
        $slug = sanitize_title((string) get_query_var(self::VAR_SLUG));
        $p = Perspective::current(true);

        $this->securityHeaders();
        // Sider, der virker uden adgang.
        if ($view === 'login') {
            $this->login($p);
            return;
        }
        if ($view === 'logout') {
            if (wp_verify_nonce((string) ($_GET['n'] ?? ''), 'fi_logout')) {
                Access::logout();
            }
            wp_safe_redirect(home_url('/'));
            exit;
        }
        if ($view === 'adgang') {
            $token = (string) get_query_var(self::VAR_SLUG);
            $res = Access::useInvitation($token);
            if ($res === true) {
                wp_safe_redirect(home_url('/'));
                exit;
            }
            $this->render('adgang', ['message' => $res], $p, 403);
            return;
        }
        if ($view === 'adgang_mail') {
            // Linket bruges først, når man trykker på knappen – så mailprogrammers linkscannere ikke bruger det.
            $token = (string) get_query_var(self::VAR_SLUG);
            if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && wp_verify_nonce((string) ($_POST['_fi'] ?? ''), 'fi_mail_login')) {
                $res = Access::useEmailLogin($token);
                if ($res === true) {
                    wp_safe_redirect(home_url('/'));
                    exit;
                }
                $this->render('adgang', ['message' => $res], $p, 403);
                return;
            }
            $this->render('adgang', ['message' => null, 'confirm' => true, 'nonce' => wp_create_nonce('fi_mail_login'), 'action' => home_url('/adgang/mail/' . rawurlencode($token) . '/')], $p);
            return;
        }
        if ($view === 'sitemap') {
            $this->sitemap();
            return;
        }
        if ($p === 'none') {
            // Offentlig del slået fra: hele frontenden ligger bag login.
            wp_safe_redirect(add_query_arg('til', rawurlencode($this->path()), home_url('/login/')));
            exit;
        }

        $data = null;
        $status = 200;
        switch ($view) {
            case 'arkiv':
                $data = ['list' => Preview::persons($p, $this->filters()), 'bands' => ($_GET['visning'] ?? '') === 'galleri' ? Preview::bands($p, $this->filters()) : null];
                break;
            case 'bands':
                $data = Preview::bands($p, $this->filters());
                break;
            case 'begivenheder':
                $data = Preview::events($p, $this->filters());
                break;
            case 'motiver':
                $data = Preview::motifs($p, $this->filters());
                break;
            case 'soeg':
                $data = Preview::search((string) wp_unslash($_GET['q'] ?? ''), $p);
                break;
            case 'kontakt':
                $data = Preview::contact($p);
                if ($data === null) {
                    $view = '404';
                    $status = 404;
                }
                break;
            case 'person':
            case 'band':
            case 'begivenhed':
            case 'motiv':
                $fn = ['person' => 'person', 'band' => 'band', 'begivenhed' => 'event', 'motiv' => 'motif'][$view];
                $data = Preview::$fn($slug, $p);
                if ($data === null) {
                    // Findes siden for godkendte? Så login – ellers samme svar som en ukendt adresse.
                    if ($p === 'pub' && Preview::$fn($slug, 'gk') !== null) {
                        wp_safe_redirect(add_query_arg('til', rawurlencode($this->path()), home_url('/login/')));
                        exit;
                    }
                    $view = '404';
                    $status = 404;
                }
                break;
            default:
                $view = '404';
                $status = 404;
        }
        $this->render($view, $data, $p, $status, $slug);
    }

    /** @return array<string,string> */
    private function filters(): array
    {
        $f = [];
        foreach (['q', 'kategori' => 'category', 'aar' => 'year', 'bogstav' => 'letter', 'sort' => 'sort', 'side' => 'page', 'type' => 'type'] as $from => $to) {
            $from = is_int($from) ? $to : $from;
            if (isset($_GET[$from]) && $_GET[$from] !== '') {
                $f[$to] = sanitize_text_field(wp_unslash((string) $_GET[$from]));
            }
        }
        return $f;
    }

    private function path(): string
    {
        $uri = (string) wp_unslash($_SERVER['REQUEST_URI'] ?? '/');
        return '/' . ltrim((string) wp_parse_url($uri, PHP_URL_PATH), '/') . ((string) wp_parse_url($uri, PHP_URL_QUERY) !== '' ? '?' . wp_parse_url($uri, PHP_URL_QUERY) : '');
    }

    private function render(string $view, mixed $data, string $p, int $status = 200, string $slug = ''): void
    {
        $isAdmin = current_user_can(Capabilities::ADMIN);
        $indexable = $status === 200 && $p === 'pub' && !$isAdmin && Settings::get('public_indexing') && !in_array($view, ['login', 'adgang', 'soeg', '404'], true);
        status_header($status);
        header('X-Robots-Tag: ' . ($indexable ? 'index, follow' : 'noindex, nofollow'));
        // Sider set af godkendte, administratorer eller med en session må aldrig ligge i en delt cache.
        if ($p === 'pub' && !$isAdmin && !is_user_logged_in() && Access::session() === null) {
            header('Cache-Control: public, max-age=300');
        } else {
            nocache_headers();
            header('Cache-Control: private, no-store');
        }
        header('Vary: Cookie');
        self::$current = [
            'view' => $view, 'data' => $data, 'perspective' => $p, 'indexable' => $indexable, 'slug' => $slug,
            'session' => Access::session() !== null || current_user_can(Capabilities::PREVIEW) || $isAdmin,
            'admin' => $isAdmin ? ['as' => $this->asLabel(), 'hidden' => Preview::hidden($view, $slug, $p), 'invitations' => array_values(array_filter(Access::invitations(), static fn(array $i): bool => $i['state'] === 'aktiv')), 'groups' => array_map(static fn(array $g): array => ['uid' => $g['uid'], 'name' => $g['name']], \Fotoindeks\Access\Groups::all())] : null,
            'logout' => wp_nonce_url(home_url('/logout/'), 'fi_logout', 'n'),
            'system_name' => (string) Settings::get('system_name'),
            'contact' => Preview::contact($p),
            'intro' => (string) Settings::get('preview_intro'),
            'motifs' => Preview::hasMotifs($p),
        ];
    }

    private function asLabel(): string
    {
        $v = (string) wp_unslash($_COOKIE[Access::AS_COOKIE] ?? '');
        return $v === '' ? 'gk' : $v;
    }

    private function login(string $p): void
    {
        $error = null;
        $notice = null;
        $method = sanitize_key((string) ($_POST['metode'] ?? 'kode'));
        $til = $this->safeTarget((string) wp_unslash($_REQUEST['til'] ?? '/'));
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            if (!wp_verify_nonce((string) ($_POST['_fi'] ?? ''), 'fi_login')) {
                $error = 'Siden var udløbet. Prøv igen.';
            } elseif ($method === 'mail') {
                $notice = Access::requestEmailLogin((string) wp_unslash($_POST['mail'] ?? ''));
            } else {
                $res = $method === 'bruger'
                    ? Access::loginAsUser((string) wp_unslash($_POST['bruger'] ?? ''), (string) wp_unslash($_POST['brugerkode'] ?? ''))
                    : Access::loginWithPassword((string) wp_unslash($_POST['adgangskode'] ?? ''));
                if ($res === true) {
                    wp_safe_redirect(home_url($til));
                    exit;
                }
                $error = $res;
            }
        }
        $this->render('login', [
            'error' => $error, 'notice' => $notice, 'method' => $method, 'til' => $til,
            'password' => Access::passwordLoginAvailable(),
            'invitations' => (bool) Settings::get('access_invitations'),
            'users' => (bool) Settings::get('access_preview_role') || get_users(['role' => \Fotoindeks\Security\Capabilities::STAFF_ROLE, 'number' => 1, 'fields' => 'ID']) !== [],
            'mail' => Access::emailLoginAvailable(),
            'nonce' => wp_create_nonce('fi_login'),
            'public' => (bool) Settings::get('public_part_enabled'),
        ], $p, $error ? 401 : 200);
    }

    /** Kun stier på samme websted (ingen åben omdirigering). */
    private function safeTarget(string $t): string
    {
        $t = rawurldecode($t);
        if ($t === '' || !str_starts_with($t, '/') || str_starts_with($t, '//') || str_contains($t, '\\') || preg_match('#^/(login|logout|adgang)#', $t)) {
            return '/';
        }
        return $t;
    }

    private function sitemap(): void
    {
        if (!Settings::get('public_part_enabled') || !Settings::get('public_indexing')) {
            status_header(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Ikke fundet';
            exit;
        }
        header('Content-Type: application/xml; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach (Preview::sitemapUrls() as $u) {
            echo '  <url><loc>' . esc_url($u) . "</loc></url>\n";
        }
        echo "</urlset>\n";
        exit;
    }

    public function robots(string $output, bool $public): string
    {
        $lines = ['User-agent: *'];
        if (!Settings::get('public_part_enabled') || !Settings::get('public_indexing') || !$public) {
            $lines[] = 'Disallow: /';
        } else {
            foreach (['/admin/', '/login/', '/logout/', '/adgang/', '/soeg/', '/wp-admin/', '/wp-json/'] as $d) {
                $lines[] = 'Disallow: ' . $d;
            }
            $lines[] = 'Sitemap: ' . home_url('/fi-sitemap.xml');
        }
        return implode("\n", $lines) . "\n";
    }

    public function title(array $parts): array
    {
        $c = self::$current;
        if ($c === null) {
            return $parts;
        }
        $titles = ['arkiv' => 'Arkiv', 'bands' => 'Bands', 'begivenheder' => 'Begivenheder', 'motiver' => 'Motiver', 'kontakt' => 'Kontakt', 'login' => 'Log ind', 'soeg' => 'Søgning', '404' => 'Ikke fundet', 'adgang' => 'Adgang'];
        $parts['title'] = is_array($c['data']) && isset($c['data']['name']) ? (string) $c['data']['name'] : ($titles[$c['view']] ?? $parts['title'] ?? '');
        $parts['site'] = $c['system_name'];
        unset($parts['tagline']);
        return $parts;
    }

    private function securityHeaders(): void
    {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; font-src 'self'; form-action 'self'; frame-ancestors 'self'; base-uri 'self'");
    }
}
