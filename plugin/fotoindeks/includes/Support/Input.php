<?php
declare(strict_types=1);

namespace Fotoindeks\Support;

use Fotoindeks\Domain\Categories;
use Fotoindeks\Domain\ValidationError;

/**
 * Fælles validering af input til bands, organisationer, begivenheder, medlemskaber og deltagelse.
 * Samler fejl undervejs, så brugeren får alle problemer på én gang (throwIfErrors).
 */
final class Input
{
    public const VISIBILITY = ['ikke_offentlig', 'godkendte', 'offentlig'];
    public const LIMIT_MODES = ['arv', 'tal', 'ubegraenset'];

    /** @var array<string,string> */
    public array $errors = [];

    /** @param array<string,mixed> $d */
    public function __construct(public array $d)
    {
    }

    public function has(string $k): bool
    {
        return array_key_exists($k, $this->d);
    }

    /** Ren tekst (ét linjeskift-frit felt). Tom → null. */
    public function text(string $k, int $max = 255): ?string
    {
        $v = Text::clean((string) ($this->d[$k] ?? ''));
        return $v === '' ? null : mb_substr($v, 0, $max);
    }

    /** Krævet navn. */
    public function name(string $k, string $message, int $max = 255): string
    {
        $v = $this->text($k, $max);
        if ($v === null) {
            throw new ValidationError($message, [$k => 'mangler']);
        }
        return $v;
    }

    /** Længere tekst, hvor HTML renses. */
    public function longText(string $k): ?string
    {
        $v = trim((string) ($this->d[$k] ?? ''));
        return $v === '' ? null : wp_kses_post($v);
    }

    public function bool(string $k): int
    {
        return !empty($this->d[$k]) ? 1 : 0;
    }

    public function visibility(string $k = 'visibility', ?string $default = null): string
    {
        $default ??= Settings::defaultVisibility();
        $v = $this->d[$k] ?? $default;
        if (!in_array($v, self::VISIBILITY, true)) {
            $this->errors[$k] = 'Ukendt synlighed.';
            return $default;
        }
        return (string) $v;
    }

    public function enum(string $k, array $allowed, ?string $default, string $message): ?string
    {
        $v = $this->d[$k] ?? null;
        if ($v === null || $v === '') {
            return $default;
        }
        if (!in_array($v, $allowed, true)) {
            $this->errors[$k] = $message;
            return $default;
        }
        return (string) $v;
    }

    public function year(mixed $v, string $field): ?int
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (!is_numeric($v)) {
            $this->errors[$field] = 'Årstallet er ugyldigt.';
            return null;
        }
        $y = (int) $v;
        if ($y < 1800 || $y > (int) gmdate('Y') + 2) {
            $this->errors[$field] = 'Årstallet er ugyldigt.';
            return null;
        }
        return $y;
    }

    /**
     * Dato med usikker præcision: år, måned og dag hver for sig. Kun det kendte udfyldes.
     * @return array{0:?int,1:?int,2:?int}
     */
    public function date(string $k, string $label = 'Datoen'): array
    {
        $parts = $this->d[$k] ?? null;
        if (!is_array($parts)) {
            return [null, null, null];
        }
        $y = $this->year($parts['year'] ?? null, $k);
        $m = isset($parts['month']) && $parts['month'] !== '' && $parts['month'] !== null ? (int) $parts['month'] : null;
        $day = isset($parts['day']) && $parts['day'] !== '' && $parts['day'] !== null ? (int) $parts['day'] : null;
        if ($m !== null && ($m < 1 || $m > 12 || $y === null)) {
            $this->errors[$k] = $label . ' er ugyldig.';
        }
        if ($day !== null && ($m === null || $y === null || !checkdate((int) $m, $day, (int) $y))) {
            $this->errors[$k] = $label . ' er ugyldig.';
        }
        return [$y, $m, $day];
    }

    /** "YYYY-MM-DD" med 00 for ukendt måned/dag; null når året er ukendt. */
    public static function sortDate(?int $y, ?int $m, ?int $d): ?string
    {
        return $y === null ? null : sprintf('%04d-%02d-%02d', $y, $m ?? 0, $d ?? 0);
    }

    /** Slutdato må ikke ligge før startdato (sammenlignes på det, der er kendt). */
    public function ensureOrder(array $start, array $end, string $field, string $message): void
    {
        $a = self::sortDate(...$start);
        $b = self::sortDate(...$end);
        if ($a !== null && $b !== null) {
            $len = min(strlen(rtrim(str_replace('-00', '', $a), '-')), strlen(rtrim(str_replace('-00', '', $b), '-')));
            if (strcmp(substr($b, 0, $len), substr($a, 0, $len)) < 0) {
                $this->errors[$field] = $message;
            }
        }
    }

    public function country(string $k): ?string
    {
        $c = strtoupper(trim((string) ($this->d[$k] ?? '')));
        if ($c === '') {
            return null;
        }
        if (!preg_match('/^[A-Z]{2}$/', $c)) {
            $this->errors[$k] = 'Land skal være en landekode med to bogstaver, fx DK.';
            return null;
        }
        return $c;
    }

    /**
     * Billedgrænse: arv, et tal eller ingen grænse.
     * @return array{image_limit_mode:string,image_limit:?int}
     */
    public function imageLimit(string $modeKey = 'image_limit_mode', string $valueKey = 'image_limit'): array
    {
        $mode = $this->d[$modeKey] ?? 'arv';
        if (!in_array($mode, self::LIMIT_MODES, true)) {
            $this->errors[$modeKey] = 'Ukendt valg for billedgrænse.';
            return ['image_limit_mode' => 'arv', 'image_limit' => null];
        }
        if ($mode !== 'tal') {
            return ['image_limit_mode' => $mode, 'image_limit' => null];
        }
        $v = $this->d[$valueKey] ?? null;
        if (!is_numeric($v) || (int) $v < 0 || (int) $v > 100000) {
            $this->errors[$valueKey] = 'Billedgrænsen skal være et tal fra 0 og opefter.';
            return ['image_limit_mode' => 'arv', 'image_limit' => null];
        }
        return ['image_limit_mode' => 'tal', 'image_limit' => (int) $v];
    }

    /** @return list<array{alias:string,type:string}> */
    public function aliases(string $k, array $types): array
    {
        $out = [];
        foreach ((array) ($this->d[$k] ?? []) as $a) {
            $alias = Text::clean((string) (is_array($a) ? ($a['alias'] ?? '') : $a));
            $type = is_array($a) && in_array($a['type'] ?? '', $types, true) ? (string) $a['type'] : (in_array('andet', $types, true) ? 'andet' : (string) ($types[0] ?? ''));
            if ($alias !== '') {
                $out[Text::fold($alias)] ??= ['alias' => mb_substr($alias, 0, 255), 'type' => $type];
            }
        }
        return array_values($out);
    }

    /** @return list<string> */
    public function tags(string $k = 'tags'): array
    {
        $out = [];
        foreach ((array) ($this->d[$k] ?? []) as $t) {
            $t = Text::clean((string) $t);
            if ($t !== '') {
                $out[Text::fold($t)] ??= mb_substr($t, 0, 80);
            }
        }
        return array_values($out);
    }

    /** @return list<int> */
    public function categories(string $k = 'categories'): array
    {
        return Categories::idsForUids(array_map(static fn($c): string => is_array($c) ? (string) ($c['uid'] ?? '') : (string) $c, (array) ($this->d[$k] ?? [])));
    }

    public function throwIfErrors(): void
    {
        if ($this->errors !== []) {
            throw new ValidationError(implode(' ', array_unique(array_values($this->errors))), $this->errors);
        }
    }
}
