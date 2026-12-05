<?php
declare(strict_types=1);

namespace Fotoindeks\Support;

/** ULID: 26 tegn, tidsordnet og ikke-gætbar. Bruges som stabil offentlig identifikator (uid). */
final class Ulid
{
    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    public static function generate(?int $millis = null): string
    {
        $time = $millis ?? (int) floor(microtime(true) * 1000);
        $out = '';
        for ($i = 9; $i >= 0; $i--) {
            $out = self::ALPHABET[$time % 32] . $out;
            $time = intdiv($time, 32);
        }
        $bytes = random_bytes(16);
        for ($i = 0; $i < 16; $i++) {
            $out .= self::ALPHABET[ord($bytes[$i]) % 32];
        }
        return $out;
    }

    public static function isValid(string $value): bool
    {
        return (bool) preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/', $value);
    }
}
