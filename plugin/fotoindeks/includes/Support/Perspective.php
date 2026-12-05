<?php
declare(strict_types=1);

namespace Fotoindeks\Support;

use Fotoindeks\Access\Access;
use Fotoindeks\Security\Capabilities;

/**
 * Den besøgendes perspektiv:
 *   admin – Fotoindeks-administrator (ser alt) – i temaet dog det valgte "Vis som"-perspektiv
 *   gk    – godkendt bruger: rollen Preview, fælles adgangskode eller invitation
 *   pub   – offentlig besøgende, når den offentlige del er slået til
 *   none  – offentlig besøgende, når den offentlige del er slået fra (ser intet og sendes til login)
 */
final class Perspective
{
    /** @param bool $preview true i temaet og billed-endpointet: administratorer ser som det valgte perspektiv. */
    public static function current(bool $preview = false): string
    {
        if (current_user_can(Capabilities::ADMIN)) {
            if ($preview) {
                return Access::previewAs() ?? 'gk';
            }
            return 'admin';
        }
        if (Settings::get('access_preview_role') && current_user_can(Capabilities::PREVIEW)) {
            return 'gk';
        }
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

    /** Synlighederne, et perspektiv må se (til SQL). @return list<string> */
    public static function visible(string $perspective): array
    {
        return match ($perspective) {
            'admin' => ['ikke_offentlig', 'godkendte', 'offentlig'],
            'gk' => ['godkendte', 'offentlig'],
            'pub' => ['offentlig'],
            default => [],
        };
    }
}
