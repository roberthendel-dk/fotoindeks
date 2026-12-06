<?php
declare(strict_types=1);

namespace Fotoindeks\Security;

/**
 * Roller og rettigheder.
 * - fotoindeks_admin: fuld adgang til administrationen (alle områder).
 * - fotoindeks_access: kan åbne administrationen og se alt (også ikke-offentligt), men kun rette i de områder,
 *   brugeren har fået (brugermeta fotoindeks_rights). Bruges af rollen Fotoindeks-medarbejder (Læser/Redaktør/Tilpasset).
 * - fotoindeks_preview: læseadgang til indhold "kun for godkendte" i preview.
 * Serveren håndhæver områderne på hvert REST-kald (areaFor) og ved downloads – knapperne i appen er kun bekvemmelighed.
 */
final class Capabilities
{
    public const ADMIN = 'fotoindeks_admin';
    public const ACCESS = 'fotoindeks_access';
    public const PREVIEW = 'fotoindeks_preview';
    public const STAFF_ROLE = 'fotoindeks_medarbejder';
    public const RIGHTS_META = 'fotoindeks_rights';
    public const PRESET_META = 'fotoindeks_preset';

    /** Områder, der kan gives enkeltvis. */
    public const AREAS = [
        'registrere' => 'Registrere og rette personer, bands, organisationer og begivenheder (og lægge i papirkurv)',
        'billeder' => 'Uploade og rette billeder (også fra mediebiblioteket)',
        'arkivlinks' => 'Arkivlinks',
        'kategorier' => 'Kategorier',
        'masseredigering' => 'Masseredigering',
        'dubletter' => 'Dubletter (lægge sammen)',
        'import' => 'Import',
        'eksport' => 'Eksport og backup (hente)',
        'papirkurv' => 'Slette endeligt og tømme papirkurven',
        'deling' => 'Dele med adgangsgrupper',
        'adgang' => 'Brugere, adgang, indstillinger og gendannelse af backup',
    ];

    public const PRESETS = [
        'laeser' => [],
        'redaktoer' => ['registrere', 'billeder', 'arkivlinks', 'kategorier', 'masseredigering', 'dubletter'],
    ];

    public static function install(): void
    {
        foreach (['administrator', 'fotoindeks_administrator'] as $r) {
            $role = get_role($r);
            if ($role) {
                foreach ([self::ADMIN, self::ACCESS, self::PREVIEW] as $cap) {
                    if (!$role->has_cap($cap)) {
                        $role->add_cap($cap);
                    }
                }
            }
        }
        if (!get_role('fotoindeks_administrator')) {
            add_role('fotoindeks_administrator', 'Fotoindeks-administrator', ['read' => true, self::ADMIN => true, self::ACCESS => true, self::PREVIEW => true, 'upload_files' => true]);
        }
        if (!get_role(self::STAFF_ROLE)) {
            add_role(self::STAFF_ROLE, 'Fotoindeks-medarbejder', ['read' => true, self::ACCESS => true, self::PREVIEW => true]);
        }
        if (!get_role('fotoindeks_preview')) {
            add_role('fotoindeks_preview', 'Preview', ['read' => true, self::PREVIEW => true]);
        }
    }

    /** Fuld administrator. */
    public static function canAdmin(): bool
    {
        return is_user_logged_in() && current_user_can(self::ADMIN);
    }

    /** Kan åbne administrationen (administrator eller medarbejder). */
    public static function canAccess(): bool
    {
        return is_user_logged_in() && (current_user_can(self::ADMIN) || current_user_can(self::ACCESS));
    }

    /** @return list<string> Områderne, brugeren må rette i. */
    public static function rights(?int $userId = null): array
    {
        $userId ??= get_current_user_id();
        $u = $userId ? get_userdata($userId) : false;
        if (!$u) {
            return [];
        }
        if ($u->has_cap(self::ADMIN)) {
            return array_keys(self::AREAS);
        }
        if (!$u->has_cap(self::ACCESS)) {
            return [];
        }
        return self::clean((array) get_user_meta($userId, self::RIGHTS_META, true));
    }

    public static function can(string $area): bool
    {
        return self::canAccess() && in_array($area, self::rights(), true);
    }

    /** @param array<mixed> $areas @return list<string> kendte områder i fast rækkefølge */
    public static function clean(array $areas): array
    {
        return array_values(array_intersect(array_keys(self::AREAS), array_map('strval', $areas)));
    }

    /** Navnet på et sæt rettigheder: læser, redaktør eller tilpasset. */
    public static function presetFor(array $rights): string
    {
        foreach (self::PRESETS as $k => $set) {
            if (self::clean($set) === self::clean($rights)) {
                return $k;
            }
        }
        return 'tilpasset';
    }

    /**
     * Det område, et REST-kald i administrationen kræver (null = kun adgang til administrationen).
     * $route er stien efter /fotoindeks/v1/admin, fx "/persons/01H…".
     */
    public static function areaFor(string $method, string $route): ?string
    {
        $method = strtoupper($method);
        $read = in_array($method, ['GET', 'HEAD', 'OPTIONS'], true);
        if ($read) {
            foreach ([
                '#^/(access|users|system|maintenance)(/|$)#' => 'adgang',
                '#^/groups/[^/]+/shares$#' => 'adgang',
                '#^/import(/|$)#' => 'import',
            ] as $re => $area) {
                if (preg_match($re, $route)) {
                    return $area;
                }
            }
            return null;
        }
        foreach ([
            '#^/views(/|$)#' => null, // gemte visninger er ufarlige
            '#^/(access|groups|users|invitations|settings|backup|maintenance)(/|$)#' => 'adgang',
            '#^/shares(/|$)#' => 'deling',
            '#^/trash/(?:[a-z]+/[^/]+/)?restore$#' => 'registrere',
            '#^/trash(/|$)#' => 'papirkurv',
            '#^/(images|media-library|primary-image)(/|$)#' => 'billeder',
            '#^/archive-links(/|$)#' => 'arkivlinks',
            '#^/categories(/|$)#' => 'kategorier',
            '#^/bulk(/|$)#' => 'masseredigering',
            '#^/(merge|duplicates)(/|$)#' => 'dubletter',
            '#^/import(/|$)#' => 'import',
        ] as $re => $area) {
            if (preg_match($re, $route)) {
                return $area;
            }
        }
        return 'registrere';
    }
}
