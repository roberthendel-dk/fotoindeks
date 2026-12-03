<?php
declare(strict_types=1);

namespace Fotoindeks\Domain;

use Fotoindeks\Database\Db;
use Fotoindeks\Support\Text;
use Fotoindeks\Support\Ulid;

/** Steder (spillested, by, land) og begivenhedsserier. Begge genbruges på tværs af begivenheder. */
final class Places
{
    /**
     * Finder eller opretter et sted. Samme navn og by (uden forskel på store/små bogstaver og accenter) giver samme sted.
     * @param array<string,mixed>|null $loc name, city, country
     */
    public static function ensureLocation(?array $loc): ?int
    {
        if ($loc === null) {
            return null;
        }
        $name = Text::clean((string) ($loc['name'] ?? ''));
        $city = Text::clean((string) ($loc['city'] ?? ''));
        $country = strtoupper(trim((string) ($loc['country'] ?? '')));
        if ($name === '' && $city === '') {
            return null;
        }
        if ($name === '') {
            $name = $city;
        }
        if ($country !== '' && !preg_match('/^[A-Z]{2}$/', $country)) {
            throw new ValidationError('Stedets land skal være en landekode med to bogstaver, fx DK.', ['location' => 'land']);
        }
        global $wpdb;
        $t = Db::t('locations');
        $key = Text::fold($name) . '|' . Text::fold($city);
        foreach ($wpdb->get_results($wpdb->prepare("SELECT id, name, city, country_code FROM {$t} WHERE name = %s OR city = %s OR name LIKE %s", $name, $city ?: $name, $wpdb->esc_like(mb_substr($name, 0, 3)) . '%'), ARRAY_A) ?: [] as $r) {
            if (Text::fold((string) $r['name']) . '|' . Text::fold((string) $r['city']) === $key) {
                if ($country !== '' && $r['country_code'] === null) {
                    $wpdb->update($t, ['country_code' => $country], ['id' => (int) $r['id']]);
                }
                return (int) $r['id'];
            }
        }
        $wpdb->insert($t, [
            'uid' => Ulid::generate(),
            'name' => mb_substr($name, 0, 160),
            'city' => $city === '' ? null : mb_substr($city, 0, 120),
            'country_code' => $country === '' ? null : $country,
            'created_at' => Db::now(),
            'updated_at' => Db::now(),
        ]);
        Db::check('Stedet kunne ikke gemmes');
        return (int) $wpdb->insert_id;
    }

    /** @return list<array{uid:string,name:string,city:?string,country:?string,events:int}> */
    public static function locations(): array
    {
        global $wpdb;
        $rows = $wpdb->get_results(
            'SELECT l.uid, l.name, l.city, l.country_code AS country, (SELECT COUNT(*) FROM ' . Db::t('events') . ' e WHERE e.location_id = l.id AND e.deleted_at IS NULL) AS events FROM ' . Db::t('locations') . ' l ORDER BY l.name',
            ARRAY_A
        ) ?: [];
        return array_map(static fn(array $r): array => ['uid' => $r['uid'], 'name' => $r['name'], 'city' => $r['city'], 'country' => $r['country'], 'events' => (int) $r['events']], $rows);
    }

    public static function locationIdForUid(string $uid): ?int
    {
        global $wpdb;
        $id = $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . Db::t('locations') . ' WHERE uid = %s', $uid));
        return $id === null ? null : (int) $id;
    }

    // ------------------------------------------------------------------ Serier

    /** Finder en serie ud fra uid, eller opretter en ny ud fra navn. */
    public static function ensureSeries(mixed $series): ?int
    {
        if ($series === null || $series === '' || $series === []) {
            return null;
        }
        global $wpdb;
        $t = Db::t('event_series');
        if (is_string($series)) {
            $id = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$t} WHERE uid = %s AND deleted_at IS NULL", $series));
            if ($id === null) {
                throw new ValidationError('Serien findes ikke.', ['series' => 'ukendt'], 404);
            }
            return (int) $id;
        }
        $name = Text::clean((string) ($series['name'] ?? ''));
        if ($name === '') {
            return null;
        }
        foreach ($wpdb->get_results("SELECT id, name FROM {$t} WHERE deleted_at IS NULL", ARRAY_A) ?: [] as $r) {
            if (Text::fold((string) $r['name']) === Text::fold($name)) {
                return (int) $r['id'];
            }
        }
        $uid = Ulid::generate();
        $wpdb->insert($t, ['uid' => $uid, 'slug' => self::uniqueSlug('event_series', $name), 'name' => mb_substr($name, 0, 255), 'created_at' => Db::now(), 'updated_at' => Db::now()]);
        Db::check('Serien kunne ikke oprettes');
        $id = (int) $wpdb->insert_id;
        SearchIndex::syncSeries($id);
        AuditLog::log('opret', 'series', $uid, 'Serie oprettet: ' . $name);
        return $id;
    }

    /** @return list<array<string,mixed>> */
    public static function series(): array
    {
        global $wpdb;
        $e = Db::t('events');
        $rows = $wpdb->get_results(
            'SELECT s.uid, s.name, s.visibility, (SELECT COUNT(*) FROM ' . $e . ' e WHERE e.series_id = s.id AND e.deleted_at IS NULL) AS events,
                    (SELECT MIN(e.start_year) FROM ' . $e . ' e WHERE e.series_id = s.id AND e.deleted_at IS NULL) AS first_year,
                    (SELECT MAX(e.start_year) FROM ' . $e . ' e WHERE e.series_id = s.id AND e.deleted_at IS NULL) AS last_year
             FROM ' . Db::t('event_series') . ' s WHERE s.deleted_at IS NULL ORDER BY s.name',
            ARRAY_A
        ) ?: [];
        return array_map(static fn(array $r): array => [
            'uid' => $r['uid'], 'name' => $r['name'], 'visibility' => $r['visibility'], 'events' => (int) $r['events'],
            'first_year' => $r['first_year'] === null ? null : (int) $r['first_year'], 'last_year' => $r['last_year'] === null ? null : (int) $r['last_year'],
        ], $rows);
    }

    /** @param array<string,mixed> $d name, visibility, description_public, notes_internal */
    public static function updateSeries(string $uid, array $d): void
    {
        global $wpdb;
        $t = Db::t('event_series');
        $id = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$t} WHERE uid = %s AND deleted_at IS NULL", $uid));
        if ($id === null) {
            throw new ValidationError('Serien findes ikke.', [], 404);
        }
        $in = new \Fotoindeks\Support\Input($d);
        $row = [];
        if ($in->has('name')) {
            $row['name'] = $in->name('name', 'Skriv seriens navn.');
        }
        if ($in->has('visibility')) {
            $row['visibility'] = $in->visibility();
        }
        foreach (['description_public', 'notes_internal'] as $k) {
            if ($in->has($k)) {
                $row[$k] = $in->longText($k);
            }
        }
        $in->throwIfErrors();
        $row['updated_at'] = Db::now();
        $wpdb->update($t, $row, ['id' => (int) $id]);
        Db::check('Serien kunne ikke gemmes');
        SearchIndex::syncSeries((int) $id);
        foreach ($wpdb->get_col($wpdb->prepare('SELECT id FROM ' . Db::t('events') . ' WHERE series_id = %d', (int) $id)) ?: [] as $eid) {
            SearchIndex::syncEvent((int) $eid);
        }
        AuditLog::log('ret', 'series', $uid, 'Serie ændret: ' . ($row['name'] ?? $uid));
    }

    /** Forslag til serie ud fra et begivenhedsnavn: "Nordlys Festival 2025" → serien "Nordlys Festival". */
    public static function suggestSeries(string $eventName): ?array
    {
        $base = Text::fold((string) preg_replace('/\b(19|20)\d{2}\b/u', '', $eventName));
        $base = trim((string) preg_replace('/\s+/', ' ', $base));
        if (mb_strlen($base) < 3) {
            return null;
        }
        foreach (self::series() as $s) {
            if (Text::fold((string) $s['name']) === $base) {
                return $s;
            }
        }
        return null;
    }

    public static function uniqueSlug(string $table, string $name, ?int $exceptId = null): string
    {
        global $wpdb;
        $base = Text::slug($name);
        $slug = $base;
        $n = 2;
        while (true) {
            $found = $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . Db::t($table) . ' WHERE slug = %s', $slug));
            if ($found === null || (int) $found === $exceptId) {
                return $slug;
            }
            $slug = $base . '-' . $n++;
        }
    }
}
