<?php
/** Testbilleder lavet med GD – med og uden GPS i EXIF. Kun fiktive, ensfarvede billeder. */
declare(strict_types=1);

/** Minimal EXIF (APP1) med en GPS-position, så det kan kontrolleres, at den fjernes. */
function fi_exif_gps_segment(): string
{
    $tiff = "II*\x00" . pack('V', 8);
    // IFD0: én post – GPSInfo (0x8825) peger på GPS-IFD'en ved offset 26.
    $tiff .= pack('v', 1) . pack('vvVV', 0x8825, 4, 1, 26) . pack('V', 0);
    // GPS-IFD: GPSLatitudeRef = "N" og GPSLatitude = 55/1, 30/1, 0/1 (data ved offset 56).
    $tiff .= pack('v', 2) . pack('vvV', 0x0001, 2, 2) . "N\x00\x00\x00" . pack('vvVV', 0x0002, 5, 3, 56) . pack('V', 0);
    $tiff .= pack('VVVVVV', 55, 1, 30, 1, 0, 1);
    $payload = "Exif\x00\x00" . $tiff;
    return "\xFF\xE1" . pack('n', strlen($payload) + 2) . $payload;
}

/** Laver en testfil og returnerer stien. $type: jpg, png, webp, gif eller txt. */
function fi_fixture(string $type = 'jpg', int $w = 800, int $h = 600, bool $gps = true): string
{
    $path = tempnam(sys_get_temp_dir(), 'fi') . '.' . $type;
    if ($type === 'txt') {
        file_put_contents($path, "Dette er ikke et billede\n");
        return $path;
    }
    $im = imagecreatetruecolor($w, $h);
    imagefill($im, 0, 0, imagecolorallocate($im, random_int(40, 200), random_int(40, 200), random_int(40, 200)));
    match ($type) {
        'png' => imagepng($im, $path),
        'webp' => imagewebp($im, $path),
        'gif' => imagegif($im, $path),
        default => imagejpeg($im, $path, 85),
    };
    imagedestroy($im);
    if ($type === 'jpg' && $gps) {
        $d = (string) file_get_contents($path);
        file_put_contents($path, substr($d, 0, 2) . fi_exif_gps_segment() . substr($d, 2));
    }
    return $path;
}

function fi_has_gps(string $path): bool
{
    if (!str_ends_with(strtolower($path), '.jpg') && !str_ends_with(strtolower($path), '.jpeg')) {
        return str_contains((string) file_get_contents($path), 'Exif');
    }
    $e = @exif_read_data($path);
    return is_array($e) && isset($e['GPSLatitudeRef']);
}
