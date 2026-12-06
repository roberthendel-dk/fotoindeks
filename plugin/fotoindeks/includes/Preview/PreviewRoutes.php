<?php
declare(strict_types=1);

namespace Fotoindeks\Preview;

use Fotoindeks\Support\Perspective;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Preview-API'et: fotoindeks/v1/preview/* – samme data som temaet, kun læsning, kun whitelistede felter.
 * Perspektivet afgøres af preview-sessionen (cookie) eller rollen Preview; ellers offentlig besøgende.
 * Uden adgang (offentlig del slået fra og ingen session) svares 401.
 */
final class PreviewRoutes
{
    public const NS = 'fotoindeks/v1';

    public static function register(): void
    {
        $r = static function (string $path, callable $cb): void {
            register_rest_route(self::NS, '/preview' . $path, [
                'methods' => 'GET',
                'permission_callback' => static fn() => Perspective::current(true) !== 'none' ? true : new WP_Error('fotoindeks_login', 'Log ind for at se siden.', ['status' => 401]),
                'callback' => static function (WP_REST_Request $q) use ($cb) {
                    $p = Perspective::current(true);
                    $data = $cb($q, $p);
                    if ($data === null) {
                        return new WP_Error('fotoindeks_not_found', 'Ikke fundet.', ['status' => 404]);
                    }
                    $res = new WP_REST_Response(Preview::whitelist($data + ['perspective' => $p === 'gk' ? 'godkendt' : (Perspective::groupId($p) !== null ? 'gruppe' : 'offentlig')]));
                    $res->header('Cache-Control', 'private, no-store');
                    $res->header('X-Robots-Tag', 'noindex');
                    return $res;
                },
            ]);
        };
        $slug = '/(?P<slug>[a-z0-9-]{1,190})';
        $r('/archive', static fn(WP_REST_Request $q, string $p): array => Preview::persons($p, self::filters($q)));
        $r('/bands', static fn(WP_REST_Request $q, string $p): array => Preview::bands($p, self::filters($q)));
        $r('/events', static fn(WP_REST_Request $q, string $p): array => Preview::events($p, self::filters($q)));
        $r('/motifs', static fn(WP_REST_Request $q, string $p): array => Preview::motifs($p, self::filters($q)));
        $r('/motif' . $slug, static fn(WP_REST_Request $q, string $p): ?array => Preview::motif((string) $q['slug'], $p));
        $r('/person' . $slug, static fn(WP_REST_Request $q, string $p): ?array => Preview::person((string) $q['slug'], $p));
        $r('/band' . $slug, static fn(WP_REST_Request $q, string $p): ?array => Preview::band((string) $q['slug'], $p));
        $r('/event' . $slug, static fn(WP_REST_Request $q, string $p): ?array => Preview::event((string) $q['slug'], $p));
        $r('/search', static fn(WP_REST_Request $q, string $p): array => Preview::search((string) $q->get_param('q'), $p));
        $r('/contact', static fn(WP_REST_Request $q, string $p): ?array => ($c = Preview::contact($p)) === null ? null : ['contact' => $c]);
    }

    /** @return array<string,string> */
    private static function filters(WP_REST_Request $q): array
    {
        $f = [];
        foreach (['q', 'category', 'year', 'letter', 'sort', 'page', 'type'] as $k) {
            $v = $q->get_param($k);
            if ($v !== null && $v !== '') {
                $f[$k] = sanitize_text_field((string) $v);
            }
        }
        return $f;
    }
}
