<?php
declare(strict_types=1);

namespace Fotoindeks\Support;

/** Indstillinger i wp_options ('fotoindeks_settings'), med standardværdier. */
final class Settings
{
    public const OPTION = 'fotoindeks_settings';

    /** @return array<string,mixed> */
    public static function defaults(): array
    {
        return [
            'system_name'            => 'Fotoindeks',
            'contact'                => ['name' => '', 'email' => '', 'phone' => '', 'web' => '', 'visibility' => 'ikke_offentlig'],
            'preview_intro'          => '',
            'public_part_enabled'    => false,
            'access_password'        => true,
            'access_invitations'     => true,
            'access_preview_role'    => true,
            'preview_session_days'   => 30,
            'public_indexing'        => true,
            'default_visibility'     => 'godkendte', // synlighed for nye registreringer, når intet andet er valgt
            'images_default_limit'   => 5,     // null = ingen grænse
            'images_shown_per_event' => 5,
            'default_sort'           => 'navn',
            'login_max_attempts'     => 5,
            'login_lock_minutes'     => 15,
            'audit_retention_months' => 24,
        ];
    }

    /** @return array<string,mixed> */
    public static function all(): array
    {
        $stored = get_option(self::OPTION, []);
        return array_replace(self::defaults(), is_array($stored) ? $stored : []);
    }

    /** Synlighed for nye registreringer, når der ikke er valgt noget (standard: Kun godkendte). */
    public static function defaultVisibility(): string
    {
        $v = (string) self::get('default_visibility');
        return in_array($v, ['ikke_offentlig', 'godkendte', 'offentlig'], true) ? $v : 'godkendte';
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key] ?? null;
    }

    /**
     * Validerer og gemmer indstillinger fra administrationen. Kun kendte nøgler; ukendte ignoreres.
     * @param array<string,mixed> $d
     */
    public static function save(array $d): array
    {
        $out = [];
        $err = static fn(string $field, string $msg) => throw new \Fotoindeks\Domain\ValidationError($msg, [$field => 'ugyldig']);
        foreach (['public_part_enabled', 'access_password', 'access_invitations', 'access_preview_role', 'public_indexing'] as $k) {
            if (array_key_exists($k, $d)) {
                $out[$k] = (bool) $d[$k];
            }
        }
        if (array_key_exists('default_visibility', $d)) {
            if (!in_array($d['default_visibility'], ['ikke_offentlig', 'godkendte', 'offentlig'], true)) {
                $err('default_visibility', 'Ukendt standardsynlighed.');
            }
            $out['default_visibility'] = (string) $d['default_visibility'];
        }
        if (array_key_exists('preview_session_days', $d)) {
            $n = (int) $d['preview_session_days'];
            if ($n < 1 || $n > 365) {
                $err('preview_session_days', 'Loginvarigheden skal være mellem 1 og 365 dage.');
            }
            $out['preview_session_days'] = $n;
        }
        foreach (['images_default_limit' => [0, 100000, true], 'images_shown_per_event' => [1, 100, false]] as $k => [$min, $max, $nullable]) {
            if (array_key_exists($k, $d)) {
                $v = $d[$k];
                if ($nullable && ($v === null || $v === '')) {
                    $out[$k] = null;
                    continue;
                }
                if (!is_numeric($v) || (int) $v < $min || (int) $v > $max) {
                    $err($k, $k === 'images_default_limit' ? 'Standardgrænsen skal være et tal fra 0 og opefter, eller tom for ingen grænse.' : 'Antal viste billeder skal være mellem 1 og 100.');
                }
                $out[$k] = (int) $v;
            }
        }
        foreach (['system_name' => 80, 'preview_intro' => 600] as $k => $len) {
            if (array_key_exists($k, $d)) {
                $out[$k] = mb_substr(sanitize_text_field((string) $d[$k]), 0, $len);
            }
        }
        if (isset($out['system_name']) && $out['system_name'] === '') {
            $err('system_name', 'Skriv et navn til systemet.');
        }
        if (array_key_exists('contact', $d) && is_array($d['contact'])) {
            $c = $d['contact'];
            $email = trim((string) ($c['email'] ?? ''));
            if ($email !== '' && !is_email($email)) {
                $err('contact', 'Kontaktens e-mailadresse er ugyldig.');
            }
            $web = trim((string) ($c['web'] ?? ''));
            if ($web !== '' && !preg_match('#^https?://#i', $web)) {
                $err('contact', 'Webadressen skal begynde med https:// eller http://.');
            }
            $vis = (string) ($c['visibility'] ?? 'ikke_offentlig');
            if (!in_array($vis, ['ikke_offentlig', 'godkendte', 'offentlig'], true)) {
                $err('contact', 'Ukendt synlighed.');
            }
            $out['contact'] = ['name' => mb_substr(sanitize_text_field((string) ($c['name'] ?? '')), 0, 120), 'email' => $email, 'phone' => mb_substr(sanitize_text_field((string) ($c['phone'] ?? '')), 0, 40), 'web' => esc_url_raw($web, ['http', 'https']), 'visibility' => $vis];
        }
        self::update($out);
        \Fotoindeks\Domain\AuditLog::log('ret', 'settings', null, 'Indstillinger ændret', ['felter' => array_keys($out)]);
        return self::all();
    }

    /** @param array<string,mixed> $values */
    public static function update(array $values): void
    {
        $known = array_intersect_key($values, self::defaults());
        update_option(self::OPTION, array_replace(self::all(), $known), false);
    }
}
