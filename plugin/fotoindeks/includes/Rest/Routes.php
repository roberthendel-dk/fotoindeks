<?php
declare(strict_types=1);

namespace Fotoindeks\Rest;

use Fotoindeks\Domain\Categories;
use Fotoindeks\Domain\Persons;
use Fotoindeks\Domain\Status;
use Fotoindeks\Domain\Tags;
use Fotoindeks\Domain\ValidationError;
use Fotoindeks\Security\Capabilities;
use Fotoindeks\Support\Settings;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST-API til administrationen: /wp-json/fotoindeks/v1/admin/...
 * Alle endpoints kræver rettigheden fotoindeks_admin (tjekket på serveren) og WordPress' REST-nonce ved cookie-login.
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
            'sorts' => ['navn' => 'Navn', 'efternavn' => 'Efternavn', 'seneste' => 'Seneste fotografering', 'foerste' => 'Første fotografering', 'begivenheder' => 'Antal begivenheder', 'billeder' => 'Antal billeder', 'oprettet' => 'Oprettet', 'aendret' => 'Senest ændret'],
            'settings' => Settings::all(),
        ]);
        $r('/overview', 'GET', static fn(): array => Persons::overview());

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
    }

    public static function canAdmin(): bool|\WP_Error
    {
        if (Capabilities::canAdmin()) {
            return true;
        }
        return new \WP_Error('fotoindeks_forbidden', 'Du har ikke adgang til Fotoindeks-administrationen.', ['status' => is_user_logged_in() ? 403 : 401]);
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
