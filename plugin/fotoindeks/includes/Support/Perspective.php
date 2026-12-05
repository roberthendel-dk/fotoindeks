<?php
declare(strict_types=1);

namespace Fotoindeks\Support;

use Fotoindeks\Security\Capabilities;

/**
 * Den besøgendes perspektiv:
 *   admin – Fotoindeks-administrator (ser alt)
 *   gk    – godkendt bruger (rollen Preview; fælles adgangskode og invitationer kommer i fase 5)
 *   pub   – offentlig besøgende, når den offentlige del er slået til
 *   none  – offentlig besøgende, når den offentlige del er slået fra (ser intet)
 */
final class Perspective
{
    public static function current(): string
    {
        if (current_user_can(Capabilities::ADMIN)) {
            return 'admin';
        }
        if (current_user_can(Capabilities::PREVIEW)) {
            return 'gk';
        }
        /** Fase 5 tilføjer fælles adgangskode og invitationer via dette filter. */
        $p = (string) apply_filters('fotoindeks_perspective', Settings::get('public_part_enabled') ? 'pub' : 'none');
        return in_array($p, ['gk', 'pub', 'none'], true) ? $p : 'none';
    }

    /** Må perspektivet se noget med denne effektive synlighed? */
    public static function allows(string $perspective, string $visibility): bool
    {
        return match ($perspective) {
            'admin' => true,
            'gk' => in_array($visibility, ['godkendte', 'offentlig'], true),
            'pub' => $visibility === 'offentlig',
            default => false,
        };
    }
}
