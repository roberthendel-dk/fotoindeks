<?php
declare(strict_types=1);

namespace Fotoindeks\Support;

use Fotoindeks\Access\Access;
use Fotoindeks\Security\Capabilities;

/**
 * Den besøgendes perspektiv:
 *   admin – Fotoindeks-administrator (ser alt) – i temaet dog det valgte "Vis som"-perspektiv
 *   gk    – godkendt bruger: rollen Preview, fælles adgangskode eller invitation
 *   grp:N – medlem af adgangsgruppe N: ser som "pub" plus det, der er delt med gruppen (se Preview::v)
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
        // Medarbejder (Læser/Redaktør): ser alt i administrationen, og alt "Kun godkendte" i preview.
        if (current_user_can(Capabilities::ACCESS)) {
            return $preview ? 'gk' : 'admin';
        }
        if (Settings::get('access_preview_role') && current_user_can(Capabilities::PREVIEW)) {
            $g = \Fotoindeks\Access\Groups::forUser(get_current_user_id());
            if ($g !== -1) {
                return $g > 0 ? 'grp:' . $g : 'gk';
            }
        }
        $p = (string) apply_filters('fotoindeks_perspective', Settings::get('public_part_enabled') ? 'pub' : 'none');
        return in_array($p, ['gk', 'pub', 'none'], true) || self::groupId($p) !== null ? $p : 'none';
    }

    /** Gruppens id for et grp:N-perspektiv, ellers null. */
    public static function groupId(string $perspective): ?int
    {
        return preg_match('/^grp:(\d+)$/', $perspective, $m) ? (int) $m[1] : null;
    }

    /** Må perspektivet se noget med denne effektive synlighed? */
    public static function allows(string $perspective, string $visibility): bool
    {
        return match ($perspective) {
            'admin' => true,
            'gk' => in_array($visibility, ['godkendte', 'offentlig'], true),
            'pub' => $visibility === 'offentlig',
            default => self::groupId($perspective) !== null && $visibility === 'offentlig', // grupper: det delte afgøres i Preview
        };
    }

    /** Synlighederne, et perspektiv må se (til SQL). @return list<string> */
    public static function visible(string $perspective): array
    {
        return match ($perspective) {
            'admin' => ['ikke_offentlig', 'godkendte', 'offentlig'],
            'gk' => ['godkendte', 'offentlig'],
            'pub' => ['offentlig'],
            default => self::groupId($perspective) !== null ? ['offentlig'] : [],
        };
    }

    /**
     * SQL-betingelse for, at kolonnen er synlig i perspektivet.
     * For en adgangsgruppe er "Offentlig" altid synlig, og "Kun godkendte" kun, når en af delingerne i $unlock findes.
     * "Ikke-offentlig" er aldrig synlig for en gruppe.
     * @param list<array{0:string,1:string}|string> $unlock [type, id-udtryk] eller en færdig SQL-betingelse
     */
    public static function sql(string $perspective, string $col, array $unlock = []): string
    {
        $gid = self::groupId($perspective);
        if ($gid === null) {
            $vis = self::visible($perspective);
            return $vis === [] ? '1=0' : "{$col} IN ('" . implode("','", $vis) . "')";
        }
        $parts = [];
        foreach ($unlock as $u) {
            $parts[] = is_string($u) ? $u : self::grant($gid, $u[0], $u[1]);
        }
        return $parts === [] ? "{$col} = 'offentlig'" : "({$col} = 'offentlig' OR ({$col} = 'godkendte' AND (" . implode(' OR ', $parts) . ')))';
    }

    /** "Delt med gruppen". $idExpr er altid et kolonnenavn eller et heltal fra koden – aldrig brugerinput. */
    public static function grant(int $gid, string $type, string $idExpr): string
    {
        if (!array_key_exists($type, \Fotoindeks\Access\Groups::TARGETS)) {
            throw new \InvalidArgumentException('Ukendt delingstype');
        }
        return 'EXISTS (SELECT 1 FROM ' . \Fotoindeks\Database\Db::t('access_grants') . " ag WHERE ag.group_id = {$gid} AND ag.target_type = '{$type}' AND ag.target_id = {$idExpr})";
    }

    /** Delinger, der låser et billede (alias i) op: begivenheden eller en markeret person, et band eller et motiv. */
    public static function imageUnlock(string $perspective): array
    {
        $gid = self::groupId($perspective);
        if ($gid === null) {
            return [];
        }
        $ag = \Fotoindeks\Database\Db::t('access_grants');
        return [
            ['event', 'i.event_id'],
            'EXISTS (SELECT 1 FROM ' . \Fotoindeks\Database\Db::t('image_persons') . " ip JOIN {$ag} agp ON agp.group_id = {$gid} AND agp.target_type = 'person' AND agp.target_id = ip.person_id WHERE ip.image_id = i.id)",
            'EXISTS (SELECT 1 FROM ' . \Fotoindeks\Database\Db::t('image_bands') . " ib JOIN {$ag} agb ON agb.group_id = {$gid} AND agb.target_type = 'band' AND agb.target_id = ib.band_id WHERE ib.image_id = i.id)",
            'EXISTS (SELECT 1 FROM ' . \Fotoindeks\Database\Db::t('image_motifs') . " im JOIN {$ag} agm ON agm.group_id = {$gid} AND agm.target_type = 'motif' AND agm.target_id = im.motif_id WHERE im.image_id = i.id)",
        ];
    }
}
