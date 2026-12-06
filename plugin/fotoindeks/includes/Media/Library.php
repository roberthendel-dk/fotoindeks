<?php
declare(strict_types=1);

namespace Fotoindeks\Media;

use Fotoindeks\Database\Db;
use Fotoindeks\Domain\AuditLog;
use Fotoindeks\Domain\Images;
use Fotoindeks\Domain\ValidationError;

/**
 * Hent eksisterende billeder fra WordPress' mediebibliotek ind i Fotoindeks.
 *
 * Billedet kopieres gennem den samme vej som en upload: kopien lægges i den beskyttede mappe,
 * EXIF/GPS fjernes, store billeder skaleres ned, og det får synlighed, markeringer og billedgrænse som alle andre.
 * Originalen i mediebiblioteket røres ikke, medmindre brugeren udtrykkeligt beder om at slette den –
 * og kun hvis den ikke bruges andre steder i WordPress.
 */
final class Library
{
    public const SOURCE_META = '_fotoindeks_source';
    private const PER_PAGE = 40;

    /** Billeder i mediebiblioteket (ikke Fotoindeks' egne), nyeste først. */
    public static function list(array $q): array
    {
        $page = max(1, (int) ($q['page'] ?? 1));
        $args = [
            'post_type' => 'attachment', 'post_status' => ['inherit', 'private'], 'post_mime_type' => array_values(Storage::MIMES),
            'posts_per_page' => self::PER_PAGE, 'paged' => $page, 'orderby' => 'date', 'order' => 'DESC',
            'meta_query' => [['key' => Storage::META_FLAG, 'compare' => 'NOT EXISTS']],
            'suppress_filters' => true, 'no_found_rows' => false,
        ];
        $s = trim((string) ($q['q'] ?? ''));
        if ($s !== '') {
            $args['s'] = $s;
        }
        $query = new \WP_Query($args);
        $imported = self::importedMap(array_map(static fn(\WP_Post $p): int => $p->ID, $query->posts));
        $items = [];
        foreach ($query->posts as $p) {
            $meta = wp_get_attachment_metadata($p->ID) ?: [];
            $thumb = wp_get_attachment_image_url($p->ID, 'medium') ?: wp_get_attachment_url($p->ID);
            $items[] = [
                'id' => $p->ID, 'title' => $p->post_title, 'filename' => wp_basename((string) get_attached_file($p->ID)),
                'thumb' => $thumb ? wp_make_link_relative($thumb) : null, 'width' => (int) ($meta['width'] ?? 0), 'height' => (int) ($meta['height'] ?? 0),
                'date' => get_the_date('Y-m-d', $p), 'imported' => $imported[$p->ID] ?? 0,
            ];
        }
        return ['items' => $items, 'total' => (int) $query->found_posts, 'page' => $page, 'pages' => max(1, (int) $query->max_num_pages)];
    }

    /** @return array<int,int> originalens id → antal gange, den allerede er hentet ind */
    private static function importedMap(array $ids): array
    {
        global $wpdb;
        if ($ids === []) {
            return [];
        }
        $out = [];
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT pm.meta_value, COUNT(*) FROM {$wpdb->postmeta} pm JOIN " . Db::t('images') . " i ON i.attachment_id = pm.post_id AND i.deleted_at IS NULL WHERE pm.meta_key = %s AND pm.meta_value IN (" . Db::placeholders($ids) . ') GROUP BY pm.meta_value',
            self::SOURCE_META, ...$ids
        ), ARRAY_N) ?: [];
        foreach ($rows as [$id, $n]) {
            $out[(int) $id] = (int) $n;
        }
        return $out;
    }

    /**
     * Kopierer ét billede fra mediebiblioteket ind som et Fotoindeks-billede med de samme oplysninger som en upload
     * (begivenhed, personer, bands, synlighed …). $deleteOriginal sletter originalen bagefter, hvis den ikke bruges andre steder.
     */
    public static function import(int $attachmentId, array $data, bool $deleteOriginal = false): array
    {
        $post = get_post($attachmentId);
        if (!$post instanceof \WP_Post || $post->post_type !== 'attachment' || get_post_meta($attachmentId, Storage::META_FLAG, true)) {
            throw new ValidationError('Billedet findes ikke i mediebiblioteket.', ['attachment' => 'ukendt'], 404);
        }
        if (!in_array($post->post_mime_type, Storage::MIMES, true)) {
            throw new ValidationError('Kun JPEG, PNG og WebP kan hentes ind.', ['attachment' => 'type']);
        }
        // Den største version: originalen, hvis WordPress har lavet en "-scaled"-udgave.
        $path = function_exists('wp_get_original_image_path') ? (string) wp_get_original_image_path($attachmentId) : '';
        if ($path === '' || !is_file($path)) {
            $path = (string) get_attached_file($attachmentId);
        }
        if ($path === '' || !is_file($path) || !is_readable($path)) {
            throw new ValidationError('Filen til billedet mangler på serveren.', ['attachment' => 'fil'], 404);
        }
        if (!isset($data['caption']) && trim($post->post_excerpt) !== '') {
            $data['caption'] = $post->post_excerpt;
        }
        $img = Images::create($path, wp_basename($path), $data);
        $newAtt = (int) $GLOBALS['wpdb']->get_var($GLOBALS['wpdb']->prepare('SELECT attachment_id FROM ' . Db::t('images') . ' WHERE uid = %s', $img['uid']));
        update_post_meta($newAtt, self::SOURCE_META, $attachmentId);

        $deleted = false;
        $kept = null;
        if ($deleteOriginal) {
            $kept = self::inUse($attachmentId);
            if ($kept === null) {
                $deleted = (bool) wp_delete_attachment($attachmentId, true);
            }
        }
        AuditLog::log('opret', 'image', $img['uid'], 'Billede hentet fra mediebiblioteket' . ($deleted ? ' (originalen slettet)' : ''), ['mediebibliotek' => $attachmentId]);
        return ['image' => $img, 'original_deleted' => $deleted, 'original_kept' => $kept];
    }

    /** Hvorfor originalen ikke må slettes (bruges i et indlæg, som udvalgt billede eller er knyttet til en side), ellers null. */
    private static function inUse(int $id): ?string
    {
        global $wpdb;
        $post = get_post($id);
        if ($post && $post->post_parent > 0 && get_post($post->post_parent)) {
            return 'Billedet er knyttet til "' . get_the_title($post->post_parent) . '".';
        }
        if ($wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value = %s LIMIT 1", (string) $id))) {
            return 'Billedet er udvalgt billede på et indlæg eller en side.';
        }
        $file = wp_basename((string) get_attached_file($id));
        $stem = preg_replace('/\.[a-z0-9]+$/i', '', $file);
        if ($stem !== '' && $wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$wpdb->posts} WHERE post_type NOT IN ('attachment','revision') AND post_status <> 'trash' AND (post_content LIKE %s OR post_content LIKE %s) LIMIT 1", '%wp-image-' . $id . '%', '%' . $wpdb->esc_like((string) $stem) . '%'))) {
            return 'Billedet bruges i et indlæg eller en side.';
        }
        return null;
    }
}
