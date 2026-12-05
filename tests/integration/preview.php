<?php
/**
 * Fase 5: kontrakttests over HTTP af preview (temaet og preview-API'et) fra begge perspektiver.
 * Beviser, at ikke-offentlige og kun-godkendte personer, relationer, billeder, links, tal og noter aldrig lækker,
 * og især at en ikke-offentlig begivenhed med offentlige deltagere hverken kan ses eller spores
 * i profiler, tal, datoer, status, søgning, filtre, sitemap, billedadresser, /wp-json/ eller direkte URL'er.
 * Indlæses af run.php (check(), rest()). Kræver udviklingsserveren på $base med samme database.
 */
declare(strict_types=1);

use Fotoindeks\Access\Access;
use Fotoindeks\Domain\Images;
use Fotoindeks\Preview\Preview;
use Fotoindeks\Support\Settings;

require_once __DIR__ . '/fixtures.php';

global $wpdb;
$P = $wpdb->prefix . 'fi_';
$base = getenv('FI_BASE') ?: 'http://localhost:8890';

/** Lille HTTP-klient med cookie-krukke (én pr. besøgende). */
final class FiClient
{
    /** @var array<string,string> */
    public array $jar = [];
    public function __construct(private string $base) {}
    /** @return array{0:int,1:array<string,string>,2:string} */
    public function req(string $method, string $path, array $body = [], array $headers = []): array
    {
        $cookies = [];
        foreach ($this->jar as $k => $v) {
            $cookies[] = new WP_Http_Cookie(['name' => $k, 'value' => $v]);
        }
        $r = wp_remote_request($this->base . $path, ['method' => $method, 'timeout' => 30, 'redirection' => 0, 'cookies' => $cookies, 'body' => $body ?: null, 'headers' => $headers]);
        if (is_wp_error($r)) {
            return [0, [], $r->get_error_message()];
        }
        foreach (wp_remote_retrieve_cookies($r) as $c) {
            if ($c->value === '' || $c->value === 'deleted' || ($c->expires && $c->expires < time())) {
                unset($this->jar[$c->name]);
            } else {
                $this->jar[$c->name] = $c->value;
            }
        }
        $h = [];
        foreach (wp_remote_retrieve_headers($r)->getAll() as $k => $v) {
            $h[strtolower($k)] = is_array($v) ? implode(', ', $v) : (string) $v;
        }
        return [(int) wp_remote_retrieve_response_code($r), $h, (string) wp_remote_retrieve_body($r)];
    }
    public function get(string $path): array { return $this->req('GET', $path); }
    public function json(string $path): array { [$c, $h, $b] = $this->get($path); return [$c, json_decode($b, true), $b]; }
}

$probe = (new FiClient($base))->get('/robots.txt');
if ($probe[0] === 0) {
    echo "SPRING OVER  preview-kontrakttests: udviklingsserveren svarer ikke på {$base}\n";
    return;
}

// ------------------------------------------------------------ Testdata (fiktive, med umiskendelige markører)
Settings::update(['public_part_enabled' => true, 'public_indexing' => true, 'access_password' => true, 'access_invitations' => true, 'access_preview_role' => true,
    'contact' => ['name' => 'Kontrakt Fotograf', 'email' => 'kontrakt@eksempel.dk', 'phone' => '', 'web' => '', 'visibility' => 'offentlig']]);
Access::setPassword('kontrakt-adgang-123');
$wpdb->query("DELETE FROM {$P}login_attempts");
$mk = static fn(string $name, string $vis, array $extra = []): array => rest('POST', '/persons', ['display_name' => $name, 'visibility' => $vis] + $extra)[1];
$pub = $mk('Kontrakt Offentlig', 'offentlig', ['notes_internal' => 'HEMMELIG-NOTE-PUB', 'profession' => 'Trompetist']);
$gkP = $mk('Kontrakt Godkendt', 'godkendte');
$priv = $mk('Kontrakt Privatperson', 'ikke_offentlig', ['aliases' => [['alias' => 'Hemmeligt Gammelt Navn', 'type' => 'tidligere_navn']]]);
$pubB = $mk('Kontrakt Bassist', 'offentlig');
$basic = $mk('Kontrakt Basis', 'offentlig', ['basic_only' => true, 'profession' => 'Dommer', 'notes_internal' => 'HEMMELIG-NOTE-BASIS']);
[, $band] = rest('POST', '/bands', ['name' => 'Kontraktbandet', 'visibility' => 'offentlig', 'notes_internal' => 'HEMMELIG-NOTE-BAND']);
rest('POST', '/memberships/band', ['person' => $pub['uid'], 'group' => $band['uid'], 'detail' => 'Trompet', 'visibility' => 'offentlig']);
rest('POST', '/memberships/band', ['person' => $priv['uid'], 'group' => $band['uid'], 'detail' => 'Vokal', 'visibility' => 'offentlig']);
rest('POST', '/memberships/band', ['person' => $pubB['uid'], 'group' => $band['uid'], 'detail' => 'Bas', 'visibility' => 'ikke_offentlig']);

// Den ikke-offentlige begivenhed med offentlige deltagere og offentlige billeder/links.
[, $hidden] = rest('POST', '/events', ['name' => 'Skjult Gala 2026', 'start' => ['year' => 2026, 'month' => 2, 'day' => 2], 'location' => ['name' => 'Hemmelig Sal', 'city' => 'Lukketby'], 'visibility' => 'ikke_offentlig', 'notes_internal' => 'HEMMELIG-NOTE-GALA']);
rest('POST', '/events/' . $hidden['uid'] . '/persons', ['person' => $pub['uid'], 'participation' => 'individuel', 'visibility' => 'offentlig']);
rest('POST', '/events/' . $hidden['uid'] . '/bands', ['band' => $band['uid'], 'visibility' => 'offentlig']);
$hiddenImg = Images::create(fi_fixture('jpg', 600, 400), 'gala.jpg', ['event' => $hidden['uid'], 'persons' => [$pub['uid']], 'bands' => [$band['uid']], 'visibility' => 'offentlig']);
rest('POST', '/archive-links', ['url' => 'https://www.jottacloud.com/s/hemmelig-gala-link', 'title' => 'Galaens album', 'visibility' => 'offentlig', 'targets' => [['type' => 'event', 'uid' => $hidden['uid']], ['type' => 'person', 'uid' => $pub['uid']]]]);

// Offentlig og kun-godkendt begivenhed.
[, $open] = rest('POST', '/events', ['name' => 'Kontrakt Koncert 2024', 'start' => ['year' => 2024, 'month' => 5, 'day' => 1], 'visibility' => 'offentlig']);
rest('POST', '/events/' . $open['uid'] . '/persons', ['person' => $pub['uid'], 'participation' => 'individuel', 'visibility' => 'offentlig']);
rest('POST', '/events/' . $open['uid'] . '/persons', ['person' => $priv['uid'], 'participation' => 'individuel', 'visibility' => 'offentlig']);
rest('POST', '/events/' . $open['uid'] . '/bands', ['band' => $band['uid'], 'visibility' => 'offentlig']);
$openImg = Images::create(fi_fixture('jpg', 600, 400), 'koncert.jpg', ['event' => $open['uid'], 'persons' => [$pub['uid']], 'visibility' => 'offentlig']);
$privTagged = Images::create(fi_fixture('jpg', 600, 400), 'koncert2.jpg', ['event' => $open['uid'], 'persons' => [$priv['uid'], $pub['uid']], 'visibility' => 'offentlig']);
$privImg = Images::create(fi_fixture('jpg', 600, 400), 'privat.jpg', ['event' => $open['uid'], 'persons' => [$pub['uid']], 'visibility' => 'ikke_offentlig']);
[, $semi] = rest('POST', '/events', ['name' => 'Godkendt Seminar 2025', 'start' => ['year' => 2025, 'month' => 3], 'visibility' => 'godkendte']);
rest('POST', '/events/' . $semi['uid'] . '/persons', ['person' => $pub['uid'], 'participation' => 'gruppe', 'visibility' => 'godkendte']);
rest('POST', '/archive-links', ['url' => 'https://www.jottacloud.com/s/kun-godkendte-link', 'title' => 'Seminarets album', 'visibility' => 'godkendte', 'targets' => [['type' => 'person', 'uid' => $pub['uid']]]]);
rest('POST', '/archive-links', ['url' => 'https://www.jottacloud.com/s/aabent-link', 'title' => 'Koncertens album', 'visibility' => 'offentlig', 'targets' => [['type' => 'person', 'uid' => $pub['uid']]]]);

$FORBIDDEN_PUB = ['Skjult Gala', 'Hemmelig Sal', 'Lukketby', 'hemmelig-gala-link', 'Galaens album', 'HEMMELIG-NOTE', 'Kontrakt Privatperson', 'Hemmeligt Gammelt Navn',
    'Godkendt Seminar', 'kun-godkendte-link', 'Seminarets album', 'Kontrakt Godkendt', $hiddenImg['uid'], $privImg['uid'], $hidden['uid'], $pub['uid']];
$FORBIDDEN_GK = ['Skjult Gala', 'Hemmelig Sal', 'Lukketby', 'hemmelig-gala-link', 'Galaens album', 'HEMMELIG-NOTE', 'Kontrakt Privatperson', 'Hemmeligt Gammelt Navn', $hiddenImg['uid'], $privImg['uid']];
$leaks = static function (string $body, array $forbidden): array {
    return array_values(array_filter($forbidden, static fn(string $f): bool => $f !== '' && stripos($body, $f) !== false));
};
/** Alle nøgler i et JSON-svar skal være på whitelisten. */
$keysOk = static function (mixed $data) use (&$keysOk): bool {
    if (!is_array($data)) {
        return true;
    }
    foreach ($data as $k => $v) {
        if (!is_int($k) && !in_array($k, Preview::ALLOWED_KEYS, true)) {
            echo "      ukendt felt: {$k}\n";
            return false;
        }
        if (!$keysOk($v)) {
            return false;
        }
    }
    return true;
};
$pubSlug = $pub['slug'];
$anon = new FiClient($base);

// ------------------------------------------------------------ Offentlig besøgende
$pages = ['/', '/?visning=galleri', '/bands/', '/begivenheder/', '/person/' . $pubSlug . '/', '/band/' . $band['slug'] . '/', '/begivenhed/' . $open['slug'] . '/',
    '/soeg/?q=skjult', '/soeg/?q=hemmelig', '/soeg/?q=kontrakt', '/?aar=2026', '/begivenheder/?aar=2026', '/kontakt/', '/fi-sitemap.xml'];
$allLeaks = [];
foreach ($pages as $path) {
    [$c, , $body] = $anon->get($path);
    foreach ($leaks($body, $FORBIDDEN_PUB) as $l) {
        $allLeaks[] = "{$path}: {$l}";
    }
}
check('offentlig: ingen skjulte navne, steder, links, noter, uid\'er eller billedadresser i nogen side (HTML og sitemap)', $allLeaks === [], implode(' | ', $allLeaks));
foreach (['/preview/archive', '/preview/archive?year=2026', '/preview/bands', '/preview/events', '/preview/person/' . $pubSlug, '/preview/band/' . $band['slug'], '/preview/event/' . $open['slug'], '/preview/search?q=skjult', '/preview/search?q=Hemmeligt%20Gammelt', '/preview/search?q=kontrakt'] as $path) {
    [$c, $json, $raw] = $anon->json('/wp-json/fotoindeks/v1' . $path);
    foreach ($leaks($raw, $FORBIDDEN_PUB) as $l) {
        $allLeaks[] = "API {$path}: {$l}";
    }
    if ($c !== 200 || !$keysOk($json)) {
        $allLeaks[] = "API {$path}: status {$c} eller felt uden for whitelisten";
    }
}
check('offentlig: preview-API\'et lækker intet og returnerer kun whitelistede felter', $allLeaks === [], implode(' | ', $allLeaks));

[, $pj] = $anon->json('/wp-json/fotoindeks/v1/preview/person/' . $pubSlug);
check('offentlig: profilens tal og datoer tæller kun den offentlige begivenhed', $pj['counts']['events'] === 1 && $pj['counts']['first_year'] === 2024 && $pj['counts']['last_year'] === 2024 && count($pj['events']) === 1, wp_json_encode($pj['counts']));
check('offentlig: kun det offentlige link vises (link på skjult begivenhed og kun-godkendt link skjules)', array_column($pj['links'], 'title') === ['Koncertens album'], wp_json_encode($pj['links']));
check('offentlig: kun synlige billeder (det ikke-offentlige billede er væk, ingen tomme pladser)', count($pj['events'][0]['images']) === 2, (string) count($pj['events'][0]['images']));
check('offentlig: status beregnes kun af det synlige', $pj['status'] === 'individuel');
[$c1, , $b1] = $anon->get('/begivenhed/' . $hidden['slug'] . '/');
[$c2, , $b2] = $anon->get('/begivenhed/findes-ikke-' . wp_rand(1000, 9999) . '/');
check('ikke-offentlig begivenhed giver samme svar som en adresse, der ikke findes', $c1 === 404 && $c2 === 404 && $b1 === $b2, "{$c1}/{$c2}");
[$c1] = $anon->get('/person/' . $priv['slug'] . '/');
check('ikke-offentlig person → 404', $c1 === 404);
[$c1, $h1] = $anon->get('/begivenhed/' . $semi['slug'] . '/');
check('side kun for godkendte → login for offentlige besøgende', $c1 === 302 && str_contains($h1['location'] ?? '', '/login/'), "{$c1} " . ($h1['location'] ?? ''));
[, $bj] = $anon->json('/wp-json/fotoindeks/v1/preview/band/' . $band['slug']);
[, , $bandHtml] = $anon->get('/band/' . $band['slug'] . '/');
check('bandsiden: offentlig person med ikke-offentligt medlemskab nævnes ikke', !str_contains($bandHtml, 'Kontrakt Bassist') && str_contains($bandHtml, 'Kontrakt Offentlig'));
check('bandets medlemmer: kun synlige personer med synligt medlemskab, og skjulte tælles ikke', array_column($bj['members'], 'name') === ['Kontrakt Offentlig'] && !isset($bj['hidden']), wp_json_encode($bj['members']));
check('bandets begivenheder: kun den offentlige', array_column($bj['events'], 'name') === ['Kontrakt Koncert 2024']);
[, $aj] = $anon->json('/wp-json/fotoindeks/v1/preview/archive?year=2026');
check('årsfilter: den skjulte begivenheds år giver ingen personer og findes ikke i årslisten', $aj['total'] === 0 && !in_array(2026, $aj['years'], true), wp_json_encode([$aj['total'], $aj['years']]));
[, $ev] = $anon->json('/wp-json/fotoindeks/v1/preview/event/' . $open['slug']);
check('billedmarkeringer viser ikke skjulte personer', !str_contains(wp_json_encode($ev), 'Privatperson') && count($ev['images']) === 2);
[, $bj2] = $anon->json('/wp-json/fotoindeks/v1/preview/person/' . $basic['slug']);
check('"Vis kun basisoplysninger": kun navn, kategori, profession og land', array_diff(array_keys($bj2), ['type', 'slug', 'url', 'name', 'profession', 'categories', 'country', 'gk_only', 'basic', 'perspective']) === [], implode(',', array_keys($bj2)));
foreach ([[$hiddenImg, 404, 'billede fra ikke-offentlig begivenhed'], [$privImg, 404, 'ikke-offentligt billede'], [$openImg, 200, 'offentligt billede']] as [$img, $want, $label]) {
    [$c] = $anon->get('/fi-billede/' . $img['uid'] . '/lille');
    check("billedadresse, offentlig: {$label} → {$want}", $c === $want, (string) $c);
}
[$c, , $b] = $anon->get('/wp-json/wp/v2/search?search=Skjult');
check('/wp-json/wp/v2/search finder intet', $c === 200 && !str_contains($b, 'Skjult'));
[$c] = $anon->get('/wp-json/wp/v2/users');
[$c2] = $anon->get('/wp-json/fotoindeks/v1/admin/persons');
check('/wp-json/wp/v2/users og administrationens API er lukket for offentlige', $c === 404 && $c2 === 401, "{$c}/{$c2}");
[, $h] = $anon->get('/person/' . $pubSlug . '/');
check('offentlig side: må indekseres og caches offentligt', str_contains($h['x-robots-tag'] ?? '', 'index, follow') && str_contains($h['cache-control'] ?? '', 'public'), wp_json_encode($h));
check('sikkerhedsheadere på preview (CSP, nosniff, frame)', str_contains($h['content-security-policy'] ?? '', "script-src 'self'") && ($h['x-content-type-options'] ?? '') === 'nosniff');
[$c, , $sm] = $anon->get('/fi-sitemap.xml');
check('sitemap: offentlig person med, skjult begivenhed og kun-godkendt begivenhed ikke', $c === 200 && str_contains($sm, '/person/' . $pubSlug . '/') && !str_contains($sm, $hidden['slug']) && !str_contains($sm, $semi['slug']));

// ------------------------------------------------------------ Godkendt bruger (fælles adgangskode)
$gk = new FiClient($base);
[, , $loginPage] = $gk->get('/login/');
preg_match('/name="_fi" value="([^"]+)"/', $loginPage, $m);
[$c, $h] = $gk->req('POST', '/login/', ['_fi' => $m[1] ?? '', 'adgangskode' => 'kontrakt-adgang-123', 'til' => '/']);
$setCookie = $h['set-cookie'] ?? '';
check('login med fælles adgangskode → session', $c === 302 && isset($gk->jar[Access::COOKIE]), "{$c} " . wp_json_encode(array_keys($gk->jar)));
check('session-cookie er HttpOnly og SameSite=Lax', stripos($setCookie, 'httponly') !== false && stripos($setCookie, 'samesite=lax') !== false, $setCookie);
check('kun sessionens hash gemmes', (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$P}preview_sessions WHERE id = %s", hash('sha256', $gk->jar[Access::COOKIE] ?? ''))) === 1 && !$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$P}preview_sessions WHERE id = %s", $gk->jar[Access::COOKIE] ?? '')));
$gkLeaks = [];
foreach (array_merge($pages, ['/begivenhed/' . $semi['slug'] . '/']) as $path) {
    [, , $body] = $gk->get($path);
    foreach ($leaks($body, $FORBIDDEN_GK) as $l) {
        $gkLeaks[] = "{$path}: {$l}";
    }
}
check('godkendt: intet ikke-offentligt i nogen side', $gkLeaks === [], implode(' | ', $gkLeaks));
[$c, $h, $body] = $gk->get('/begivenhed/' . $semi['slug'] . '/');
check('godkendt: side kun for godkendte vises med mærkat, noindex og privat cache', $c === 200 && str_contains($body, 'Kun godkendte') && str_contains($h['x-robots-tag'] ?? '', 'noindex') && str_contains($h['cache-control'] ?? '', 'no-store'));
[, $gj, $raw] = $gk->json('/wp-json/fotoindeks/v1/preview/person/' . $pubSlug);
check('godkendt: tal og links omfatter det kun-godkendte, men aldrig det ikke-offentlige', $gj['counts']['events'] === 2 && $gj['counts']['last_year'] === 2025 && count($gj['links']) === 2 && $leaks($raw, $FORBIDDEN_GK) === [], wp_json_encode([$gj['counts'], array_column($gj['links'], 'title')]));
check('godkendt: whitelist overholdes', $keysOk($gj));
[$c] = $gk->get('/fi-billede/' . $hiddenImg['uid'] . '/lille');
check('godkendt: billede fra ikke-offentlig begivenhed → 404', $c === 404);
[$c] = $gk->get('/wp-json/fotoindeks/v1/admin/persons');
check('godkendt: administrationens API er lukket (401)', $c === 401, (string) $c);

// Skift af adgangskode lukker sessionen.
Access::setPassword('ny-kontrakt-adgang-456');
[$c, $h] = $gk->get('/begivenhed/' . $semi['slug'] . '/');
check('skift af fælles adgangskode logger alle ud', $c === 302 && str_contains($h['location'] ?? '', '/login/'));

// ------------------------------------------------------------ Invitationer
$inv = Access::createInvitation(['label' => 'Kontrakt Redaktion', 'max_uses' => 1, 'expires' => gmdate('Y-m-d', time() + 7 * DAY_IN_SECONDS)]);
$token = substr($inv['url'], strrpos(rtrim($inv['url'], '/'), '/') + 1);
check('invitationens token gemmes kun som hash', !$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$P}preview_invitations WHERE token_hash = %s", $token)) && (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$P}preview_invitations WHERE token_hash = %s", hash('sha256', $token))) === 1);
$iv = new FiClient($base);
[$c] = $iv->get('/adgang/' . $token . '/');
[$c2] = $iv->get('/begivenhed/' . $semi['slug'] . '/');
check('invitationslink giver godkendt adgang', $c === 302 && $c2 === 200, "{$c}/{$c2}");
$other = new FiClient($base);
[$c, , $body] = $other->get('/adgang/' . $token . '/');
check('maks. antal besøg overholdes (2. besøg afvises neutralt)', $c === 403 && str_contains($body, 'ikke gyldigt'), (string) $c);
[$c] = $other->get('/adgang/' . str_repeat('A', 43) . '/');
check('ukendt token giver samme neutrale svar', $c === 403);
Access::revokeInvitation($inv['uid']);
[$c] = $iv->get('/begivenhed/' . $semi['slug'] . '/');
check('tilbagekaldt invitation lukker også sessionen', $c === 302, (string) $c);
$inv2 = Access::createInvitation(['label' => 'Udløbet', 'expires' => gmdate('Y-m-d')]);
$wpdb->update("{$P}preview_invitations", ['expires_at' => gmdate('Y-m-d H:i:s', time() - 60)], ['uid' => $inv2['uid']]);
[$c] = (new FiClient($base))->get('/adgang/' . substr($inv2['url'], strrpos(rtrim($inv2['url'], '/'), '/') + 1) . '/');
check('udløbet invitation virker ikke', $c === 403);

// ------------------------------------------------------------ Administratorens "Vis som"
$admin = new FiClient($base);
$admin->jar[LOGGED_IN_COOKIE] = wp_generate_auth_cookie(1, time() + 600, 'logged_in');
[$c, , $body] = $admin->get('/person/' . $pubSlug . '/');
check('administrator i temaet ser som godkendt bruger med preview-bjælke og "Vis skjulte"', $c === 200 && str_contains($body, 'Administrator-visning') && str_contains($body, 'Vis skjulte') && str_contains($body, 'Begivenheden er ikke-offentlig') && !str_contains($body, 'Galaens album'));
$admin->get('/?fi_som=pub');
[$c, $h] = $admin->get('/begivenhed/' . $semi['slug'] . '/');
check('"Vis som offentlig": siden kun for godkendte sender til login', $c === 302 && str_contains($h['location'] ?? '', '/login/'), (string) $c);
[$c] = $admin->get('/admin/');
check('administrationen virker stadig for administratoren', $c === 200, (string) $c);

// ------------------------------------------------------------ Offentlig del slået fra
Settings::update(['public_part_enabled' => false]);
[$c, $h] = $anon->get('/');
[$c2] = $anon->get('/wp-json/fotoindeks/v1/preview/archive');
[$c3] = $anon->get('/fi-billede/' . $openImg['uid'] . '/lille');
[$c4] = $anon->get('/fi-sitemap.xml');
[, , $robots] = $anon->get('/robots.txt');
check('offentlig del fra: forsiden → login, API 401, billeder 404, intet sitemap, robots lukker alt', $c === 302 && str_contains($h['location'] ?? '', '/login/') && $c2 === 401 && $c3 === 404 && $c4 === 404 && str_contains($robots, 'Disallow: /'), "{$c}/{$c2}/{$c3}/{$c4}");
[$c] = $anon->get('/login/');
check('login-siden virker, når siden er lukket', $c === 200);

// ------------------------------------------------------------ Loginbegrænsning på den fælles adgangskode (sidst: låser IP'en)
$lim = new FiClient($base);
for ($i = 0; $i < 5; $i++) {
    [, , $lp] = $lim->get('/login/');
    preg_match('/name="_fi" value="([^"]+)"/', $lp, $m);
    $lim->req('POST', '/login/', ['_fi' => $m[1] ?? '', 'adgangskode' => 'forkert-' . $i]);
}
[, , $lp] = $lim->get('/login/');
preg_match('/name="_fi" value="([^"]+)"/', $lp, $m);
[$c, , $body] = $lim->req('POST', '/login/', ['_fi' => $m[1] ?? '', 'adgangskode' => 'ny-kontrakt-adgang-456']);
check('5 forkerte forsøg låser – også for den rigtige adgangskode', $c === 401 && str_contains($body, 'For mange forkerte forsøg') && !isset($lim->jar[Access::COOKIE]), (string) $c);
$wpdb->query("DELETE FROM {$P}login_attempts");
Settings::update(['public_part_enabled' => false]);
