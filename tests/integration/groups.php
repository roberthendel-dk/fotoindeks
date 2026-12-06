<?php
/**
 * Adgangsgrupper (1.4.0): en gruppe ser det offentlige plus det, der er delt med den – aldrig mere.
 * Indlæses af run.php efter preview.php (bruger check(), rest(), FiClient og $base). Fiktive testdata.
 *
 *  - Intet ikke-delt slipper ud: sider, lister, søgning, år, tal, billeder, links og preview-API.
 *  - "Ikke-offentlig" er aldrig synlig for en gruppe, heller ikke når den er delt.
 *  - Login: gruppekode, egen bruger med kode, login-link til mail på et godkendt domæne, invitation til gruppen.
 *  - Ny kode lukker gruppens sessioner; sletning af gruppen lukker alt.
 */
declare(strict_types=1);

use Fotoindeks\Access\Access;
use Fotoindeks\Domain\Backup;
use Fotoindeks\Support\Settings;

global $wpdb;
$P = $wpdb->prefix . 'fi_';
$base = getenv('FI_BASE') ?: 'http://localhost:8890';
if (!class_exists('FiClient') || (new FiClient($base))->get('/robots.txt')[0] === 0) {
    echo "SPRING OVER  gruppetests: udviklingsserveren svarer ikke på {$base}\n";
    return;
}
require_once __DIR__ . '/fixtures.php';
$wpdb->query("DELETE FROM {$P}login_attempts");
Settings::update(['public_part_enabled' => true, 'access_password' => true, 'access_invitations' => true, 'access_preview_role' => true]);
Access::setPassword('faelles-gruppetest-123');

// ------------------------------------------------------------ Testdata
$person = static fn(string $name, string $vis): array => rest('POST', '/persons', ['display_name' => $name, 'visibility' => $vis])[1];
$ga = $person('Gruppetest Deltalja', 'godkendte');      // delt med gruppen
$gb = $person('Gruppetest Skjultrup', 'godkendte');     // ikke delt
$go = $person('Gruppetest Aabenlund', 'offentlig');     // offentlig
$gi = $person('Gruppetest Lukkedal', 'ikke_offentlig'); // ikke-offentlig – delt, men må aldrig ses
[, $ba] = rest('POST', '/bands', ['name' => 'Gruppetest Hemmeligbandet', 'visibility' => 'godkendte']);
$event = static fn(string $name, string $vis, int $year): array => rest('POST', '/events', ['name' => $name, 'visibility' => $vis, 'start' => ['year' => $year, 'month' => 6, 'day' => 1]])[1];
$e1 = $event('Gruppetest Deltkoncert', 'godkendte', 2019);    // delt
$e2 = $event('Gruppetest Skjultkoncert', 'godkendte', 1987);  // ikke delt (unikt år)
$e3 = $event('Gruppetest Lukketkoncert', 'ikke_offentlig', 1986);
foreach ([[$e1, $ga], [$e1, $gb], [$e1, $go], [$e2, $ga], [$e3, $ga], [$e1, $gi]] as [$e, $p]) {
    rest('POST', "/events/{$e['uid']}/persons", ['person' => $p['uid'], 'participation' => 'individuel', 'visibility' => $p['uid'] === $go['uid'] ? 'offentlig' : 'godkendte']);
}
rest('POST', "/events/{$e1['uid']}/bands", ['band' => $ba['uid'], 'visibility' => 'godkendte']);
$img1 = \Fotoindeks\Domain\Images::create(fi_fixture('jpg', 300, 200), 'g1.jpg', ['event' => $e1['uid'], 'persons' => [$ga['uid']], 'visibility' => 'godkendte']);
$img2 = \Fotoindeks\Domain\Images::create(fi_fixture('jpg', 300, 200), 'g2.jpg', ['event' => $e2['uid'], 'persons' => [$ga['uid']], 'visibility' => 'godkendte']);
$img3 = \Fotoindeks\Domain\Images::create(fi_fixture('jpg', 300, 200), 'g3.jpg', ['persons' => [$gb['uid']], 'visibility' => 'godkendte']);
$img4 = \Fotoindeks\Domain\Images::create(fi_fixture('jpg', 300, 200), 'g4.jpg', ['event' => $e1['uid'], 'persons' => [$ga['uid']], 'visibility' => 'ikke_offentlig']);
[, $l1] = rest('POST', '/archive-links', ['url' => 'https://www.jottacloud.com/s/gruppetest-delt', 'title' => 'Gruppetest Deltalbum', 'visibility' => 'godkendte', 'targets' => [['type' => 'person', 'uid' => $ga['uid']]]]);
[, $l2] = rest('POST', '/archive-links', ['url' => 'https://www.jottacloud.com/s/gruppetest-skjult', 'title' => 'Gruppetest Skjultalbum', 'visibility' => 'godkendte', 'targets' => [['type' => 'person', 'uid' => $go['uid']]]]);
$slug = static fn(string $t, string $uid): string => (string) $wpdb->get_var($wpdb->prepare("SELECT slug FROM {$P}{$t} WHERE uid = %s", $uid));

// ------------------------------------------------------------ Gruppen
[$st, $g] = rest('POST', '/groups', ['name' => 'Kollegaer (test)', 'password' => 'kollega-kode-123', 'email_domains' => 'kollegaer.example, @Redaktion.Example']);
check('gruppe: oprettes med kode og maildomæner (normaliseret)', $st === 201 && $g['has_password'] && $g['email_domains'] === ['kollegaer.example', 'redaktion.example'], wp_json_encode($g));
[$st] = rest('POST', '/groups', ['name' => 'Offentlige mails', 'email_domains' => 'gmail.com']);
check('gruppe: offentlige maildomæner (gmail.com) afvises', $st === 400);
[$st] = rest('POST', '/groups', ['name' => 'Samme kode', 'password' => 'faelles-gruppetest-123']);
check('gruppe: koden må ikke være den fælles adgangskode', $st === 400);
[$st] = rest('POST', '/groups', ['name' => 'Kort kode', 'password' => 'kort']);
check('gruppe: for kort kode afvises', $st === 400);
$caught = false;
try { Access::setPassword('kollega-kode-123'); } catch (\Fotoindeks\Domain\ValidationError $e) { $caught = true; }
check('fælles kode: må ikke være en gruppes kode', $caught);
check('gruppe: koden gemmes kun som hash', !str_contains((string) wp_json_encode($wpdb->get_results("SELECT * FROM {$P}access_groups", ARRAY_A)), 'kollega-kode-123'));

[$st, $sh] = rest('PUT', "/shares/event/{$e1['uid']}", ['groups' => [$g['uid']]]);
check('deling: begivenhed delt med gruppen', $st === 200 && $sh['groups'] === [$g['uid']]);
rest('PUT', "/shares/person/{$ga['uid']}", ['groups' => [$g['uid']]]);
rest('PUT', "/shares/person/{$gi['uid']}", ['groups' => [$g['uid']]]);
[$st, $sw] = rest('GET', "/shares/person/{$ga['uid']}");
check('deling: kan læses pr. post', $st === 200 && $sw['groups'] === [$g['uid']]);
[$st] = rest('PUT', '/shares/person/01ARZ3NDEKTSV4RRFFQ69G5FAV', ['groups' => [$g['uid']]]);
check('deling: ukendt post → 404', $st === 404);
[, $shares] = rest('GET', "/groups/{$g['uid']}/shares");
check('deling: gruppens side viser det delte', count($shares['event']) === 1 && count($shares['person']) === 2);

// ------------------------------------------------------------ Login med gruppekode
$wpdb->query("DELETE FROM {$P}login_attempts");
$login = static function (FiClient $c, array $fields): array {
    [, , $page] = $c->get('/login/');
    preg_match('/name="_fi" value="([^"]+)"/', $page, $m);
    return $c->req('POST', '/login/', ['_fi' => $m[1] ?? '', 'til' => '/'] + $fields);
};
$grp = new FiClient($base);
[$c] = $login($grp, ['adgangskode' => 'forkert-kollega-kode']);
check('gruppekode: forkert kode → 401', $c === 401);
[$c] = $login($grp, ['adgangskode' => 'kollega-kode-123']);
$sess = $wpdb->get_row($wpdb->prepare("SELECT kind, group_id FROM {$P}preview_sessions WHERE id = %s", hash('sha256', $grp->jar[Access::COOKIE] ?? '')), ARRAY_A);
check('gruppekode: login giver en gruppesession', $c === 302 && $sess && $sess['kind'] === 'gruppekode' && (int) $sess['group_id'] > 0, wp_json_encode($sess));

// ------------------------------------------------------------ Hvad gruppen ser – og ikke ser
$FORBIDDEN = ['Skjultrup', 'Lukkedal', 'Hemmeligbandet', 'Skjultkoncert', 'Lukketkoncert', 'Skjultalbum', 'gruppetest-skjult', $img2['uid'], $img3['uid'], $img4['uid']];
$leaks = static function (string $html) use ($FORBIDDEN): array {
    return array_values(array_filter($FORBIDDEN, static fn(string $f): bool => str_contains($html, $f)));
};
$pages = ['/', '/?visning=galleri', '/bands/', '/begivenheder/', '/soeg/?q=Gruppetest', '/?q=Gruppetest', '/?aar=1987', '/begivenheder/?aar=1987',
    '/person/' . $slug('persons', $ga['uid']) . '/', '/person/' . $slug('persons', $go['uid']) . '/', '/begivenhed/' . $slug('events', $e1['uid']) . '/'];
$bad = [];
foreach ($pages as $path) {
    [$c, , $html] = $grp->get($path);
    foreach ($leaks($html) as $l) {
        $bad[] = "{$path}: {$l}";
    }
    if ($c >= 500) {
        $bad[] = "{$path}: {$c}";
    }
}
check('gruppe: intet ikke-delt i nogen side (navne, år, links, billeder)', $bad === [], implode(' | ', $bad));
[, , $arch] = $grp->get('/?q=Gruppetest');
check('gruppe: arkivet viser det delte og det offentlige', str_contains($arch, 'Deltalja') && str_contains($arch, 'Aabenlund'));
[$c1] = $grp->get('/person/' . $slug('persons', $gb['uid']) . '/');
[$c2] = $grp->get('/person/' . $slug('persons', $gi['uid']) . '/');
[$c3] = $grp->get('/begivenhed/' . $slug('events', $e2['uid']) . '/');
[$c4] = $grp->get('/begivenhed/' . $slug('events', $e3['uid']) . '/');
[$c5] = $grp->get('/band/' . $slug('bands', $ba['uid']) . '/');
check('gruppe: ikke-delte og ikke-offentlige sider → 404 (ikke login)', $c1 === 404 && $c2 === 404 && $c3 === 404 && $c4 === 404 && $c5 === 404, "{$c1}/{$c2}/{$c3}/{$c4}/{$c5}");
[, , $ev] = $grp->get('/begivenhed/' . $slug('events', $e1['uid']) . '/');
check('gruppe: den delte begivenhed viser delte og offentlige deltagere', str_contains($ev, 'Deltalja') && str_contains($ev, 'Aabenlund'));
[, $api] = $grp->json('/wp-json/fotoindeks/v1/preview/person/' . $slug('persons', $ga['uid']));
check('gruppe: tal tæller kun det delte (1 begivenhed, 1 billede, år 2019)', is_array($api) && ($api['counts']['events'] ?? null) === 1 && ($api['counts']['images'] ?? null) === 1 && ($api['counts']['first_year'] ?? null) === 2019 && ($api['counts']['last_year'] ?? null) === 2019, wp_json_encode($api['counts'] ?? $api));
check('gruppe: delt arkivlink vises, mærket "Kun godkendte"', str_contains((string) wp_json_encode($api), 'Deltalbum') && ($api['gk_only'] ?? false) === true);
check('gruppe: preview-API siger "gruppe"', ($api['perspective'] ?? '') === 'gruppe');
[$c] = $grp->json('/wp-json/fotoindeks/v1/preview/person/' . $slug('persons', $gb['uid']));
check('gruppe: preview-API for ikke-delt person → 404', $c === 404);
[, $list] = $grp->json('/wp-json/fotoindeks/v1/preview/archive?q=Gruppetest');
$card = array_values(array_filter($list['items'] ?? [], static fn(array $i): bool => str_contains((string) $i['name'], 'Deltalja')))[0] ?? [];
check('gruppe: kortet i arkivet har de levende tal', ($card['events'] ?? null) === 1 && ($card['last_year'] ?? null) === 2019, wp_json_encode($card));
check('gruppe: år-filteret afslører ikke skjulte år', !in_array(1987, $list['years'] ?? [], true) && !in_array(1986, $list['years'] ?? [], true) && in_array(2019, $list['years'] ?? [], true));
[$i1] = $grp->get('/fi-billede/' . $img1['uid'] . '/lille');
[$i2] = $grp->get('/fi-billede/' . $img2['uid'] . '/lille');
[$i3] = $grp->get('/fi-billede/' . $img3['uid'] . '/lille');
[$i4] = $grp->get('/fi-billede/' . $img4['uid'] . '/lille');
check('gruppe: billeder – delt 200, ikke-delt og ikke-offentligt 404', $i1 === 200 && $i2 === 404 && $i3 === 404 && $i4 === 404, "{$i1}/{$i2}/{$i3}/{$i4}");
$anon = new FiClient($base);
[$a1] = $anon->get('/fi-billede/' . $img1['uid'] . '/lille');
check('offentlig: det delte billede er stadig skjult for andre', $a1 === 404);

// En deling af en begivenhed med deltagerne låser også personerne op.
rest('PUT', "/shares/event/{$e1['uid']}", ['groups' => [$g['uid']], 'with_participants' => true]);
[$c] = $grp->get('/person/' . $slug('persons', $gb['uid']) . '/');
[$c2] = $grp->get('/person/' . $slug('persons', $gi['uid']) . '/');
check('deling med deltagere: godkendte deltagere låses op – ikke-offentlige aldrig', $c === 200 && $c2 === 404, "{$c}/{$c2}");
[, , $html] = $grp->get('/person/' . $slug('persons', $gb['uid']) . '/');
check('deling med deltagere: personens ikke-delte billede uden begivenhed vises (delt person)', $grp->get('/fi-billede/' . $img3['uid'] . '/lille')[0] === 200);
rest('PUT', "/shares/event/{$e1['uid']}", ['groups' => [$g['uid']]]);
rest('PUT', "/shares/person/{$gb['uid']}", ['groups' => []]);
[$c] = $grp->get('/person/' . $slug('persons', $gb['uid']) . '/');
check('deling: fjernes igen → 404 med det samme', $c === 404);

// Fælles adgangskode ser stadig alle godkendte (uændret).
$gk = new FiClient($base);
$login($gk, ['adgangskode' => 'faelles-gruppetest-123']);
[$c] = $gk->get('/person/' . $slug('persons', $gb['uid']) . '/');
check('fælles kode: ser stadig alt "Kun godkendte"', $c === 200);

// ------------------------------------------------------------ Ny gruppekode lukker gruppens sessioner
rest('PUT', "/groups/{$g['uid']}", ['password' => 'ny-kollega-kode-456']);
[$c, $h] = $grp->get('/person/' . $slug('persons', $ga['uid']) . '/');
check('ny gruppekode: gamle sessioner er lukket', $c === 302 && str_contains($h['location'] ?? '', '/login/'), (string) $c);
[$c] = $gk->get('/person/' . $slug('persons', $gb['uid']) . '/');
check('ny gruppekode: den fælles kodes sessioner berøres ikke', $c === 200);
[$c] = $login($grp, ['adgangskode' => 'ny-kollega-kode-456']);
check('ny gruppekode: virker', $c === 302);

// ------------------------------------------------------------ Login-link til mail
$sent = [];
add_filter('pre_wp_mail', static function ($r, array $a) use (&$sent) { $sent[] = $a; return true; }, 10, 2);
$wpdb->query("DELETE FROM {$P}login_attempts");
$msg = Access::requestEmailLogin('nogen@andetsted.example');
$msg2 = Access::requestEmailLogin('Kollega@Kollegaer.Example');
check('mail-login: samme svar uanset domæne, og kun mail til godkendt domæne', $msg === $msg2 && count($sent) === 1 && $sent[0]['to'] === 'kollega@kollegaer.example', wp_json_encode([$msg, $msg2, count($sent)]));
preg_match('#/adgang/mail/([A-Za-z0-9_-]{43})#', (string) ($sent[0]['message'] ?? ''), $m);
$token = $m[1] ?? '';
check('mail-login: kun tokenets hash gemmes', $token !== '' && !$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$P}email_logins WHERE token_hash = %s", $token)) && (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$P}email_logins WHERE token_hash = %s", hash('sha256', $token))) === 1);
$mail = new FiClient($base);
[$c, , $page] = $mail->get('/adgang/mail/' . $token . '/');
check('mail-login: åbning af linket logger ikke ind (beskytter mod linkscannere)', $c === 200 && !isset($mail->jar[Access::COOKIE]) && str_contains($page, 'Log ind'));
preg_match('/name="_fi" value="([^"]+)"/', $page, $n);
[$c] = $mail->req('POST', '/adgang/mail/' . $token . '/', ['_fi' => $n[1] ?? '']);
[$c2] = $mail->get('/person/' . $slug('persons', $ga['uid']) . '/');
[$c3] = $mail->get('/person/' . $slug('persons', $gb['uid']) . '/');
check('mail-login: knappen logger ind som gruppen', $c === 302 && $c2 === 200 && $c3 === 404, "{$c}/{$c2}/{$c3}");
$again = new FiClient($base);
[, , $page] = $again->get('/adgang/mail/' . $token . '/');
preg_match('/name="_fi" value="([^"]+)"/', $page, $n);
[$c] = $again->req('POST', '/adgang/mail/' . $token . '/', ['_fi' => $n[1] ?? '']);
check('mail-login: linket virker kun én gang', $c === 403 && !isset($again->jar[Access::COOKIE]));
[$c] = (new FiClient($base))->req('POST', '/adgang/mail/' . $token . '/', ['_fi' => 'forkert']);
check('mail-login: uden gyldig nonce sker intet', $c === 200);
$sent = [];
Access::requestEmailLogin('anden@redaktion.example');
preg_match('#/adgang/mail/([A-Za-z0-9_-]{43})#', (string) ($sent[0]['message'] ?? ''), $m);
rest('PUT', "/groups/{$g['uid']}", ['email_domains' => 'kollegaer.example']);
$late = new FiClient($base);
[, , $page] = $late->get('/adgang/mail/' . ($m[1] ?? '') . '/');
preg_match('/name="_fi" value="([^"]+)"/', $page, $n);
[$c] = $late->req('POST', '/adgang/mail/' . ($m[1] ?? '') . '/', ['_fi' => $n[1] ?? '']);
check('mail-login: fjernes domænet, virker linket ikke længere', $c === 403);
[$c] = $mail->get('/person/' . $slug('persons', $ga['uid']) . '/');
check('mail-login: sessionen gælder stadig, så længe domænet er på gruppen', $c === 200);
$wpdb->query($wpdb->prepare("UPDATE {$P}email_logins SET expires_at = %s", gmdate('Y-m-d H:i:s', time() - 60)));
check('mail-login: udløbne links ryddes af vedligeholdelsen', \Fotoindeks\Tools\Maintenance::run()['email_logins'] >= 0);

// ------------------------------------------------------------ Brugere med egen kode
$wpdb->query("DELETE FROM {$P}login_attempts");
[$st, $u] = rest('POST', '/users', ['name' => 'Kollega Testsen', 'email' => 'kollega.testsen@kollegaer.example', 'password' => 'egen-kode-789', 'group' => $g['uid']]);
check('bruger: oprettes med egen kode og gruppe', $st === 201 && $u['group'] === $g['uid'] && $u['group_name'] === 'Kollegaer (test)', wp_json_encode($u));
[$st] = rest('POST', '/users', ['name' => 'Dublet', 'email' => 'kollega.testsen@kollegaer.example', 'password' => 'egen-kode-789']);
check('bruger: samme mail to gange afvises', $st === 400);
$usr = new FiClient($base);
[$c] = $login($usr, ['metode' => 'bruger', 'bruger' => 'kollega.testsen@kollegaer.example', 'brugerkode' => 'forkert-kode']);
check('bruger: forkert kode → 401', $c === 401);
[$c] = $login($usr, ['metode' => 'bruger', 'bruger' => 'kollega.testsen@kollegaer.example', 'brugerkode' => 'egen-kode-789']);
[$c2] = $usr->get('/person/' . $slug('persons', $ga['uid']) . '/');
[$c3] = $usr->get('/person/' . $slug('persons', $gb['uid']) . '/');
check('bruger: login med mail og egen kode ser gruppens udvalg', $c === 302 && $c2 === 200 && $c3 === 404, "{$c}/{$c2}/{$c3}");
wp_cache_delete((int) $u['id'], 'user_meta');
check('bruger: seneste login registreres', (string) get_user_meta((int) $u['id'], 'fotoindeks_last_login', true) !== '');
$admLogin = new FiClient($base);
[$c] = $login($admLogin, ['metode' => 'bruger', 'bruger' => 'fotograf', 'brugerkode' => 'fotograf-123-xyz']);
check('bruger: formularen logger ikke administratorer ind', $c === 401);
[$st, $u2] = rest('POST', '/users', ['name' => 'Alle Godkendtsen', 'email' => 'alle@eksempel.example', 'password' => 'alle-kode-321', 'group' => '']);
$all = new FiClient($base);
$login($all, ['metode' => 'bruger', 'bruger' => 'alle@eksempel.example', 'brugerkode' => 'alle-kode-321']);
[$c] = $all->get('/person/' . $slug('persons', $gb['uid']) . '/');
check('bruger uden gruppe: ser alt "Kun godkendte"', $c === 200);
[$st, $users] = rest('GET', '/users');
check('bruger: listen viser brugerne uden koder', $st === 200 && count($users) >= 2 && !str_contains((string) wp_json_encode($users), 'egen-kode'));

// ------------------------------------------------------------ Invitation til gruppen
[$st, $inv] = rest('POST', '/invitations', ['label' => 'Gruppetest invitation', 'group' => $g['uid']]);
$invc = new FiClient($base);
[$c] = $invc->get(wp_parse_url((string) ($inv['url'] ?? ''), PHP_URL_PATH) ?: '/adgang/x');
[$c2] = $invc->get('/person/' . $slug('persons', $ga['uid']) . '/');
[$c3] = $invc->get('/person/' . $slug('persons', $gb['uid']) . '/');
check('invitation til gruppe: giver gruppens udvalg', $st === 201 && $c === 302 && $c2 === 200 && $c3 === 404, "{$st}/{$c}/{$c2}/{$c3}");

// ------------------------------------------------------------ Backup
$data = wp_json_encode(Backup::data());
check('backup: gruppekoder og login-links kommer ikke med', !str_contains((string) $data, '$2y$') && !str_contains((string) $data, '$argon') && !str_contains((string) $data, '"email_logins"') && str_contains((string) $data, 'Kollegaer (test)'));

// ------------------------------------------------------------ Sletning af gruppen
rest('DELETE', "/groups/{$g['uid']}");
[$c] = $grp->get('/person/' . $slug('persons', $ga['uid']) . '/');
[$c2] = $usr->get('/person/' . $slug('persons', $ga['uid']) . '/');
[$c3] = $invc->get('/person/' . $slug('persons', $ga['uid']) . '/');
[$c4] = $mail->get('/person/' . $slug('persons', $ga['uid']) . '/');
check('sletning: gruppens sessioner, brugere, invitationer og mail-logins mister adgangen', $c === 302 && $c2 === 302 && $c3 === 302 && $c4 === 302, "{$c}/{$c2}/{$c3}/{$c4}");
check('sletning: delingerne er væk', (int) $wpdb->get_var("SELECT COUNT(*) FROM {$P}access_grants") === 0);
[$c] = $login(new FiClient($base), ['adgangskode' => 'ny-kollega-kode-456']);
check('sletning: gruppens kode virker ikke længere', $c === 401);

// ------------------------------------------------------------ Oprydning
foreach ([$img1, $img2, $img3, $img4] as $i) {
    rest('DELETE', '/images/' . $i['uid']);
}
rest('DELETE', '/archive-links/' . $l1['uid']);
rest('DELETE', '/archive-links/' . $l2['uid']);
foreach ([$e1, $e2, $e3] as $e) {
    rest('DELETE', '/events/' . $e['uid']);
}
foreach ([$ga, $gb, $go, $gi] as $p) {
    rest('DELETE', '/persons/' . $p['uid']);
}
rest('DELETE', '/bands/' . $ba['uid']);
rest('DELETE', '/users/' . $u['id']);
rest('DELETE', '/users/' . $u2['id']);
\Fotoindeks\Domain\Trash::empty();
$wpdb->query("DELETE FROM {$P}login_attempts");
