<?php
declare(strict_types=1);

namespace Fotoindeks\Rest;

use Fotoindeks\Access\Access;
use Fotoindeks\Domain\ArchiveLinks;
use Fotoindeks\Domain\Bands;
use Fotoindeks\Domain\Images;
use Fotoindeks\Domain\Categories;
use Fotoindeks\Domain\Events;
use Fotoindeks\Domain\Lookup;
use Fotoindeks\Domain\Memberships;
use Fotoindeks\Domain\Organizations;
use Fotoindeks\Domain\Participation;
use Fotoindeks\Domain\Persons;
use Fotoindeks\Domain\Places;
use Fotoindeks\Domain\Status;
use Fotoindeks\Domain\Tags;
use Fotoindeks\Domain\ValidationError;
use Fotoindeks\Security\Capabilities;
use Fotoindeks\Support\Settings;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST-API til administrationen: /wp-json/fotoindeks/v1/admin/...
 * Alle endpoints kræver adgang til administrationen og det område, kaldet hører til (Capabilities::areaFor – tjekket på serveren) og WordPress' REST-nonce ved cookie-login.
 * Preview-endpoints kommer i fase 5 under /fotoindeks/v1/preview/ og deler ingen kode med disse.
 */
final class Routes
{
    public const NS = 'fotoindeks/v1';

    public static function register(): void
    {
        $admin = [self::class, 'canAdmin'];
        $r = static function (string $path, string $methods, callable $cb) use ($admin): void {
            register_rest_route(self::NS, '/admin' . $path, ['methods' => $methods, 'callback' => self::wrap($cb), 'permission_callback' => $admin]);
        };

        $r('/meta', 'GET', static fn(): array => [
            'statuses' => Status::LABELS,
            'visibility' => ['ikke_offentlig' => 'Ikke-offentlig', 'godkendte' => 'Kun godkendte', 'offentlig' => 'Offentlig'],
            'alias_types' => ['tidligere_navn' => 'Tidligere navn', 'stavemaade' => 'Stavemåde', 'kunstnernavn' => 'Kunstnernavn', 'andet' => 'Andet'],
            'link_types' => ArchiveLinks::TYPES,
            'providers' => ArchiveLinks::providers(),
            'event_types' => Events::types(),
            'organization_types' => Organizations::types(),
            'motif_types' => \Fotoindeks\Domain\Motifs::types(),
            'participation' => ['individuel' => 'Individuelt', 'gruppe' => 'I gruppe', 'relateret' => 'Ikke bekræftet'],
            'shoot_types' => ['portraet' => 'Portræt', 'koncert' => 'Koncert', 'gruppe' => 'Gruppe', 'presse' => 'Presse', 'sport' => 'Sport', 'reportage' => 'Reportage', 'andet' => 'Andet'],
            'sorts' => ['navn' => 'Navn', 'efternavn' => 'Efternavn', 'seneste' => 'Seneste fotografering', 'foerste' => 'Første fotografering', 'begivenheder' => 'Antal begivenheder', 'billeder' => 'Antal billeder', 'oprettet' => 'Oprettet', 'aendret' => 'Senest ændret'],
            'settings' => Settings::all(),
        ]);
        $r('/overview', 'GET', static fn(): array => Persons::overview() + ['relations' => Lookup::counts()]);

        $r('/persons', 'GET', static fn(WP_REST_Request $q): array => Persons::list($q->get_query_params()));
        $r('/persons', 'POST', static function (WP_REST_Request $q): WP_REST_Response {
            $res = Persons::create(self::body($q));
            return new WP_REST_Response(Persons::get($res['uid']), 201);
        });
        $r('/persons/duplicates', 'GET', static fn(WP_REST_Request $q): array => Persons::duplicates((string) $q->get_param('name'), $q->get_param('except') ? (string) $q->get_param('except') : null));
        $r('/persons/bulk-preview', 'POST', static fn(WP_REST_Request $q): array => Persons::bulkPreview((string) (self::body($q)['text'] ?? '')));
        $r('/persons/bulk-create', 'POST', static function (WP_REST_Request $q): WP_REST_Response {
            $b = self::body($q);
            $common = array_intersect_key($b, array_flip(['categories', 'status_override', 'visibility']));
            return new WP_REST_Response(['created' => Persons::bulkCreate((array) ($b['names'] ?? []), $common)], 201);
        });
        $r('/persons/(?P<uid>[0-9A-HJKMNP-TV-Z]{26})', 'GET', static fn(WP_REST_Request $q): array => Persons::get((string) $q['uid']));
        $r('/persons/(?P<uid>[0-9A-HJKMNP-TV-Z]{26})', 'PUT', static function (WP_REST_Request $q): array {
            Persons::update((string) $q['uid'], self::body($q));
            return Persons::get((string) $q['uid']);
        });
        $r('/persons/(?P<uid>[0-9A-HJKMNP-TV-Z]{26})', 'DELETE', static function (WP_REST_Request $q): array {
            Persons::trash((string) $q['uid']);
            return ['trashed' => true];
        });
        $r('/persons/(?P<uid>[0-9A-HJKMNP-TV-Z]{26})/restore', 'POST', static function (WP_REST_Request $q): array {
            Persons::restore((string) $q['uid']);
            return Persons::get((string) $q['uid']);
        });

        $r('/categories', 'GET', static fn(): array => Categories::tree());
        $r('/categories', 'POST', static fn(WP_REST_Request $q): WP_REST_Response => new WP_REST_Response(Categories::create(self::body($q)), 201));
        $r('/categories/(?P<uid>[0-9A-HJKMNP-TV-Z]{26})', 'PUT', static function (WP_REST_Request $q): array {
            Categories::update((string) $q['uid'], self::body($q));
            return Categories::tree();
        });
        $r('/categories/(?P<uid>[0-9A-HJKMNP-TV-Z]{26})', 'DELETE', static function (WP_REST_Request $q): array {
            Categories::delete((string) $q['uid']);
            return ['deleted' => true];
        });
        $r('/categories/(?P<uid>[0-9A-HJKMNP-TV-Z]{26})/merge', 'POST', static fn(WP_REST_Request $q): array => Categories::merge((string) $q['uid'], (string) (self::body($q)['target'] ?? '')));

        $r('/tags', 'GET', static fn(): array => Tags::all());

        // ---- Bands, organisationer og begivenheder: samme mønster som personer
        $U = '(?P<uid>[0-9A-HJKMNP-TV-Z]{26})';
        foreach (['bands' => Bands::class, 'organizations' => Organizations::class, 'events' => Events::class, 'motifs' => \Fotoindeks\Domain\Motifs::class] as $path => $cls) {
            $r("/{$path}", 'GET', static fn(WP_REST_Request $q): array => $cls::list($q->get_query_params()));
            $r("/{$path}", 'POST', static fn(WP_REST_Request $q): WP_REST_Response => new WP_REST_Response($cls::get($cls::create(self::body($q))['uid']), 201));
            $r("/{$path}/{$U}", 'GET', static fn(WP_REST_Request $q): array => $cls::get((string) $q['uid']));
            $r("/{$path}/{$U}", 'PUT', static function (WP_REST_Request $q) use ($cls): array {
                $cls::update((string) $q['uid'], self::body($q));
                return $cls::get((string) $q['uid']);
            });
            $r("/{$path}/{$U}", 'DELETE', static function (WP_REST_Request $q) use ($cls): array {
                $cls::trash((string) $q['uid']);
                return ['trashed' => true];
            });
            $r("/{$path}/{$U}/restore", 'POST', static function (WP_REST_Request $q) use ($cls): array {
                $cls::restore((string) $q['uid']);
                return $cls::get((string) $q['uid']);
            });
        }
        $r('/bands/duplicates', 'GET', static fn(WP_REST_Request $q): array => Bands::duplicates((string) $q->get_param('name'), $q->get_param('except') ? (string) $q->get_param('except') : null));
        $r('/motifs/duplicates', 'GET', static fn(WP_REST_Request $q): array => \Fotoindeks\Domain\Motifs::duplicates((string) $q->get_param('name'), $q->get_param('except') ? (string) $q->get_param('except') : null));
        $r('/organizations/duplicates', 'GET', static fn(WP_REST_Request $q): array => Organizations::duplicates((string) $q->get_param('name'), $q->get_param('except') ? (string) $q->get_param('except') : null));
        $r('/events/suggest', 'GET', static fn(WP_REST_Request $q): array => Events::suggest((string) $q->get_param('name'), is_numeric($q->get_param('year')) ? (int) $q->get_param('year') : null, $q->get_param('except') ? (string) $q->get_param('except') : null));

        // ---- Medlemskaber (perioder i bands og organisationer)
        foreach (['band', 'organization'] as $kind) {
            $r("/memberships/{$kind}", 'POST', static fn(WP_REST_Request $q): WP_REST_Response => new WP_REST_Response(['id' => Memberships::add($kind, self::body($q))], 201));
            $r("/memberships/{$kind}/(?P<id>\\d+)", 'PUT', static function (WP_REST_Request $q) use ($kind): array {
                Memberships::update($kind, (int) $q['id'], self::body($q));
                return ['saved' => true];
            });
            $r("/memberships/{$kind}/(?P<id>\\d+)", 'DELETE', static function (WP_REST_Request $q) use ($kind): array {
                Memberships::remove($kind, (int) $q['id']);
                return ['deleted' => true];
            });
        }

        // ---- Deltagelse i begivenheder
        $ev = static fn(WP_REST_Request $q): int => Events::idForUid((string) $q['uid']);
        $r("/events/{$U}/persons", 'POST', static function (WP_REST_Request $q) use ($ev): array {
            Participation::setPerson($ev($q), self::body($q));
            return Events::get((string) $q['uid']);
        });
        $r("/events/{$U}/persons/(?P<person>[0-9A-HJKMNP-TV-Z]{26})", 'DELETE', static function (WP_REST_Request $q) use ($ev): array {
            Participation::removePerson($ev($q), (string) $q['person']);
            return Events::get((string) $q['uid']);
        });
        $r("/events/{$U}/bands", 'POST', static function (WP_REST_Request $q) use ($ev): array {
            Participation::setBand($ev($q), self::body($q));
            return Events::get((string) $q['uid']);
        });
        $r("/events/{$U}/bands/(?P<band>[0-9A-HJKMNP-TV-Z]{26})", 'DELETE', static function (WP_REST_Request $q) use ($ev): array {
            Participation::removeBand($ev($q), (string) $q['band']);
            return Events::get((string) $q['uid']);
        });
        $r("/events/{$U}/organizations", 'POST', static function (WP_REST_Request $q) use ($ev): array {
            Participation::setOrganization($ev($q), self::body($q));
            return Events::get((string) $q['uid']);
        });
        $r("/events/{$U}/organizations/(?P<org>[0-9A-HJKMNP-TV-Z]{26})", 'DELETE', static function (WP_REST_Request $q) use ($ev): array {
            Participation::removeOrganization($ev($q), (string) $q['org']);
            return Events::get((string) $q['uid']);
        });
        $r("/events/{$U}/visibility-all", 'POST', static function (WP_REST_Request $q) use ($ev): array {
            Participation::setAllVisibility($ev($q), (string) (self::body($q)['visibility'] ?? ''));
            return Events::get((string) $q['uid']);
        });
        $r("/events/{$U}/photoshoots", 'POST', static function (WP_REST_Request $q) use ($ev): WP_REST_Response {
            Participation::createShoot($ev($q), self::body($q));
            return new WP_REST_Response(Events::get((string) $q['uid']), 201);
        });
        $r("/photoshoots/{$U}", 'PUT', static function (WP_REST_Request $q): array {
            Participation::updateShoot((string) $q['uid'], self::body($q));
            return ['saved' => true];
        });
        $r("/photoshoots/{$U}", 'DELETE', static function (WP_REST_Request $q): array {
            Participation::trashShoot((string) $q['uid']);
            return ['trashed' => true];
        });
        $r('/concerts', 'POST', static fn(WP_REST_Request $q): WP_REST_Response => new WP_REST_Response(Participation::registerConcert(self::body($q)), 201));

        // ---- Steder, serier og opslag
        $r('/locations', 'GET', static fn(): array => Places::locations());
        $r('/series', 'GET', static fn(): array => Places::series());
        $r("/series/{$U}", 'PUT', static function (WP_REST_Request $q): array {
            Places::updateSeries((string) $q['uid'], self::body($q));
            return Places::series();
        });
        // ---- Billeder
        $r('/images', 'GET', static fn(WP_REST_Request $q): array => Images::list($q->get_query_params()));
        $r('/images', 'POST', static function (WP_REST_Request $q): WP_REST_Response {
            $file = $q->get_file_params()['file'] ?? null;
            if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
                $code = is_array($file) ? (int) ($file['error'] ?? 0) : UPLOAD_ERR_NO_FILE;
                throw new ValidationError(in_array($code, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'Filen er for stor til webhotellets uploadgrænse.' : 'Vælg en billedfil.', ['file' => 'mangler']);
            }
            $data = json_decode((string) $q->get_param('data'), true);
            return new WP_REST_Response(Images::create((string) $file['tmp_name'], (string) $file['name'], is_array($data) ? $data : []), 201);
        });
        $r('/media-library', 'GET', static fn(WP_REST_Request $q): array => \Fotoindeks\Media\Library::list($q->get_query_params()));
        $r('/media-library/import', 'POST', static function (WP_REST_Request $q): WP_REST_Response {
            $b = self::body($q);
            return new WP_REST_Response(\Fotoindeks\Media\Library::import((int) ($b['attachment'] ?? 0), (array) ($b['data'] ?? []), !empty($b['delete_original'])), 201);
        });
        $r('/images/batch', 'POST', static function (WP_REST_Request $q): array {
            $b = self::body($q);
            return ['saved' => Images::batch((array) ($b['items'] ?? []), (array) ($b['common'] ?? []))];
        });
        $r('/images/order', 'POST', static function (WP_REST_Request $q): array {
            $b = self::body($q);
            Images::order((string) ($b['kind'] ?? ''), (string) ($b['target'] ?? ''), (array) ($b['images'] ?? []));
            return ['saved' => true];
        });
        $r('/primary-image', 'PUT', static function (WP_REST_Request $q): array {
            $b = self::body($q);
            Images::setPrimary((string) ($b['kind'] ?? ''), (string) ($b['target'] ?? ''), isset($b['image']) ? (string) $b['image'] : null);
            return ['saved' => true];
        });
        $r('/limits', 'GET', static fn(WP_REST_Request $q): array => Images::limitStatus((string) $q->get_param('kind'), (string) $q->get_param('target'), (string) $q->get_param('event')));
        $r("/images/{$U}", 'GET', static fn(WP_REST_Request $q): array => Images::get((string) $q['uid']));
        $r("/images/{$U}", 'PUT', static fn(WP_REST_Request $q): array => Images::update((string) $q['uid'], self::body($q)));
        $r("/images/{$U}", 'DELETE', static function (WP_REST_Request $q): array {
            Images::trash((string) $q['uid']);
            return ['trashed' => true];
        });
        $r("/images/{$U}/restore", 'POST', static function (WP_REST_Request $q): array {
            Images::restore((string) $q['uid']);
            return Images::get((string) $q['uid']);
        });

        // ---- Arkivlinks
        $r('/archive-links', 'GET', static fn(WP_REST_Request $q): array => ArchiveLinks::list($q->get_query_params()));
        $r('/archive-links', 'POST', static function (WP_REST_Request $q): WP_REST_Response {
            $res = ArchiveLinks::create(self::body($q));
            return new WP_REST_Response(ArchiveLinks::get($res['uid']) + ['existing' => $res['existing']], $res['existing'] ? 200 : 201);
        });
        $r('/archive-links/check', 'GET', static fn(WP_REST_Request $q): array => ['link' => ArchiveLinks::findByUrl((string) $q->get_param('url'))]);
        $r('/archive-links/order', 'POST', static function (WP_REST_Request $q): array {
            $b = self::body($q);
            ArchiveLinks::order((string) ($b['type'] ?? ''), (string) ($b['target'] ?? ''), (array) ($b['links'] ?? []));
            return ['saved' => true];
        });
        $r("/archive-links/{$U}", 'GET', static fn(WP_REST_Request $q): array => ArchiveLinks::get((string) $q['uid']));
        $r("/archive-links/{$U}", 'PUT', static function (WP_REST_Request $q): array {
            ArchiveLinks::update((string) $q['uid'], self::body($q));
            return ArchiveLinks::get((string) $q['uid']);
        });
        $r("/archive-links/{$U}", 'DELETE', static function (WP_REST_Request $q): array {
            ArchiveLinks::delete((string) $q['uid']);
            return ['deleted' => true];
        });
        $r("/archive-links/{$U}/targets", 'POST', static function (WP_REST_Request $q): array {
            $b = self::body($q);
            ArchiveLinks::attach((string) $q['uid'], (string) ($b['type'] ?? ''), (string) ($b['target'] ?? ''));
            return ArchiveLinks::get((string) $q['uid']);
        });
        $r("/archive-links/{$U}/targets/(?P<type>person|band|organization|event|photoshoot|motif)/(?P<target>[0-9A-HJKMNP-TV-Z]{26})", 'DELETE', static function (WP_REST_Request $q): array {
            ArchiveLinks::detach((string) $q['uid'], (string) $q['type'], (string) $q['target']);
            return ArchiveLinks::get((string) $q['uid']);
        });

        // ---- Oversigter og gemte visninger
        $r('/overviews/meta', 'GET', static fn(): array => ['types' => \Fotoindeks\Domain\Overview::meta(), 'views' => \Fotoindeks\Domain\Overview::savedViews()]);
        $r('/overviews', 'GET', static fn(WP_REST_Request $q): array => \Fotoindeks\Domain\Overview::query($q->get_query_params()));
        $r('/overviews/values', 'GET', static fn(WP_REST_Request $q): array => \Fotoindeks\Domain\Overview::filterValues((string) $q->get_param('type'), (string) $q->get_param('dim')));
        $r('/views', 'POST', static fn(WP_REST_Request $q): WP_REST_Response => new WP_REST_Response(\Fotoindeks\Domain\Overview::saveView(self::body($q)), 201));
        $r("/views/{$U}", 'DELETE', static function (WP_REST_Request $q): array {
            \Fotoindeks\Domain\Overview::deleteView((string) $q['uid']);
            return ['deleted' => true];
        });

        // ---- Værktøjer: masseredigering, import, dubletter, statistik, papirkurv, datakvalitet, backup
        $r('/bulk/preview', 'POST', static fn(WP_REST_Request $q): array => \Fotoindeks\Domain\Bulk::preview(self::body($q)));
        $r('/bulk', 'POST', static fn(WP_REST_Request $q): array => \Fotoindeks\Domain\Bulk::run(self::body($q)));
        $r('/import/meta', 'GET', static fn(): array => \Fotoindeks\Domain\Transfer::meta());
        $r('/import/preview', 'POST', static fn(WP_REST_Request $q): array => \Fotoindeks\Domain\Transfer::preview(self::body($q)));
        $r('/import', 'POST', static fn(WP_REST_Request $q): WP_REST_Response => new WP_REST_Response(\Fotoindeks\Domain\Transfer::start(self::body($q)), 201));
        $r("/import/{$U}/rows", 'POST', static fn(WP_REST_Request $q): array => \Fotoindeks\Domain\Transfer::run(['import' => (string) $q['uid']] + self::body($q)));
        $r("/import/{$U}/finish", 'POST', static fn(WP_REST_Request $q): array => \Fotoindeks\Domain\Transfer::finish((string) $q['uid'], !empty(self::body($q)['cancelled'])));
        $r('/duplicates/(?P<type>persons|bands)', 'GET', static fn(WP_REST_Request $q): array => \Fotoindeks\Domain\Merge::scan((string) $q['type']));
        $r('/duplicates/(?P<type>persons|bands)/ignore', 'POST', static function (WP_REST_Request $q): array {
            $b = self::body($q);
            \Fotoindeks\Domain\Merge::ignore((string) $q['type'], (string) ($b['a'] ?? ''), (string) ($b['b'] ?? ''));
            return ['ignored' => true];
        });
        $r('/merge/(?P<type>persons|bands)/preview', 'POST', static function (WP_REST_Request $q): array {
            $b = self::body($q);
            return \Fotoindeks\Domain\Merge::preview((string) $q['type'], (string) ($b['target'] ?? ''), (string) ($b['source'] ?? ''));
        });
        $r('/merge/(?P<type>persons|bands)', 'POST', static function (WP_REST_Request $q): array {
            $b = self::body($q);
            return \Fotoindeks\Domain\Merge::merge((string) $q['type'], (string) ($b['target'] ?? ''), (string) ($b['source'] ?? ''));
        });
        $r('/stats', 'GET', static fn(WP_REST_Request $q): array => \Fotoindeks\Domain\Stats::all($q->get_query_params()));
        $r('/quality', 'GET', static fn(): array => \Fotoindeks\Domain\Quality::report());
        $r('/trash', 'GET', static fn(): array => \Fotoindeks\Domain\Trash::list());
        $r('/trash/(?P<type>persons|bands|organizations|events|images|motifs)/' . $U . '/restore', 'POST', static function (WP_REST_Request $q): array {
            \Fotoindeks\Domain\Trash::restore((string) $q['type'], (string) $q['uid']);
            return ['restored' => true];
        });
        $r('/trash/(?P<type>persons|bands|organizations|events|images|motifs)/' . $U, 'DELETE', static function (WP_REST_Request $q): array {
            \Fotoindeks\Domain\Trash::purge((string) $q['type'], (string) $q['uid']);
            return ['deleted' => true];
        });
        $r('/trash/empty', 'POST', static fn(WP_REST_Request $q): array => \Fotoindeks\Domain\Trash::empty((int) (self::body($q)['days'] ?? 0)));
        $r('/backup/inspect', 'POST', static fn(WP_REST_Request $q): array => \Fotoindeks\Domain\Backup::inspect((array) (self::body($q)['data'] ?? [])));
        $r('/backup/restore', 'POST', static function (WP_REST_Request $q): array {
            $b = self::body($q);
            if (($b['confirm'] ?? '') !== 'GENDAN') {
                throw new ValidationError('Skriv GENDAN for at bekræfte, at alle nuværende data erstattes.', ['confirm' => 'mangler']);
            }
            return \Fotoindeks\Domain\Backup::restore((array) ($b['data'] ?? []));
        });
        $r('/system', 'GET', static fn(): array => \Fotoindeks\Tools\SystemCheck::run());
        $r('/maintenance', 'GET', static fn(): array => ['last' => get_option('fotoindeks_last_maintenance', null), 'next' => wp_next_scheduled(\Fotoindeks\Tools\Maintenance::HOOK) ?: null]);
        $r('/maintenance', 'POST', static fn(): array => \Fotoindeks\Tools\Maintenance::run());

        // ---- Indstillinger og adgang
        $r('/settings', 'PUT', static fn(WP_REST_Request $q): array => Settings::save(self::body($q)));
        $r('/access', 'GET', static fn(): array => Access::overview() + ['settings' => Settings::all()]);
        $r('/access/password', 'POST', static function (WP_REST_Request $q): array {
            Access::setPassword((string) (self::body($q)['password'] ?? ''));
            return Access::overview() + ['settings' => Settings::all()];
        });
        $r('/access/close-sessions', 'POST', static fn(): array => ['closed' => Access::closeAllSessions()]);
        $r('/invitations', 'POST', static fn(WP_REST_Request $q): WP_REST_Response => new WP_REST_Response(Access::createInvitation(self::body($q)), 201));
        $r("/invitations/{$U}/revoke", 'POST', static function (WP_REST_Request $q): array {
            Access::revokeInvitation((string) $q['uid']);
            return Access::invitations();
        });
        $r("/invitations/{$U}/renew", 'POST', static function (WP_REST_Request $q): array {
            Access::renewInvitation((string) $q['uid'], self::body($q));
            return Access::invitations();
        });
        $r("/invitations/{$U}/send", 'POST', static function (WP_REST_Request $q): array {
            $b = self::body($q);
            Access::sendInvitation((string) $q['uid'], (string) ($b['url'] ?? ''), (string) ($b['email'] ?? ''));
            return ['sent' => true];
        });

        // ---- Adgangsgrupper, deling og brugere med egen kode
        $G = \Fotoindeks\Access\Groups::class;
        $r('/groups', 'GET', static fn(): array => $G::all());
        $r('/groups', 'POST', static fn(WP_REST_Request $q): WP_REST_Response => new WP_REST_Response($G::save(null, self::body($q)), 201));
        $r("/groups/{$U}", 'PUT', static fn(WP_REST_Request $q): array => $G::save((string) $q['uid'], self::body($q)));
        $r("/groups/{$U}", 'DELETE', static function (WP_REST_Request $q) use ($G): array {
            $G::delete((string) $q['uid']);
            return $G::all();
        });
        $r("/groups/{$U}/shares", 'GET', static fn(WP_REST_Request $q): array => $G::shares((string) $q['uid']));
        $T = '(?P<type>person|band|organization|event|archive_link|motif)';
        $r("/shares/{$T}/{$U}", 'GET', static fn(WP_REST_Request $q): array => ['groups' => $G::sharedWith((string) $q['type'], (string) $q['uid'])]);
        $r("/shares/{$T}/{$U}", 'PUT', static function (WP_REST_Request $q) use ($G): array {
            $b = self::body($q);
            return ['groups' => $G::setShares((string) $q['type'], (string) $q['uid'], array_values((array) ($b['groups'] ?? [])), !empty($b['with_participants']))];
        });
        $r('/users', 'GET', static fn(): array => $G::users());
        $r('/users', 'POST', static fn(WP_REST_Request $q): WP_REST_Response => new WP_REST_Response($G::saveUser(null, self::body($q)), 201));
        $r('/users/(?P<id>\d+)', 'PUT', static fn(WP_REST_Request $q): array => $G::saveUser((int) $q['id'], self::body($q)));
        $r('/users/(?P<id>\d+)', 'DELETE', static function (WP_REST_Request $q) use ($G): array {
            $G::deleteUser((int) $q['id']);
            return $G::users();
        });

        $r('/lookup', 'GET', static fn(WP_REST_Request $q): array => Lookup::find((string) $q->get_param('type'), (string) $q->get_param('q'), max(1, min(20, (int) ($q->get_param('limit') ?: 8)))));
        $r('/search', 'GET', static fn(WP_REST_Request $q): array => Lookup::everything((string) $q->get_param('q')));
    }

    /** Adgang til administrationen + det område, kaldet kræver (se Capabilities::areaFor). */
    public static function canAdmin(?WP_REST_Request $q = null): bool|\WP_Error
    {
        if (!Capabilities::canAccess()) {
            return new \WP_Error('fotoindeks_forbidden', 'Du har ikke adgang til Fotoindeks-administrationen.', ['status' => is_user_logged_in() ? 403 : 401]);
        }
        if ($q === null || Capabilities::canAdmin()) {
            return true;
        }
        $route = (string) preg_replace('#^/' . preg_quote(self::NS, '#') . '/admin#', '', $q->get_route());
        $area = Capabilities::areaFor($q->get_method(), $route);
        if ($area === null || Capabilities::can($area)) {
            return true;
        }
        return new \WP_Error('fotoindeks_no_right', 'Du har ikke rettighed til dette (' . Capabilities::AREAS[$area] . '). Spørg administratoren.', ['status' => 403]);
    }

    /** @return array<string,mixed> */
    private static function body(WP_REST_Request $q): array
    {
        $json = $q->get_json_params();
        return is_array($json) ? $json : $q->get_body_params();
    }

    /** Oversætter ValidationError til en pæn fejl med statuskode; andre fejl logges og vises generelt. */
    private static function wrap(callable $cb): callable
    {
        return static function (WP_REST_Request $q) use ($cb) {
            try {
                return $cb($q);
            } catch (ValidationError $e) {
                return new \WP_Error('fotoindeks_invalid', $e->getMessage(), ['status' => $e->status, 'fields' => $e->fields]);
            } catch (\Throwable $e) {
                error_log('[Fotoindeks] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
                return new \WP_Error('fotoindeks_error', 'Der opstod en fejl på serveren. Ændringen er ikke gemt.', ['status' => 500]);
            }
        };
    }
}
