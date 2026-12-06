<?php
/**
 * Integrationstests mod en rigtig WordPress-installation med pluginet aktiveret.
 * Kør via tests/integration/run.sh, der opsætter en frisk database først.
 * Miljø: WP_LOAD=/sti/til/wp-load.php
 */
declare(strict_types=1);

$_SERVER['HTTP_HOST'] = 'localhost:8890';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
require getenv('WP_LOAD') ?: '/home/claude/wpdev/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
set_exception_handler(static function (\Throwable $e): void {
    fwrite(STDOUT, "FEJL  uventet undtagelse: " . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n");
    exit(1);
});

use Fotoindeks\Database\Migrator;
use Fotoindeks\Security\LoginLimiter;

$pass = 0;
$fail = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "ok    {$name}\n"; }
    else { $fail++; echo "FEJL  {$name}" . ($detail !== '' ? "  → {$detail}" : '') . "\n"; }
}
/** @return array{0:int,1:mixed} */
function rest(string $method, string $route, ?array $body = null, array $query = []): array
{
    $r = new WP_REST_Request($method, '/fotoindeks/v1/admin' . $route);
    foreach ($query as $k => $v) { $r->set_param($k, $v); }
    if ($body !== null) {
        $r->set_header('Content-Type', 'application/json');
        $r->set_body((string) wp_json_encode($body));
    }
    $res = rest_do_request($r);
    $data = rest_get_server()->response_to_data($res, false);
    return [$res->get_status(), $data];
}
function catUid(string $name): string
{
    global $wpdb;
    return (string) $wpdb->get_var($wpdb->prepare('SELECT uid FROM ' . $wpdb->prefix . 'fi_categories WHERE name = %s', $name));
}

// ------------------------------------------------------------ Aktivering og migrationer
$result = activate_plugin('fotoindeks/fotoindeks.php');
check('pluginet aktiveres uden fejl', !is_wp_error($result), is_wp_error($result) ? $result->get_error_message() : '');
do_action('plugins_loaded');
do_action('init');
global $wpdb;
$tables = $wpdb->get_col("SHOW TABLES LIKE '{$wpdb->prefix}fi_%'");
check('52 tabeller oprettet', count($tables) === 52, (string) count($tables));
check('migrationsversion er 7', (int) get_option(Migrator::OPTION) === 7, (string) get_option(Migrator::OPTION));
check('43 standardkategorier (5 + 38)', (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}fi_categories") === 43);
check('12 begivenhedstyper og 8 organisationstyper', (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}fi_event_types") === 12 && (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}fi_organization_types") === 8);
check('Jottacloud er standardudbyder', $wpdb->get_var("SELECT name FROM {$wpdb->prefix}fi_archive_providers WHERE is_default = 1") === 'Jottacloud');
deactivate_plugins('fotoindeks/fotoindeks.php');
activate_plugin('fotoindeks/fotoindeks.php');
check('genaktivering dublerer ikke data', (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}fi_categories") === 43);
update_option(Migrator::OPTION, 0);
try { Migrator::run(); $ok = true; } catch (Throwable $e) { $ok = false; $msg = $e->getMessage(); }
check('migrationer kan køres igen uden fejl (idempotente)', $ok, $msg ?? '');
check('roller: Fotoindeks-administrator og Preview findes', get_role('fotoindeks_administrator') !== null && get_role('fotoindeks_preview') !== null);
check('administrator har fotoindeks_admin', get_role('administrator')->has_cap('fotoindeks_admin'));

// ------------------------------------------------------------ Adgang (acceptkriterie 31)
do_action('rest_api_init');
wp_set_current_user(0);
[$st] = rest('GET', '/persons');
check('anonym får 401 på admin-API', $st === 401, (string) $st);
$sub = wp_insert_user(['user_login' => 'abonnent', 'user_pass' => 'abonnent-123-xyz', 'role' => 'subscriber']);
wp_set_current_user($sub);
[$st] = rest('GET', '/persons');
check('abonnent får 403', $st === 403, (string) $st);
$prev = wp_insert_user(['user_login' => 'previewer', 'user_pass' => 'preview-123-xyz', 'role' => 'fotoindeks_preview']);
wp_set_current_user($prev);
[$st] = rest('POST', '/persons', ['display_name' => 'Skal ikke oprettes']);
check('preview-bruger kan ikke oprette (403)', $st === 403, (string) $st);
check('intet blev oprettet af preview-brugeren', (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}fi_persons") === 0);
$fiadmin = wp_insert_user(['user_login' => 'fotograf', 'user_pass' => 'fotograf-123-xyz', 'role' => 'fotoindeks_administrator']);
wp_set_current_user($fiadmin);

// Testene er skrevet til at afprøve reglerne for ikke-offentligt indhold med den strengeste standard.
// Standarden ved en ny installation ("Kun godkendte") testes for sig i default_visibility.php.
\Fotoindeks\Support\Settings::update(['default_visibility' => 'ikke_offentlig']);
[$st] = rest('GET', '/persons');
check('Fotoindeks-administrator får 200', $st === 200, (string) $st);

// ------------------------------------------------------------ Personer (acceptkriterie 1 og 2)
[$st, $kasper] = rest('POST', '/persons', ['display_name' => 'Kasper Vind']);
check('opret person kun med navn (201)', $st === 201, (string) $st);
check('ny person er ikke-offentlig og "ikke bekræftet"', ($kasper['visibility'] ?? '') === 'ikke_offentlig' && ($kasper['status']['value'] ?? '') === 'relateret');
[$st, $err] = rest('POST', '/persons', ['display_name' => '   ']);
check('navn er obligatorisk (400 med forklaring)', $st === 400 && str_contains((string) ($err['message'] ?? ''), 'navn'), (string) $st);
[$st, $artistOnly] = rest('POST', '/persons', ['artist_name' => 'FREJ']);
check('kendt alene under kunstnernavn', $st === 201 && $artistOnly['display_name'] === 'FREJ');

$sangere = catUid('Sangere');
$skrivere = catUid('Sangskrivere');
[$st, $ida] = rest('POST', '/persons', [
    'display_name' => 'Ida Marstrand', 'first_name' => 'Ida', 'last_name' => 'Marstrand',
    'categories' => [$sangere, $skrivere],
    'aliases' => [['alias' => 'Ida Marstrand Holm', 'type' => 'tidligere_navn']],
    'nationalities' => ['dk'], 'birth' => ['year' => 1991], 'profession' => 'Sanger og sangskriver',
    'tags' => ['Portræt', 'portræt '],
]);
check('opret person med flere kategorier', $st === 201 && count($ida['categories'] ?? []) === 2, (string) $st);
check('nationalitet gemt som DK', ($ida['nationalities'] ?? []) === ['DK']);
check('ens tags samles til ét', ($ida['tags'] ?? []) === ['Portræt'], wp_json_encode($ida['tags'] ?? null));
check('tidligere navn gemt', ($ida['aliases'][0]['alias'] ?? '') === 'Ida Marstrand Holm');
rest('POST', '/persons', ['display_name' => 'Mette Møller', 'categories' => [catUid('Lokalpolitikere')]]);
rest('POST', '/persons', ['display_name' => 'Jonas Brix', 'categories' => [catUid('Musikere')]]);

[, $list] = rest('GET', '/persons', null, ['category' => catUid('Musik')]);
$names = array_column($list['items'], 'display_name');
check('filter på hovedkategori omfatter underkategorier', in_array('Ida Marstrand', $names, true) && in_array('Jonas Brix', $names, true) && !in_array('Mette Møller', $names, true), implode(',', $names));
[, $list] = rest('GET', '/persons', null, ['letter' => 'K']);
check('A–Å-filter: K giver kun Kasper Vind', array_column($list['items'], 'display_name') === ['Kasper Vind']);
check('A–Å-tal for alle bogstaver', ($list['letters']['I'] ?? 0) === 1 && ($list['letters']['M'] ?? 0) === 1, wp_json_encode($list['letters']));
[, $list] = rest('GET', '/persons', null, ['sort' => 'oprettet', 'order' => 'desc']);
check('sortering: nyeste først', ($list['items'][0]['display_name'] ?? '') === 'Jonas Brix');
[, $list] = rest('GET', '/persons', null, ['per_page' => 2, 'page' => 2]);
check('sidevisning: side 2 med 2 pr. side', count($list['items']) === 2 && $list['total'] === 5, $list['total'] . '/' . count($list['items']));

// ------------------------------------------------------------ Søgning
$search = static function (string $q): array {
    [, $l] = rest('GET', '/persons', null, ['q' => $q]);
    return $l['items'];
};
$r = $search('arstr');
check('delvist søgeord "arstr" finder Ida Marstrand', ($r[0]['display_name'] ?? '') === 'Ida Marstrand');
$r = $search('holm');
check('tidligere navn findes og forklares', ($r[0]['display_name'] ?? '') === 'Ida Marstrand' && ($r[0]['match'] ?? '') === 'Tidligere navn: Ida Marstrand Holm', $r[0]['match'] ?? '');
check('"moller" finder Mette Møller', ($search('moller')[0]['display_name'] ?? '') === 'Mette Møller');
check('"moeller" finder Mette Møller', ($search('moeller')[0]['display_name'] ?? '') === 'Mette Møller');
check('"MØLLER" (store bogstaver) finder Mette Møller', ($search('MØLLER')[0]['display_name'] ?? '') === 'Mette Møller');
$r = $search('Marstand');
check('stavefejl "Marstand" finder Ida Marstrand', ($r[0]['display_name'] ?? '') === 'Ida Marstrand' && ($r[0]['match'] ?? '') === 'Ligner søgningen', wp_json_encode($r[0] ?? null));
$r = $search('sangskrivere');
check('søgning på kategori forklares', ($r[0]['match'] ?? '') === 'Kategori: Sangskrivere', $r[0]['match'] ?? '');
$r = $search('ida marstrand');
check('flere samtidige søgeord', ($r[0]['display_name'] ?? '') === 'Ida Marstrand');
check('søgning uden resultater giver tom liste', $search('xyzzy') === []);

// ------------------------------------------------------------ Dubletter og liste med navne
[, $d] = rest('GET', '/persons/duplicates', null, ['name' => 'Kasper Wind']);
check('dubletkontrol: "Kasper Wind" ligner Kasper Vind', ($d[0]['display_name'] ?? '') === 'Kasper Vind' && $d[0]['score'] >= 85, wp_json_encode($d));
[, $d] = rest('GET', '/persons/duplicates', null, ['name' => 'kasper vind']);
check('dubletkontrol: eksakt match markeres', ($d[0]['exact'] ?? false) === true);
[, $d] = rest('GET', '/persons/duplicates', null, ['name' => 'Kasper Vind', 'except' => $kasper['uid']]);
check('dubletkontrol udelader personen selv', $d === []);
[, $bp] = rest('POST', '/persons/bulk-preview', ['text' => "Ida Marstrand\n- Selma Krogh\nKasper Wind\nida marstrand\n\n"]);
check('liste med navne: findes / ny / mulig / gentaget', array_column($bp, 'status') === ['findes', 'ny', 'mulig', 'gentaget'], wp_json_encode(array_column($bp, 'status')));
check('liste med navne: punkttegn fjernes', ($bp[1]['name'] ?? '') === 'Selma Krogh');
[$st, $bc] = rest('POST', '/persons/bulk-create', ['names' => ['Selma Krogh', 'Malte Riis'], 'categories' => [catUid('Musikere')]]);
check('opret flere på én gang', $st === 201 && count($bc['created']) === 2);

// ------------------------------------------------------------ Redigering, status og validering
[$st, $upd] = rest('PUT', '/persons/' . $kasper['uid'], ['status_override' => 'individuel', 'visibility' => 'offentlig']);
check('manuel status vinder og beregnet status vises', $upd['status']['value'] === 'individuel' && $upd['status']['computed'] === 'relateret' && $upd['status']['override'] === 'individuel');
[, $upd] = rest('PUT', '/persons/' . $kasper['uid'], ['status_override' => null]);
check('fjern manuel status → beregnet', $upd['status']['value'] === 'relateret' && $upd['status']['override'] === null);
[$st] = rest('PUT', '/persons/' . $kasper['uid'], ['birth' => ['year' => 1997, 'month' => 2, 'day' => 30]]);
check('ugyldig dato afvises (30. februar)', $st === 400, (string) $st);
[$st] = rest('PUT', '/persons/' . $kasper['uid'], ['birth' => ['year' => 1997, 'month' => 2]]);
check('kun år og måned er gyldigt', $st === 200, (string) $st);
[$st] = rest('PUT', '/persons/' . $kasper['uid'], ['external_links' => [['url' => 'javascript:alert(1)']]]);
check('ugyldigt link afvises', $st === 400, (string) $st);
[$st, $upd] = rest('PUT', '/persons/' . $kasper['uid'], ['description_public' => 'Hej<script>alert(1)</script> <b>ok</b>']);
check('script fjernes fra beskrivelse', $st === 200 && !str_contains((string) $upd['description_public'], '<script'), (string) $upd['description_public']);
[$st, $upd] = rest('PUT', '/persons/' . $kasper['uid'], ['display_name' => '<img src=x onerror=1>']);
check('navn gemmes som tekst (escapes i brugerfladen)', $st === 200 && $upd['display_name'] === '<img src=x onerror=1>');
rest('PUT', '/persons/' . $kasper['uid'], ['display_name' => 'Kasper Vind']);
[$st] = rest('PUT', '/persons/' . $kasper['uid'], ['categories' => ['01ZZZZZZZZZZZZZZZZZZZZZZZZ']]);
check('ukendt kategori afvises', $st === 400, (string) $st);
[$st] = rest('GET', '/persons/01ZZZZZZZZZZZZZZZZZZZZZZZZ');
check('ukendt person giver 404', $st === 404, (string) $st);

// ------------------------------------------------------------ Papirkurv
[$st] = rest('DELETE', '/persons/' . $kasper['uid']);
[, $list] = rest('GET', '/persons');
check('person i papirkurven forsvinder fra listen', $st === 200 && !in_array('Kasper Vind', array_column($list['items'], 'display_name'), true));
check('person i papirkurven findes ikke ved søgning', $search('kasper') === []);
[, $list] = rest('GET', '/persons', null, ['trash' => 1]);
check('papirkurven viser personen', array_column($list['items'], 'display_name') === ['Kasper Vind']);
[$st] = rest('POST', '/persons/' . $kasper['uid'] . '/restore');
check('gendan fra papirkurven', $st === 200 && ($search('kasper')[0]['display_name'] ?? '') === 'Kasper Vind');

// ------------------------------------------------------------ Kategorier
[$st, $c] = rest('POST', '/categories', ['name' => 'Rappere', 'parent_uid' => catUid('Musik')]);
check('opret underkategori', $st === 201, (string) $st);
[$st] = rest('POST', '/categories', ['name' => 'rappere', 'parent_uid' => catUid('Musik')]);
check('samme navn to gange afvises', $st === 400, (string) $st);
[$st] = rest('PUT', '/categories/' . $c['uid'], ['name' => 'Rap og hiphop']);
check('omdøb kategori', $st === 200 && catUid('Rap og hiphop') === $c['uid']);
rest('PUT', '/persons/' . $ida['uid'], ['categories' => [$sangere, $c['uid']]]);
check('omdøbt kategori kan søges på', ($search('hiphop')[0]['display_name'] ?? '') === 'Ida Marstrand');
[$st] = rest('DELETE', '/categories/' . $c['uid']);
check('kategori i brug kan ikke slettes (409)', $st === 409, (string) $st);
[$st] = rest('PUT', '/categories/' . catUid('Sport'), ['parent_uid' => catUid('Musik')]);
check('kategori med underkategorier kan ikke blive underkategori', $st === 400, (string) $st);
[$st] = rest('PUT', '/categories/' . $c['uid'], ['parent_uid' => null]);
check('flyt kategori til hovedniveau', $st === 200);
[$st] = rest('PUT', '/categories/' . $c['uid'], ['is_active' => false]);
[, $tree] = rest('GET', '/categories');
$found = null;
foreach ($tree as $t) { if ($t['uid'] === $c['uid']) { $found = $t; } }
check('deaktivér kategori (bevares på personerne)', $st === 200 && $found !== null && $found['is_active'] === false && $found['person_count'] === 1);
[$st, $m] = rest('POST', '/categories/' . $c['uid'] . '/merge', ['target' => $sangere]);
[, $idaNow] = rest('GET', '/persons/' . $ida['uid']);
check('sammenlæg kategorier uden tab', $st === 200 && array_column($idaNow['categories'], 'name') === ['Sangere'] && catUid('Rap og hiphop') === '', wp_json_encode(array_column($idaNow['categories'], 'name')));
[$st, $c2] = rest('POST', '/categories', ['name' => 'Midlertidig']);
[$st] = rest('DELETE', '/categories/' . $c2['uid']);
check('ubrugt kategori kan slettes', $st === 200, (string) $st);

// ------------------------------------------------------------ Overblik, log og login-begrænsning
[$st, $ov] = rest('GET', '/overview');
check('overblik tæller personer uden dobbelttælling', $st === 200 && $ov['persons'] === 7, (string) ($ov['persons'] ?? ''));
check('audit-log registrerer handlinger', count($ov['activity']) > 0 && (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}fi_audit_log") >= 10);

// ------------------------------------------------------------ Fase 3: relationer
require __DIR__ . '/relations.php';

// ------------------------------------------------------------ Fase 4: billeder og links
require __DIR__ . '/images.php';

// ------------------------------------------------------------ Fase 5: preview (kontrakttests over HTTP)
require __DIR__ . '/preview.php';

// ------------------------------------------------------------ Fase 6: værktøjer
wp_set_current_user($fiadmin);
require __DIR__ . '/tools.php';

// ------------------------------------------------------------ Mediebiblioteket
wp_set_current_user($fiadmin);
require __DIR__ . '/media_library.php';

// ------------------------------------------------------------ Standardsynlighed for nye registreringer
wp_set_current_user($fiadmin);
require __DIR__ . '/default_visibility.php';

// ------------------------------------------------------------ Adgangsgrupper
wp_set_current_user($fiadmin);
require __DIR__ . '/groups.php';
wp_set_current_user($fiadmin);
require __DIR__ . '/rights.php';
wp_set_current_user($fiadmin);
require __DIR__ . '/motifs.php';

// ------------------------------------------------------------ Fase 7: sikkerhed
require __DIR__ . '/security.php';

wp_set_current_user(0);
for ($i = 0; $i < 5; $i++) {
    wp_authenticate('fotograf', 'forkert-kode');
}
$res = wp_authenticate('fotograf', 'fotograf-123-xyz');
check('login låses efter 5 forkerte forsøg (også med rigtig kode)', is_wp_error($res) && $res->get_error_code() === 'fotoindeks_locked', is_wp_error($res) ? $res->get_error_code() : 'logget ind');
$res = wp_authenticate('previewer', 'preview-123-xyz');
check('andre brugere låses ikke', $res instanceof WP_User);

echo "\n{$pass} bestået, {$fail} fejlet\n";
exit($fail > 0 ? 1 : 0);
