<?php
declare(strict_types=1);

namespace Fotoindeks\Domain;

use Fotoindeks\Database\Db;
use Fotoindeks\Media\Storage;

/**
 * Papirkurven: alt, der er slettet blødt, kan gendannes eller slettes endeligt.
 *
 * Endelig sletning fjerner kun posten og dens egne relationsrækker – aldrig fælles begivenheder,
 * billeder eller arkivlinks. En begivenhed med billeder kan ikke slettes endeligt, før billederne er flyttet eller slettet.
 * Relationerne slettes eksplicit, så det virker ens på MySQL (fremmednøgler) og SQLite (uden).
 */
final class Trash
{
    private const TYPES = [
        'persons' => ['kind' => 'person', 'label' => 'Person', 'name' => 'display_name'],
        'bands' => ['kind' => 'band', 'label' => 'Band', 'name' => 'name'],
        'organizations' => ['kind' => 'organization', 'label' => 'Organisation', 'name' => 'name'],
        'events' => ['kind' => 'event', 'label' => 'Begivenhed', 'name' => 'name'],
        'images' => ['kind' => 'image', 'label' => 'Billede', 'name' => 'caption'],
        'motifs' => ['kind' => 'motif', 'label' => 'Motiv', 'name' => 'name'],
    ];

    public static function list(): array
    {
        global $wpdb;
        $items = [];
        foreach (self::TYPES as $type => $c) {
            $extra = in_array($type, ['persons', 'bands'], true) ? ', merged_into' : ', NULL AS merged_into';
            foreach ($wpdb->get_results("SELECT id, uid, {$c['name']} AS name, deleted_at{$extra} FROM " . Db::t($type) . ' WHERE deleted_at IS NOT NULL ORDER BY deleted_at DESC', ARRAY_A) ?: [] as $r) {
                $item = ['type' => $type, 'kind' => $c['kind'], 'label' => $c['label'], 'uid' => $r['uid'], 'name' => $r['name'] ?: 'Billede uden billedtekst', 'deleted_at' => $r['deleted_at'], 'blocked' => self::blocked($type, (int) $r['id'])];
                if ($r['merged_into']) {
                    $item['merged_into'] = $wpdb->get_row($wpdb->prepare("SELECT uid, {$c['name']} AS name FROM " . Db::t($type) . ' WHERE id = %d', (int) $r['merged_into']), ARRAY_A);
                }
                if ($type === 'images') {
                    $item['thumb'] = Overview::thumb($r['uid']);
                }
                $items[] = $item;
            }
        }
        usort($items, static fn(array $a, array $b): int => strcmp((string) $b['deleted_at'], (string) $a['deleted_at']));
        return ['items' => $items, 'total' => count($items)];
    }

    private static function blocked(string $type, int $id): ?string
    {
        global $wpdb;
        if ($type === 'events') {
            $n = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . Db::t('images') . ' WHERE event_id = %d', $id));
            if ($n > 0) {
                return sprintf('Begivenheden har %d %s (også i papirkurven). Slet eller flyt dem først.', $n, $n === 1 ? 'billede' : 'billeder');
            }
        }
        return null;
    }

    public static function restore(string $type, string $uid): void
    {
        global $wpdb;
        match ($type) {
            'persons' => Persons::restore($uid),
            'bands' => Bands::restore($uid),
            'organizations' => Organizations::restore($uid),
            'events' => Events::restore($uid),
            'images' => Images::restore($uid),
            'motifs' => Motifs::restore($uid),
            default => throw new ValidationError('Ukendt type.', ['type' => 'ugyldig']),
        };
        if (in_array($type, ['persons', 'bands'], true)) {
            $wpdb->update(Db::t($type), ['merged_into' => null], ['uid' => $uid]);
        }
    }

    /** Sletter endeligt. Returnerer en kort beskrivelse til loggen. */
    public static function purge(string $type, string $uid): void
    {
        global $wpdb;
        $c = self::TYPES[$type] ?? throw new ValidationError('Ukendt type.', ['type' => 'ugyldig']);
        $row = $wpdb->get_row($wpdb->prepare("SELECT id, {$c['name']} AS name" . ($type === 'images' ? ', attachment_id' : '') . ' FROM ' . Db::t($type) . ' WHERE uid = %s AND deleted_at IS NOT NULL', $uid), ARRAY_A);
        if (!$row) {
            throw new ValidationError('Posten ligger ikke i papirkurven.', [], 404);
        }
        $id = (int) $row['id'];
        if ($reason = self::blocked($type, $id)) {
            throw new ValidationError($reason, ['uid' => 'blokeret'], 409);
        }
        $del = static function (string $table, array $where) use ($wpdb): void {
            $wpdb->delete(Db::t($table), $where);
        };
        $attachment = null;
        Db::transaction(static function () use ($type, $id, $c, $del, $wpdb, $row, &$attachment): void {
            switch ($type) {
                case 'persons':
                    $bands = $wpdb->get_col($wpdb->prepare('SELECT DISTINCT band_id FROM ' . Db::t('band_memberships') . ' WHERE person_id = %d', $id)) ?: [];
                    $events = $wpdb->get_col($wpdb->prepare('SELECT event_id FROM ' . Db::t('event_persons') . ' WHERE person_id = %d', $id)) ?: [];
                    foreach (['person_aliases', 'person_nationalities', 'person_external_links', 'person_categories', 'person_tags', 'band_memberships', 'organization_memberships', 'event_persons', 'photoshoot_persons', 'image_persons'] as $t) {
                        $del($t, ['person_id' => $id]);
                    }
                    $wpdb->update(Db::t('persons'), ['merged_into' => null], ['merged_into' => $id]);
                    foreach ($bands as $b) {
                        SearchIndex::syncBand((int) $b);
                    }
                    foreach ($events as $e) {
                        SearchIndex::syncEvent((int) $e);
                    }
                    break;
                case 'bands':
                    $persons = $wpdb->get_col($wpdb->prepare('SELECT DISTINCT person_id FROM ' . Db::t('band_memberships') . ' WHERE band_id = %d', $id)) ?: [];
                    foreach (['band_aliases', 'band_categories', 'band_tags', 'band_memberships', 'event_bands', 'photoshoot_bands', 'image_bands'] as $t) {
                        $del($t, ['band_id' => $id]);
                    }
                    $wpdb->update(Db::t('bands'), ['merged_into' => null], ['merged_into' => $id]);
                    foreach ($persons as $p) {
                        SearchIndex::syncPerson((int) $p);
                    }
                    break;
                case 'organizations':
                    foreach (['organization_aliases', 'organization_categories', 'organization_tags', 'organization_memberships', 'event_organizations', 'photoshoot_organizations'] as $t) {
                        $del($t, ['organization_id' => $id]);
                    }
                    break;
                case 'events':
                    $shoots = array_map('intval', $wpdb->get_col($wpdb->prepare('SELECT id FROM ' . Db::t('photoshoots') . ' WHERE event_id = %d', $id)) ?: []);
                    foreach ($shoots as $s) {
                        foreach (['photoshoot_persons', 'photoshoot_bands', 'photoshoot_organizations'] as $t) {
                            $del($t, ['photoshoot_id' => $s]);
                        }
                        $wpdb->delete(Db::t('archive_link_targets'), ['target_type' => 'photoshoot', 'target_id' => $s]);
                    }
                    $del('photoshoots', ['event_id' => $id]);
                    // Personer og bands mister kun denne deltagelse; deres tal genberegnes nedenfor.
                    $persons = $wpdb->get_col($wpdb->prepare('SELECT person_id FROM ' . Db::t('event_persons') . ' WHERE event_id = %d', $id)) ?: [];
                    $bands = $wpdb->get_col($wpdb->prepare('SELECT band_id FROM ' . Db::t('event_bands') . ' WHERE event_id = %d', $id)) ?: [];
                    foreach (['event_persons', 'event_bands', 'event_organizations', 'event_tags'] as $t) {
                        $del($t, ['event_id' => $id]);
                    }
                    $wpdb->update(Db::t('archive_links'), ['event_id' => null], ['event_id' => $id]);
                    foreach ($persons as $p) {
                        Status::refresh((int) $p);
                    }
                    foreach ($bands as $b) {
                        Status::refreshBand((int) $b);
                    }
                    break;
                case 'motifs':
                    // Billederne bevares; de mister kun markeringen med motivet.
                    foreach (['motif_aliases', 'motif_tags', 'image_motifs'] as $t) {
                        $del($t, ['motif_id' => $id]);
                    }
                    $wpdb->delete(Db::t('access_grants'), ['target_type' => 'motif', 'target_id' => $id]);
                    break;
                case 'images':
                    $attachment = (int) $row['attachment_id'];
                    $persons = $wpdb->get_col($wpdb->prepare('SELECT person_id FROM ' . Db::t('image_persons') . ' WHERE image_id = %d', $id)) ?: [];
                    $bands = $wpdb->get_col($wpdb->prepare('SELECT band_id FROM ' . Db::t('image_bands') . ' WHERE image_id = %d', $id)) ?: [];
                    foreach (['image_persons', 'image_bands', 'image_motifs', 'image_tags'] as $t) {
                        $del($t, ['image_id' => $id]);
                    }
                    $wpdb->update(Db::t('motifs'), ['primary_image_id' => null], ['primary_image_id' => $id]);
                    $wpdb->update(Db::t('persons'), ['primary_image_id' => null], ['primary_image_id' => $id]);
                    $wpdb->update(Db::t('bands'), ['primary_image_id' => null], ['primary_image_id' => $id]);
                    foreach ($persons as $p) {
                        Status::refresh((int) $p);
                    }
                    foreach ($bands as $b) {
                        Status::refreshBand((int) $b);
                    }
                    break;
            }
            if ($type !== 'images') {
                $wpdb->delete(Db::t('archive_link_targets'), ['target_type' => $c['kind'], 'target_id' => $id]);
            }
            $wpdb->delete(Db::t($type), ['id' => $id]);
            SearchIndex::remove($c['kind'], $id);
            Db::check('Posten kunne ikke slettes endeligt');
        });
        if ($attachment) {
            Storage::delete($attachment); // filerne fjernes først, når databasen er opdateret
        }
        AuditLog::log('slet_endeligt', $c['kind'], $uid, $c['label'] . ' slettet endeligt: ' . ($row['name'] ?: $uid));
    }

    /** Tømmer papirkurven (eller kun poster ældre end $days dage). Blokerede poster springes over. */
    public static function empty(int $days = 0): array
    {
        $done = 0;
        $skipped = [];
        // Billeder først, så begivenheder uden billeder bagefter kan slettes.
        foreach (['images', 'persons', 'bands', 'organizations', 'events'] as $type) {
            foreach (self::list()['items'] as $it) {
                if ($it['type'] !== $type) {
                    continue;
                }
                if ($days > 0 && strtotime($it['deleted_at'] . ' UTC') > time() - $days * DAY_IN_SECONDS) {
                    continue;
                }
                try {
                    self::purge($type, $it['uid']);
                    $done++;
                } catch (ValidationError $e) {
                    $skipped[] = ['uid' => $it['uid'], 'name' => $it['name'], 'reason' => $e->getMessage()];
                }
            }
        }
        return ['deleted' => $done, 'skipped' => $skipped];
    }
}
