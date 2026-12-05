<?php
declare(strict_types=1);

namespace Fotoindeks\Media;

use Fotoindeks\Domain\ValidationError;

/**
 * Beskyttet lagring af Fotoindeks-billeder.
 *
 * - Filerne ligger i wp-content/uploads/fotoindeks/ (via filteret upload_dir), som lukkes med .htaccess.
 * - Filnavnet er billedets uid, så originalnavne ikke afslører personer.
 * - Kun JPEG, PNG og WebP. WordPress skalerer billeder over 2560 px ned og laver de mindre størrelser.
 * - EXIF (herunder GPS), XMP og IPTC fjernes fra alle filer, der hører til billedet. Farveprofilen bevares.
 * - Filerne sendes kun via /fi-billede/{uid}/{størrelse} (ImageEndpoint).
 */
final class Storage
{
    public const SUBDIR = 'fotoindeks';
    public const META_FLAG = '_fotoindeks_image';
    public const MIMES = ['jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
    public const HTACCESS = "# Fotoindeks: ingen direkte adgang. Billeder sendes kun via /fi-billede/, som tjekker synlighed.\n<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\nOptions -Indexes\n";

    /** Den beskyttede mappe (oprettes med .htaccess og index.php, hvis den mangler). */
    public static function dir(): string
    {
        $up = wp_get_upload_dir();
        $dir = trailingslashit($up['basedir']) . self::SUBDIR;
        self::protect($dir);
        return $dir;
    }

    public static function protect(string $dir): void
    {
        if (!is_dir($dir)) {
            wp_mkdir_p($dir);
        }
        if (!is_file($dir . '/.htaccess') || file_get_contents($dir . '/.htaccess') !== self::HTACCESS) {
            file_put_contents($dir . '/.htaccess', self::HTACCESS);
        }
        if (!is_file($dir . '/index.php')) {
            file_put_contents($dir . '/index.php', "<?php\n// Stilhed er guld.\n");
        }
    }

    /** upload_dir-filter: alt lægges i den beskyttede mappe uden år/måned-undermapper. */
    public static function uploadDir(array $u): array
    {
        $u['subdir'] = '/' . self::SUBDIR;
        $u['path'] = $u['basedir'] . $u['subdir'];
        $u['url'] = $u['baseurl'] . $u['subdir'];
        return $u;
    }

    /**
     * Gemmer en fil som WordPress-vedhæftning i den beskyttede mappe.
     * @return int attachment_id
     */
    public static function import(string $tmpPath, string $originalName, string $uid): int
    {
        if (!is_file($tmpPath) || !is_readable($tmpPath)) {
            throw new ValidationError('Filen kunne ikke læses.', ['file' => 'mangler']);
        }
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';

        $check = wp_check_filetype_and_ext($tmpPath, $originalName, self::MIMES);
        $type = $check['type'] ?: '';
        if (!in_array($type, self::MIMES, true)) {
            throw new ValidationError('Kun JPEG, PNG og WebP kan uploades.', ['file' => 'type']);
        }
        $info = @getimagesize($tmpPath);
        if ($info === false || !in_array($info['mime'] ?? '', self::MIMES, true)) {
            throw new ValidationError('Filen er ikke et gyldigt billede.', ['file' => 'type']);
        }
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$type];

        self::dir();
        add_filter('upload_dir', [self::class, 'uploadDir']);
        try {
            // Kopiér, så WordPress' sideload må flytte filen (testfiler og uploads behandles ens).
            $work = wp_tempnam($uid . '.' . $ext);
            copy($tmpPath, $work);
            $file = ['name' => $uid . '.' . $ext, 'type' => $type, 'tmp_name' => $work, 'error' => 0, 'size' => filesize($work)];
            $res = wp_handle_sideload($file, ['test_form' => false, 'mimes' => self::MIMES]);
            if (isset($res['error'])) {
                @unlink($work);
                throw new ValidationError('Billedet kunne ikke gemmes: ' . $res['error'], ['file' => 'upload']);
            }
            $attId = wp_insert_attachment([
                'post_mime_type' => $res['type'],
                'post_title' => $uid,
                'post_content' => '',
                'post_status' => 'private',
                'post_parent' => 0,
            ], $res['file'], 0, true);
            if (is_wp_error($attId)) {
                @unlink($res['file']);
                throw new ValidationError('Billedet kunne ikke gemmes.', ['file' => 'upload']);
            }
            update_post_meta($attId, self::META_FLAG, 1);
            // Kun de størrelser, Fotoindeks bruger (sparer plads på webhotellet).
            add_filter('intermediate_image_sizes_advanced', [self::class, 'onlyOurSizes']);
            $meta = wp_generate_attachment_metadata($attId, $res['file']);
            // Originalen over 2560 px gemmes ikke: den nedskalerede version er den fulde størrelse.
            if (!empty($meta['original_image'])) {
                @unlink(dirname($res['file']) . '/' . $meta['original_image']);
                unset($meta['original_image']);
            }
            wp_update_attachment_metadata($attId, $meta);
        } finally {
            remove_filter('upload_dir', [self::class, 'uploadDir']);
            remove_filter('intermediate_image_sizes_advanced', [self::class, 'onlyOurSizes']);
        }
        foreach (self::files((int) $attId) as $path) {
            self::stripMetadata($path);
        }
        return (int) $attId;
    }

    /** @param array<string,mixed> $sizes */
    public static function onlyOurSizes(array $sizes): array
    {
        return array_intersect_key($sizes, array_flip(['thumbnail', 'medium', 'medium_large', 'large']));
    }

    /** Alle filer, der hører til en vedhæftning (fuld, original og mindre størrelser). @return list<string> */
    public static function files(int $attId): array
    {
        $main = get_attached_file($attId);
        if (!$main) {
            return [];
        }
        $dir = dirname($main);
        $out = [$main];
        $meta = wp_get_attachment_metadata($attId) ?: [];
        if (!empty($meta['original_image'])) {
            $out[] = $dir . '/' . $meta['original_image'];
        }
        foreach ((array) ($meta['sizes'] ?? []) as $s) {
            if (!empty($s['file'])) {
                $out[] = $dir . '/' . $s['file'];
            }
        }
        return array_values(array_unique(array_filter($out, 'is_file')));
    }

    /** Størrelser, som endpointet sender: navn → WordPress-størrelse. */
    public const SIZES = ['lille' => 'medium', 'mellem' => 'medium_large', 'stor' => 'large', 'fuld' => 'full'];

    /** Sti til filen i den ønskede størrelse – eller den nærmeste større, hvis størrelsen ikke findes. */
    public static function path(int $attId, string $size): ?string
    {
        $main = get_attached_file($attId);
        if (!$main || !is_file($main)) {
            return null;
        }
        $wpSize = self::SIZES[$size] ?? 'full';
        if ($wpSize === 'full') {
            return $main;
        }
        $meta = wp_get_attachment_metadata($attId) ?: [];
        $order = ['medium', 'medium_large', 'large'];
        foreach (array_slice($order, (int) array_search($wpSize, $order, true)) as $s) {
            if (!empty($meta['sizes'][$s]['file']) && is_file(dirname($main) . '/' . $meta['sizes'][$s]['file'])) {
                return dirname($main) . '/' . $meta['sizes'][$s]['file'];
            }
        }
        return $main; // lille billede: der findes ingen mindre størrelser
    }

    // ------------------------------------------------------------------ Metadata

    public static function stripMetadata(string $path): void
    {
        $data = (string) file_get_contents($path);
        $out = match (true) {
            str_starts_with($data, "\xFF\xD8") => self::stripJpeg($data),
            str_starts_with($data, "\x89PNG\r\n\x1A\n") => self::stripPng($data),
            str_starts_with($data, 'RIFF') && substr($data, 8, 4) === 'WEBP' => self::stripWebp($data),
            default => $data,
        };
        if ($out !== $data) {
            file_put_contents($path, $out);
        }
    }

    /** JPEG: fjern APP1 (EXIF/XMP), APP13 (IPTC/Photoshop) og kommentarer. APP2 (ICC-farveprofil) bevares. */
    public static function stripJpeg(string $d): string
    {
        $out = "\xFF\xD8";
        $i = 2;
        $len = strlen($d);
        while ($i + 4 <= $len) {
            if ($d[$i] !== "\xFF") {
                return $d; // uventet format – rør ikke filen
            }
            $marker = ord($d[$i + 1]);
            if ($marker === 0xDA) { // start of scan: resten er billeddata
                return $out . substr($d, $i);
            }
            if ($marker === 0xD8 || ($marker >= 0xD0 && $marker <= 0xD7) || $marker === 0x01 || $marker === 0xFF) {
                $out .= substr($d, $i, 2);
                $i += 2;
                continue;
            }
            $segLen = (ord($d[$i + 2]) << 8) | ord($d[$i + 3]);
            if ($segLen < 2 || $i + 2 + $segLen > $len) {
                return $d;
            }
            if (!in_array($marker, [0xE1, 0xED, 0xFE], true)) {
                $out .= substr($d, $i, 2 + $segLen);
            }
            $i += 2 + $segLen;
        }
        return $d;
    }

    /** PNG: fjern eXIf, tekst-chunks (tEXt/zTXt/iTXt kan rumme XMP) og tIME. */
    public static function stripPng(string $d): string
    {
        $out = substr($d, 0, 8);
        $i = 8;
        $len = strlen($d);
        while ($i + 12 <= $len) {
            $n = unpack('N', substr($d, $i, 4))[1];
            $type = substr($d, $i + 4, 4);
            if ($i + 12 + $n > $len) {
                return $d;
            }
            if (!in_array($type, ['eXIf', 'tEXt', 'zTXt', 'iTXt', 'tIME'], true)) {
                $out .= substr($d, $i, 12 + $n);
            }
            $i += 12 + $n;
            if ($type === 'IEND') {
                break;
            }
        }
        return $out;
    }

    /** WebP: fjern EXIF- og XMP-chunks og ryd deres flag i VP8X. */
    public static function stripWebp(string $d): string
    {
        $out = '';
        $i = 12;
        $len = strlen($d);
        $removed = false;
        while ($i + 8 <= $len) {
            $type = substr($d, $i, 4);
            $n = unpack('V', substr($d, $i + 4, 4))[1];
            $total = 8 + $n + ($n % 2);
            if ($i + 8 + $n > $len) {
                return $d;
            }
            $chunk = substr($d, $i, min($total, $len - $i));
            if ($type === 'EXIF' || $type === 'XMP ') {
                $removed = true;
            } else {
                if ($type === 'VP8X' && strlen($chunk) >= 9) {
                    $chunk[8] = chr(ord($chunk[8]) & ~0x0C); // EXIF (0x08) og XMP (0x04)
                }
                $out .= $chunk;
            }
            $i += $total;
        }
        if (!$removed) {
            return $d;
        }
        return 'RIFF' . pack('V', strlen($out) + 4) . 'WEBP' . $out;
    }

    /** Sletter vedhæftningen og alle dens filer (bruges, når et upload afvises). */
    public static function delete(int $attId): void
    {
        wp_delete_attachment($attId, true);
    }
}
