<?php
declare(strict_types=1);

namespace Fotoindeks\Domain;

use Fotoindeks\Database\Db;
use Fotoindeks\Support\Settings;
use Fotoindeks\Support\Input;
use Fotoindeks\Support\Text;
use Fotoindeks\Support\Ulid;

/**
 * Arkivlinks: manuelle links til Jottacloud-albummer, mapper, enkeltbilleder og egne gallerier.
 * Et link gemmes én gang (url_hash) og knyttes til mange profiler. Fotoindeks henter aldrig noget fra linket.
 */
final class ArchiveLinks
{
    public const TYPES = ['album' => 'Album', 'mappe' => 'Mappe', 'begivenhed' => 'Begivenhed', 'billede' => 'Enkelt billede', 'galleri' => 'Onlinegalleri', 'andet' => 'Andet'];
    public const TARGETS = ['person' => 'persons', 'band' => 'bands', 'organization' => 'organizations', 'event' => 'events', 'photoshoot' => 'photoshoots', 'motif' => 'motifs'];

    /**
     * Normaliseret adresse: kun http(s); skema og værtsnavn med små bogstaver; uden fragment og afsluttende skråstreg.
     * Stien og forespørgslen bevares, da delingslinks skelner mellem store og små bogstaver.
     */
    public static function normalize(string $url): string
    {
        $url = trim($url);
        if ($url !== '' && !preg_match('#^[a-z][a-z0-9+.-]*://#i', $url)) {
            $url = 'https://' . $url;
        }
        $p = parse_url($url);
        if ($p === false || !isset($p['scheme'], $p['host']) || !in_array(strtolower($p['scheme']), ['http', 'https'], true) || isset($p['user']) || isset($p['pass'])) {
            throw new ValidationError('Adressen skal være et link, der begynder med https:// eller http://.', ['url' => 'ugyldig']);
        }
        $host = strtolower($p['host']);
        if (!preg_match('/^[a-z0-9.-]+$/', $host) || !str_contains($host, '.')) {
            throw new ValidationError('Adressen har et ugyldigt værtsnavn.', ['url' => 'ugyldig']);
        }
        $out = strtolower($p['scheme']) . '://' . $host . (isset($p['port']) ? ':' . $p['port'] : '') . rtrim($p['path'] ?? '', '/');
        if (isset($p['query']) && $p['query'] !== '') {
            $out .= '?' . $p['query'];
        }
        if (strlen($out) > 2048) {
            throw new ValidationError('Adressen er for lang.', ['url' => 'for_lang']);
        }
        return $out;
    }

    public static function hash(string $url): string
    {
        return hash('sha256', self::normalize($url));
    }

    /** Udbyder ud fra værtsnavnet (fx Jottacloud), ellers "Andet". */
    private static function provider(string $url): ?int
    {
        global $wpdb;
        $host = (string) parse_url($url, PHP_URL_HOST);
        $fallback = null;
        foreach ($wpdb->get_results('SELECT id, name, hosts FROM ' . Db::t('archive_providers') . ' WHERE is_active = 1', ARRAY_A) ?: [] as $p) {
            foreach (array_filter(array_map('trim', explode(',', (string) $p['hosts']))) as $h) {
                if ($host === strtolower($h) || str_ends_with($host, '.' . strtolower($h))) {
                    return (int) $p['id'];
                }
            }
            if ($p['name'] === 'Andet') {
                $fallback = (int) $p['id'];
            }
        }
        return $fallback;
    }

    /** Findes linket allerede? Bruges til dubletkontrol, mens man skriver. */
    public static function findByUrl(string $url): ?array
    {
        global $wpdb;
        try {
            $h = self::hash($url);
        } catch (ValidationError) {
            return null;
        }
        $uid = $wpdb->get_var($wpdb->prepare('SELECT uid FROM ' . Db::t('archive_links') . ' WHERE url_hash = %s', $h));
        return $uid === null ? null : self::get((string) $uid);
    }

    /**
     * Opretter et link – eller genbruger det eksisterende med samme adresse ("gemmes én gang").
     * targets: [{type, uid}] knyttes til i samme omgang.
     * @return array{uid:string,existing:bool}
     */
    public static function create(array $d): array
    {
        global $wpdb;
        $url = self::normalize((string) ($d['url'] ?? ''));
        $hash = hash('sha256', $url);
        $existing = $wpdb->get_row($wpdb->prepare('SELECT id, uid, deleted_at FROM ' . Db::t('archive_links') . ' WHERE url_hash = %s', $hash), ARRAY_A);
        $targets = (array) ($d['targets'] ?? []);
        if ($existing) {
            Db::transaction(static function () use ($wpdb, $existing, $targets): void {
                if ($existing['deleted_at'] !== null) {
                    $wpdb->update(Db::t('archive_links'), ['deleted_at' => null, 'updated_at' => Db::now()], ['id' => (int) $existing['id']]);
                }
                foreach ($targets as $t) {
                    self::attach((string) $existing['uid'], (string) ($t['type'] ?? ''), (string) ($t['uid'] ?? ''));
                }
            });
            return ['uid' => (string) $existing['uid'], 'existing' => true];
        }
        $row = self::validate($d + ['title' => ''], true);
        $row['url'] = $url;
        $row['url_hash'] = $hash;
        $row['provider_id'] ??= self::provider($url);
        $uid = Db::transaction(static function () use ($wpdb, $row, $targets): string {
            $uid = Ulid::generate();
            $wpdb->insert(Db::t('archive_links'), $row + ['visibility' => Settings::defaultVisibility()] + ['uid' => $uid, 'created_at' => Db::now(), 'updated_at' => Db::now()]);
            Db::check('Linket kunne ikke gemmes');
            self::sync((int) $wpdb->insert_id);
            foreach ($targets as $t) {
                self::attach($uid, (string) ($t['type'] ?? ''), (string) ($t['uid'] ?? ''));
            }
            return $uid;
        });
        AuditLog::log('opret', 'archive_link', $uid, 'Arkivlink oprettet: ' . $row['title']);
        return ['uid' => $uid, 'existing' => false];
    }

    public static function update(string $uid, array $d): void
    {
        global $wpdb;
        $id = self::idForUid($uid);
        $row = self::validate($d, false);
        if (array_key_exists('url', $d)) {
            $url = self::normalize((string) $d['url']);
            $hash = hash('sha256', $url);
            $other = $wpdb->get_var($wpdb->prepare('SELECT uid FROM ' . Db::t('archive_links') . ' WHERE url_hash = %s AND id <> %d', $hash, $id));
            if ($other !== null) {
                throw new ValidationError('Et andet arkivlink har allerede denne adresse.', ['url' => 'findes', 'uid' => (string) $other], 409);
            }
            $row += ['url' => $url, 'url_hash' => $hash];
            if (!array_key_exists('provider', $d)) {
                $row['provider_id'] = self::provider($url);
            }
        }
        $wpdb->update(Db::t('archive_links'), $row + ['updated_at' => Db::now()], ['id' => $id]);
        Db::check('Linket kunne ikke gemmes');
        self::sync($id);
        AuditLog::log('ret', 'archive_link', $uid, 'Arkivlink ændret', ['felter' => array_keys($d)]);
    }

    /** Sletning kun, når linket ikke bruges nogen steder (profiler eller billeder). */
    public static function delete(string $uid): void
    {
        global $wpdb;
        $id = self::idForUid($uid);
        $n = self::usage($id);
        if ($n['targets'] + $n['images'] > 0) {
            throw new ValidationError(sprintf('Linket bruges stadig på %d profiler og %d billeder. Fjern det fra dem først.', $n['targets'], $n['images']), ['uid' => 'i_brug'], 409);
        }
        $wpdb->update(Db::t('archive_links'), ['deleted_at' => Db::now(), 'updated_at' => Db::now()], ['id' => $id]);
        SearchIndex::remove('archive_link', $id);
        AuditLog::log('slet', 'archive_link', $uid, 'Arkivlink slettet');
    }

    /** @return array{targets:int,images:int} */
    public static function usage(int $id): array
    {
        global $wpdb;
        return [
            'targets' => (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . Db::t('archive_link_targets') . ' WHERE archive_link_id = %d', $id)),
            'images' => (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . Db::t('images') . ' WHERE archive_link_id = %d AND deleted_at IS NULL', $id)),
        ];
    }

    private static function validate(array $d, bool $creating): array
    {
        global $wpdb;
        $in = new Input($d);
        $row = [];
        if ($creating || $in->has('title')) {
            $title = $in->text('title');
            if ($title === null) {
                // Uden titel bruges værtsnavnet, så linket aldrig er navnløst.
                $title = $creating ? (string) parse_url(self::normalize((string) ($d['url'] ?? '')), PHP_URL_HOST) : null;
                if ($title === null) {
                    throw new ValidationError('Skriv en titel.', ['title' => 'mangler']);
                }
            }
            $row['title'] = $title;
        }
        if ($in->has('link_type')) {
            $row['link_type'] = $in->enum('link_type', array_keys(self::TYPES), 'album', 'Ukendt linktype.');
        }
        if ($in->has('date')) {
            [$row['link_year'], $row['link_month'], $row['link_day']] = $in->date('date', 'Datoen');
        }
        if ($in->has('event')) {
            $e = (string) ($d['event'] ?? '');
            $row['event_id'] = $e === '' ? null : Events::idForUid($e);
        }
        if ($in->has('provider')) {
            $p = $d['provider'];
            if ($p === null || $p === '') {
                $row['provider_id'] = null;
            } elseif (!$wpdb->get_var($wpdb->prepare('SELECT id FROM ' . Db::t('archive_providers') . ' WHERE id = %d', (int) $p))) {
                $in->errors['provider'] = 'Ukendt arkivudbyder.';
            } else {
                $row['provider_id'] = (int) $p;
            }
        }
        if ($in->has('notes_internal')) {
            $row['notes_internal'] = $in->longText('notes_internal');
        }
        if ($in->has('visibility')) {
            $row['visibility'] = $in->visibility();
        }
        $in->throwIfErrors();
        return $row;
    }

    // ------------------------------------------------------------------ Tilknytning

    public static function targetId(string $type, string $uid): int
    {
        return match ($type) {
            'person' => Persons::idForUid($uid),
            'band' => Bands::idForUid($uid),
            'organization' => Organizations::idForUid($uid),
            'event' => Events::idForUid($uid),
            'motif' => Motifs::idForUid($uid),
            'photoshoot' => (static function () use ($uid): int {
                global $wpdb;
                $id = $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . Db::t('photoshoots') . ' WHERE uid = %s AND deleted_at IS NULL', $uid));
                if ($id === null) {
                    throw new ValidationError('Fotograferingen findes ikke.', [], 404);
                }
                return (int) $id;
            })(),
            default => throw new ValidationError('Ukendt profiltype.', ['type' => 'ugyldig']),
        };
    }

    public static function attach(string $linkUid, string $type, string $targetUid): void
    {
        global $wpdb;
        $id = self::idForUid($linkUid);
        $tid = self::targetId($type, $targetUid);
        $t = Db::t('archive_link_targets');
        if ($wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$t} WHERE archive_link_id = %d AND target_type = %s AND target_id = %d", $id, $type, $tid))) {
            return;
        }
        $max = (int) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(MAX(sort_order), 0) FROM {$t} WHERE target_type = %s AND target_id = %d", $type, $tid));
        $wpdb->insert($t, ['archive_link_id' => $id, 'target_type' => $type, 'target_id' => $tid, 'sort_order' => $max + 1]);
        Db::check('Linket kunne ikke knyttes til profilen');
        // Knyttes linket til en begivenhed, og har det ingen begivenhed, bliver det begivenhedens link
        // (så linket aldrig kan blive mere synligt end begivenheden).
        if ($type === 'event') {
            $wpdb->query($wpdb->prepare('UPDATE ' . Db::t('archive_links') . ' SET event_id = %d WHERE id = %d AND event_id IS NULL', $tid, $id));
        }
    }

    /** Fjerner linket fra en profil. Selve linket slettes ikke. */
    public static function detach(string $linkUid, string $type, string $targetUid): void
    {
        global $wpdb;
        $id = self::idForUid($linkUid);
        $tid = self::targetId($type, $targetUid);
        $wpdb->delete(Db::t('archive_link_targets'), ['archive_link_id' => $id, 'target_type' => $type, 'target_id' => $tid]);
    }

    /** Rækkefølgen af links på én profil. */
    public static function order(string $type, string $targetUid, array $linkUids): void
    {
        global $wpdb;
        $tid = self::targetId($type, $targetUid);
        $n = 0;
        foreach ($linkUids as $u) {
            $wpdb->update(Db::t('archive_link_targets'), ['sort_order' => ++$n], ['archive_link_id' => self::idForUid((string) $u), 'target_type' => $type, 'target_id' => $tid]);
        }
    }

    /** Links på en profil i profilens rækkefølge, med effektiv synlighed. */
    public static function forTarget(string $type, int $targetId): array
    {
        global $wpdb;
        $table = self::TARGETS[$type];
        $ownVis = (string) $wpdb->get_var($wpdb->prepare('SELECT visibility FROM ' . Db::t($table) . ' WHERE id = %d', $targetId));
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT a.*, p.name AS provider, e.visibility AS evis, x.sort_order FROM ' . Db::t('archive_link_targets') . ' x JOIN ' . Db::t('archive_links') . ' a ON a.id = x.archive_link_id AND a.deleted_at IS NULL
             LEFT JOIN ' . Db::t('archive_providers') . ' p ON p.id = a.provider_id LEFT JOIN ' . Db::t('events') . ' e ON e.id = a.event_id
             WHERE x.target_type = %s AND x.target_id = %d ORDER BY x.sort_order, a.id',
            $type,
            $targetId
        ), ARRAY_A) ?: [];
        return array_map(static fn(array $r): array => self::shapeRow($r) + ['effective' => Participation::effective($r['visibility'], $ownVis ?: null, $r['event_id'] !== null ? $r['evis'] : null)], $rows);
    }

    private static function shapeRow(array $r): array
    {
        $int = static fn($v): ?int => $v === null || $v === '' ? null : (int) $v;
        return [
            'uid' => $r['uid'], 'title' => $r['title'], 'url' => $r['url'], 'host' => (string) parse_url($r['url'], PHP_URL_HOST),
            'provider' => $r['provider'] ?? null, 'link_type' => $r['link_type'],
            'date' => ['year' => $int($r['link_year']), 'month' => $int($r['link_month']), 'day' => $int($r['link_day'])],
            'visibility' => $r['visibility'],
        ];
    }

    // ------------------------------------------------------------------ Læsning

    public static function idForUid(string $uid): int
    {
        global $wpdb;
        $id = $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . Db::t('archive_links') . ' WHERE uid = %s AND deleted_at IS NULL', $uid));
        if ($id === null) {
            throw new ValidationError('Arkivlinket findes ikke.', [], 404);
        }
        return (int) $id;
    }

    public static function get(string $uid): array
    {
        global $wpdb;
        $r = $wpdb->get_row($wpdb->prepare(
            'SELECT a.*, p.name AS provider, e.uid AS event_uid, e.name AS event_name FROM ' . Db::t('archive_links') . ' a LEFT JOIN ' . Db::t('archive_providers') . ' p ON p.id = a.provider_id
             LEFT JOIN ' . Db::t('events') . ' e ON e.id = a.event_id WHERE a.uid = %s',
            $uid
        ), ARRAY_A);
        if (!$r) {
            throw new ValidationError('Arkivlinket findes ikke.', [], 404);
        }
        $id = (int) $r['id'];
        $targets = [];
        foreach ($wpdb->get_results($wpdb->prepare('SELECT target_type, target_id, sort_order FROM ' . Db::t('archive_link_targets') . ' WHERE archive_link_id = %d ORDER BY target_type, sort_order', $id), ARRAY_A) ?: [] as $t) {
            $table = self::TARGETS[$t['target_type']];
            $nameCol = $t['target_type'] === 'person' ? 'display_name' : 'name';
            $tr = $wpdb->get_row($wpdb->prepare("SELECT uid, {$nameCol} AS name, visibility, deleted_at FROM " . Db::t($table) . ' WHERE id = %d', (int) $t['target_id']), ARRAY_A);
            if ($tr) {
                $targets[] = ['type' => $t['target_type'], 'uid' => $tr['uid'], 'name' => $tr['name'], 'visibility' => $tr['visibility'], 'deleted' => $tr['deleted_at'] !== null, 'position' => (int) $t['sort_order']];
            }
        }
        $usage = self::usage($id);
        return self::shapeRow($r) + [
            'provider_id' => $r['provider_id'] === null ? null : (int) $r['provider_id'],
            'event' => $r['event_id'] === null ? null : ['uid' => $r['event_uid'], 'name' => $r['event_name']],
            'notes_internal' => $r['notes_internal'],
            'targets' => $targets, 'images' => $usage['images'],
            'name' => $r['title'], 'deleted' => $r['deleted_at'] !== null, 'created_at' => $r['created_at'], 'updated_at' => $r['updated_at'],
        ];
    }

    /** @param array<string,mixed> $f q, type, provider, unused, page, per_page */
    public static function list(array $f): array
    {
        global $wpdb;
        $a = Db::t('archive_links');
        $tt = Db::t('archive_link_targets');
        $where = ['a.deleted_at IS NULL'];
        $args = [];
        $matches = null;
        $q = Text::clean((string) ($f['q'] ?? ''));
        $perPage = max(1, min(200, (int) ($f['per_page'] ?? 60)));
        $page = max(1, (int) ($f['page'] ?? 1));
        if ($q !== '') {
            $matches = SearchIndex::find('archive_link', $q, 500);
            $ids = array_keys($matches);
            $where[] = $ids === [] ? '1=0' : 'a.id IN (' . Db::placeholders($ids) . ')';
            array_push($args, ...$ids);
        }
        if (!empty($f['type']) && isset(self::TYPES[$f['type']])) {
            $where[] = 'a.link_type = %s';
            $args[] = $f['type'];
        }
        if (!empty($f['provider'])) {
            $where[] = 'a.provider_id = %d';
            $args[] = (int) $f['provider'];
        }
        if (!empty($f['visibility']) && in_array($f['visibility'], Input::VISIBILITY, true)) {
            $where[] = 'a.visibility = %s';
            $args[] = $f['visibility'];
        }
        if (!empty($f['unused'])) {
            $where[] = "NOT EXISTS (SELECT 1 FROM {$tt} x WHERE x.archive_link_id = a.id) AND NOT EXISTS (SELECT 1 FROM " . Db::t('images') . ' i WHERE i.archive_link_id = a.id AND i.deleted_at IS NULL)';
        }
        $w = implode(' AND ', $where);
        $sort = ($f['sort'] ?? '') === 'titel' ? 'a.title ASC' : (($f['sort'] ?? '') === 'brug' ? 'n DESC, a.title ASC' : 'a.created_at DESC, a.id DESC');
        $total = (int) $wpdb->get_var($args ? $wpdb->prepare("SELECT COUNT(*) FROM {$a} a WHERE {$w}", ...$args) : "SELECT COUNT(*) FROM {$a} a WHERE {$w}");
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT a.*, p.name AS provider, (SELECT COUNT(*) FROM {$tt} x WHERE x.archive_link_id = a.id) AS n FROM {$a} a LEFT JOIN " . Db::t('archive_providers') . " p ON p.id = a.provider_id WHERE {$w} ORDER BY {$sort} LIMIT %d OFFSET %d",
            ...array_merge($args, [$perPage, ($page - 1) * $perPage])
        ), ARRAY_A) ?: [];
        return ['items' => array_map(static fn(array $r): array => self::shapeRow($r) + ['profiles' => (int) $r['n']], $rows), 'total' => $total, 'page' => $page, 'per_page' => $perPage];
    }

    /** @return list<array{id:int,name:string,is_default:bool}> */
    public static function providers(): array
    {
        global $wpdb;
        return array_map(static fn(array $r): array => ['id' => (int) $r['id'], 'name' => $r['name'], 'is_default' => (bool) (int) $r['is_default']], $wpdb->get_results('SELECT id, name, is_default FROM ' . Db::t('archive_providers') . ' WHERE is_active = 1 ORDER BY is_default DESC, name', ARRAY_A) ?: []);
    }

    /** Søgeindeks: titel og værtsnavn. */
    public static function sync(int $id): void
    {
        global $wpdb;
        $r = $wpdb->get_row($wpdb->prepare('SELECT title, url, deleted_at FROM ' . Db::t('archive_links') . ' WHERE id = %d', $id), ARRAY_A);
        SearchIndex::remove('archive_link', $id);
        if ($r && $r['deleted_at'] === null) {
            SearchIndex::insert('archive_link', $id, [(string) $r['title']], [], [(string) parse_url($r['url'], PHP_URL_HOST)]);
        }
    }
}
