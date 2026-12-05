<?php
declare(strict_types=1);

namespace Fotoindeks\Security;

/**
 * Roller og rettigheder.
 * - fotoindeks_admin: fuld adgang til administrationen (/admin og REST-admin-endpoints).
 * - fotoindeks_preview: læseadgang til indhold "kun for godkendte" (bruges fra fase 5).
 */
final class Capabilities
{
    public const ADMIN = 'fotoindeks_admin';
    public const PREVIEW = 'fotoindeks_preview';

    public static function install(): void
    {
        $admin = get_role('administrator');
        if ($admin && !$admin->has_cap(self::ADMIN)) {
            $admin->add_cap(self::ADMIN);
            $admin->add_cap(self::PREVIEW);
        }
        if (!get_role('fotoindeks_administrator')) {
            add_role('fotoindeks_administrator', 'Fotoindeks-administrator', ['read' => true, self::ADMIN => true, self::PREVIEW => true, 'upload_files' => true]);
        }
        if (!get_role('fotoindeks_preview')) {
            add_role('fotoindeks_preview', 'Preview', ['read' => true, self::PREVIEW => true]);
        }
    }

    public static function canAdmin(): bool
    {
        return is_user_logged_in() && current_user_can(self::ADMIN);
    }
}
