<?php
declare(strict_types=1);

namespace Fotoindeks\Tools;

use Fotoindeks\Domain\Backup;
use Fotoindeks\Domain\Transfer;
use Fotoindeks\Domain\ValidationError;
use Fotoindeks\Security\Capabilities;

/**
 * Filer til download (eksport, skabeloner, backup) sendes som almindelige downloads via admin-post.php,
 * så store filer streames direkte i stedet for at gå gennem JSON. Kræver administratorrettighed og en nonce.
 */
final class Downloads
{
    public const ACTION = 'fotoindeks_download';

    public function register(): void
    {
        add_action('admin_post_' . self::ACTION, [$this, 'handle']);
    }

    public static function url(): string
    {
        return admin_url('admin-post.php');
    }

    public function handle(): void
    {
        if (!Capabilities::can('eksport')) {
            wp_die('Du har ikke adgang til eksport og backup.', 'Fotoindeks', ['response' => 403]);
        }
        check_admin_referer(self::ACTION);
        $kind = sanitize_key((string) ($_GET['kind'] ?? ''));
        try {
            $file = match ($kind) {
                'export' => Transfer::export(sanitize_key((string) ($_GET['type'] ?? '')), sanitize_key((string) ($_GET['format'] ?? 'xlsx')), self::query()),
                'template' => Transfer::template(sanitize_key((string) ($_GET['type'] ?? ''))),
                'backup' => Backup::json(),
                'backup-zip' => Backup::zipWithImages(),
                default => throw new ValidationError('Ukendt download.'),
            };
        } catch (ValidationError $e) {
            wp_die(esc_html($e->getMessage()), 'Fotoindeks', ['response' => 400, 'back_link' => true]);
        }
        nocache_headers();
        header('Content-Type: ' . $file['mime']);
        header('Content-Disposition: attachment; filename="' . rawurlencode($file['filename']) . '"');
        header('X-Content-Type-Options: nosniff');
        if (isset($file['path'])) {
            header('Content-Length: ' . filesize($file['path']));
            readfile($file['path']);
            @unlink($file['path']);
        } else {
            header('Content-Length: ' . strlen($file['body']));
            echo $file['body']; // phpcs:ignore WordPress.Security.EscapeOutput -- fil til download
        }
        exit;
    }

    /** Oversigtens filtre fra adressen (samme format som /overviews). Tom = alle poster. */
    private static function query(): array
    {
        $q = [];
        foreach (['q', 's1', 's2', 'trash'] as $k) {
            if (isset($_GET[$k]) && $_GET[$k] !== '') {
                $q[$k] = sanitize_text_field(wp_unslash((string) $_GET[$k]));
            }
        }
        if (isset($_GET['f']) && is_array($_GET['f'])) {
            foreach (wp_unslash($_GET['f']) as $dim => $v) {
                $q['f'][sanitize_key((string) $dim)] = sanitize_text_field((string) $v);
            }
        }
        if (!empty($_GET['all'])) {
            return [];
        }
        return $q === [] ? ['f' => []] : $q;
    }
}
