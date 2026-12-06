<?php
declare(strict_types=1);

namespace Fotoindeks\Preview;

use Fotoindeks\Database\Db;
use Fotoindeks\Domain\Events;
use Fotoindeks\Domain\Motifs;
use Fotoindeks\Domain\Participation;
use Fotoindeks\Domain\SearchIndex;
use Fotoindeks\Media\ImageEndpoint;
use Fotoindeks\Support\Perspective;
use Fotoindeks\Support\Settings;
use Fotoindeks\Support\Text;

/**
 * Preview-data til temaet og preview-API'et – den ENESTE vej, temaet får data ad.
 *
 * Regler:
 *  - Alt filtreres efter perspektivet (pub = offentlig besøgende, gk = godkendt bruger). Andet giver intet.
 *  - En post vises kun, hvis dens effektive synlighed (den mest begrænsende af posten og det, den forbinder) er tilladt.
 *  - Serializerne bygger hvert svar felt for felt (whitelist). Databaserækker sendes aldrig videre.
 *  - Interne noter, uid'er, ikke-offentlige relationer, private links og tomme billedpladser kommer aldrig med.
 *  - Tal, datoer og status kommer fra de cachede kolonner pr. perspektiv (pub_* / gk_*).
 *  - "Vis kun basisoplysninger" giver kun navn, kategori, profession og land.
 *  - Mærkaten "Kun godkendte" (gk_only) sættes på det, en godkendt bruger ser, men som ikke er offentligt.
 */
final class Preview
{
    /** De felter, et svar må indeholde (bruges også af kontrakttestene). */
    public const ALLOWED_KEYS = [
        'type', 'slug', 'url', 'name', 'aka', 'profession', 'categories', 'country', 'status', 'status_label', 'events', 'images',
        'first_year', 'last_year', 'latest', 'image', 'gk_only', 'basic', 'description', 'bands', 'organizations', 'period', 'current',
        'role', 'items', 'total', 'page', 'pages', 'year', 'date', 'location', 'with', 'more', 'links', 'title', 'link_type', 'w', 'h',
        'alt', 'src', 'large', 'genre', 'founded', 'dissolved', 'members', 'former', 'event_type', 'series', 'organizer', 'persons',
        'participation', 'others', 'years', 'letters', 'perspective', 'contact', 'email', 'phone', 'web', 'intro', 'counts', 'individual',
        'original', 'results', 'query', 'categories_all', 'groups', 'host', 'list', 'person', 'band', 'event', 'photo_years', 'id_hint',
        'motif_type', 'place', 'motifs', 'types', 'caption',
    ];

    private const STATUS_LABEL = [
        'individuel' => 'Fotograferet', 'gruppe' => 'Fotograferet i gruppe', 'relateret' => 'Ikke bekræftet fotograferet', 'ukendt_begivenhed' => 'Fotograferet',
    ];

    // ------------------------------------------------------------------ Hjælpere

    private static function ok(string $p): bool
    {
        return in_array($p, ['pub', 'gk', 'admin'], true) || Perspective::groupId($p) !== null;
    }

    /** Synlighedsbetingelse for en kolonne (se Perspective::sql). */
    private static function v(string $p, string $col, array $unlock = []): string
    {
        return Perspective::sql($p, $col, $unlock);
    }

    /**
     * Adgangsgrupper har ingen cachede tal: status, antal og datoer beregnes live, så intet ikke-delt tæller med.
     * Overskriver de cachede felter i rækken. $keys: [status, events, images, first, last] (null = findes ikke i rækken).
     */
    private static function withGroupFacts(array $r, string $kind, string $p, array $keys): array
    {
        if (Perspective::groupId($p) === null) {
            return $r;
        }
        $s = \Fotoindeks\Domain\Status::live($kind, (int) $r['id'], $p);
        foreach (['status', 'events', 'images', 'first', 'last'] as $i => $k) {
            if ($keys[$i] !== null) {
                $r[$keys[$i]] = $s[$k];
            }
        }
        return $r;
    }

    private static function in(string $p): string
    {
        $vals = Perspective::visible($p);
        return $vals === [] ? "('__ingen__')" : "('" . implode("','", array_map('esc_sql', $vals)) . "')";
    }

    private static function pre(string $p): string
    {
        // Grupper har ingen cachede tal; "pub_" bruges kun til sortering. Tallene beregnes live (withGroupFacts).
        return $p === 'pub' || Perspective::groupId($p) !== null ? 'pub_' : ($p === 'gk' ? 'gk_' : '');
    }

    private static function gkOnly(string $p, ?string ...$vis): bool
    {
        return ($p === 'gk' || Perspective::groupId($p) !== null) && Participation::effective(...$vis) === 'godkendte';
    }

    private static function year(?string $sortDate): ?int
    {
        return $sortDate !== null && $sortDate !== '' && !str_starts_with($sortDate, '0000') ? (int) substr($sortDate, 0, 4) : null;
    }

    public static function url(string $kind, string $slug): string
    {
        return home_url('/' . $kind . '/' . rawurlencode($slug) . '/');
    }

    /** Et billede i whitelistet form. */
    private static function img(string $uid, int $attId, string $alt): array
    {
        $meta = wp_get_attachment_metadata($attId) ?: [];
        return [
            'src' => wp_make_link_relative(ImageEndpoint::url($uid, 'mellem')),
            'large' => wp_make_link_relative(ImageEndpoint::url($uid, 'stor')),
            'w' => (int) ($meta['width'] ?? 0), 'h' => (int) ($meta['height'] ?? 0),
            'alt' => $alt,
        ];
    }

    /** Billedets eget link til originalen (fx Jottacloud), hvis linket er synligt i perspektivet. Billedet selv er allerede tjekket. */
    private static function original(string $uid, string $p): array
    {
        global $wpdb;
        $gid = Perspective::groupId($p);
        $vis = self::v($p, 'a.visibility', $gid === null ? [] : array_merge([['archive_link', 'a.id'], ['event', 'a.event_id']], Perspective::imageUnlock($p)));
        $url = $wpdb->get_var($wpdb->prepare('SELECT a.url FROM ' . Db::t('images') . ' i JOIN ' . Db::t('archive_links') . " a ON a.id = i.archive_link_id AND a.deleted_at IS NULL AND {$vis} WHERE i.uid = %s", $uid));
        return is_string($url) && preg_match('#^https?://#i', $url) ? ['original' => $url] : [];
    }

    /** Er billedet synligt i perspektivet (bruges af billed-endpointet for adgangsgrupper)? */
    public static function imageVisible(string $uid, string $p): bool
    {
        if (!self::ok($p)) {
            return false;
        }
        global $wpdb;
        return (bool) $wpdb->get_var($wpdb->prepare('SELECT 1 FROM ' . Db::t('images') . ' i WHERE i.uid = %s AND ' . self::imageVisibleSql($p), $uid));
    }

    /** SQL-betingelse for et synligt billede (billede, fotografering og begivenhed) – alias i, s, e. */
    private static function imageVisibleSql(string $p): string
    {
        $gid = Perspective::groupId($p);
        $iv = self::v($p, 'i.visibility', $gid === null ? [] : Perspective::imageUnlock($p));
        $ev = self::v($p, 'ev.visibility', [['event', 'ev.id']]);
        $ps = self::v($p, 'ps.visibility', [['event', 'ps.event_id']]);
        return "i.deleted_at IS NULL AND {$iv}
            AND (i.event_id IS NULL OR EXISTS (SELECT 1 FROM " . Db::t('events') . " ev WHERE ev.id = i.event_id AND ev.deleted_at IS NULL AND {$ev}))
            AND (i.photoshoot_id IS NULL OR EXISTS (SELECT 1 FROM " . Db::t('photoshoots') . " ps WHERE ps.id = i.photoshoot_id AND ps.deleted_at IS NULL AND {$ps}))";
    }

    /** Kategorinavne for personer/bands (kategorier har ingen synlighed; deaktiverede vises ikke). @return array<int,list<string>> */
    private static function categoryNames(string $kind, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        global $wpdb;
        [$t, $fk] = $kind === 'person' ? ['person_categories', 'person_id'] : ($kind === 'band' ? ['band_categories', 'band_id'] : ['organization_categories', 'organization_id']);
        $out = [];
        foreach ($wpdb->get_results($wpdb->prepare("SELECT x.{$fk} AS id, c.name FROM " . Db::t($t) . ' x JOIN ' . Db::t('categories') . ' c ON c.id = x.category_id AND c.is_active = 1 WHERE x.' . $fk . ' IN (' . Db::placeholders($ids) . ') ORDER BY c.parent_id IS NULL DESC, c.sort_order', ...$ids), ARRAY_A) ?: [] as $r) {
            $out[(int) $r['id']][] = $r['name'];
        }
        return $out;
    }

    /** Det billede, en person/et band vises med: det primære, hvis det er synligt, ellers det første synlige. */
    private static function cover(string $kind, int $id, ?int $primaryId, string $p, string $alt): ?array
    {
        global $wpdb;
        [$t, $fk] = ['person' => ['image_persons', 'person_id'], 'band' => ['image_bands', 'band_id'], 'motif' => ['image_motifs', 'motif_id']][$kind];
        $vis = self::imageVisibleSql($p);
        $r = null;
        if ($primaryId) {
            $r = $wpdb->get_row($wpdb->prepare('SELECT i.uid, i.attachment_id FROM ' . Db::t('images') . " i WHERE i.id = %d AND {$vis}", $primaryId), ARRAY_A);
        }
        $r ??= $wpdb->get_row($wpdb->prepare('SELECT i.uid, i.attachment_id FROM ' . Db::t($t) . ' x JOIN ' . Db::t('images') . " i ON i.id = x.image_id WHERE x.{$fk} = %d AND {$vis} ORDER BY x.sort_order, i.id LIMIT 1", $id), ARRAY_A);
        return $r ? self::img($r['uid'], (int) $r['attachment_id'], $alt) : null;
    }

    // ------------------------------------------------------------------ Arkiv (personer)

    /**
     * @param array<string,mixed> $f q, category (navn), year, letter, sort (navn|seneste|begivenheder), page
     */
    public static function persons(string $p, array $f = []): array
    {
        if (!self::ok($p)) {
            return ['items' => [], 'total' => 0, 'page' => 1, 'pages' => 0, 'letters' => [], 'years' => [], 'categories_all' => []];
        }
        global $wpdb;
        $in = self::in($p);
        $pre = self::pre($p);
        $per = 48;
        $page = max(1, (int) ($f['page'] ?? 1));
        $where = ["p.deleted_at IS NULL", self::v($p, 'p.visibility', [['person', 'p.id']])];
        $args = [];
        $q = Text::clean((string) ($f['q'] ?? ''));
        $ids = null;
        if ($q !== '') {
            $ids = self::searchIds('person', $q);
            if ($ids === []) {
                return ['items' => [], 'total' => 0, 'page' => 1, 'pages' => 0, 'letters' => [], 'years' => self::years($p), 'categories_all' => self::categoriesAll()];
            }
            $where[] = 'p.id IN (' . Db::placeholders($ids) . ')';
            array_push($args, ...$ids);
        }
        if (!empty($f['category'])) {
            $where[] = 'EXISTS (SELECT 1 FROM ' . Db::t('person_categories') . ' x JOIN ' . Db::t('categories') . ' c ON c.id = x.category_id LEFT JOIN ' . Db::t('categories') . ' pc ON pc.id = c.parent_id WHERE x.person_id = p.id AND (c.name = %s OR pc.name = %s))';
            array_push($args, (string) $f['category'], (string) $f['category']);
        }
        if (!empty($f['year']) && (int) $f['year'] > 0) {
            // Kun synlige begivenheder og synlig deltagelse tæller (aldrig ikke-offentlige).
            $where[] = 'EXISTS (SELECT 1 FROM ' . Db::t('event_persons') . ' x JOIN ' . Db::t('events') . ' e ON e.id = x.event_id AND e.deleted_at IS NULL AND ' . self::v($p, 'e.visibility', [['event', 'e.id']]) . '
                WHERE x.person_id = p.id AND ' . self::v($p, 'x.visibility', [['event', 'x.event_id'], ['person', 'x.person_id']]) . " AND x.participation <> 'relateret' AND e.start_year = %d)";
            $args[] = (int) $f['year'];
        }
        $whereSql = implode(' AND ', $where);
        $letters = [];
        foreach ($wpdb->get_results($args ? $wpdb->prepare('SELECT p.sort_letter AS l, COUNT(*) AS n FROM ' . Db::t('persons') . " p WHERE {$whereSql} GROUP BY p.sort_letter", ...$args) : 'SELECT p.sort_letter AS l, COUNT(*) AS n FROM ' . Db::t('persons') . " p WHERE {$whereSql} GROUP BY p.sort_letter", ARRAY_A) ?: [] as $r) {
            $letters[$r['l']] = (int) $r['n'];
        }
        if (!empty($f['letter'])) {
            $whereSql .= ' AND p.sort_letter = %s';
            $args[] = mb_strtoupper((string) $f['letter']);
        }
        $order = match ($f['sort'] ?? 'navn') {
            'seneste' => "p.{$pre}last_photo_date IS NULL, p.{$pre}last_photo_date DESC, p.sort_name",
            'begivenheder' => "p.{$pre}event_count DESC, p.sort_name",
            default => 'p.sort_name',
        };
        $total = (int) $wpdb->get_var($args ? $wpdb->prepare('SELECT COUNT(*) FROM ' . Db::t('persons') . " p WHERE {$whereSql}", ...$args) : 'SELECT COUNT(*) FROM ' . Db::t('persons') . " p WHERE {$whereSql}");
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT p.id, p.slug, p.display_name, p.artist_name, p.profession, (SELECT n.country_code FROM " . Db::t('person_nationalities') . " n WHERE n.person_id = p.id ORDER BY n.country_code LIMIT 1) AS nationality, p.visibility, p.basic_only, p.primary_image_id, p.sort_letter,
                    p.{$pre}status AS st, p.{$pre}event_count AS ec, p.{$pre}first_photo_date AS fd, p.{$pre}last_photo_date AS ld
             FROM " . Db::t('persons') . " p WHERE {$whereSql} ORDER BY {$order} LIMIT %d OFFSET %d",
            ...array_merge($args, [$per, ($page - 1) * $per])
        ), ARRAY_A) ?: [];
        $cats = self::categoryNames('person', array_map(static fn(array $r): int => (int) $r['id'], $rows));
        $items = [];
        foreach ($rows as $r) {
            $r = self::withGroupFacts($r, 'person', $p, ['st', 'ec', null, 'fd', 'ld']);
            $items[] = self::personCard($r, $cats[(int) $r['id']] ?? [], $p);
        }
        return ['items' => $items, 'total' => $total, 'page' => $page, 'pages' => (int) ceil($total / $per), 'letters' => $letters, 'years' => self::years($p), 'categories_all' => self::categoriesAll()];
    }

    private static function personCard(array $r, array $cats, string $p): array
    {
        $basic = (bool) (int) $r['basic_only'];
        $card = [
            'type' => 'person', 'slug' => $r['slug'], 'url' => self::url('person', $r['slug']), 'name' => $r['display_name'],
            'profession' => $r['profession'], 'categories' => $cats, 'country' => $r['nationality'],
            'gk_only' => self::gkOnly($p, $r['visibility']), 'basic' => $basic,
        ];
        if ($basic) {
            return $card;
        }
        $latest = self::latestEvent('person', (int) $r['id'], $p);
        return $card + [
            'aka' => $r['artist_name'] ?: null,
            'status' => $r['st'] ?: 'relateret',
            'events' => (int) $r['ec'],
            'first_year' => self::year($r['fd']), 'last_year' => self::year($r['ld']),
            'latest' => $latest,
            'image' => self::cover('person', (int) $r['id'], $r['primary_image_id'] ? (int) $r['primary_image_id'] : null, $p, $r['display_name']),
        ];
    }

    /** Seneste synlige begivenhed, hvor personen/bandet er fotograferet. */
    private static function latestEvent(string $kind, int $id, string $p): ?array
    {
        global $wpdb;
        $in = self::in($p);
        [$t, $fk, $part] = $kind === 'person' ? ['event_persons', 'person_id', "AND x.participation <> 'relateret'"] : ['event_bands', 'band_id', ''];
        $ev = self::v($p, 'e.visibility', [['event', 'e.id']]);
        $xv = self::v($p, 'x.visibility', [['event', 'x.event_id'], [$kind, "x.{$fk}"]]);
        $r = $wpdb->get_row($wpdb->prepare(
            'SELECT e.slug, e.name, e.sort_date, e.visibility FROM ' . Db::t($t) . ' x JOIN ' . Db::t('events') . " e ON e.id = x.event_id AND e.deleted_at IS NULL AND {$ev}
             WHERE x.{$fk} = %d AND {$xv} {$part} ORDER BY e.sort_date DESC LIMIT 1",
            $id
        ), ARRAY_A);
        return $r ? ['name' => $r['name'], 'year' => self::year($r['sort_date']), 'url' => self::url('begivenhed', $r['slug'])] : null;
    }

    /** År med synlige begivenheder (til filteret). @return list<int> */
    private static function years(string $p): array
    {
        global $wpdb;
        $in = self::in($p);
        return array_map('intval', $wpdb->get_col('SELECT DISTINCT e.start_year FROM ' . Db::t('events') . ' e WHERE e.deleted_at IS NULL AND ' . self::v($p, 'e.visibility', [['event', 'e.id']]) . ' AND e.start_year IS NOT NULL ORDER BY e.start_year DESC') ?: []);
    }

    /** Hovedkategorier (til filterknapperne). @return list<string> */
    private static function categoriesAll(): array
    {
        global $wpdb;
        return $wpdb->get_col('SELECT name FROM ' . Db::t('categories') . ' WHERE parent_id IS NULL AND is_active = 1 ORDER BY sort_order, name') ?: [];
    }

    /**
     * Søgning i navne og andre navne – ALDRIG i kontekst (medlemmer, deltagere, steder), som kan rumme skjulte relationer.
     * @return list<int>
     */
    private static function searchIds(string $type, string $q): array
    {
        $out = [];
        foreach (SearchIndex::find($type, $q, 300) as $id => $m) {
            if (in_array($m['field'], ['navn', 'alias', 'stavning'], true)) {
                $out[] = (int) $id;
            }
        }
        return $out;
    }

    // ------------------------------------------------------------------ Personprofil

    public static function person(string $slug, string $p): ?array
    {
        if (!self::ok($p)) {
            return null;
        }
        global $wpdb;
        $in = self::in($p);
        $pre = self::pre($p);
        $r = $wpdb->get_row($wpdb->prepare('SELECT p.* FROM ' . Db::t('persons') . ' p WHERE p.slug = %s AND p.deleted_at IS NULL AND ' . self::v($p, 'p.visibility', [['person', 'p.id']]), $slug), ARRAY_A);
        if (!$r) {
            return null;
        }
        $id = (int) $r['id'];
        $r = self::withGroupFacts($r, 'person', $p, [$pre . 'status', $pre . 'event_count', $pre . 'image_count', $pre . 'first_photo_date', $pre . 'last_photo_date']);
        $cats = self::categoryNames('person', [$id])[$id] ?? [];
        $out = [
            'type' => 'person', 'slug' => $r['slug'], 'url' => self::url('person', $r['slug']), 'name' => $r['display_name'],
            'profession' => $r['profession'], 'categories' => $cats,
            'country' => $wpdb->get_var($wpdb->prepare('SELECT country_code FROM ' . Db::t('person_nationalities') . ' WHERE person_id = %d ORDER BY country_code LIMIT 1', $id)),
            'gk_only' => self::gkOnly($p, $r['visibility']), 'basic' => (bool) (int) $r['basic_only'],
        ];
        if ($out['basic']) {
            return $out;
        }
        $aka = array_values(array_filter(array_merge([$r['artist_name']], $wpdb->get_col($wpdb->prepare("SELECT alias FROM " . Db::t('person_aliases') . " WHERE person_id = %d AND alias_type = 'kunstnernavn'", $id)) ?: [])));
        $status = $r[$pre . 'status'] ?: 'relateret';
        $out += [
            'aka' => array_values(array_unique(array_filter($aka, static fn($a): bool => Text::fold((string) $a) !== Text::fold((string) $r['display_name'])))),
            'description' => (int) $r['description_visible'] && $r['description_public'] ? wp_strip_all_tags((string) $r['description_public']) : null,
            'status' => $status, 'status_label' => self::STATUS_LABEL[$status] ?? '',
            'counts' => ['events' => (int) $r[$pre . 'event_count'], 'images' => (int) $r[$pre . 'image_count'], 'first_year' => self::year($r[$pre . 'first_photo_date']), 'last_year' => self::year($r[$pre . 'last_photo_date'])],
            'image' => self::cover('person', $id, $r['primary_image_id'] ? (int) $r['primary_image_id'] : null, $p, $r['display_name']),
            'bands' => self::groupsOf('band', $id, $p),
            'organizations' => self::groupsOf('organization', $id, $p),
            'events' => self::personEvents($id, $r['display_name'], $p),
            'links' => self::links('person', $id, $r['visibility'], $p),
        ];
        return $out;
    }

    /** Synlige medlemskaber (medlemskab og band/organisation synlige). */
    private static function groupsOf(string $kind, int $personId, string $p): array
    {
        global $wpdb;
        $in = self::in($p);
        [$mt, $gt, $fk, $extra, $url] = $kind === 'band' ? ['band_memberships', 'bands', 'band_id', 'instrument', 'band'] : ['organization_memberships', 'organizations', 'organization_id', 'title', null];
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT g.slug, g.name, g.visibility AS gvis, m.visibility AS mvis, m.role, m.' . $extra . ' AS extra, m.start_year, m.end_year, m.is_current FROM ' . Db::t($mt) . ' m JOIN ' . Db::t($gt) . " g ON g.id = m.{$fk} AND g.deleted_at IS NULL AND " . self::v($p, 'g.visibility', [[$kind, 'g.id']]) . '
             WHERE m.person_id = %d AND ' . self::v($p, 'm.visibility', [['person', 'm.person_id'], [$kind, "m.{$fk}"]]) . ' ORDER BY m.is_current DESC, m.start_year DESC',
            $personId
        ), ARRAY_A) ?: [];
        return array_map(static fn(array $m): array => [
            'name' => $m['name'], 'url' => $url ? self::url($url, $m['slug']) : null,
            'role' => trim(implode(', ', array_filter([$m['extra'], $m['role']]))) ?: null,
            'period' => self::period($m['start_year'], $m['end_year'], (bool) (int) $m['is_current']),
            'current' => (bool) (int) $m['is_current'],
            'gk_only' => self::gkOnly($p, $m['gvis'], $m['mvis']),
        ], $rows);
    }

    private static function period(?string $from, ?string $to, bool $current): ?string
    {
        if ($from === null && $to === null) {
            return null;
        }
        return trim(($from ?? '?') . '–' . ($to ?? ($current ? '' : '?')));
    }

    /** Begivenheder med synlig deltagelse (direkte eller via en synlig fotografering), nyeste først, med synlige billeder. */
    private static function personEvents(int $personId, string $name, string $p): array
    {
        global $wpdb;
        $in = self::in($p);
        $e = Db::t('events');
        $ev = self::v($p, 'e.visibility', [['event', 'e.id']]);
        $xv = self::v($p, 'x.visibility', [['event', 'x.event_id'], ['person', 'x.person_id']]);
        $sv = self::v($p, 's.visibility', [['event', 's.event_id']]);
        $xsv = self::v($p, 'x.visibility', [['event', 's.event_id'], ['person', 'x.person_id']]);
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT e.id, e.slug, e.name, e.sort_date, e.visibility AS evis, x.visibility AS rvis, x.participation, e.start_year, e.start_month, e.start_day, e.end_year, e.end_month, e.end_day, e.location_id
             FROM " . Db::t('event_persons') . " x JOIN {$e} e ON e.id = x.event_id AND e.deleted_at IS NULL AND {$ev}
             WHERE x.person_id = %d AND {$xv} AND x.participation <> 'relateret'
             UNION
             SELECT e.id, e.slug, e.name, e.sort_date, e.visibility AS evis, x.visibility AS rvis, x.participation, e.start_year, e.start_month, e.start_day, e.end_year, e.end_month, e.end_day, e.location_id
             FROM " . Db::t('photoshoot_persons') . ' x JOIN ' . Db::t('photoshoots') . " s ON s.id = x.photoshoot_id AND s.deleted_at IS NULL AND {$sv}
             JOIN {$e} e ON e.id = s.event_id AND e.deleted_at IS NULL AND {$ev}
             WHERE x.person_id = %d AND {$xsv} AND x.participation <> 'relateret'",
            $personId,
            $personId
        ), ARRAY_A) ?: [];
        $byEvent = [];
        foreach ($rows as $r) {
            $byEvent[(int) $r['id']] ??= $r;
        }
        uasort($byEvent, static fn(array $a, array $b): int => strcmp((string) $b['sort_date'], (string) $a['sort_date']));
        $shown = (int) Settings::get('images_shown_per_event');
        $out = [];
        foreach ($byEvent as $eid => $r) {
            // Bands, personen var med i ved begivenheden (kun synlige bands, synlig deltagelse og synligt medlemskab).
            $with = $wpdb->get_col($wpdb->prepare(
                'SELECT DISTINCT b.name FROM ' . Db::t('event_bands') . ' eb JOIN ' . Db::t('bands') . ' b ON b.id = eb.band_id AND b.deleted_at IS NULL AND ' . self::v($p, 'b.visibility', [['band', 'b.id']]) . '
                 JOIN ' . Db::t('band_memberships') . ' m ON m.band_id = b.id AND m.person_id = %d AND ' . self::v($p, 'm.visibility', [['person', 'm.person_id'], ['band', 'm.band_id']]) . '
                 WHERE eb.event_id = %d AND ' . self::v($p, 'eb.visibility', [['event', 'eb.event_id'], ['band', 'eb.band_id']]),
                $personId,
                $eid
            )) ?: [];
            $imgs = self::imagesFor('person', $personId, $eid, $p, $name . ', ' . $r['name']);
            $out[] = [
                'name' => $r['name'], 'url' => self::url('begivenhed', $r['slug']),
                'date' => Events::dateLabel(self::parts($r, 'start'), self::parts($r, 'end')),
                'location' => self::location($r['location_id'] ? (int) $r['location_id'] : null),
                'with' => $with,
                'gk_only' => self::gkOnly($p, $r['evis'], $r['rvis']),
                'images' => array_slice($imgs, 0, $shown), 'more' => array_slice($imgs, $shown),
            ];
        }
        // Synlige billeder uden begivenhed.
        $loose = self::imagesFor('person', $personId, null, $p, $name);
        if ($loose !== []) {
            $out[] = ['name' => 'Andre billeder', 'url' => null, 'date' => null, 'location' => null, 'with' => [], 'gk_only' => false, 'images' => array_slice($loose, 0, $shown), 'more' => array_slice($loose, $shown)];
        }
        return $out;
    }

    /** @return array{0:?int,1:?int,2:?int} */
    private static function parts(array $r, string $pre): array
    {
        $i = static fn($v): ?int => $v === null || $v === '' ? null : (int) $v;
        return [$i($r[$pre . '_year']), $i($r[$pre . '_month']), $i($r[$pre . '_day'])];
    }

    private static function location(?int $id): ?string
    {
        if (!$id) {
            return null;
        }
        global $wpdb;
        $l = $wpdb->get_row($wpdb->prepare('SELECT name, city FROM ' . Db::t('locations') . ' WHERE id = %d', $id), ARRAY_A);
        return $l ? Events::placeLabel($l['name'], $l['city']) : null;
    }

    /** Synlige billeder af en person/et band ved en begivenhed (eller uden begivenhed), i profilens rækkefølge. */
    private static function imagesFor(string $kind, int $id, ?int $eventId, string $p, string $alt): array
    {
        global $wpdb;
        [$t, $fk] = $kind === 'person' ? ['image_persons', 'person_id'] : ['image_bands', 'band_id'];
        $vis = self::imageVisibleSql($p);
        $ev = $eventId === null ? 'i.event_id IS NULL' : 'i.event_id = ' . (int) $eventId;
        $rows = $wpdb->get_results($wpdb->prepare('SELECT i.uid, i.attachment_id, i.caption, i.visibility FROM ' . Db::t($t) . ' x JOIN ' . Db::t('images') . " i ON i.id = x.image_id WHERE x.{$fk} = %d AND {$ev} AND {$vis} ORDER BY x.sort_order, i.id", $id), ARRAY_A) ?: [];
        return array_map(static fn(array $r): array => self::img($r['uid'], (int) $r['attachment_id'], $r['caption'] ?: $alt) + self::original($r['uid'], $p) + ['gk_only' => self::gkOnly($p, $r['visibility'])], $rows);
    }

    /** Synlige arkivlinks på en profil: linket, profilen og linkets begivenhed skal alle være synlige. */
    private static function links(string $type, int $targetId, string $targetVis, string $p): array
    {
        global $wpdb;
        $in = self::in($p);
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT a.title, a.url, a.link_type, a.visibility, e.visibility AS evis FROM ' . Db::t('archive_link_targets') . ' x JOIN ' . Db::t('archive_links') . ' a ON a.id = x.archive_link_id AND a.deleted_at IS NULL AND '
                . self::v($p, 'a.visibility', [['archive_link', 'a.id'], ['event', 'a.event_id'], [$type, (string) (int) $targetId]]) . '
             LEFT JOIN ' . Db::t('events') . ' e ON e.id = a.event_id
             WHERE x.target_type = %s AND x.target_id = %d AND (a.event_id IS NULL OR (e.deleted_at IS NULL AND ' . self::v($p, 'e.visibility', [['event', 'e.id']]) . ')) ORDER BY x.sort_order',
            $type,
            $targetId
        ), ARRAY_A) ?: [];
        $types = \Fotoindeks\Domain\ArchiveLinks::TYPES;
        return array_map(static fn(array $r): array => [
            'title' => $r['title'], 'url' => esc_url_raw($r['url'], ['http', 'https']), 'host' => (string) wp_parse_url($r['url'], PHP_URL_HOST),
            'link_type' => $types[$r['link_type']] ?? '', 'gk_only' => self::gkOnly($p, $r['visibility'], $targetVis, $r['evis']),
        ], $rows);
    }

    // ------------------------------------------------------------------ Bands

    public static function bands(string $p, array $f = []): array
    {
        if (!self::ok($p)) {
            return ['items' => [], 'total' => 0];
        }
        global $wpdb;
        $in = self::in($p);
        $pre = self::pre($p);
        $where = 'b.deleted_at IS NULL AND ' . self::v($p, 'b.visibility', [['band', 'b.id']]);
        $args = [];
        $q = Text::clean((string) ($f['q'] ?? ''));
        if ($q !== '') {
            $ids = self::searchIds('band', $q);
            if ($ids === []) {
                return ['items' => [], 'total' => 0];
            }
            $where .= ' AND b.id IN (' . Db::placeholders($ids) . ')';
            $args = $ids;
        }
        $order = ($f['sort'] ?? '') === 'seneste' ? "b.{$pre}last_photo_date IS NULL, b.{$pre}last_photo_date DESC, b.sort_name" : 'b.sort_name';
        $sql = "SELECT b.id, b.slug, b.name, b.genre, b.country_code, b.visibility, b.basic_only, b.primary_image_id, b.{$pre}event_count AS ec, b.{$pre}first_photo_date AS fd, b.{$pre}last_photo_date AS ld FROM " . Db::t('bands') . " b WHERE {$where} ORDER BY {$order}";
        $rows = $wpdb->get_results($args ? $wpdb->prepare($sql, ...$args) : $sql, ARRAY_A) ?: [];
        $cats = self::categoryNames('band', array_map(static fn(array $r): int => (int) $r['id'], $rows));
        $items = array_map(static function (array $r) use ($p, $cats): array {
            $r = self::withGroupFacts($r, 'band', $p, [null, 'ec', null, 'fd', 'ld']);
            $card = ['type' => 'band', 'slug' => $r['slug'], 'url' => self::url('band', $r['slug']), 'name' => $r['name'], 'categories' => $cats[(int) $r['id']] ?? [], 'country' => $r['country_code'], 'gk_only' => self::gkOnly($p, $r['visibility']), 'basic' => (bool) (int) $r['basic_only']];
            if ($card['basic']) {
                return $card;
            }
            return $card + ['genre' => $r['genre'], 'events' => (int) $r['ec'], 'first_year' => self::year($r['fd']), 'last_year' => self::year($r['ld']),
                'latest' => self::latestEvent('band', (int) $r['id'], $p), 'image' => self::cover('band', (int) $r['id'], $r['primary_image_id'] ? (int) $r['primary_image_id'] : null, $p, $r['name'])];
        }, $rows);
        return ['items' => $items, 'total' => count($items)];
    }

    public static function band(string $slug, string $p): ?array
    {
        if (!self::ok($p)) {
            return null;
        }
        global $wpdb;
        $in = self::in($p);
        $pre = self::pre($p);
        $b = $wpdb->get_row($wpdb->prepare('SELECT b.* FROM ' . Db::t('bands') . ' b WHERE b.slug = %s AND b.deleted_at IS NULL AND ' . self::v($p, 'b.visibility', [['band', 'b.id']]), $slug), ARRAY_A);
        if (!$b) {
            return null;
        }
        $id = (int) $b['id'];
        $b = self::withGroupFacts($b, 'band', $p, [null, $pre . 'event_count', $pre . 'image_count', $pre . 'first_photo_date', $pre . 'last_photo_date']);
        $out = ['type' => 'band', 'slug' => $b['slug'], 'url' => self::url('band', $b['slug']), 'name' => $b['name'], 'categories' => self::categoryNames('band', [$id])[$id] ?? [], 'country' => $b['country_code'], 'gk_only' => self::gkOnly($p, $b['visibility']), 'basic' => (bool) (int) $b['basic_only']];
        if ($out['basic']) {
            return $out;
        }
        // Kun synlige medlemmer (person og medlemskab). Skjulte medlemmer tælles heller ikke (U11).
        $members = $wpdb->get_results($wpdb->prepare(
            'SELECT p.slug, p.display_name, p.visibility AS pvis, p.basic_only, m.visibility AS mvis, m.role, m.instrument, m.start_year, m.end_year, m.is_current FROM ' . Db::t('band_memberships') . ' m
             JOIN ' . Db::t('persons') . ' p ON p.id = m.person_id AND p.deleted_at IS NULL AND ' . self::v($p, 'p.visibility', [['person', 'p.id']]) . '
             WHERE m.band_id = %d AND ' . self::v($p, 'm.visibility', [['person', 'm.person_id'], ['band', 'm.band_id']]) . ' ORDER BY m.is_current DESC, m.start_year, p.sort_name',
            $id
        ), ARRAY_A) ?: [];
        $toMember = static fn(array $m): array => ['name' => $m['display_name'], 'url' => self::url('person', $m['slug']), 'role' => trim(implode(', ', array_filter([$m['instrument'], $m['role']]))) ?: null, 'period' => self::period($m['start_year'], $m['end_year'], (bool) (int) $m['is_current']), 'gk_only' => self::gkOnly($p, $m['pvis'], $m['mvis'])];
        $shown = (int) Settings::get('images_shown_per_event');
        $events = [];
        foreach ($wpdb->get_results($wpdb->prepare(
            'SELECT e.id, e.slug, e.name, e.sort_date, e.visibility AS evis, x.visibility AS rvis, e.start_year, e.start_month, e.start_day, e.end_year, e.end_month, e.end_day, e.location_id FROM ' . Db::t('event_bands') . ' x
             JOIN ' . Db::t('events') . ' e ON e.id = x.event_id AND e.deleted_at IS NULL AND ' . self::v($p, 'e.visibility', [['event', 'e.id']]) . ' WHERE x.band_id = %d AND ' . self::v($p, 'x.visibility', [['event', 'x.event_id'], ['band', 'x.band_id']]) . ' ORDER BY e.sort_date DESC',
            $id
        ), ARRAY_A) ?: [] as $r) {
            $individual = $wpdb->get_col($wpdb->prepare(
                'SELECT p.display_name FROM ' . Db::t('event_persons') . ' x JOIN ' . Db::t('persons') . ' p ON p.id = x.person_id AND p.deleted_at IS NULL AND ' . self::v($p, 'p.visibility', [['person', 'p.id']]) . '
                 JOIN ' . Db::t('band_memberships') . ' m ON m.person_id = p.id AND m.band_id = %d AND ' . self::v($p, 'm.visibility', [['person', 'm.person_id'], ['band', 'm.band_id']]) . "
                 WHERE x.event_id = %d AND x.participation = 'individuel' AND " . self::v($p, 'x.visibility', [['event', 'x.event_id'], ['person', 'x.person_id']]) . ' GROUP BY p.id, p.display_name, p.sort_name ORDER BY p.sort_name',
                $id,
                (int) $r['id']
            )) ?: [];
            $imgs = self::imagesFor('band', $id, (int) $r['id'], $p, $b['name'] . ', ' . $r['name']);
            $events[] = ['name' => $r['name'], 'url' => self::url('begivenhed', $r['slug']), 'date' => Events::dateLabel(self::parts($r, 'start'), self::parts($r, 'end')), 'location' => self::location($r['location_id'] ? (int) $r['location_id'] : null), 'individual' => $individual, 'gk_only' => self::gkOnly($p, $r['evis'], $r['rvis']), 'images' => array_slice($imgs, 0, $shown), 'more' => array_slice($imgs, $shown)];
        }
        return $out + [
            'genre' => $b['genre'], 'founded' => $b['founded_year'] ? (int) $b['founded_year'] : null, 'dissolved' => $b['dissolved_year'] ? (int) $b['dissolved_year'] : null,
            'description' => (int) $b['description_visible'] && $b['description_public'] ? wp_strip_all_tags((string) $b['description_public']) : null,
            'counts' => ['events' => (int) $b[$pre . 'event_count'], 'images' => (int) $b[$pre . 'image_count'], 'first_year' => self::year($b[$pre . 'first_photo_date']), 'last_year' => self::year($b[$pre . 'last_photo_date'])],
            'image' => self::cover('band', $id, $b['primary_image_id'] ? (int) $b['primary_image_id'] : null, $p, $b['name']),
            'members' => array_map($toMember, array_values(array_filter($members, static fn(array $m): bool => (bool) (int) $m['is_current']))),
            'former' => array_map($toMember, array_values(array_filter($members, static fn(array $m): bool => !(int) $m['is_current']))),
            'events' => $events,
            'links' => self::links('band', $id, $b['visibility'], $p),
        ];
    }

    // ------------------------------------------------------------------ Motiver (genrefotos m.m.)

    /** Findes der mindst ét motiv, perspektivet kan se (til menuen)? */
    public static function hasMotifs(string $p): bool
    {
        if (!self::ok($p)) {
            return false;
        }
        global $wpdb;
        return (bool) $wpdb->get_var('SELECT 1 FROM ' . Db::t('motifs') . ' m WHERE m.deleted_at IS NULL AND ' . self::v($p, 'm.visibility', [['motif', 'm.id']]) . ' LIMIT 1');
    }

    /** Antal synlige billeder af et motiv i perspektivet (beregnes altid live – ingen cache). */
    private static function motifImageCount(int $id, string $p): int
    {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . Db::t('image_motifs') . ' x JOIN ' . Db::t('images') . ' i ON i.id = x.image_id WHERE x.motif_id = %d AND ' . self::imageVisibleSql($p), $id));
    }

    /** @param array<string,mixed> $f q, type */
    public static function motifs(string $p, array $f = []): array
    {
        if (!self::ok($p)) {
            return ['items' => [], 'total' => 0, 'types' => []];
        }
        global $wpdb;
        $base = 'm.deleted_at IS NULL AND ' . self::v($p, 'm.visibility', [['motif', 'm.id']]);
        $where = $base;
        $args = [];
        $q = Text::clean((string) ($f['q'] ?? ''));
        if ($q !== '') {
            $ids = [];
            foreach (SearchIndex::find('motif', $q, 300) as $id => $m) {
                $ids[] = (int) $id; // også emneord og sted – de er offentlige felter på et synligt motiv
            }
            if ($ids === []) {
                return ['items' => [], 'total' => 0, 'types' => []];
            }
            $where .= ' AND m.id IN (' . Db::placeholders($ids) . ')';
            $args = $ids;
        }
        $types = [];
        $typeSql = 'SELECT m.motif_type AS t, COUNT(*) AS n FROM ' . Db::t('motifs') . " m WHERE {$where} GROUP BY m.motif_type";
        foreach ($wpdb->get_results($args ? $wpdb->prepare($typeSql, ...$args) : $typeSql, ARRAY_A) ?: [] as $r) {
            if (isset(Motifs::TYPES[$r['t']])) {
                $types[] = ['slug' => $r['t'], 'name' => Motifs::TYPES[$r['t']], 'total' => (int) $r['n']];
            }
        }
        if (!empty($f['type']) && isset(Motifs::TYPES[$f['type']])) {
            $where .= ' AND m.motif_type = %s';
            $args[] = (string) $f['type'];
        }
        $sql = 'SELECT m.id, m.slug, m.name, m.motif_type, m.place, m.visibility, m.primary_image_id FROM ' . Db::t('motifs') . " m WHERE {$where} ORDER BY m.sort_name";
        $rows = $wpdb->get_results($args ? $wpdb->prepare($sql, ...$args) : $sql, ARRAY_A) ?: [];
        $items = array_map(static fn(array $r): array => [
            'type' => 'motif', 'slug' => $r['slug'], 'url' => self::url('motiv', $r['slug']), 'name' => $r['name'],
            'motif_type' => Motifs::TYPES[$r['motif_type']] ?? '', 'place' => $r['place'], 'gk_only' => self::gkOnly($p, $r['visibility']),
            'images' => self::motifImageCount((int) $r['id'], $p),
            'image' => self::cover('motif', (int) $r['id'], $r['primary_image_id'] ? (int) $r['primary_image_id'] : null, $p, $r['name']),
        ], $rows);
        return ['items' => $items, 'total' => count($items), 'types' => $types];
    }

    public static function motif(string $slug, string $p): ?array
    {
        if (!self::ok($p)) {
            return null;
        }
        global $wpdb;
        $m = $wpdb->get_row($wpdb->prepare('SELECT m.* FROM ' . Db::t('motifs') . ' m WHERE m.slug = %s AND m.deleted_at IS NULL AND ' . self::v($p, 'm.visibility', [['motif', 'm.id']]), $slug), ARRAY_A);
        if (!$m) {
            return null;
        }
        $id = (int) $m['id'];
        $rows = $wpdb->get_results($wpdb->prepare('SELECT i.uid, i.attachment_id, i.caption, i.visibility, i.sort_date, i.location_id FROM ' . Db::t('image_motifs') . ' x JOIN ' . Db::t('images') . ' i ON i.id = x.image_id WHERE x.motif_id = %d AND ' . self::imageVisibleSql($p) . ' ORDER BY x.sort_order, i.id LIMIT 500', $id), ARRAY_A) ?: [];
        $images = array_map(static fn(array $r): array => self::img($r['uid'], (int) $r['attachment_id'], $r['caption'] ?: $m['name']) + self::original($r['uid'], $p)
            + ['gk_only' => self::gkOnly($p, $r['visibility']), 'year' => self::year($r['sort_date']), 'location' => self::location($r['location_id'] ? (int) $r['location_id'] : null), 'caption' => $r['caption'] ?: null], $rows);
        $years = array_values(array_filter(array_column($images, 'year')));
        $tags = $wpdb->get_col($wpdb->prepare('SELECT t.name FROM ' . Db::t('motif_tags') . ' x JOIN ' . Db::t('tags') . ' t ON t.id = x.tag_id WHERE x.motif_id = %d ORDER BY t.name', $id)) ?: [];
        return [
            'type' => 'motif', 'slug' => $m['slug'], 'url' => self::url('motiv', $m['slug']), 'name' => $m['name'],
            'motif_type' => Motifs::TYPES[$m['motif_type']] ?? '', 'place' => $m['place'], 'categories' => $tags, 'gk_only' => self::gkOnly($p, $m['visibility']),
            'description' => (int) $m['description_visible'] && $m['description_public'] ? wp_strip_all_tags((string) $m['description_public']) : null,
            'counts' => ['images' => count($images), 'first_year' => $years ? min($years) : null, 'last_year' => $years ? max($years) : null],
            'image' => self::cover('motif', $id, $m['primary_image_id'] ? (int) $m['primary_image_id'] : null, $p, $m['name']),
            'images' => $images,
            'links' => self::links('motif', $id, $m['visibility'], $p),
        ];
    }

    // ------------------------------------------------------------------ Begivenheder

    public static function events(string $p, array $f = []): array
    {
        if (!self::ok($p)) {
            return ['items' => [], 'total' => 0, 'years' => []];
        }
        global $wpdb;
        $in = self::in($p);
        $where = 'e.deleted_at IS NULL AND ' . self::v($p, 'e.visibility', [['event', 'e.id']]);
        $args = [];
        if (!empty($f['year'])) {
            $where .= ' AND e.start_year = %d';
            $args[] = (int) $f['year'];
        }
        $q = Text::clean((string) ($f['q'] ?? ''));
        if ($q !== '') {
            $ids = self::searchIds('event', $q);
            if ($ids === []) {
                return ['items' => [], 'total' => 0, 'years' => self::years($p)];
            }
            $where .= ' AND e.id IN (' . Db::placeholders($ids) . ')';
            array_push($args, ...$ids);
        }
        $sql = 'SELECT e.id, e.slug, e.name, e.sort_date, e.visibility, e.start_year, e.start_month, e.start_day, e.end_year, e.end_month, e.end_day, e.location_id,
                (SELECT t.name FROM ' . Db::t('event_types') . ' t WHERE t.id = e.event_type_id) AS tname FROM ' . Db::t('events') . " e WHERE {$where} ORDER BY e.sort_date IS NULL, e.sort_date DESC LIMIT 500";
        $rows = $wpdb->get_results($args ? $wpdb->prepare($sql, ...$args) : $sql, ARRAY_A) ?: [];
        $items = [];
        foreach ($rows as $r) {
            $who = self::eventParticipantNames((int) $r['id'], $p);
            $items[] = ['type' => 'event', 'slug' => $r['slug'], 'url' => self::url('begivenhed', $r['slug']), 'name' => $r['name'], 'event_type' => $r['tname'],
                'date' => Events::dateLabel(self::parts($r, 'start'), self::parts($r, 'end')), 'year' => $r['start_year'] ? (int) $r['start_year'] : null,
                'location' => self::location($r['location_id'] ? (int) $r['location_id'] : null), 'with' => array_slice($who, 0, 6), 'others' => max(0, count($who) - 6),
                'gk_only' => self::gkOnly($p, $r['visibility'])];
        }
        return ['items' => $items, 'total' => count($items), 'years' => self::years($p)];
    }

    /** Navne på synlige bands og personer ved en begivenhed. @return list<string> */
    private static function eventParticipantNames(int $eventId, string $p): array
    {
        global $wpdb;
        $in = self::in($p);
        $bands = $wpdb->get_col($wpdb->prepare('SELECT b.name FROM ' . Db::t('event_bands') . ' x JOIN ' . Db::t('bands') . ' b ON b.id = x.band_id AND b.deleted_at IS NULL AND ' . self::v($p, 'b.visibility', [['band', 'b.id']]) . ' WHERE x.event_id = %d AND ' . self::v($p, 'x.visibility', [['event', 'x.event_id'], ['band', 'x.band_id']]) . ' ORDER BY b.sort_name', $eventId)) ?: [];
        $persons = $wpdb->get_col($wpdb->prepare('SELECT p.display_name FROM ' . Db::t('event_persons') . ' x JOIN ' . Db::t('persons') . ' p ON p.id = x.person_id AND p.deleted_at IS NULL AND ' . self::v($p, 'p.visibility', [['person', 'p.id']]) . ' WHERE x.event_id = %d AND ' . self::v($p, 'x.visibility', [['event', 'x.event_id'], ['person', 'x.person_id']]) . " AND x.participation <> 'relateret' ORDER BY p.sort_name", $eventId)) ?: [];
        return array_merge($bands, $persons);
    }

    public static function event(string $slug, string $p): ?array
    {
        if (!self::ok($p)) {
            return null;
        }
        global $wpdb;
        $in = self::in($p);
        $e = $wpdb->get_row($wpdb->prepare(
            'SELECT e.*, t.name AS tname, s.name AS sname, s.visibility AS svis, s.deleted_at AS sdel FROM ' . Db::t('events') . ' e LEFT JOIN ' . Db::t('event_types') . ' t ON t.id = e.event_type_id
             LEFT JOIN ' . Db::t('event_series') . ' s ON s.id = e.series_id WHERE e.slug = %s AND e.deleted_at IS NULL AND ' . self::v($p, 'e.visibility', [['event', 'e.id']]),
            $slug
        ), ARRAY_A);
        if (!$e) {
            return null;
        }
        $id = (int) $e['id'];
        $seriesVisible = $e['series_id'] !== null && $e['sdel'] === null && Perspective::allows($p, (string) $e['svis']);
        $bands = [];
        foreach ($wpdb->get_results($wpdb->prepare('SELECT b.id, b.slug, b.name, b.visibility AS bvis, x.visibility AS rvis FROM ' . Db::t('event_bands') . ' x JOIN ' . Db::t('bands') . ' b ON b.id = x.band_id AND b.deleted_at IS NULL AND ' . self::v($p, 'b.visibility', [['band', 'b.id']]) . ' WHERE x.event_id = %d AND ' . self::v($p, 'x.visibility', [['event', 'x.event_id'], ['band', 'x.band_id']]) . ' ORDER BY b.sort_name', $id), ARRAY_A) ?: [] as $b) {
            $bands[] = ['name' => $b['name'], 'url' => self::url('band', $b['slug']), 'gk_only' => self::gkOnly($p, $e['visibility'], $b['bvis'], $b['rvis'])];
        }
        $persons = [];
        foreach ($wpdb->get_results($wpdb->prepare('SELECT p.slug, p.display_name, p.visibility AS pvis, x.visibility AS rvis, x.participation FROM ' . Db::t('event_persons') . ' x JOIN ' . Db::t('persons') . ' p ON p.id = x.person_id AND p.deleted_at IS NULL AND ' . self::v($p, 'p.visibility', [['person', 'p.id']]) . ' WHERE x.event_id = %d AND ' . self::v($p, 'x.visibility', [['event', 'x.event_id'], ['person', 'x.person_id']]) . " AND x.participation <> 'relateret' ORDER BY p.sort_name", $id), ARRAY_A) ?: [] as $r) {
            $persons[] = ['name' => $r['display_name'], 'url' => self::url('person', $r['slug']), 'participation' => $r['participation'] === 'individuel' ? 'Individuelt' : 'I gruppe', 'gk_only' => self::gkOnly($p, $e['visibility'], $r['pvis'], $r['rvis'])];
        }
        $orgs = array_map(static fn(array $o): array => ['name' => $o['name'], 'gk_only' => self::gkOnly($p, $e['visibility'], $o['ovis'], $o['rvis'])], $wpdb->get_results($wpdb->prepare('SELECT o.name, o.visibility AS ovis, x.visibility AS rvis FROM ' . Db::t('event_organizations') . ' x JOIN ' . Db::t('organizations') . ' o ON o.id = x.organization_id AND o.deleted_at IS NULL AND ' . self::v($p, 'o.visibility', [['organization', 'o.id']]) . ' WHERE x.event_id = %d AND ' . self::v($p, 'x.visibility', [['event', 'x.event_id'], ['organization', 'x.organization_id']]) . ' ORDER BY o.sort_name', $id), ARRAY_A) ?: []);
        $vis = self::imageVisibleSql($p);
        $images = [];
        foreach ($wpdb->get_results($wpdb->prepare('SELECT i.id, i.uid, i.attachment_id, i.caption, i.visibility FROM ' . Db::t('images') . " i WHERE i.event_id = %d AND {$vis} ORDER BY COALESCE(i.sort_date, ''), i.id", $id), ARRAY_A) ?: [] as $r) {
            // Billedets markeringer: kun synlige personer/bands med synlig deltagelse.
            $names = array_merge(
                $wpdb->get_col($wpdb->prepare('SELECT b.name FROM ' . Db::t('image_bands') . ' x JOIN ' . Db::t('bands') . ' b ON b.id = x.band_id AND b.deleted_at IS NULL AND ' . self::v($p, 'b.visibility', [['band', 'b.id']]) . ' JOIN ' . Db::t('event_bands') . ' eb ON eb.band_id = b.id AND eb.event_id = %d AND ' . self::v($p, 'eb.visibility', [['event', 'eb.event_id'], ['band', 'eb.band_id']]) . ' WHERE x.image_id = %d', $id, (int) $r['id'])) ?: [],
                $wpdb->get_col($wpdb->prepare('SELECT p.display_name FROM ' . Db::t('image_persons') . ' x JOIN ' . Db::t('persons') . ' p ON p.id = x.person_id AND p.deleted_at IS NULL AND ' . self::v($p, 'p.visibility', [['person', 'p.id']]) . ' JOIN ' . Db::t('event_persons') . ' ep ON ep.person_id = p.id AND ep.event_id = %d AND ' . self::v($p, 'ep.visibility', [['event', 'ep.event_id'], ['person', 'ep.person_id']]) . ' WHERE x.image_id = %d', $id, (int) $r['id'])) ?: []
            );
            $images[] = self::img($r['uid'], (int) $r['attachment_id'], $r['caption'] ?: trim(implode(', ', $names) . ', ' . $e['name'], ', ')) + self::original($r['uid'], $p) + ['with' => $names, 'gk_only' => self::gkOnly($p, $r['visibility'], $e['visibility'])];
        }
        $others = [];
        if ($seriesVisible) {
            foreach ($wpdb->get_results($wpdb->prepare('SELECT o.slug, o.name, o.start_year, o.visibility FROM ' . Db::t('events') . ' o WHERE o.series_id = %d AND o.id <> %d AND o.deleted_at IS NULL AND ' . self::v($p, 'o.visibility', [['event', 'o.id']]) . ' ORDER BY o.sort_date DESC', (int) $e['series_id'], $id), ARRAY_A) ?: [] as $o) {
                $others[] = ['name' => $o['name'], 'url' => self::url('begivenhed', $o['slug']), 'year' => $o['start_year'] ? (int) $o['start_year'] : null, 'gk_only' => self::gkOnly($p, $o['visibility'])];
            }
        }
        return [
            'type' => 'event', 'slug' => $e['slug'], 'url' => self::url('begivenhed', $e['slug']), 'name' => $e['name'], 'event_type' => $e['tname'],
            'date' => Events::dateLabel(self::parts($e, 'start'), self::parts($e, 'end')), 'year' => $e['start_year'] ? (int) $e['start_year'] : null,
            'location' => self::location($e['location_id'] ? (int) $e['location_id'] : null), 'organizer' => $e['organizer'],
            'series' => $seriesVisible ? $e['sname'] : null, 'others' => $others,
            'description' => (int) $e['description_visible'] && $e['description_public'] ? wp_strip_all_tags((string) $e['description_public']) : null,
            'bands' => $bands, 'persons' => $persons, 'organizations' => $orgs, 'images' => $images,
            'links' => self::links('event', $id, $e['visibility'], $p),
            'gk_only' => self::gkOnly($p, $e['visibility']),
        ];
    }

    // ------------------------------------------------------------------ Søgning, kontakt og sitemap

    public static function search(string $q, string $p): array
    {
        $q = Text::clean($q);
        if (!self::ok($p) || mb_strlen($q) < 2) {
            return ['query' => $q, 'results' => []];
        }
        return ['query' => $q, 'results' => [
            'persons' => array_slice(self::persons($p, ['q' => $q])['items'], 0, 20),
            'bands' => array_slice(self::bands($p, ['q' => $q])['items'], 0, 20),
            'events' => array_slice(self::events($p, ['q' => $q])['items'], 0, 20),
            'motifs' => array_slice(self::motifs($p, ['q' => $q])['items'], 0, 20),
        ]];
    }

    public static function contact(string $p): ?array
    {
        $c = (array) Settings::get('contact');
        if (!self::ok($p) || !Perspective::allows($p, (string) ($c['visibility'] ?? 'ikke_offentlig'))) {
            return null;
        }
        return ['name' => (string) ($c['name'] ?? ''), 'email' => sanitize_email((string) ($c['email'] ?? '')), 'phone' => (string) ($c['phone'] ?? ''), 'web' => esc_url_raw((string) ($c['web'] ?? ''), ['http', 'https']), 'intro' => (string) Settings::get('preview_intro')];
    }

    /** Offentlige adresser til sitemap – kun det offentlige perspektiv. @return list<string> */
    public static function sitemapUrls(): array
    {
        global $wpdb;
        $in = self::in('pub');
        $urls = [home_url('/'), home_url('/bands/'), home_url('/begivenheder/'), home_url('/motiver/')];
        foreach (['persons' => 'person', 'bands' => 'band', 'events' => 'begivenhed', 'motifs' => 'motiv'] as $t => $kind) {
            foreach ($wpdb->get_col('SELECT slug FROM ' . Db::t($t) . " WHERE deleted_at IS NULL AND visibility IN {$in} ORDER BY id") ?: [] as $slug) {
                $urls[] = self::url($kind, (string) $slug);
            }
        }
        return $urls;
    }

    // ------------------------------------------------------------------ "Vis skjulte" (kun administratorer)

    /**
     * Hvad der er skjult for perspektivet på en side, og hvorfor. Kun til administratorens preview-bjælke.
     * @return list<array{name:string,reason:string}>
     */
    public static function hidden(string $view, string $slug, string $p): array
    {
        global $wpdb;
        $reason = static fn(string $vis): string => $vis === 'ikke_offentlig' ? 'ikke-offentlig' : 'kun for godkendte';
        $allowed = static fn(string $v): bool => Perspective::allows($p, $v);
        $out = [];
        if ($view === 'arkiv' || $view === 'bands' || $view === 'begivenheder') {
            $t = ['arkiv' => 'persons', 'bands' => 'bands', 'begivenheder' => 'events'][$view];
            $col = $t === 'persons' ? 'display_name' : 'name';
            foreach ($wpdb->get_results('SELECT ' . $col . ' AS n, visibility FROM ' . Db::t($t) . ' WHERE deleted_at IS NULL ORDER BY ' . $col, ARRAY_A) ?: [] as $r) {
                if (!$allowed($r['visibility'])) {
                    $out[] = ['name' => $r['n'], 'reason' => 'Posten er ' . $reason($r['visibility'])];
                }
            }
            return $out;
        }
        if ($view === 'person') {
            $r = $wpdb->get_row($wpdb->prepare('SELECT id, visibility FROM ' . Db::t('persons') . ' WHERE slug = %s AND deleted_at IS NULL', $slug), ARRAY_A);
            if (!$r) {
                return [];
            }
            if (!$allowed($r['visibility'])) {
                return [['name' => 'Hele profilen', 'reason' => 'Personen er ' . $reason($r['visibility'])]];
            }
            foreach ($wpdb->get_results($wpdb->prepare('SELECT e.name, e.visibility AS ev, x.visibility AS rv, x.participation FROM ' . Db::t('event_persons') . ' x JOIN ' . Db::t('events') . ' e ON e.id = x.event_id AND e.deleted_at IS NULL WHERE x.person_id = %d', (int) $r['id']), ARRAY_A) ?: [] as $x) {
                if (!$allowed($x['ev'])) {
                    $out[] = ['name' => $x['name'], 'reason' => 'Begivenheden er ' . $reason($x['ev'])];
                } elseif (!$allowed($x['rv'])) {
                    $out[] = ['name' => $x['name'], 'reason' => 'Deltagelsen er ' . $reason($x['rv'])];
                } elseif ($x['participation'] === 'relateret') {
                    $out[] = ['name' => $x['name'], 'reason' => 'Deltagelsen er ikke bekræftet'];
                }
            }
            foreach ($wpdb->get_results($wpdb->prepare('SELECT b.name, b.visibility AS bv, m.visibility AS mv FROM ' . Db::t('band_memberships') . ' m JOIN ' . Db::t('bands') . ' b ON b.id = m.band_id AND b.deleted_at IS NULL WHERE m.person_id = %d', (int) $r['id']), ARRAY_A) ?: [] as $x) {
                if (!$allowed($x['bv']) || !$allowed($x['mv'])) {
                    $out[] = ['name' => 'Medlemskab: ' . $x['name'], 'reason' => (!$allowed($x['bv']) ? 'Bandet er ' . $reason($x['bv']) : 'Medlemskabet er ' . $reason($x['mv']))];
                }
            }
            $n = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . Db::t('image_persons') . ' x JOIN ' . Db::t('images') . ' i ON i.id = x.image_id WHERE x.person_id = %d AND i.deleted_at IS NULL AND NOT (' . self::imageVisibleSql($p) . ')', (int) $r['id']));
            if ($n) {
                $out[] = ['name' => $n . ' billeder', 'reason' => 'Billedet eller dets begivenhed er ikke synligt'];
            }
            return $out;
        }
        return [];
    }

    /** Fjerner alt, der ikke er på whitelisten (sidste sikkerhedsnet før JSON). */
    public static function whitelist(mixed $data): mixed
    {
        if (!is_array($data)) {
            return $data;
        }
        $out = [];
        foreach ($data as $k => $v) {
            if (is_int($k) || in_array($k, self::ALLOWED_KEYS, true)) {
                $out[$k] = self::whitelist($v);
            }
        }
        return $out;
    }
}
