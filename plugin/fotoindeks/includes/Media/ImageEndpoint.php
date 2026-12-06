<?php
declare(strict_types=1);

namespace Fotoindeks\Media;

use Fotoindeks\Database\Db;
use Fotoindeks\Domain\Participation;
use Fotoindeks\Support\Perspective;

/**
 * /fi-billede/{uid}/{størrelse} – den eneste vej til Fotoindeks-billedfiler.
 * Tjekker billedets effektive synlighed (billede, fotografering og begivenhed) mod den besøgendes perspektiv.
 * Et billede, man ikke må se, giver samme svar som et, der ikke findes (404).
 */
final class ImageEndpoint
{
    public const VAR_UID = 'fi_billede';
    public const VAR_SIZE = 'fi_str';
    public const RULES_VERSION = 2;

    public function register(): void
    {
        add_action('init', [self::class, 'addRewriteRules']);
        add_filter('query_vars', static function (array $vars): array {
            $vars[] = self::VAR_UID;
            $vars[] = self::VAR_SIZE;
            return $vars;
        });
        add_action('parse_request', [$this, 'maybeServe'], 0);
    }

    public static function addRewriteRules(): void
    {
        add_rewrite_rule('^fi-billede/([0-9A-HJKMNP-TV-Z]{26})/(lille|mellem|stor|fuld)/?$', 'index.php?' . self::VAR_UID . '=$matches[1]&' . self::VAR_SIZE . '=$matches[2]', 'top');
    }

    public static function url(string $uid, string $size = 'lille'): string
    {
        return home_url('/fi-billede/' . $uid . '/' . $size);
    }

    /**
     * Den effektive synlighed for et billede, eller null hvis det ikke må vises for nogen (papirkurv).
     * @return array{visibility:string,deleted:bool,attachment:int}|null
     */
    public static function lookup(string $uid): ?array
    {
        global $wpdb;
        $r = $wpdb->get_row($wpdb->prepare(
            'SELECT i.attachment_id, i.visibility, i.deleted_at, e.visibility AS evis, e.deleted_at AS edel, s.visibility AS svis, s.deleted_at AS sdel, i.event_id, i.photoshoot_id
             FROM ' . Db::t('images') . ' i LEFT JOIN ' . Db::t('events') . ' e ON e.id = i.event_id LEFT JOIN ' . Db::t('photoshoots') . ' s ON s.id = i.photoshoot_id WHERE i.uid = %s',
            $uid
        ), ARRAY_A);
        if (!$r) {
            return null;
        }
        $deleted = $r['deleted_at'] !== null || ($r['event_id'] !== null && $r['edel'] !== null) || ($r['photoshoot_id'] !== null && $r['sdel'] !== null);
        return [
            'visibility' => Participation::effective($r['visibility'], $r['event_id'] !== null ? $r['evis'] : null, $r['photoshoot_id'] !== null ? $r['svis'] : null),
            'deleted' => $deleted,
            'attachment' => (int) $r['attachment_id'],
        ];
    }

    public function maybeServe(\WP $wp): void
    {
        $uid = $wp->query_vars[self::VAR_UID] ?? '';
        if ($uid === '') {
            return;
        }
        $size = (string) ($wp->query_vars[self::VAR_SIZE] ?? 'lille');
        $perspective = Perspective::current();
        $img = self::lookup((string) $uid);
        $allowed = $img !== null && ($perspective === 'admin' || (!$img['deleted'] && (Perspective::allows($perspective, $img['visibility'])
            // Adgangsgruppe: "Kun godkendte" kun, hvis billedet er delt med gruppen (via begivenhed, person eller band).
            || (Perspective::groupId($perspective) !== null && \Fotoindeks\Preview\Preview::imageVisible((string) $uid, $perspective)))));
        $path = $allowed ? Storage::path($img['attachment'], $size) : null;

        header('X-Content-Type-Options: nosniff');
        header('X-Robots-Tag: ' . ($allowed && $img['visibility'] === 'offentlig' && $perspective !== 'admin' ? 'all' : 'noindex'));
        if ($path === null) {
            status_header(404);
            header('Cache-Control: no-store');
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Ikke fundet';
            exit;
        }
        $public = $img['visibility'] === 'offentlig' && !$img['deleted'];
        $etag = '"' . md5($uid . '|' . $size . '|' . filemtime($path) . '|' . filesize($path) . '|' . ($public ? 'p' : 'x')) . '"';
        header('ETag: ' . $etag);
        header('Cache-Control: ' . ($public ? 'public, max-age=86400' : 'private, max-age=3600'));
        if (!$public) {
            header('Vary: Cookie');
        }
        if (trim(wp_unslash((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''))) === $etag) { // WordPress har tilføjet skråstreger
            status_header(304);
            exit;
        }
        $mime = wp_check_filetype($path, Storage::MIMES)['type'] ?: 'application/octet-stream';
        status_header(200);
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: inline; filename="' . $uid . '.' . pathinfo($path, PATHINFO_EXTENSION) . '"');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
            readfile($path);
        }
        exit;
    }
}
