<?php
declare(strict_types=1);

namespace Fotoindeks\Domain;

use Fotoindeks\Database\Db;
use Fotoindeks\Support\Settings;

/**
 * Billedgrænsen i lag – mest specifik vinder:
 *   1. personen/bandet ved begivenheden (event_persons / event_bands)
 *   2. personen/bandet selv
 *   3. begivenheden
 *   4. standarden (indstillingen images_default_limit; null = ingen grænse)
 * Hvert niveau er "arv", et tal eller "ingen grænse". Grænsen tælles pr. person/band pr. begivenhed
 * på tværs af fotograferinger. Billeder uden begivenhed har ingen grænse.
 * Sænkes en grænse, slettes intet: Der kan bare ikke tilføjes flere, før antallet er under grænsen.
 */
final class Limits
{
    private const KINDS = [
        'person' => ['table' => 'persons', 'rel' => 'event_persons', 'fk' => 'person_id', 'img' => 'image_persons', 'label' => 'person'],
        'band' => ['table' => 'bands', 'rel' => 'event_bands', 'fk' => 'band_id', 'img' => 'image_bands', 'label' => 'band'],
    ];

    /**
     * @return array{limit:?int,source:string,label:string,levels:list<array{level:string,mode:string,value:?int}>}
     */
    public static function resolve(string $kind, int $targetId, int $eventId): array
    {
        global $wpdb;
        $k = self::KINDS[$kind];
        $rel = $wpdb->get_row($wpdb->prepare('SELECT image_limit_mode AS m, image_limit AS v FROM ' . Db::t($k['rel']) . " WHERE event_id = %d AND {$k['fk']} = %d", $eventId, $targetId), ARRAY_A);
        $own = $wpdb->get_row($wpdb->prepare('SELECT image_limit_mode AS m, image_limit AS v, ' . ($kind === 'person' ? 'display_name' : 'name') . ' AS n FROM ' . Db::t($k['table']) . ' WHERE id = %d', $targetId), ARRAY_A);
        $ev = $wpdb->get_row($wpdb->prepare('SELECT image_limit_mode AS m, image_limit AS v, name AS n FROM ' . Db::t('events') . ' WHERE id = %d', $eventId), ARRAY_A);
        $default = Settings::get('images_default_limit');
        $levels = [
            ['level' => 'ved_begivenhed', 'mode' => (string) ($rel['m'] ?? 'arv'), 'value' => isset($rel['v']) ? (int) $rel['v'] : null],
            ['level' => $kind, 'mode' => (string) ($own['m'] ?? 'arv'), 'value' => isset($own['v']) ? (int) $own['v'] : null],
            ['level' => 'begivenhed', 'mode' => (string) ($ev['m'] ?? 'arv'), 'value' => isset($ev['v']) ? (int) $ev['v'] : null],
            ['level' => 'standard', 'mode' => $default === null || $default === '' ? 'ubegraenset' : 'tal', 'value' => $default === null || $default === '' ? null : (int) $default],
        ];
        $name = (string) ($own['n'] ?? '');
        $event = (string) ($ev['n'] ?? '');
        foreach ($levels as $l) {
            if ($l['mode'] === 'tal' || $l['mode'] === 'ubegraenset' || $l['level'] === 'standard') {
                $limit = $l['mode'] === 'tal' ? (int) $l['value'] : null;
                $label = match ($l['level']) {
                    'ved_begivenhed' => "sat for {$name} ved {$event}",
                    'person', 'band' => "sat for {$name}",
                    'begivenhed' => "sat for {$event}",
                    default => 'standard',
                };
                return ['limit' => $limit, 'source' => $l['level'], 'label' => $label, 'levels' => $levels];
            }
        }
        return ['limit' => null, 'source' => 'standard', 'label' => 'standard', 'levels' => $levels];
    }

    /** Antal (ikke-slettede) billeder af personen/bandet ved begivenheden – evt. uden bestemte billeder. */
    public static function count(string $kind, int $targetId, int $eventId, array $exceptImageIds = []): int
    {
        global $wpdb;
        $k = self::KINDS[$kind];
        $sql = 'SELECT COUNT(*) FROM ' . Db::t($k['img']) . ' x JOIN ' . Db::t('images') . " i ON i.id = x.image_id AND i.deleted_at IS NULL WHERE x.{$k['fk']} = %d AND i.event_id = %d";
        $args = [$targetId, $eventId];
        if ($exceptImageIds !== []) {
            $sql .= ' AND i.id NOT IN (' . Db::placeholders($exceptImageIds) . ')';
            array_push($args, ...$exceptImageIds);
        }
        return (int) $wpdb->get_var($wpdb->prepare($sql, ...$args));
    }

    /** Grænse, antal og forklaring til visning ("12 / 20 – sat for Ida ved Nordlys 2025"). */
    public static function status(string $kind, int $targetId, int $eventId): array
    {
        $r = self::resolve($kind, $targetId, $eventId);
        $n = self::count($kind, $targetId, $eventId);
        return $r + ['count' => $n, 'over' => $r['limit'] !== null && $n > $r['limit'], 'full' => $r['limit'] !== null && $n >= $r['limit']];
    }

    /**
     * Låser de berørte personer og bands til transaktionens slutning (SELECT … FOR UPDATE på MySQL),
     * så to samtidige uploads ikke tilsammen kan overskride grænsen.
     * @param array{person?:list<int>,band?:list<int>} $targets
     */
    public static function lock(array $targets): void
    {
        if (!Db::isMysql()) {
            return; // SQLite (kun udvikling) har én skriver ad gangen
        }
        global $wpdb;
        foreach (self::KINDS as $kind => $k) {
            $ids = array_values(array_unique(array_map('intval', $targets[$kind] ?? [])));
            if ($ids !== []) {
                $wpdb->get_col($wpdb->prepare('SELECT id FROM ' . Db::t($k['table']) . ' WHERE id IN (' . Db::placeholders($ids) . ') ORDER BY id FOR UPDATE', ...$ids));
            }
        }
    }

    /**
     * Kontrollerer, at det samlede antal efter en ændring ikke overstiger grænsen.
     * $after: [kind][targetId][eventId] => antal billeder efter ændringen. Kun stigninger kontrolleres,
     * så en sænket grænse aldrig blokerer for at fjerne eller omarrangere billeder.
     * @param array<string,array<int,array<int,array{before:int,after:int}>>> $changes
     */
    public static function assert(array $changes): void
    {
        $problems = [];
        foreach ($changes as $kind => $byTarget) {
            foreach ($byTarget as $targetId => $byEvent) {
                foreach ($byEvent as $eventId => $c) {
                    if ($c['after'] <= $c['before']) {
                        continue;
                    }
                    $r = self::resolve($kind, (int) $targetId, (int) $eventId);
                    if ($r['limit'] !== null && $c['after'] > $r['limit']) {
                        global $wpdb;
                        $name = (string) $wpdb->get_var($wpdb->prepare('SELECT ' . ($kind === 'person' ? 'display_name' : 'name') . ' FROM ' . Db::t(self::KINDS[$kind]['table']) . ' WHERE id = %d', $targetId));
                        $event = (string) $wpdb->get_var($wpdb->prepare('SELECT name FROM ' . Db::t('events') . ' WHERE id = %d', $eventId));
                        $problems[] = sprintf('%s har nået grænsen ved %s (%d, %s). Der ville blive %d billeder.', $name, $event, $r['limit'], $r['label'], $c['after']);
                    }
                }
            }
        }
        if ($problems !== []) {
            throw new ValidationError(implode(' ', $problems), ['limit' => 'overskredet'], 409);
        }
    }
}
