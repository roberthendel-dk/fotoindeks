<?php
declare(strict_types=1);

namespace Fotoindeks\Domain;

use Fotoindeks\Database\Db;
use Fotoindeks\Media\ImageEndpoint;
use Fotoindeks\Support\Text;
use Fotoindeks\Support\Ulid;

/**
 * Oversigterne (06-sortering-og-filtre.md): personer, bands, organisationer, begivenheder og billeder
 * med to sorteringsniveauer, gruppering med antal, felter med flere værdier, filtre og sidevisning.
 *
 * Hver dimension er en SQL-forespørgsel, der giver (id, k, l) – nøgle og visningsnavn – for alle poster af typen.
 * Felter med flere værdier (person, band, tag, kategori …) giver flere rækker pr. post.
 * Filtre: OG mellem dimensioner, ELLER inden for samme dimension; intervaller som "a..b".
 * Gruppering: en post står under hver af sine værdier; totalen tæller hver post én gang. Manglende værdi samles sidst.
 * Sortering på et felt med flere værdier bruger den første værdi alfabetisk.
 * Kun til administrationen (alt, der ikke ligger i papirkurven – eller kun papirkurven).
 */
final class Overview
{
    public const TYPES = ['persons' => 'Personer', 'bands' => 'Bands', 'organizations' => 'Organisationer', 'events' => 'Begivenheder', 'images' => 'Billeder'];
    private const MONTHS = ['januar', 'februar', 'marts', 'april', 'maj', 'juni', 'juli', 'august', 'september', 'oktober', 'november', 'december'];
    private const VIS = ['ikke_offentlig' => 'Ikke-offentlig', 'godkendte' => 'Kun godkendte', 'offentlig' => 'Offentlig'];

    /** @var array<string,array<int,list<array{0:string,1:string}>>> cache pr. forespørgsel */
    private static array $cache = [];

    // ------------------------------------------------------------------ Dimensioner

    /**
     * @return array<string,array{label:string,kind:string,group:bool,sql:string}>
     * kind: text (alfabetisk), num, date ('YYYY-MM-DD'), year, month, ref (uid → navn), enum
     */
    public static function dims(string $type): array
    {
        $t = static fn(string $n): string => Db::t($n);
        $yearOf = static fn(string $col): string => "CASE WHEN {$col} IS NULL OR {$col} LIKE '0000%' THEN NULL ELSE SUBSTR({$col}, 1, 4) END";
        $monthOf = static fn(string $col): string => "CASE WHEN {$col} IS NULL OR SUBSTR({$col}, 6, 2) = '00' THEN NULL ELSE SUBSTR({$col}, 6, 2) END";
        $common = static fn(string $tbl): array => [
            'oprettet' => ['label' => 'Oprettet', 'kind' => 'date', 'group' => false, 'sql' => "SELECT id, SUBSTR(created_at, 1, 10) AS k, SUBSTR(created_at, 1, 10) AS l FROM {$t($tbl)}"],
            'aendret' => ['label' => 'Senest ændret', 'kind' => 'date', 'group' => false, 'sql' => "SELECT id, SUBSTR(updated_at, 1, 10) AS k, SUBSTR(updated_at, 1, 10) AS l FROM {$t($tbl)}"],
            'synlighed' => ['label' => 'Synlighed', 'kind' => 'enum', 'group' => true, 'sql' => "SELECT id, visibility AS k, visibility AS l FROM {$t($tbl)}"],
        ];
        $catDims = static function (string $rel, string $fk) use ($t): array {
            return [
                'hovedkategori' => ['label' => 'Kategori', 'kind' => 'ref', 'group' => true, 'sql' => "SELECT x.{$fk} AS id, COALESCE(pc.uid, c.uid) AS k, COALESCE(pc.name, c.name) AS l FROM {$t($rel)} x JOIN {$t('categories')} c ON c.id = x.category_id LEFT JOIN {$t('categories')} pc ON pc.id = c.parent_id"],
                'kategori' => ['label' => 'Underkategori', 'kind' => 'ref', 'group' => true, 'sql' => "SELECT x.{$fk} AS id, c.uid AS k, c.name AS l FROM {$t($rel)} x JOIN {$t('categories')} c ON c.id = x.category_id"],
            ];
        };
        $tagDim = static fn(string $rel, string $fk): array => ['tag' => ['label' => 'Tag', 'kind' => 'ref', 'group' => true, 'sql' => "SELECT x.{$fk} AS id, g.name AS k, g.name AS l FROM {$t($rel)} x JOIN {$t('tags')} g ON g.id = x.tag_id"]];
        // Begivenheder, en person/et band har deltaget i (ikke "ikke bekræftet"), og deres år, sted, by og serie.
        $evDims = static function (string $rel, string $fk, string $extra = '') use ($t, $yearOf): array {
            $base = "FROM {$t($rel)} x JOIN {$t('events')} e ON e.id = x.event_id AND e.deleted_at IS NULL {$extra}";
            return [
                'aar' => ['label' => 'År', 'kind' => 'year', 'group' => true, 'sql' => "SELECT DISTINCT x.{$fk} AS id, {$yearOf('e.sort_date')} AS k, {$yearOf('e.sort_date')} AS l {$base}"],
                'begivenhed' => ['label' => 'Begivenhed', 'kind' => 'ref', 'group' => true, 'sql' => "SELECT x.{$fk} AS id, e.uid AS k, e.name AS l {$base}"],
                'serie' => ['label' => 'Serie', 'kind' => 'ref', 'group' => true, 'sql' => "SELECT DISTINCT x.{$fk} AS id, s.uid AS k, s.name AS l {$base} JOIN {$t('event_series')} s ON s.id = e.series_id"],
                'sted' => ['label' => 'Sted', 'kind' => 'ref', 'group' => true, 'sql' => "SELECT DISTINCT x.{$fk} AS id, lo.uid AS k, lo.name AS l {$base} JOIN {$t('locations')} lo ON lo.id = e.location_id"],
                'by' => ['label' => 'By', 'kind' => 'text', 'group' => true, 'sql' => "SELECT DISTINCT x.{$fk} AS id, lo.city AS k, lo.city AS l {$base} JOIN {$t('locations')} lo ON lo.id = e.location_id WHERE lo.city IS NOT NULL"],
            ];
        };
        $counts = static fn(string $tbl): array => [
            'antal_begivenheder' => ['label' => 'Antal begivenheder', 'kind' => 'num', 'group' => false, 'sql' => "SELECT id, event_count AS k, event_count AS l FROM {$t($tbl)}"],
            'antal_billeder' => ['label' => 'Antal billeder', 'kind' => 'num', 'group' => false, 'sql' => "SELECT id, image_count AS k, image_count AS l FROM {$t($tbl)}"],
            'foerste' => ['label' => 'Første fotografering', 'kind' => 'date', 'group' => false, 'sql' => "SELECT id, first_photo_date AS k, first_photo_date AS l FROM {$t($tbl)} WHERE first_photo_date IS NOT NULL"],
            'seneste' => ['label' => 'Seneste fotografering', 'kind' => 'date', 'group' => false, 'sql' => "SELECT id, last_photo_date AS k, last_photo_date AS l FROM {$t($tbl)} WHERE last_photo_date IS NOT NULL"],
        ];

        return match ($type) {
            'persons' => [
                'navn' => ['label' => 'Navn', 'kind' => 'text', 'group' => false, 'sql' => "SELECT id, sort_name AS k, display_name AS l FROM {$t('persons')}"],
                'bogstav' => ['label' => 'Forbogstav', 'kind' => 'letter', 'group' => true, 'sql' => "SELECT id, sort_letter AS k, sort_letter AS l FROM {$t('persons')}"],
                'efternavn' => ['label' => 'Efternavn', 'kind' => 'text', 'group' => false, 'sql' => "SELECT id, last_name AS k, last_name AS l FROM {$t('persons')} WHERE last_name IS NOT NULL AND last_name <> ''"],
                'status' => ['label' => 'Fotograferingsstatus', 'kind' => 'enum', 'group' => true, 'sql' => "SELECT id, status_cached AS k, status_cached AS l FROM {$t('persons')}"],
                'nationalitet' => ['label' => 'Nationalitet', 'kind' => 'text', 'group' => true, 'sql' => "SELECT person_id AS id, country_code AS k, country_code AS l FROM {$t('person_nationalities')}"],
                'band' => ['label' => 'Band', 'kind' => 'ref', 'group' => true, 'sql' => "SELECT DISTINCT m.person_id AS id, b.uid AS k, b.name AS l FROM {$t('band_memberships')} m JOIN {$t('bands')} b ON b.id = m.band_id AND b.deleted_at IS NULL"],
                'organisation' => ['label' => 'Organisation', 'kind' => 'ref', 'group' => true, 'sql' => "SELECT DISTINCT m.person_id AS id, o.uid AS k, o.name AS l FROM {$t('organization_memberships')} m JOIN {$t('organizations')} o ON o.id = m.organization_id AND o.deleted_at IS NULL"],
            ] + $catDims('person_categories', 'person_id') + $tagDim('person_tags', 'person_id') + $evDims('event_persons', 'person_id', "AND x.participation <> 'relateret'") + $counts('persons') + $common('persons'),
            'bands' => [
                'navn' => ['label' => 'Navn', 'kind' => 'text', 'group' => false, 'sql' => "SELECT id, sort_name AS k, name AS l FROM {$t('bands')}"],
                'bogstav' => ['label' => 'Forbogstav', 'kind' => 'letter', 'group' => true, 'sql' => "SELECT id, sort_letter AS k, sort_letter AS l FROM {$t('bands')}"],
                'genre' => ['label' => 'Genre', 'kind' => 'text', 'group' => true, 'sql' => "SELECT id, genre AS k, genre AS l FROM {$t('bands')} WHERE genre IS NOT NULL AND genre <> ''"],
                'land' => ['label' => 'Land', 'kind' => 'text', 'group' => true, 'sql' => "SELECT id, country_code AS k, country_code AS l FROM {$t('bands')} WHERE country_code IS NOT NULL"],
                'person' => ['label' => 'Medlem', 'kind' => 'ref', 'group' => true, 'sql' => "SELECT DISTINCT m.band_id AS id, p.uid AS k, p.display_name AS l FROM {$t('band_memberships')} m JOIN {$t('persons')} p ON p.id = m.person_id AND p.deleted_at IS NULL"],
            ] + $catDims('band_categories', 'band_id') + $tagDim('band_tags', 'band_id') + $evDims('event_bands', 'band_id') + $counts('bands') + $common('bands'),
            'organizations' => [
                'navn' => ['label' => 'Navn', 'kind' => 'text', 'group' => false, 'sql' => "SELECT id, sort_name AS k, name AS l FROM {$t('organizations')}"],
                'bogstav' => ['label' => 'Forbogstav', 'kind' => 'letter', 'group' => true, 'sql' => "SELECT id, sort_letter AS k, sort_letter AS l FROM {$t('organizations')}"],
                'type' => ['label' => 'Type', 'kind' => 'ref', 'group' => true, 'sql' => "SELECT o.id, CAST(ty.id AS CHAR) AS k, ty.name AS l FROM {$t('organizations')} o JOIN {$t('organization_types')} ty ON ty.id = o.type_id"],
                'by' => ['label' => 'By', 'kind' => 'text', 'group' => true, 'sql' => "SELECT id, city AS k, city AS l FROM {$t('organizations')} WHERE city IS NOT NULL AND city <> ''"],
                'land' => ['label' => 'Land', 'kind' => 'text', 'group' => true, 'sql' => "SELECT id, country_code AS k, country_code AS l FROM {$t('organizations')} WHERE country_code IS NOT NULL"],
                'person' => ['label' => 'Person', 'kind' => 'ref', 'group' => true, 'sql' => "SELECT DISTINCT m.organization_id AS id, p.uid AS k, p.display_name AS l FROM {$t('organization_memberships')} m JOIN {$t('persons')} p ON p.id = m.person_id AND p.deleted_at IS NULL"],
                'begivenhed' => ['label' => 'Begivenhed', 'kind' => 'ref', 'group' => true, 'sql' => "SELECT x.organization_id AS id, e.uid AS k, e.name AS l FROM {$t('event_organizations')} x JOIN {$t('events')} e ON e.id = x.event_id AND e.deleted_at IS NULL"],
            ] + $catDims('organization_categories', 'organization_id') + $tagDim('organization_tags', 'organization_id') + $common('organizations'),
            'events' => [
                'dato' => ['label' => 'Dato', 'kind' => 'date', 'group' => false, 'sql' => "SELECT id, sort_date AS k, sort_date AS l FROM {$t('events')} WHERE sort_date IS NOT NULL"],
                'aar' => ['label' => 'År', 'kind' => 'year', 'group' => true, 'sql' => "SELECT id, {$yearOf('sort_date')} AS k, {$yearOf('sort_date')} AS l FROM {$t('events')}"],
                'maaned' => ['label' => 'Måned', 'kind' => 'month', 'group' => true, 'sql' => "SELECT id, {$monthOf('sort_date')} AS k, {$monthOf('sort_date')} AS l FROM {$t('events')}"],
                'navn' => ['label' => 'Navn', 'kind' => 'text', 'group' => false, 'sql' => "SELECT id, name AS k, name AS l FROM {$t('events')}"],
                'type' => ['label' => 'Begivenhedstype', 'kind' => 'ref', 'group' => true, 'sql' => "SELECT e.id, CAST(ty.id AS CHAR) AS k, ty.name AS l FROM {$t('events')} e JOIN {$t('event_types')} ty ON ty.id = e.event_type_id"],
                'serie' => ['label' => 'Serie', 'kind' => 'ref', 'group' => true, 'sql' => "SELECT e.id, s.uid AS k, s.name AS l FROM {$t('events')} e JOIN {$t('event_series')} s ON s.id = e.series_id"],
                'sted' => ['label' => 'Sted', 'kind' => 'ref', 'group' => true, 'sql' => "SELECT e.id, lo.uid AS k, lo.name AS l FROM {$t('events')} e JOIN {$t('locations')} lo ON lo.id = e.location_id"],
                'by' => ['label' => 'By', 'kind' => 'text', 'group' => true, 'sql' => "SELECT e.id, lo.city AS k, lo.city AS l FROM {$t('events')} e JOIN {$t('locations')} lo ON lo.id = e.location_id WHERE lo.city IS NOT NULL"],
                'land' => ['label' => 'Land', 'kind' => 'text', 'group' => true, 'sql' => "SELECT e.id, lo.country_code AS k, lo.country_code AS l FROM {$t('events')} e JOIN {$t('locations')} lo ON lo.id = e.location_id WHERE lo.country_code IS NOT NULL"],
                'person' => ['label' => 'Person', 'kind' => 'ref', 'group' => true, 'sql' => "SELECT x.event_id AS id, p.uid AS k, p.display_name AS l FROM {$t('event_persons')} x JOIN {$t('persons')} p ON p.id = x.person_id AND p.deleted_at IS NULL"],
                'band' => ['label' => 'Band', 'kind' => 'ref', 'group' => true, 'sql' => "SELECT x.event_id AS id, b.uid AS k, b.name AS l FROM {$t('event_bands')} x JOIN {$t('bands')} b ON b.id = x.band_id AND b.deleted_at IS NULL"],
                'organisation' => ['label' => 'Organisation', 'kind' => 'ref', 'group' => true, 'sql' => "SELECT x.event_id AS id, o.uid AS k, o.name AS l FROM {$t('event_organizations')} x JOIN {$t('organizations')} o ON o.id = x.organization_id AND o.deleted_at IS NULL"],
                'antal_billeder' => ['label' => 'Antal billeder', 'kind' => 'num', 'group' => false, 'sql' => "SELECT e.id, (SELECT COUNT(*) FROM {$t('images')} i WHERE i.event_id = e.id AND i.deleted_at IS NULL) AS k, NULL AS l FROM {$t('events')} e"],
                'antal_deltagere' => ['label' => 'Antal deltagere', 'kind' => 'num', 'group' => false, 'sql' => "SELECT e.id, (SELECT COUNT(*) FROM {$t('event_persons')} x WHERE x.event_id = e.id) + (SELECT COUNT(*) FROM {$t('event_bands')} x WHERE x.event_id = e.id) AS k, NULL AS l FROM {$t('events')} e"],
            ] + $tagDim('event_tags', 'event_id') + $common('events'),
            'images' => [
                'dato' => ['label' => 'Dato', 'kind' => 'date', 'group' => false, 'sql' => "SELECT id, sort_date AS k, sort_date AS l FROM {$t('images')} WHERE sort_date IS NOT NULL"],
                'aar' => ['label' => 'År', 'kind' => 'year', 'group' => true, 'sql' => "SELECT id, {$yearOf('sort_date')} AS k, {$yearOf('sort_date')} AS l FROM {$t('images')}"],
                'maaned' => ['label' => 'Måned', 'kind' => 'month', 'group' => true, 'sql' => "SELECT id, {$monthOf('sort_date')} AS k, {$monthOf('sort_date')} AS l FROM {$t('images')}"],
                'begivenhed' => ['label' => 'Begivenhed', 'kind' => 'ref', 'group' => true, 'sql' => "SELECT i.id, e.uid AS k, e.name AS l FROM {$t('images')} i JOIN {$t('events')} e ON e.id = i.event_id"],
                'serie' => ['label' => 'Serie', 'kind' => 'ref', 'group' => true, 'sql' => "SELECT i.id, s.uid AS k, s.name AS l FROM {$t('images')} i JOIN {$t('events')} e ON e.id = i.event_id JOIN {$t('event_series')} s ON s.id = e.series_id"],
                'type' => ['label' => 'Begivenhedstype', 'kind' => 'ref', 'group' => true, 'sql' => "SELECT i.id, CAST(ty.id AS CHAR) AS k, ty.name AS l FROM {$t('images')} i JOIN {$t('events')} e ON e.id = i.event_id JOIN {$t('event_types')} ty ON ty.id = e.event_type_id"],
                'sted' => ['label' => 'Sted', 'kind' => 'ref', 'group' => true, 'sql' => "SELECT i.id, lo.uid AS k, lo.name AS l FROM {$t('images')} i LEFT JOIN {$t('events')} e ON e.id = i.event_id JOIN {$t('locations')} lo ON lo.id = COALESCE(i.location_id, e.location_id)"],
                'by' => ['label' => 'By', 'kind' => 'text', 'group' => true, 'sql' => "SELECT i.id, lo.city AS k, lo.city AS l FROM {$t('images')} i LEFT JOIN {$t('events')} e ON e.id = i.event_id JOIN {$t('locations')} lo ON lo.id = COALESCE(i.location_id, e.location_id) WHERE lo.city IS NOT NULL"],
                'person' => ['label' => 'Person', 'kind' => 'ref', 'group' => true, 'sql' => "SELECT x.image_id AS id, p.uid AS k, p.display_name AS l FROM {$t('image_persons')} x JOIN {$t('persons')} p ON p.id = x.person_id AND p.deleted_at IS NULL"],
                'band' => ['label' => 'Band', 'kind' => 'ref', 'group' => true, 'sql' => "SELECT x.image_id AS id, b.uid AS k, b.name AS l FROM {$t('image_bands')} x JOIN {$t('bands')} b ON b.id = x.band_id AND b.deleted_at IS NULL"],
                'oprettet' => ['label' => 'Uploadet', 'kind' => 'date', 'group' => false, 'sql' => "SELECT id, SUBSTR(created_at, 1, 10) AS k, SUBSTR(created_at, 1, 10) AS l FROM {$t('images')}"],
                'synlighed' => ['label' => 'Synlighed', 'kind' => 'enum', 'group' => true, 'sql' => "SELECT id, visibility AS k, visibility AS l FROM {$t('images')}"],
            ] + $tagDim('image_tags', 'image_id'),
            default => throw new ValidationError('Ukendt oversigt.', ['type' => 'ugyldig'], 404),
        };
    }

    /** Dimensioner til brugerfladen (uden SQL). */
    public static function meta(): array
    {
        $out = [];
        foreach (self::TYPES as $type => $label) {
            $dims = [];
            foreach (self::dims($type) as $k => $d) {
                $dims[] = ['key' => $k, 'label' => $d['label'], 'kind' => $d['kind'], 'group' => $d['group']];
            }
            $out[] = ['type' => $type, 'label' => $label, 'dims' => $dims];
        }
        return $out;
    }

    /** @return array<int,list<array{0:string,1:string}>> id → [[k, l], …] */
    private static function values(string $type, string $dim): array
    {
        $key = $type . ':' . $dim;
        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }
        global $wpdb;
        $d = self::dims($type)[$dim] ?? throw new ValidationError('Ukendt felt: ' . $dim, ['dim' => 'ugyldig']);
        $out = [];
        foreach ($wpdb->get_results($d['sql'], ARRAY_N) ?: [] as [$id, $k, $l]) {
            if ($k === null || $k === '') {
                continue;
            }
            $out[(int) $id][] = [(string) $k, (string) ($l ?? $k)];
        }
        Db::check('Oversigten kunne ikke hentes');
        return self::$cache[$key] = $out;
    }

    public static function reset(): void
    {
        self::$cache = [];
    }

    private static function label(string $type, string $dim, string $k, string $l): string
    {
        $kind = self::dims($type)[$dim]['kind'];
        return match (true) {
            $kind === 'month' => self::MONTHS[(int) $k - 1] ?? $l,
            $dim === 'synlighed' => self::VIS[$k] ?? $l,
            $dim === 'status' => Status::LABELS[$k] ?? $l,
            $kind === 'letter' && $k === '#' => '0–9',
            default => $l,
        };
    }

    // ------------------------------------------------------------------ Forespørgsel

    /**
     * @param array<string,mixed> $q type, q, f[dim] (kommasepareret eller "a..b"), s1/s2 ("dim:asc|desc"), g, collapsed, trash, page, per_page
     */
    public static function query(array $q): array
    {
        global $wpdb;
        $type = (string) ($q['type'] ?? 'persons');
        if (!isset(self::TYPES[$type])) {
            throw new ValidationError('Ukendt oversigt.', ['type' => 'ugyldig']);
        }
        if (empty($q['_keep_cache'])) {
            self::$cache = []; // værdierne gælder kun for én forespørgsel
        }
        $dims = self::dims($type);
        $table = Db::t($type);
        $trash = !empty($q['trash']);
        $ids = array_map('intval', $wpdb->get_col("SELECT id FROM {$table} WHERE deleted_at " . ($trash ? 'IS NOT NULL' : 'IS NULL')) ?: []);

        // Fritekst.
        $text = Text::clean((string) ($q['q'] ?? ''));
        if ($text !== '') {
            if ($type === 'images') {
                $like = '%' . $wpdb->esc_like($text) . '%';
                $hit = array_map('intval', $wpdb->get_col($wpdb->prepare(
                    "SELECT i.id FROM {$table} i LEFT JOIN " . Db::t('events') . ' e ON e.id = i.event_id WHERE i.caption LIKE %s OR e.name LIKE %s
                     OR EXISTS (SELECT 1 FROM ' . Db::t('image_persons') . ' x JOIN ' . Db::t('persons') . ' p ON p.id = x.person_id WHERE x.image_id = i.id AND p.display_name LIKE %s)
                     OR EXISTS (SELECT 1 FROM ' . Db::t('image_bands') . ' x JOIN ' . Db::t('bands') . ' b ON b.id = x.band_id WHERE x.image_id = i.id AND b.name LIKE %s)',
                    $like, $like, $like, $like
                )) ?: []);
            } else {
                $hit = array_keys(SearchIndex::find(['persons' => 'person', 'bands' => 'band', 'organizations' => 'organization', 'events' => 'event'][$type], $text, 5000));
            }
            $ids = array_values(array_intersect($ids, $hit));
        }

        // Filtre: OG mellem dimensioner, ELLER inden for samme.
        $filters = [];
        foreach ((array) ($q['f'] ?? []) as $dim => $raw) {
            $raw = trim((string) $raw);
            if ($raw === '' || !isset($dims[$dim])) {
                continue;
            }
            $filters[$dim] = $raw;
            $vals = self::values($type, (string) $dim);
            if (str_contains($raw, '..')) {
                [$from, $to] = array_map('trim', explode('..', $raw, 2));
                $num = in_array($dims[$dim]['kind'], ['num', 'year', 'month'], true);
                $ids = array_values(array_filter($ids, static function (int $id) use ($vals, $from, $to, $num): bool {
                    foreach ($vals[$id] ?? [] as [$k]) {
                        $ok = ($from === '' || ($num ? (float) $k >= (float) $from : strcmp($k, $from) >= 0))
                            && ($to === '' || ($num ? (float) $k <= (float) $to : strcmp(substr($k, 0, strlen($to)), $to) <= 0));
                        if ($ok) {
                            return true;
                        }
                    }
                    return false;
                }));
            } else {
                $want = array_flip(array_map('trim', explode(',', $raw)));
                $none = isset($want['__ingen__']);
                $ids = array_values(array_filter($ids, static function (int $id) use ($vals, $want, $none): bool {
                    if ($none && empty($vals[$id])) {
                        return true;
                    }
                    foreach ($vals[$id] ?? [] as [$k]) {
                        if (isset($want[$k])) {
                            return true;
                        }
                    }
                    return false;
                }));
            }
        }

        // Sortering i to niveauer; manglende værdier altid sidst.
        $levels = [];
        foreach (['s1', 's2'] as $sk) {
            if (!empty($q[$sk])) {
                [$dim, $dir] = array_pad(explode(':', (string) $q[$sk], 2), 2, 'asc');
                if (isset($dims[$dim])) {
                    $levels[] = [$dim, $dir === 'desc'];
                }
            }
        }
        $default = ['persons' => 'navn', 'bands' => 'navn', 'organizations' => 'navn', 'events' => 'dato', 'images' => 'dato'][$type];
        if ($levels === []) {
            $levels[] = [$default, in_array($type, ['events', 'images'], true)];
        }
        $levels[] = [$default === 'dato' ? 'navn' : 'navn', false];
        $sortKeys = [];
        foreach ($levels as [$dim, $desc]) {
            if (!isset($dims[$dim])) {
                continue;
            }
            $vals = self::values($type, $dim);
            $kind = $dims[$dim]['kind'];
            $map = [];
            foreach ($ids as $id) {
                $vs = $vals[$id] ?? [];
                if ($vs === []) {
                    $map[$id] = null;
                    continue;
                }
                // Flere værdier: den første alfabetisk (eller laveste tal/dato).
                usort($vs, static fn(array $a, array $b): int => self::cmp($kind, $a, $b));
                $map[$id] = $vs[0];
            }
            $sortKeys[] = [$map, $desc, $kind];
        }
        usort($ids, static function (int $a, int $b) use ($sortKeys): int {
            foreach ($sortKeys as [$map, $desc, $kind]) {
                $va = $map[$a] ?? null;
                $vb = $map[$b] ?? null;
                if ($va === null || $vb === null) {
                    if ($va === $vb) {
                        continue;
                    }
                    return $va === null ? 1 : -1;
                }
                $c = self::cmp($kind, $va, $vb);
                if ($c !== 0) {
                    return $desc ? -$c : $c;
                }
            }
            return $a <=> $b;
        });

        // Gruppering.
        $perPage = max(10, min(200, (int) ($q['per_page'] ?? 60)));
        $page = max(1, (int) ($q['page'] ?? 1));
        $groupDim = (string) ($q['g'] ?? '');
        $groups = [];
        $sequence = []; // [groupKey, id]
        if ($groupDim !== '' && isset($dims[$groupDim]) && $dims[$groupDim]['group']) {
            $vals = self::values($type, $groupDim);
            $kind = $dims[$groupDim]['kind'];
            $byGroup = [];
            $labels = [];
            foreach ($ids as $id) {
                $vs = $vals[$id] ?? [];
                if ($vs === []) {
                    $byGroup['__ingen__'][] = $id;
                    continue;
                }
                $seen = [];
                foreach ($vs as [$k, $l]) {
                    if (isset($seen[$k])) {
                        continue;
                    }
                    $seen[$k] = true;
                    $byGroup[$k][] = $id;
                    $labels[$k] ??= [$k, $l];
                }
            }
            $keys = array_keys($byGroup);
            $groupDesc = isset($levels[0]) && $levels[0][0] === $groupDim ? $levels[0][1] : in_array($kind, ['year', 'date'], true);
            usort($keys, static function ($a, $b) use ($labels, $kind, $groupDesc): int {
                if ($a === '__ingen__' || $b === '__ingen__') {
                    return $a === $b ? 0 : ($a === '__ingen__' ? 1 : -1);
                }
                $c = self::cmp($kind, $labels[$a], $labels[$b]);
                return $groupDesc ? -$c : $c;
            });
            $collapsed = array_flip(array_filter(explode(',', (string) ($q['collapsed'] ?? ''))));
            foreach ($keys as $k) {
                $k = (string) $k;
                $groups[] = ['key' => $k, 'label' => $k === '__ingen__' ? 'Uden ' . mb_strtolower($dims[$groupDim]['label']) : self::label($type, $groupDim, ...$labels[$k]), 'count' => count($byGroup[$k]), 'collapsed' => isset($collapsed[$k])];
                if (!isset($collapsed[$k])) {
                    foreach ($byGroup[$k] as $id) {
                        $sequence[] = [$k, $id];
                    }
                }
            }
        } else {
            foreach ($ids as $id) {
                $sequence[] = [null, $id];
            }
        }
        $slice = array_slice($sequence, ($page - 1) * $perPage, $perPage);
        $rowIds = array_values(array_unique(array_map(static fn(array $s): int => $s[1], $slice)));
        $rows = self::rows($type, $rowIds);
        $groupVals = $groupDim !== '' && isset($dims[$groupDim]) ? self::values($type, $groupDim) : [];
        $items = [];
        foreach ($slice as [$gk, $id]) {
            if (!isset($rows[$id])) {
                continue;
            }
            $item = $rows[$id] + ['group' => $gk];
            if ($gk !== null && $gk !== '__ingen__') {
                // "Også under …" for felter med flere værdier.
                $also = [];
                foreach ($groupVals[$id] ?? [] as [$k, $l]) {
                    if ($k !== $gk) {
                        $also[$k] = self::label($type, $groupDim, $k, $l);
                    }
                }
                $item['also'] = array_values($also);
            }
            $items[] = $item;
        }
        return [
            'type' => $type, 'total' => count($ids), 'entries' => count($sequence), 'page' => $page, 'per_page' => $perPage,
            'pages' => (int) max(1, ceil(count($sequence) / $perPage)), 'groups' => $groups, 'items' => $items,
            'applied' => ['q' => $text, 'f' => $filters, 'g' => $groupDim, 'sort' => array_map(static fn(array $l): string => $l[0] . ':' . ($l[1] ? 'desc' : 'asc'), array_slice($levels, 0, -1))],
        ];
    }

    /** Alle id'er, der matcher (til eksport og masseredigering af "alle filtrerede"). @return list<int> */
    public static function ids(array $q): array
    {
        $q['per_page'] = 200;
        $q['g'] = '';
        $out = [];
        $q['page'] = 1;
        self::$cache = [];
        $q['_keep_cache'] = true;
        do {
            $r = self::query($q);
            foreach ($r['items'] as $it) {
                $out[] = $it['id'];
            }
            $q['page']++;
        } while ($q['page'] <= $r['pages']);
        return $out;
    }

    /** @param array{0:string,1:string} $a */
    private static function cmp(string $kind, array $a, array $b): int
    {
        return match ($kind) {
            'num', 'year', 'month' => (float) $a[0] <=> (float) $b[0],
            'date' => strcmp($a[0], $b[0]),
            'letter' => Persons::collate($a[0] === '#' ? '~' : $a[0], $b[0] === '#' ? '~' : $b[0]),
            default => Persons::collate($a[1], $b[1]),
        };
    }

    /** Visningsrækker pr. type (kun til administrationen). @return array<int,array<string,mixed>> */
    private static function rows(string $type, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        global $wpdb;
        $ph = Db::placeholders($ids);
        $out = [];
        $names = static function (string $sql) use ($wpdb, $ids): array {
            $m = [];
            foreach ($wpdb->get_results($wpdb->prepare($sql, ...$ids), ARRAY_N) ?: [] as [$id, $n]) {
                $m[(int) $id][] = $n;
            }
            return $m;
        };
        switch ($type) {
            case 'persons':
                $cats = $names('SELECT x.person_id, c.name FROM ' . Db::t('person_categories') . ' x JOIN ' . Db::t('categories') . " c ON c.id = x.category_id WHERE x.person_id IN ({$ph}) ORDER BY c.name");
                $bands = $names('SELECT DISTINCT m.person_id, b.name FROM ' . Db::t('band_memberships') . ' m JOIN ' . Db::t('bands') . " b ON b.id = m.band_id AND b.deleted_at IS NULL WHERE m.person_id IN ({$ph})");
                foreach ($wpdb->get_results($wpdb->prepare('SELECT id, uid, display_name, profession, status_cached, status_override, event_count, image_count, last_photo_date, visibility FROM ' . Db::t('persons') . " WHERE id IN ({$ph})", ...$ids), ARRAY_A) ?: [] as $r) {
                    $out[(int) $r['id']] = ['id' => (int) $r['id'], 'uid' => $r['uid'], 'name' => $r['display_name'], 'sub' => $r['profession'], 'categories' => $cats[(int) $r['id']] ?? [], 'bands' => $bands[(int) $r['id']] ?? [],
                        'status' => $r['status_cached'], 'status_manual' => $r['status_override'] !== null, 'events' => (int) $r['event_count'], 'images' => (int) $r['image_count'], 'last' => $r['last_photo_date'], 'visibility' => $r['visibility']];
                }
                break;
            case 'bands':
                foreach ($wpdb->get_results($wpdb->prepare('SELECT b.id, b.uid, b.name, b.genre, b.event_count, b.image_count, b.last_photo_date, b.visibility, (SELECT COUNT(DISTINCT m.person_id) FROM ' . Db::t('band_memberships') . ' m WHERE m.band_id = b.id AND m.is_current = 1) AS members FROM ' . Db::t('bands') . " b WHERE b.id IN ({$ph})", ...$ids), ARRAY_A) ?: [] as $r) {
                    $out[(int) $r['id']] = ['id' => (int) $r['id'], 'uid' => $r['uid'], 'name' => $r['name'], 'sub' => $r['genre'], 'members' => (int) $r['members'], 'events' => (int) $r['event_count'], 'images' => (int) $r['image_count'], 'last' => $r['last_photo_date'], 'visibility' => $r['visibility']];
                }
                break;
            case 'organizations':
                foreach ($wpdb->get_results($wpdb->prepare('SELECT o.id, o.uid, o.name, o.city, o.visibility, (SELECT t.name FROM ' . Db::t('organization_types') . ' t WHERE t.id = o.type_id) AS tname, (SELECT COUNT(DISTINCT m.person_id) FROM ' . Db::t('organization_memberships') . ' m WHERE m.organization_id = o.id) AS members FROM ' . Db::t('organizations') . " o WHERE o.id IN ({$ph})", ...$ids), ARRAY_A) ?: [] as $r) {
                    $out[(int) $r['id']] = ['id' => (int) $r['id'], 'uid' => $r['uid'], 'name' => $r['name'], 'sub' => trim(implode(', ', array_filter([$r['tname'], $r['city']]))) ?: null, 'members' => (int) $r['members'], 'visibility' => $r['visibility']];
                }
                break;
            case 'events':
                foreach ($wpdb->get_results($wpdb->prepare('SELECT e.*, (SELECT t.name FROM ' . Db::t('event_types') . ' t WHERE t.id = e.event_type_id) AS tname, (SELECT l.name FROM ' . Db::t('locations') . ' l WHERE l.id = e.location_id) AS lname, (SELECT l.city FROM ' . Db::t('locations') . ' l WHERE l.id = e.location_id) AS lcity,
                        (SELECT COUNT(*) FROM ' . Db::t('event_persons') . ' x WHERE x.event_id = e.id) + (SELECT COUNT(*) FROM ' . Db::t('event_bands') . ' x WHERE x.event_id = e.id) AS participants, (SELECT COUNT(*) FROM ' . Db::t('images') . " i WHERE i.event_id = e.id AND i.deleted_at IS NULL) AS images FROM " . Db::t('events') . " e WHERE e.id IN ({$ph})", ...$ids), ARRAY_A) ?: [] as $r) {
                    $i = static fn($v): ?int => $v === null ? null : (int) $v;
                    $out[(int) $r['id']] = ['id' => (int) $r['id'], 'uid' => $r['uid'], 'name' => $r['name'], 'sub' => trim(implode(', ', array_filter([$r['tname'], Events::placeLabel($r['lname'], $r['lcity'])]))) ?: null,
                        'date' => Events::dateLabel([$i($r['start_year']), $i($r['start_month']), $i($r['start_day'])], [$i($r['end_year']), $i($r['end_month']), $i($r['end_day'])]), 'participants' => (int) $r['participants'], 'images' => (int) $r['images'], 'visibility' => $r['visibility']];
                }
                break;
            case 'images':
                foreach (Images::shapeMany($ids) as $img) {
                    $id = (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . Db::t('images') . ' WHERE uid = %s', $img['uid']));
                    $out[$id] = ['id' => $id, 'uid' => $img['uid'], 'name' => $img['caption'] ?: ($img['event']['name'] ?? 'Billede'), 'thumb' => $img['url']['lille'], 'date' => $img['sort_date'], 'location' => $img['location'],
                        'event' => $img['event']['name'] ?? null, 'event_uid' => $img['event']['uid'] ?? null, 'persons' => array_column($img['persons'], 'name'), 'bands' => array_column($img['bands'], 'name'), 'tags' => $img['tags'], 'visibility' => $img['visibility']];
                }
                break;
        }
        return $out;
    }

    /** Værdier til et filter (med antal), fx alle tags eller alle steder. */
    public static function filterValues(string $type, string $dim): array
    {
        global $wpdb;
        $dims = self::dims($type);
        if (!isset($dims[$dim])) {
            throw new ValidationError('Ukendt felt.', ['dim' => 'ugyldig']);
        }
        self::$cache = [];
        $alive = array_flip(array_map('intval', $wpdb->get_col('SELECT id FROM ' . Db::t($type) . ' WHERE deleted_at IS NULL') ?: []));
        $count = [];
        $labels = [];
        foreach (self::values($type, $dim) as $id => $vs) {
            if (!isset($alive[$id])) {
                continue;
            }
            foreach (array_unique(array_column($vs, 0)) as $k) {
                $count[$k] = ($count[$k] ?? 0) + 1;
            }
            foreach ($vs as [$k, $l]) {
                $labels[$k] ??= $l;
            }
        }
        $kind = $dims[$dim]['kind'];
        $out = [];
        foreach ($count as $k => $n) {
            $out[] = ['key' => (string) $k, 'label' => self::label($type, $dim, (string) $k, $labels[$k]), 'count' => $n];
        }
        usort($out, static fn(array $a, array $b): int => in_array($kind, ['year', 'date'], true) ? strcmp($b['key'], $a['key']) : self::cmp($kind, [$a['key'], $a['label']], [$b['key'], $b['label']]));
        return array_slice($out, 0, 1000);
    }

    // ------------------------------------------------------------------ Gemte visninger

    public static function savedViews(): array
    {
        global $wpdb;
        return array_map(static fn(array $r): array => ['uid' => $r['uid'], 'name' => $r['name'], 'type' => $r['view_type'], 'query' => $r['query_string']], $wpdb->get_results('SELECT uid, name, view_type, query_string FROM ' . Db::t('saved_views') . ' ORDER BY name', ARRAY_A) ?: []);
    }

    public static function saveView(array $d): array
    {
        global $wpdb;
        $name = Text::clean((string) ($d['name'] ?? ''));
        $type = (string) ($d['type'] ?? '');
        $query = (string) ($d['query'] ?? '');
        if ($name === '') {
            throw new ValidationError('Giv visningen et navn.', ['name' => 'mangler']);
        }
        if (!isset(self::TYPES[$type])) {
            throw new ValidationError('Ukendt oversigt.', ['type' => 'ugyldig']);
        }
        if (strlen($query) > 4000 || preg_match('/[<>"\\\\]/', $query)) {
            throw new ValidationError('Visningen kan ikke gemmes.', ['query' => 'ugyldig']);
        }
        $existing = $wpdb->get_var($wpdb->prepare('SELECT uid FROM ' . Db::t('saved_views') . ' WHERE name = %s', $name));
        if ($existing) {
            $wpdb->update(Db::t('saved_views'), ['view_type' => $type, 'query_string' => ltrim($query, '?'), 'updated_at' => Db::now()], ['uid' => $existing]);
            return ['uid' => (string) $existing, 'replaced' => true];
        }
        $uid = Ulid::generate();
        $wpdb->insert(Db::t('saved_views'), ['uid' => $uid, 'name' => mb_substr($name, 0, 190), 'view_type' => $type, 'query_string' => ltrim($query, '?'), 'created_by' => get_current_user_id() ?: null, 'created_at' => Db::now(), 'updated_at' => Db::now()]);
        Db::check('Visningen kunne ikke gemmes');
        return ['uid' => $uid, 'replaced' => false];
    }

    public static function deleteView(string $uid): void
    {
        global $wpdb;
        $wpdb->delete(Db::t('saved_views'), ['uid' => $uid]);
    }

    /** Til tests og billedlister: billedadresse for et uid. */
    public static function thumb(string $uid): string
    {
        return wp_make_link_relative(ImageEndpoint::url($uid, 'lille'));
    }
}
