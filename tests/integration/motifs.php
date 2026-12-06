<?php
/**
 * Motiver og løse billeder (1.6.0): genrefotos, steder, natur m.m.
 * Indlæses af run.php (bruger check(), rest(), FiClient). Fiktive testdata.
 */
declare(strict_types=1);

use Fotoindeks\Access\Access;
use Fotoindeks\Domain\Images;
use Fotoindeks\Support\Settings;

global $wpdb;
$P = $wpdb->prefix . 'fi_';
$base = getenv('FI_BASE') ?: 'http://localhost:8890';
require_once __DIR__ . '/fixtures.php';
Settings::update(['public_part_enabled' => true]);

// ------------------------------------------------------------ Register
[$st, $mo] = rest('POST', '/motifs', ['name' => 'Motivtest Politibiler', 'type' => 'trafik', 'place' => 'Næstved', 'tags' => ['blålys'], 'visibility' => 'offentlig']);
check('motiv: oprettes med type, sted og emneord', $st === 201 && $mo['type'] === 'trafik' && $mo['type_name'] === 'Trafik og transport' && $mo['place'] === 'Næstved' && $mo['tags'] === ['blålys'], wp_json_encode($mo));
[$st, $mg] = rest('POST', '/motifs', ['name' => 'Motivtest Efterårsskov', 'type' => 'natur']);
rest('PUT', '/motifs/' . $mg['uid'], ['visibility' => 'godkendte']);
check('motiv: standardsynlighed bruges', $st === 201 && $mg['visibility'] === Settings::defaultVisibility());
[$st, $mi] = rest('POST', '/motifs', ['name' => 'Motivtest Hemmeligmotiv', 'type' => 'genre', 'visibility' => 'ikke_offentlig']);
[$st2] = rest('POST', '/motifs', ['name' => 'X', 'type' => 'ukendt']);
check('motiv: ukendt type afvises', $st2 === 400);
[, $list] = rest('GET', '/motifs', null, ['q' => 'blålys']);
check('motiv: findes ved søgning på emneord', ($list['items'][0]['uid'] ?? '') === $mo['uid']);
[, $lk] = rest('GET', '/lookup', null, ['type' => 'motif', 'q' => 'Politibil']);
check('motiv: kan vælges i søgefelter (lookup)', ($lk[0]['uid'] ?? '') === $mo['uid']);
[, $dup] = rest('GET', '/motifs/duplicates', null, ['name' => 'Motivtest Politibil']);
check('motiv: dubletkontrol', ($dup[0]['uid'] ?? '') === $mo['uid']);

// ------------------------------------------------------------ Billeder
$i1 = Images::create(fi_fixture('jpg', 300, 200), 'm1.jpg', ['motifs' => [$mo['uid']], 'tags' => ['regn'], 'caption' => 'Patruljevogn i regnvejr', 'location' => ['name' => 'Axeltorv', 'city' => 'Næstved'], 'date' => ['year' => 2021, 'month' => 10], 'visibility' => 'offentlig']);
$i2 = Images::create(fi_fixture('jpg', 300, 200), 'm2.jpg', ['motifs' => [$mo['uid']], 'visibility' => 'godkendte']);
$i3 = Images::create(fi_fixture('jpg', 300, 200), 'm3.jpg', ['tags' => ['solnedgang', 'havn'], 'location' => ['city' => 'Vordingborg'], 'date' => ['year' => 2019], 'visibility' => 'offentlig']);
$i4 = Images::create(fi_fixture('jpg', 300, 200), 'm4.jpg', ['motifs' => [$mg['uid']], 'visibility' => 'godkendte']);
$i5 = Images::create(fi_fixture('jpg', 300, 200), 'm5.jpg', ['motifs' => [$mi['uid']], 'visibility' => 'offentlig']);
check('billede: markeres med motiv, sted og dato uden begivenhed', $i1['motifs'][0]['uid'] === $mo['uid'] && $i1['event'] === null && str_contains((string) $i1['location'], 'Axeltorv') && $i1['date']['year'] === 2021);
[, $loose] = rest('GET', '/images', null, ['loose' => '1']);
$looseUids = array_column($loose['items'], 'uid');
check('løse billeder: kun billeder uden person, band, motiv og begivenhed', in_array($i3['uid'], $looseUids, true) && !in_array($i1['uid'], $looseUids, true));
$find = static fn(string $q): array => array_column(rest('GET', '/images', null, ['q' => $q])[1]['items'], 'uid');
check('billedsøgning: emneord, sted, billedtekst og motivnavn', in_array($i3['uid'], $find('solnedgang'), true) && in_array($i3['uid'], $find('Vordingborg'), true)
    && in_array($i1['uid'], $find('regnvejr'), true) && in_array($i1['uid'], $find('Politibiler'), true) && in_array($i1['uid'], $find('Axeltorv regn'), true) && !in_array($i3['uid'], $find('Axeltorv regn'), true));
[, $y] = rest('GET', '/images', null, ['year' => '2019', 'loose' => '1']);
check('billedsøgning: år', in_array($i3['uid'], array_column($y['items'], 'uid'), true) && !in_array($i1['uid'], array_column($y['items'], 'uid'), true));
[, $bym] = rest('GET', '/images', null, ['motif' => $mo['uid']]);
check('billeder: filter på motiv', count($bym['items']) === 2);
[$st] = rest('PUT', '/primary-image', ['kind' => 'motif', 'target' => $mo['uid'], 'image' => $i2['uid']]);
[$st2] = rest('PUT', '/primary-image', ['kind' => 'motif', 'target' => $mo['uid'], 'image' => $i3['uid']]);
[, $full] = rest('GET', '/motifs/' . $mo['uid']);
check('motiv: forsidebillede skal være markeret med motivet', $st === 200 && $st2 === 400 && $full['images']['primary'] === $i2['uid'] && count($full['images']['items']) === 2);
[, $upd] = rest('PUT', '/images/' . $i3['uid'], ['motifs' => [$mg['uid']]]);
check('billede: motiv kan tilføjes bagefter', ($upd['motifs'][0]['uid'] ?? '') === $mg['uid']);
rest('PUT', '/images/' . $i3['uid'], ['motifs' => []]);
[$st, $link] = rest('POST', '/archive-links', ['url' => 'https://www.jottacloud.com/s/motivtest-politi', 'title' => 'Motivtest Politialbum', 'visibility' => 'offentlig', 'targets' => [['type' => 'motif', 'uid' => $mo['uid']]]]);
[, $full] = rest('GET', '/motifs/' . $mo['uid']);
check('motiv: arkivlink kan knyttes til motivet', $st === 201 && ($full['archive_links'][0]['uid'] ?? '') === $link['uid']);

// ------------------------------------------------------------ Preview
$anon = new FiClient($base);
[$c, , $page] = $anon->get('/motiv/' . $mo['slug'] . '/');
check('preview: offentligt motiv med offentlige billeder', $c === 200 && str_contains($page, 'Motivtest Politibiler') && str_contains($page, $i1['uid']) && !str_contains($page, $i2['uid']) && str_contains($page, 'Motivtest Politialbum'), (string) $c);
[$c, , $lp] = $anon->get('/motiver/');
check('preview: motivlisten og menupunktet Motiver', $c === 200 && str_contains($lp, 'Motivtest Politibiler') && !str_contains($lp, 'Efterårsskov') && !str_contains($lp, 'Hemmeligmotiv') && str_contains($lp, 'href="' . home_url('/motiver/') . '"'));
[$c, $h] = $anon->get('/motiv/' . $mg['slug'] . '/');
check('preview: motiv kun for godkendte sender til login', $c === 302 && str_contains($h['location'] ?? '', '/login/'), (string) $c);
[$c] = $anon->get('/motiv/' . $mi['slug'] . '/');
[$c2] = $anon->get('/fi-billede/' . $i5['uid'] . '/lille');
check('preview: ikke-offentligt motiv giver 404 – også selvom billedet er offentligt', $c === 404 && $c2 === 200, "{$c}/{$c2}");
[, , $sp] = $anon->get('/soeg/?q=Politibiler');
check('preview: søgning finder motivet', str_contains($sp, 'Motivtest Politibiler'));
[$c, $api] = $anon->json('/wp-json/fotoindeks/v1/preview/motif/' . $mo['slug']);
check('preview-API: motivet med tal og år', $c === 200 && ($api['counts']['images'] ?? 0) === 1 && ($api['counts']['first_year'] ?? 0) === 2021 && !isset($api['notes_internal']));

// Gruppe: et delt motiv låser motivets "Kun godkendte" billeder op – intet andet.
[, $g] = rest('POST', '/groups', ['name' => 'Motivtest gruppe', 'password' => 'motiv-gruppe-kode-1']);
rest('PUT', "/shares/motif/{$mg['uid']}", ['groups' => [$g['uid']]]);
$wpdb->query("DELETE FROM {$P}login_attempts");
$grp = new FiClient($base);
[, , $lpage] = $grp->get('/login/');
preg_match('/name="_fi" value="([^"]+)"/', $lpage, $n);
$grp->req('POST', '/login/', ['_fi' => $n[1] ?? '', 'til' => '/', 'adgangskode' => 'motiv-gruppe-kode-1']);
[$c, , $gp] = $grp->get('/motiv/' . $mg['slug'] . '/');
[$c2] = $grp->get('/fi-billede/' . $i4['uid'] . '/lille');
[$c3] = $grp->get('/fi-billede/' . $i2['uid'] . '/lille');
check('gruppe: delt motiv og dets billeder ses, ikke-delte billeder ikke', $c === 200 && str_contains($gp, $i4['uid']) && $c2 === 200 && $c3 === 404, "{$c}/{$c2}/{$c3}");
rest('DELETE', '/groups/' . $g['uid']);

// ------------------------------------------------------------ Papirkurv
rest('DELETE', '/motifs/' . $mg['uid']);
[, $t] = rest('GET', '/trash');
check('papirkurv: motivet ligger i papirkurven', in_array($mg['uid'], array_column($t['items'], 'uid'), true));
[$st] = rest('DELETE', '/trash/motifs/' . $mg['uid']);
$still = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$P}images WHERE uid = %s AND deleted_at IS NULL", $i4['uid']));
$marks = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$P}image_motifs x JOIN {$P}images i ON i.id = x.image_id WHERE i.uid = %s", $i4['uid']));
check('papirkurv: motiv slettes endeligt, billederne bevares uden markering', $st === 200 && $still === 1 && $marks === 0, "{$st}/{$still}/{$marks}");

// ------------------------------------------------------------ Oprydning
foreach ([$i1, $i2, $i3, $i4, $i5] as $i) {
    rest('DELETE', '/images/' . $i['uid']);
}
foreach ([$mo, $mi] as $m) {
    rest('DELETE', '/motifs/' . $m['uid']);
}
\Fotoindeks\Domain\Trash::empty();
rest('DELETE', '/archive-links/' . $link['uid']);
$wpdb->query("DELETE FROM {$P}login_attempts");
