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

    public static function get(string $key): mixed
    {
        return self::all()[$key] ?? null;
    }

    /** @param array<string,mixed> $values */
    public static function update(array $values): void
    {
        $known = array_intersect_key($values, self::defaults());
        update_option(self::OPTION, array_replace(self::all(), $known), false);
    }
}
