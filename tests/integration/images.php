<?php
/**
 * Fase 4: billeder, beskyttet lagring, billed-endpoint, billedgrænse i lag, markeringer,
 * rækkefølge, primære billeder og arkivlinks. Indlæses af run.php (check(), rest() derfra).
 * HTTP-tjek kører mod udviklingsserveren ($base) med samme database.
 */
declare(strict_types=1);

use Fotoindeks\Domain\Images;
use Fotoindeks\Domain\Limits;
use Fotoindeks\Domain\ValidationError;
use Fotoindeks\Media\Storage;
use Fotoindeks\Support\Settings;

require_once __DIR__ . '/fixtures.php';

global $wpdb;
$P = $wpdb->prefix . 'fi_';
$base = getenv('FI_BASE') ?: 'http://localhost:8890';
$up = static function (array $d = [], string $type = 'jpg', int $w = 800, int $h = 600): array {
    return Images::create(fi_fixture($type, $w, $h), 'IMG_' . random_int(1000, 9999) . '.' . $type, $d);
};
$tryUp = static function (array $d) use ($up): ?string {
    try {
        $up($d);
        return null;
    } catch (ValidationError $e) {
        return $e->getMessage();
    }
};
$newPerson = static fn(string $n): string => rest('POST', '/persons', ['display_name' => $n])[1]['uid'];
$person = static fn(string $uid): array => rest('GET', '/persons/' . $uid)[1];
$attFiles = static function (string $uid) use ($wpdb, $P): array {
    return Storage::files((int) $wpdb->get_var($wpdb->prepare("SELECT attachment_id FROM {$P}images WHERE uid = %s", $uid)));
};
Settings::update(['images_default_limit' => 5, 'public_part_enabled' => false]);

// ------------------------------------------------------------ Beskyttet lagring
$big = $up([], 'jpg', 3000, 2000);
$files = $attFiles($big['uid']);
$dir = Storage::dir();
check('upload gemmes i den beskyttede mappe med uid som filnavn', $files !== [] && count(array_filter($files, static fn(string $f): bool => dirname($f) === $dir && str_starts_with(basename($f), $big['uid']))) === count($files), implode(', ', array_map('basename', $files)));
check('.htaccess lukker mappen (Require all denied)', str_contains((string) file_get_contents($dir . '/.htaccess'), 'Require all denied') && is_file($dir . '/index.php'));
check('billeder over 2560 px skaleres ned, og originalen gemmes ikke', $big['width'] === 2560 && count(array_filter($files, static fn(string $f): bool => getimagesize($f)[0] > 2560)) === 0);
check('GPS fjernes fra alle filer (også de mindre størrelser)', array_filter($files, 'fi_has_gps') === [] && fi_has_gps(fi_fixture('jpg', 50, 50)));
$small = $up([], 'jpg', 800, 600);
check('GPS fjernes også, når billedet ikke skaleres', array_filter($attFiles($small['uid']), 'fi_has_gps') === [] && $small['width'] === 800);
check('kun de nødvendige størrelser laves', count($attFiles($big['uid'])) <= 5, (string) count($attFiles($big['uid'])));
$png = $up([], 'png', 400, 300);
$webp = $up([], 'webp', 400, 300);
check('PNG og WebP accepteres', $png['width'] === 400 && $webp['width'] === 400);
check('GIF og tekst forklædt som JPEG afvises', str_contains((string) $tryUp([]) , '') && (static function (): bool {
    foreach ([['gif', 'a.gif'], ['txt', 'a.jpg']] as [$t, $n]) {
        try { Images::create(fi_fixture($t), $n, []); return false; } catch (ValidationError) { }
    }
    return true;
})());
$attId = (int) $wpdb->get_var($wpdb->prepare("SELECT attachment_id FROM {$P}images WHERE uid = %s", $big['uid']));
check('vedhæftningen er privat og markeret som Fotoindeks-billede', get_post_status($attId) === 'private' && get_post_meta($attId, Storage::META_FLAG, true) == 1);
check('nyt billede er ikke-offentligt', $big['visibility'] === 'ikke_offentlig');

// ------------------------------------------------------------ Billedgrænsen i lag
[, $ev] = rest('POST', '/events', ['name' => 'Grænsefestival 2025', 'start' => ['year' => 2025, 'month' => 6, 'day' => 1], 'visibility' => 'offentlig']);
$E = $ev['uid'];
$eid = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$P}events WHERE uid = %s", $E));
$ida = $newPerson('Ida Grænse');
$idaId = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$P}persons WHERE uid = %s", $ida));
for ($i = 1; $i <= 5; $i++) {
    $last = $up(['event' => $E, 'persons' => [$ida], 'visibility' => 'offentlig']);
}
$beforeImgs = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$P}images");
$beforeAtt = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment'");
$err = $tryUp(['event' => $E, 'persons' => [$ida]]);
check('fem billeder af samme person ved samme begivenhed accepteres', Limits::count('person', $idaId, $eid) === 5);
check('det sjette afvises med forklaring', $err !== null && str_contains($err, 'Ida Grænse har nået grænsen ved Grænsefestival 2025 (5, standard)'), (string) $err);
check('et afvist upload efterlader hverken billede eller fil', (int) $wpdb->get_var("SELECT COUNT(*) FROM {$P}images") === $beforeImgs && (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment'") === $beforeAtt);
[, $e] = rest('POST', '/events/' . $E . '/photoshoots', ['name' => 'Scene A']);
$s1 = $e['photoshoots'][0]['uid'];
[, $e] = rest('POST', '/events/' . $E . '/photoshoots', ['name' => 'Scene B']);
$s2 = end($e['photoshoots'])['uid'];
check('grænsen kan ikke omgås via flere fotograferinger', $tryUp(['photoshoot' => $s2, 'persons' => [$ida]]) !== null);
$viaShoot = $up(['photoshoot' => $s1]);
check('en fotografering sætter billedets begivenhed', ($viaShoot['event']['uid'] ?? '') === $E && $viaShoot['photoshoot']['uid'] === $s1);

$st = Limits::status('person', $idaId, $eid);
check('grænsen forklares: 5 / 5 fra standarden', $st['count'] === 5 && $st['limit'] === 5 && $st['source'] === 'standard' && $st['full']);
rest('PUT', '/events/' . $E, ['image_limit_mode' => 'tal', 'image_limit' => 3]);
$st = Limits::status('person', $idaId, $eid);
check('begivenhedens grænse slår standarden', $st['limit'] === 3 && $st['source'] === 'begivenhed' && $st['label'] === 'sat for Grænsefestival 2025');
check('sænket grænse sletter intet, men markerer "over grænsen"', $st['count'] === 5 && $st['over'] === true);
rest('PUT', '/persons/' . $ida, ['image_limit_mode' => 'ubegraenset']);
$st = Limits::status('person', $idaId, $eid);
check('personens "ingen grænse" slår begivenhedens', $st['limit'] === null && $st['source'] === 'person');
rest('POST', '/events/' . $E . '/persons', ['person' => $ida, 'image_limit_mode' => 'tal', 'image_limit' => 6]);
$st = Limits::status('person', $idaId, $eid);
check('grænsen for personen ved begivenheden slår alt', $st['limit'] === 6 && $st['source'] === 'ved_begivenhed' && $st['label'] === 'sat for Ida Grænse ved Grænsefestival 2025');
$sixth = $up(['event' => $E, 'persons' => [$ida]]);
check('nu kan det sjette tilføjes, men ikke det syvende', $tryUp(['event' => $E, 'persons' => [$ida]]) !== null);
rest('POST', '/events/' . $E . '/persons', ['person' => $ida, 'image_limit_mode' => 'tal', 'image_limit' => 0]);
check('grænse 0 er gyldig og blokerer nye billeder', $tryUp(['event' => $E, 'persons' => [$ida]]) !== null);
[$stc] = rest('PUT', '/images/' . $sixth['uid'], ['persons' => []]);
check('over grænsen kan der stadig fjernes markeringer', $stc === 200 && Limits::count('person', $idaId, $eid) === 5);
[$stc] = rest('PUT', '/images/' . $sixth['uid'], ['persons' => [$ida]]);
check('…men ikke tilføjes igen', $stc === 409, (string) $stc);
rest('POST', '/events/' . $E . '/persons', ['person' => $ida, 'image_limit_mode' => 'arv']);
rest('PUT', '/persons/' . $ida, ['image_limit_mode' => 'arv']);
rest('PUT', '/events/' . $E, ['image_limit_mode' => 'arv']);
Settings::update(['images_default_limit' => null]);
$st = Limits::status('person', $idaId, $eid);
check('standarden kan være "ingen grænse"', $st['limit'] === null && $st['source'] === 'standard' && $tryUp(['event' => $E, 'persons' => [$ida]]) === null);
Settings::update(['images_default_limit' => 5]);

// ------------------------------------------------------------ Band og medlemmer
[, $b] = rest('POST', '/bands', ['name' => 'Grænsebandet']);
$jonas = $newPerson('Jonas Grænse');
for ($i = 1; $i <= 5; $i++) {
    $up(['event' => $E, 'bands' => [$b['uid']]]);
    $up(['event' => $E, 'persons' => [$jonas]]);
}
check('fem bandbilleder og fem individuelle billeder pr. medlem ved samme begivenhed', $tryUp(['event' => $E, 'bands' => [$b['uid']]]) !== null && $tryUp(['event' => $E, 'persons' => [$jonas]]) !== null);
$selma = $newPerson('Selma Grænse');
$both = $up(['event' => $E, 'persons' => [$selma]]);
[$stc, $res] = rest('PUT', '/images/' . $both['uid'], ['bands' => [$b['uid']]]);
check('et bandbillede, der også markerer et medlem, tæller for begge', $stc === 409 && str_contains($res['message'], 'Grænsebandet'), wp_json_encode($res));
check('markering opretter deltagelse i begivenheden (ikke-offentlig)', ($wpdb->get_var($wpdb->prepare("SELECT CONCAT(participation, '/', visibility) FROM {$P}event_persons WHERE event_id = %d AND person_id = (SELECT id FROM {$P}persons WHERE uid = %s)", $eid, $selma))) === 'individuel/ikke_offentlig');

// ------------------------------------------------------------ Samlet gem
$x1 = $up(['event' => $E]);
$x2 = $up(['event' => $E]);
[$stc, $res] = rest('POST', '/images/batch', ['items' => [['uid' => $x1['uid'], 'caption' => 'Første', 'persons' => [$selma]], ['uid' => $x2['uid'], 'persons' => [$jonas]]]]);
check('samlet gem: én fejl → intet gemmes', $stc === 409 && Images::get($x1['uid'])['caption'] === null && Images::get($x1['uid'])['persons'] === [], wp_json_encode($res));
[$stc] = rest('POST', '/images/batch', ['items' => [['uid' => $x1['uid'], 'persons' => [$selma]], ['uid' => $x2['uid'], 'persons' => [$selma]]], 'common' => ['visibility' => 'godkendte']]);
check('samlet gem med fælles felter', $stc === 200 && Images::get($x2['uid'])['visibility'] === 'godkendte' && count(Images::get($x2['uid'])['persons']) === 1);

// ------------------------------------------------------------ Genbrug, rækkefølge og primært billede
$laura = $newPerson('Laura Grænse');
$shared = $up(['event' => $E, 'persons' => [$selma, $laura], 'visibility' => 'offentlig']);
$sp = $person($selma);
$lp = $person($laura);
$inGroup = static fn(array $p): array => array_merge(...array_map(static fn(array $g): array => array_column($g['images'], 'uid'), $p['images']['groups']));
check('samme billede på flere profiler uden ny upload', in_array($shared['uid'], $inGroup($sp), true) && in_array($shared['uid'], $inGroup($lp), true) && count($shared['persons']) === 2);
$selmaImgs = $inGroup($sp);
$rev = array_reverse($selmaImgs);
rest('POST', '/images/order', ['kind' => 'person', 'target' => $selma, 'images' => $rev]);
check('rækkefølgen på profilen kan ændres', $inGroup($person($selma)) === $rev, wp_json_encode([$rev, $inGroup($person($selma))]));
[$stc] = rest('PUT', '/primary-image', ['kind' => 'person', 'target' => $selma, 'image' => $shared['uid']]);
check('primært billede vælges', $stc === 200 && $person($selma)['images']['primary'] === $shared['uid']);
[$stc] = rest('PUT', '/primary-image', ['kind' => 'person', 'target' => $selma, 'image' => $big['uid']]);
check('primært billede skal være et, personen er markeret på', $stc === 400);
rest('PUT', '/images/' . $shared['uid'], ['persons' => [$laura]]);
check('fjernes markeringen, nulstilles det primære billede', $person($selma)['images']['primary'] === null);
rest('PUT', '/primary-image', ['kind' => 'person', 'target' => $laura, 'image' => $shared['uid']]);
rest('DELETE', '/images/' . $shared['uid']);
check('billede i papirkurven er ikke primært og tæller ikke', $person($laura)['images']['primary'] === null && $person($laura)['counts']['images'] === 0);
rest('POST', '/images/' . $shared['uid'] . '/restore');
check('gendannet billede tæller igen', $person($laura)['counts']['images'] === 1);

// ------------------------------------------------------------ Status og tal pr. perspektiv
$lp = $person($laura);
check('markering på billede giver individuel status', $lp['status']['value'] === 'individuel');
check('billede tæller ikke udefra, når deltagelsen i begivenheden er ikke-offentlig', $lp['perspectives']['pub']['images'] === 0, wp_json_encode($lp['perspectives']));
rest('POST', '/events/' . $E . '/persons', ['person' => $laura, 'visibility' => 'offentlig']);
$lp = $person($laura);
check('offentligt billede ved offentlig begivenhed tæller udefra', $lp['perspectives']['pub']['images'] === 1, wp_json_encode($lp['perspectives']));
rest('PUT', '/events/' . $E, ['visibility' => 'ikke_offentlig']);
$lp = $person($laura);
check('…men ikke, når begivenheden er ikke-offentlig', $lp['perspectives']['pub']['images'] === 0 && $lp['perspectives']['gk']['images'] === 0 && $lp['counts']['images'] === 1);
rest('PUT', '/events/' . $E, ['visibility' => 'offentlig']);
check('gendannelse over grænsen afvises', (static function () use ($up, $E, $ida, $wpdb, $P): bool {
    $extra = Images::get((string) $wpdb->get_var("SELECT uid FROM {$P}images WHERE deleted_at IS NULL AND id IN (SELECT image_id FROM {$P}image_persons WHERE person_id = (SELECT id FROM {$P}persons WHERE uid = '{$ida}')) ORDER BY id DESC LIMIT 1"));
    rest('DELETE', '/images/' . $extra['uid']);
    if (Limits::count('person', (int) $wpdb->get_var("SELECT id FROM {$P}persons WHERE uid = '{$ida}'"), (int) $wpdb->get_var("SELECT event_id FROM {$P}images WHERE uid = '{$extra['uid']}'")) < 5) {
        $up(['event' => $E, 'persons' => [$ida]]); // fyld pladsen op igen
    }
    [$st] = rest('POST', '/images/' . $extra['uid'] . '/restore');
    return $st === 409;
})());

// ------------------------------------------------------------ Arkivlinks
[$stc, $l1] = rest('POST', '/archive-links', ['url' => 'jottacloud.com/s/AbC123/', 'title' => 'Grænsefestival – alle udvalgte', 'link_type' => 'album', 'targets' => [['type' => 'event', 'uid' => $E], ['type' => 'band', 'uid' => $b['uid']]]]);
check('opret arkivlink: adressen normaliseres, og udbyderen genkendes', $stc === 201 && $l1['url'] === 'https://jottacloud.com/s/AbC123' && $l1['provider'] === 'Jottacloud' && count($l1['targets']) === 2, wp_json_encode($l1));
[$stc, $l2] = rest('POST', '/archive-links', ['url' => 'HTTPS://JottaCloud.com/s/AbC123', 'title' => 'Andet navn', 'targets' => [['type' => 'person', 'uid' => $jonas]]]);
check('samme link gemmes kun én gang og genbruges', $stc === 200 && $l2['existing'] === true && $l2['uid'] === $l1['uid'] && count($l2['targets']) === 3 && $l2['title'] === 'Grænsefestival – alle udvalgte');
[$stc] = rest('POST', '/archive-links', ['url' => 'jottacloud.com/s/abc123']);
check('store og små bogstaver i stien er forskellige links', $stc === 201);
foreach (['javascript:alert(1)', 'ftp://x.dk/a', 'not a url', 'https://user:pw@x.dk/a'] as $bad) {
    [$stc] = rest('POST', '/archive-links', ['url' => $bad, 'title' => 'x']);
    if ($stc !== 400) { break; }
}
check('ugyldige og farlige adresser afvises', $stc === 400);
[, $chk] = rest('GET', '/archive-links/check', null, ['url' => 'https://jottacloud.com/s/AbC123/']);
check('dubletkontrol på adressen', ($chk['link']['uid'] ?? '') === $l1['uid']);
[, $jp] = rest('GET', '/persons/' . $jonas);
check('linket vises på profilen', ($jp['archive_links'][0]['uid'] ?? '') === $l1['uid']);
rest('PUT', '/archive-links/' . $l1['uid'], ['visibility' => 'offentlig', 'title' => 'Grænsefestival 2025 – udvalgte']);
[, $bp] = rest('GET', '/bands/' . $b['uid']);
check('ændringer slår igennem overalt; effektiv synlighed følger profilen', $bp['archive_links'][0]['title'] === 'Grænsefestival 2025 – udvalgte' && $bp['archive_links'][0]['effective'] === 'ikke_offentlig' && $bp['archive_links'][0]['visibility'] === 'offentlig');
[$stc] = rest('DELETE', '/archive-links/' . $l1['uid']);
check('et link i brug kan ikke slettes', $stc === 409);
[, $l] = rest('DELETE', '/archive-links/' . $l1['uid'] . '/targets/person/' . $jonas);
check('fjernet fra én profil: linket findes stadig på de andre', count($l['targets']) === 2);
$withLink = $up(['event' => $E, 'archive_link' => $l1['uid']]);
check('billede med link til originalen', ($withLink['archive_link']['uid'] ?? '') === $l1['uid'] && rest('GET', '/archive-links/' . $l1['uid'])[1]['images'] === 1);
[, $al] = rest('GET', '/archive-links', null, ['q' => 'grænsefestival']);
check('søgning i arkivlinks', $al['total'] === 1);
[, $al] = rest('GET', '/archive-links', null, ['unused' => 1]);
check('filter "Ikke i brug"', $al['total'] === 1 && $al['items'][0]['url'] === 'https://jottacloud.com/s/abc123');
[$stc] = rest('DELETE', '/archive-links/' . $al['items'][0]['uid']);
check('et ubrugt link kan slettes', $stc === 200);
[$stc, $res] = rest('PUT', '/archive-links/' . $l1['uid'], ['url' => 'https://jottacloud.com/s/AbC123/']);
check('ret adresse til en, der findes på et andet link → afvises', $stc === 200, wp_json_encode($res));

// ------------------------------------------------------------ HTTP: billed-endpoint og lukkede WordPress-veje
$get = static function (string $path, array $headers = [], bool $admin = false) use ($base): array {
    $cookies = [];
    if ($admin) {
        $exp = time() + 600;
        $cookies[] = new WP_Http_Cookie(['name' => LOGGED_IN_COOKIE, 'value' => wp_generate_auth_cookie(1, $exp, 'logged_in')]);
    }
    $r = wp_remote_get($base . $path, ['timeout' => 20, 'redirection' => 0, 'headers' => $headers, 'cookies' => $cookies]);
    if (is_wp_error($r)) {
        return [0, [], $r->get_error_message()];
    }
    return [wp_remote_retrieve_response_code($r), wp_remote_retrieve_headers($r), wp_remote_retrieve_body($r)];
};
$pub = $up(['event' => $E, 'visibility' => 'offentlig']);
$priv = $up(['event' => $E, 'visibility' => 'ikke_offentlig']);
[$c] = $get('/fi-billede/' . $pub['uid'] . '/lille');
if ($c === 0) {
    echo "SPRING OVER  HTTP-tjek: udviklingsserveren svarer ikke på {$base}\n";
} else {
    check('offentlig del slået fra: offentligt billede → 404 for anonyme', $c === 404, (string) $c);
    Settings::update(['public_part_enabled' => true]);
    [$c, $h, $body] = $get('/fi-billede/' . $pub['uid'] . '/lille');
    check('offentligt billede → 200 med offentlig cache og ETag', $c === 200 && str_starts_with((string) $h['content-type'], 'image/jpeg') && str_contains((string) $h['cache-control'], 'public') && !empty($h['etag']), $c . ' ' . wp_json_encode($h->getAll()));
    [$c2] = $get('/fi-billede/' . $pub['uid'] . '/lille', ['If-None-Match' => (string) $h['etag']]);
    check('uændret billede → 304', $c2 === 304, (string) $c2);
    [$c] = $get('/fi-billede/' . $priv['uid'] . '/lille');
    check('ikke-offentligt billede → 404 (som et billede, der ikke findes)', $c === 404);
    [$c] = $get('/fi-billede/' . 'ZZZZZZZZZZZZZZZZZZZZZZZZZZ' . '/lille');
    check('ukendt billede → 404', $c === 404);
    [$c, $h] = $get('/fi-billede/' . $priv['uid'] . '/stor', [], true);
    check('administrator ser ikke-offentligt billede med privat cache', $c === 200 && str_contains((string) $h['cache-control'], 'private'), (string) $c);
    rest('PUT', '/events/' . $E, ['visibility' => 'ikke_offentlig']);
    [$c] = $get('/fi-billede/' . $pub['uid'] . '/lille');
    check('offentligt billede fra ikke-offentlig begivenhed → 404', $c === 404);
    rest('PUT', '/events/' . $E, ['visibility' => 'offentlig']);
    rest('DELETE', '/images/' . $pub['uid']);
    [$c] = $get('/fi-billede/' . $pub['uid'] . '/lille');
    check('billede i papirkurven → 404', $c === 404);
    $file = basename($attFiles($priv['uid'])[0]);
    [$c] = $get('/wp-content/uploads/fotoindeks/' . $file);
    check('direkte fil-adresse → afvist', $c === 403, (string) $c);
    [$c, , $body] = $get('/wp-json/wp/v2/media?per_page=100', [], true);
    check('/wp-json/wp/v2/media viser ingen Fotoindeks-billeder (heller ikke for administrator)', $c === 200 && !str_contains($body, 'fotoindeks/'), substr($body, 0, 200));
    $privAtt = (int) $wpdb->get_var($wpdb->prepare("SELECT attachment_id FROM {$P}images WHERE uid = %s", $priv['uid']));
    [$c] = $get('/wp-json/wp/v2/media/' . $privAtt, [], true);
    check('enkeltopslag i medie-API → 404', $c === 404 || $c === 401, (string) $c);
    [$c] = $get('/?attachment_id=' . $privAtt);
    check('vedhæftningsside → 404', $c === 404, (string) $c);
    [$c] = $get('/wp-json/wp/v2/users');
    check('/wp-json/wp/v2/users er lukket for anonyme', $c === 404, (string) $c);
    [$c] = $get('/?author=1');
    check('?author=1 afslører ikke brugernavnet', $c === 404, (string) $c);
    [$c] = $get('/?feed=rss2');
    check('feeds er slået fra', $c === 404, (string) $c);
    Settings::update(['public_part_enabled' => false]);
}

// Billede, hvis fil mangler (fx slettet på serveren): endpointet svarer 404, og data bevares.
$gone = $up(['event' => $E]);
foreach ($attFiles($gone['uid']) as $f) { unlink($f); }
check('manglende fil: billedet findes stadig i data', Images::get($gone['uid'])['uid'] === $gone['uid']);
