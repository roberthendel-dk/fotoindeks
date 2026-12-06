<?php
/**
 * Brugerrettigheder (1.5.0): Læser, Redaktør og Tilpasset (områder), og login-link pr. bruger uden kode.
 * Indlæses af run.php efter groups.php (bruger check(), rest(), FiClient). Fiktive testdata.
 *
 *  - Serveren håndhæver områderne på hvert kald – også når knappen er skjult i appen.
 *  - Der sendes aldrig mail, når en bruger oprettes.
 *  - Administratorer kan ikke ændres herfra.
 */
declare(strict_types=1);

use Fotoindeks\Access\Access;
use Fotoindeks\Security\Capabilities as Cap;
use Fotoindeks\Support\Perspective;
use Fotoindeks\Support\Settings;

global $wpdb;
$P = $wpdb->prefix . 'fi_';
$base = getenv('FI_BASE') ?: 'http://localhost:8890';
$admin = get_current_user_id();
$wpdb->query("DELETE FROM {$P}login_attempts");
Settings::update(['access_preview_role' => true]);

// ------------------------------------------------------------ Områderne pr. kald
$cases = [
    ['GET', '/persons', null], ['POST', '/persons', 'registrere'], ['PUT', '/events/01ARZ3NDEKTSV4RRFFQ69G5FAV', 'registrere'],
    ['POST', '/images/batch', 'billeder'], ['POST', '/media-library/import', 'billeder'], ['POST', '/archive-links', 'arkivlinks'],
    ['PUT', '/categories/01ARZ3NDEKTSV4RRFFQ69G5FAV', 'kategorier'], ['POST', '/bulk', 'masseredigering'], ['POST', '/merge/persons', 'dubletter'],
    ['POST', '/import/preview', 'import'], ['GET', '/import/meta', 'import'], ['POST', '/trash/empty', 'papirkurv'],
    ['POST', '/trash/persons/01ARZ3NDEKTSV4RRFFQ69G5FAV/restore', 'registrere'], ['PUT', '/shares/event/01ARZ3NDEKTSV4RRFFQ69G5FAV', 'deling'],
    ['PUT', '/settings', 'adgang'], ['POST', '/users', 'adgang'], ['GET', '/users', 'adgang'], ['GET', '/access', 'adgang'], ['POST', '/backup/restore', 'adgang'],
    ['GET', '/system', 'adgang'], ['POST', '/views', null], ['GET', '/groups', null],
];
$bad = [];
foreach ($cases as [$m, $route, $want]) {
    if (Cap::areaFor($m, $route) !== $want) {
        $bad[] = "{$m} {$route} → " . var_export(Cap::areaFor($m, $route), true);
    }
}
check('rettigheder: hvert kald kræver det rigtige område', $bad === [], implode(' | ', $bad));

// ------------------------------------------------------------ Oprettelse – ingen mail
$mailCount = 0;
$count = static function ($r) use (&$mailCount) { $mailCount++; return true; };
add_filter('pre_wp_mail', $count);
[$st, $laeser] = rest('POST', '/users', ['name' => 'Rettest Læsesen', 'email' => 'laeser@rettest.example', 'password' => 'laeser-kode-1', 'access' => 'laeser']);
[$st2, $red] = rest('POST', '/users', ['name' => 'Rettest Redaktørsen', 'email' => 'redaktoer@rettest.example', 'password' => 'redaktoer-kode-1', 'access' => 'redaktoer']);
[$st3, $tilp] = rest('POST', '/users', ['name' => 'Rettest Billedsen', 'email' => 'billeder@rettest.example', 'password' => 'billeder-kode-1', 'access' => 'tilpasset', 'rights' => ['billeder', 'ukendt-omraade']]);
[$st4, $mailu] = rest('POST', '/users', ['name' => 'Rettest Mailsen', 'email' => 'mailsen@rettest.example', 'access' => 'preview', 'login' => 'mail']);
remove_filter('pre_wp_mail', $count);
check('bruger: læser, redaktør, tilpasset og login-link oprettes', $st === 201 && $st2 === 201 && $st3 === 201 && $st4 === 201, "{$st}/{$st2}/{$st3}/{$st4}");
check('bruger: der sendes ingen mail ved oprettelse', $mailCount === 0, (string) $mailCount);
check('bruger: rettighederne gemmes (ukendte områder ignoreres)', $laeser['access'] === 'laeser' && $laeser['rights'] === [] && $red['access'] === 'redaktoer' && $red['rights'] === Cap::PRESETS['redaktoer'] && $tilp['access'] === 'tilpasset' && $tilp['rights'] === ['billeder'], wp_json_encode([$laeser['rights'], $tilp['rights']]));
check('bruger: login-link-brugeren har ingen kode at logge ind med', $mailu['login_method'] === 'mail' && $mailu['access'] === 'preview');
[$st] = rest('POST', '/users', ['name' => 'Uden kode', 'email' => 'udenkode@rettest.example', 'access' => 'redaktoer']);
check('bruger: medarbejder uden kode afvises', $st === 400);
[$st] = rest('POST', '/users', ['name' => 'Medarbejder mail', 'email' => 'medmail@rettest.example', 'access' => 'laeser', 'login' => 'mail']);
check('bruger: login-link kan kun bruges til preview, ikke administrationen', $st === 400);
[$st] = rest('PUT', '/users/' . $mailu['id'], ['login' => 'kode']);
check('bruger: skift fra login-link til kode kræver en kode', $st === 400);
[$st] = rest('PUT', '/users/' . $admin, ['name' => 'Hacket']);
check('bruger: administratorer kan ikke ændres herfra', $st === 404);
[$st, $edited] = rest('PUT', '/users/' . $red['id'], ['rights' => ['registrere', 'billeder'], 'access' => 'tilpasset']);
check('bruger: rettigheder kan ændres (bliver Tilpasset)', $st === 200 && $edited['access'] === 'tilpasset' && $edited['rights'] === ['registrere', 'billeder']);
rest('PUT', '/users/' . $red['id'], ['access' => 'redaktoer']);

// ------------------------------------------------------------ Håndhævelse på serveren
$as = static function (int $id) { wp_set_current_user($id); };
[, $p0] = rest('POST', '/persons', ['display_name' => 'Rettest Testperson', 'visibility' => 'godkendte']);
$img = \Fotoindeks\Domain\Images::create(fi_fixture('jpg', 200, 150), 'r.jpg', ['persons' => [$p0['uid']], 'visibility' => 'godkendte']);

$as((int) $laeser['id']);
[$g1] = rest('GET', '/persons');
[$g2] = rest('GET', '/persons/' . $p0['uid']);
[$w1] = rest('POST', '/persons', ['display_name' => 'Rettest Må ikke']);
[$w2] = rest('PUT', '/persons/' . $p0['uid'], ['display_name' => 'Rettest Ændret']);
[$w3] = rest('GET', '/access');
[$w4] = rest('PUT', '/images/' . $img['uid'], ['visibility' => 'offentlig']);
check('læser: kan se alt, men ikke rette', $g1 === 200 && $g2 === 200 && $w1 === 403 && $w2 === 403 && $w3 === 403 && $w4 === 403, "{$g1}/{$g2}/{$w1}/{$w2}/{$w3}/{$w4}");
[, $err] = rest('POST', '/persons', ['display_name' => 'Rettest Må ikke']);
check('læser: fejlen forklarer hvilken rettighed der mangler', str_contains((string) ($err['message'] ?? ''), 'Registrere'), (string) ($err['message'] ?? ''));
check('læser: ser ikke-offentligt i administrationen, "Kun godkendte" i preview', Perspective::current() === 'admin' && Perspective::current(true) === 'gk');
check('læser: ingen eksport eller backup', !Cap::can('eksport'));

$as((int) $red['id']);
[$c1, $np] = rest('POST', '/persons', ['display_name' => 'Rettest Redaktørperson']);
[$c2] = rest('PUT', '/images/' . $img['uid'], ['caption' => 'Rettest billedtekst']);
[$c3] = rest('POST', '/archive-links', ['url' => 'https://www.jottacloud.com/s/rettest', 'title' => 'Rettest link', 'targets' => [['type' => 'person', 'uid' => $p0['uid']]]]);
[$n1] = rest('PUT', '/settings', ['system_name' => 'Hacket']);
[$n2] = rest('POST', '/users', ['name' => 'X', 'email' => 'x@rettest.example', 'password' => 'xxxxxxxx1', 'access' => 'tilpasset', 'rights' => ['adgang']]);
[$n3] = rest('POST', '/trash/empty');
[$n4] = rest('POST', '/import/preview', ['type' => 'persons', 'rows' => []]);
[$n5] = rest('GET', '/users');
check('redaktør: registrerer, retter billeder og links', $c1 === 201 && $c2 === 200 && $c3 === 201, "{$c1}/{$c2}/{$c3}");
check('redaktør: ikke indstillinger, brugere, endelig sletning eller import', $n1 === 403 && $n2 === 403 && $n3 === 403 && $n4 === 403 && $n5 === 403, "{$n1}/{$n2}/{$n3}/{$n4}/{$n5}");
check('redaktør: systemets navn er uændret', Settings::get('system_name') !== 'Hacket');

$as((int) $tilp['id']);
[$t1] = rest('PUT', '/images/' . $img['uid'], ['caption' => 'Kun billeder']);
[$t2] = rest('PUT', '/persons/' . $p0['uid'], ['display_name' => 'Rettest Nej']);
check('tilpasset (kun billeder): billeder ja, personer nej', $t1 === 200 && $t2 === 403, "{$t1}/{$t2}");
$as($admin);

// ------------------------------------------------------------ Login: administrationen og preview
$wpdb->query("DELETE FROM {$P}login_attempts");
$login = static function (FiClient $c, array $fields): array {
    [, , $page] = $c->get('/login/');
    preg_match('/name="_fi" value="([^"]+)"/', $page, $m);
    return $c->req('POST', '/login/', ['_fi' => $m[1] ?? '', 'til' => '/'] + $fields);
};
$staff = new FiClient($base);
[$c] = $login($staff, ['metode' => 'bruger', 'bruger' => 'redaktoer@rettest.example', 'brugerkode' => 'redaktoer-kode-1']);
[$a] = $staff->get('/admin/');
check('redaktør: kommer ind i administrationen', $c === 302 && $a === 200, "{$c}/{$a}");
$prev = new FiClient($base);
rest('POST', '/users', ['name' => 'Rettest Previewsen', 'email' => 'preview@rettest.example', 'password' => 'preview-kode-1']);
$login($prev, ['metode' => 'bruger', 'bruger' => 'preview@rettest.example', 'brugerkode' => 'preview-kode-1']);
[$a] = $prev->get('/admin/');
check('preview-bruger: kommer ikke ind i administrationen', $a === 403, (string) $a);
[$c] = $login(new FiClient($base), ['metode' => 'bruger', 'bruger' => 'mailsen@rettest.example', 'brugerkode' => 'hvad-som-helst']);
check('login-link-bruger: kan ikke logge ind med en kode', $c === 401);

$mails = [];
$cap = static function ($r, array $a) use (&$mails) { $mails[] = $a; return true; };
add_filter('pre_wp_mail', $cap, 10, 2);
Access::requestEmailLogin('Mailsen@Rettest.example');
Access::requestEmailLogin('laeser@rettest.example'); // medarbejder: ingen login-link
remove_filter('pre_wp_mail', $cap);
check('login-link pr. bruger: sendes kun til brugere med login-link', count($mails) === 1 && $mails[0]['to'] === 'mailsen@rettest.example', (string) count($mails));
preg_match('#/adgang/mail/([A-Za-z0-9_-]{43})#', (string) ($mails[0]['message'] ?? ''), $m);
$ml = new FiClient($base);
[, , $page] = $ml->get('/adgang/mail/' . ($m[1] ?? '') . '/');
preg_match('/name="_fi" value="([^"]+)"/', $page, $n);
[$c] = $ml->req('POST', '/adgang/mail/' . ($m[1] ?? '') . '/', ['_fi' => $n[1] ?? '']);
[, , $lp] = $ml->get('/login/');
check('login-link pr. bruger: logger brugeren ind', $c === 302 && str_contains($lp, 'Du er logget ind'), (string) $c);
check('login-link pr. bruger: tokenet er knyttet til brugeren', (int) $wpdb->get_var($wpdb->prepare("SELECT user_id FROM {$P}email_logins WHERE token_hash = %s", hash('sha256', $m[1] ?? ''))) === (int) $mailu['id']);

// Ny rolle logger brugeren ud.
rest('PUT', '/users/' . $red['id'], ['access' => 'preview', 'password' => 'ny-preview-kode-1']);
[$a] = $staff->get('/admin/');
check('rolleskift: brugeren logges ud af administrationen', $a === 302, (string) $a);

// ------------------------------------------------------------ Oprydning
foreach (\Fotoindeks\Access\Groups::users() as $u) {
    if (str_ends_with($u['email'], '@rettest.example')) {
        rest('DELETE', '/users/' . $u['id']);
    }
}
rest('DELETE', '/images/' . $img['uid']);
foreach ([$p0['uid'], $np['uid'] ?? ''] as $uid) {
    if ($uid) {
        rest('DELETE', '/persons/' . $uid);
    }
}
foreach ($wpdb->get_col("SELECT uid FROM {$P}archive_links WHERE title = 'Rettest link'") as $uid) {
    rest('DELETE', '/archive-links/' . $uid);
}
\Fotoindeks\Domain\Trash::empty();
$wpdb->query("DELETE FROM {$P}login_attempts");
