<?php
declare(strict_types=1);

namespace Fotoindeks\Support;

/**
 * Tekstnormalisering til søgning, dubletkontrol, sortering og slugs.
 * Ren PHP uden WordPress-afhængigheder, så den kan enhedstestes direkte.
 */
final class Text
{
    /** Trimmer og samler mellemrum. */
    public static function clean(string $value): string
    {
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;
        return trim($value);
    }

    /**
     * Grundform til søgning: små bogstaver, accenter fjernet, æ→ae, ø→o, å→a.
     * "Björk" → "bjork", "Møller" → "moller", "Århus" → "arhus".
     */
    public static function fold(string $value): string
    {
        $value = mb_strtolower(self::clean($value), 'UTF-8');
        $value = strtr($value, ['æ' => 'ae', 'ø' => 'o', 'å' => 'a', 'ß' => 'ss', 'œ' => 'oe', 'ð' => 'd', 'þ' => 'th', 'ł' => 'l', 'đ' => 'd']);
        if (class_exists(\Normalizer::class)) {
            $value = \Normalizer::normalize($value, \Normalizer::FORM_D) ?: $value;
            $value = preg_replace('/\p{Mn}+/u', '', $value) ?? $value;
        } else {
            $converted = @iconv('UTF-8', 'ASCII//TRANSLIT', $value);
            $value = $converted !== false ? $converted : $value;
        }
        $value = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $value) ?? $value;
        return trim($value);
    }

    /**
     * Alle søgevarianter af et navn, så både "Møller", "Moller" og "Moeller" samt "Århus" og "Aarhus" finder hinanden.
     * Søgeordet foldes altid med fold(), og varianterne gemmes i søgeindekset.
     *
     * @return list<string>
     */
    public static function variants(string $value): array
    {
        $lower = mb_strtolower(self::clean($value), 'UTF-8');
        $base = self::fold($value);
        $alt = self::fold(strtr($lower, ['ø' => 'oe', 'å' => 'aa', 'ö' => 'oe', 'ä' => 'ae', 'ü' => 'ue']));
        $out = array_values(array_unique(array_filter([$base, $alt])));
        return $out;
    }

    /** Sorteringsnøgle til A–Å: navnet med små bogstaver, uden ledende tegnsætning. */
    public static function sortKey(string $value): string
    {
        $value = mb_strtolower(self::clean($value), 'UTF-8');
        return ltrim($value, " \"'“”‘’«»([{-–—.");
    }

    /** Bogstav til A–Å-navigationen: A–Z, Æ, Ø, Å eller "#" for tal og andre tegn. Danske "aa" hører under A. */
    public static function letter(string $sortKey): string
    {
        $first = mb_strtoupper(mb_substr($sortKey, 0, 1, 'UTF-8'), 'UTF-8');
        if (in_array($first, ['Æ', 'Ø', 'Å'], true)) {
            return $first;
        }
        $folded = strtoupper(substr(self::fold($first), 0, 1));
        return ($folded !== '' && ctype_alpha($folded)) ? $folded : '#';
    }

    public static function slug(string $value): string
    {
        $slug = str_replace(' ', '-', self::fold($value));
        $slug = preg_replace('/-+/', '-', $slug) ?? $slug;
        $slug = trim($slug, '-');
        return $slug !== '' ? mb_substr($slug, 0, 150) : 'uden-navn';
    }

    /** Lighed mellem to navne fra 0 til 1 (1 = ens efter foldning). Ordrækkefølge betyder ikke noget. */
    public static function similarity(string $a, string $b): float
    {
        $a = self::fold($a);
        $b = self::fold($b);
        if ($a === '' || $b === '') {
            return 0.0;
        }
        if ($a === $b) {
            return 1.0;
        }
        $sortWords = static function (string $s): string {
            $w = explode(' ', $s);
            sort($w);
            return implode(' ', $w);
        };
        $a2 = $sortWords($a);
        $b2 = $sortWords($b);
        if ($a2 === $b2) {
            return 0.97;
        }
        $max = max(strlen($a2), strlen($b2));
        $dist = levenshtein($a2, $b2);
        return max(0.0, 1.0 - $dist / $max);
    }

    /** Antal redigeringer, et søgeord må afvige med for at tælle som en stavefejl. */
    public static function typoTolerance(string $query): int
    {
        $len = strlen(self::fold($query));
        return $len >= 8 ? 2 : ($len >= 4 ? 1 : 0);
    }
}
