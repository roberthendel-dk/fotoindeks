<?php
/**
 * Fase 6: oversigter, masseredigering, import, eksport, dubletter, statistik, papirkurv, datakvalitet og backup.
 * Acceptkriterier 21–25 og 34 (masseredigering, import, eksport, dubletsammenlægning, backup/gendannelse, data bevares).
 * Indlæses af run.php (check(), rest()) som administrator.
 */
declare(strict_types=1);

use Fotoindeks\Domain\Backup;
use Fotoindeks\Domain\Overview;
use Fotoindeks\Domain\Transfer;
use Fotoindeks\Tools\Maintenance;

global $wpdb;
$P = $wpdb->prefix . 'fi_';
Overview::reset();

// ------------------------------------------------------------ Oversigter
[$st, $m] = rest('GET', '/overviews/meta');
check('oversigter: fem typer med dimensioner', $st === 200 && count($m['types']) === 5 && count($m['types'][0]['dims']) > 15);
[$st, $o] = rest('GET', '/overviews', null, ['type' => 'persons', 'g' => 'hovedkategori']);
$distinct = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$P}persons WHERE deleted_at IS NULL");
check('gruppering: totalen tæller hver person én gang', $st === 200 && $o['total'] === $distinct, $o['total'] . ' / ' . $distinct);
check('gruppering: grupper har antal, og personer uden værdi samles sidst', $o['groups'] !== [] && array_sum(array_column($o['groups'], 'count')) >= $o['total'] && end($o['groups'])['key'] === '__ingen__' || !in_array('__ingen__', array_column($o['groups'], 'key'), true));
$multi = array_filter($o['items'], static fn(array $i): bool => !empty($i['also']));
check('felter med flere værdier: posten vises under hver værdi med "også under"', $o['entries'] >= $o['total'] && ($o['entries'] === $o['total'] || $multi !== []));
[, $a] = rest('GET', '/overviews', null, ['type' => 'persons', 's1' => 'navn:desc']);
[, $b] = rest('GET', '/overviews', null, ['type' => 'persons', 's1' => 'navn:asc']);
check('sortering: retning vendes', $a['items'][0]['name'] === end($b['items'])['name'] || $a['items'][0]['name'] !== $b['items'][0]['name']);
[, $y] = rest('GET', '/overviews', null, ['type' => 'events', 'f' => ['aar' => '2000..2100']]);
[, $all] = rest('GET', '/overviews', null, ['type' => 'events']);
[, $none] = rest('GET', '/overviews', null, ['type' => 'events', 'f' => ['aar' => '1900..1901']]);
check('filter med interval', $none['total'] === 0 && $y['total'] <= $all['total'] && $y['total'] > 0);
[, $vals] = rest('GET', '/overviews/values', null, ['type' => 'persons', 'dim' => 'synlighed']);
check('filterværdier har antal', array_sum(array_column($vals, 'count')) === $distinct);
$vis = $vals[0]['key'];
[, $f1] = rest('GET', '/overviews', null, ['type' => 'persons', 'f' => ['synlighed' => $vis]]);
check('filter på én værdi', $f1['total'] === $vals[0]['count']);
[$st, $sv] = rest('POST', '/views', ['name' => 'Personer efter kategori', 'type' => 'persons', 'query' => 'type=persons&g=hovedkategori&s1=seneste:desc']);
[, $m2] = rest('GET', '/overviews/meta');
check('gemt visning gemmes og vises', $st === 201 && in_array('Personer efter kategori', array_column($m2['views'], 'name'), true));
[$st] = rest('POST', '/views', ['name' => 'Ondsindet', 'type' => 'persons', 'query' => 'x=<script>']);
check('gemt visning afviser farlige tegn', $st === 400);
[$st] = rest('DELETE', '/views/' . $sv['uid']);
check('gemt visning kan slettes', $st === 200 && (int) $wpdb->get_var("SELECT COUNT(*) FROM {$P}saved_views") === 0);

// ------------------------------------------------------------ 21. Masseredigering
$t0 = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$P}audit_log");
$pubEvents = $wpdb->get_col("SELECT uid FROM {$P}events WHERE deleted_at IS NULL AND visibility = 'offentlig'");
[$st, $pv] = rest('POST', '/bulk/preview', ['type' => 'events', 'uids' => $pubEvents, 'ops' => ['visibility' => 'ikke_offentlig']]);
$after = $wpdb->get_col("SELECT uid FROM {$P}events WHERE deleted_at IS NULL AND visibility = 'offentlig'");
check('21 masseredigering: forhåndsvisning ændrer intet', $st === 200 && $after == $pubEvents && (int) $wpdb->get_var("SELECT COUNT(*) FROM {$P}audit_log") === $t0, (string) $st);
check('21 masseredigering: forhåndsvisning viser konsekvenser udefra', $pv['changed'] === count($pubEvents) && count(array_filter($pv['effects'], static fn(array $e): bool => $e['kind'] === 'warn')) > 0, json_encode($pv['effects']));
$someone = $wpdb->get_row("SELECT uid, display_name FROM {$P}persons WHERE deleted_at IS NULL AND visibility = 'offentlig' AND pub_event_count > 0 LIMIT 1", ARRAY_A);
if ($someone) {
    $names = array_merge(...array_map(static fn(array $e): array => $e['names'], $pv['effects']));
    check('21 masseredigering: berørte personer nævnes', (bool) array_filter($names, static fn(string $n): bool => str_starts_with($n, $someone['display_name'])));
}
$pids = $wpdb->get_col("SELECT uid FROM {$P}persons WHERE deleted_at IS NULL ORDER BY id LIMIT 4");
[$st, $run] = rest('POST', '/bulk', ['type' => 'persons', 'uids' => $pids, 'ops' => ['tags_add' => ['Fase6-tag'], 'categories_add' => [catUid('Musikere')]]]);
$tagged = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$P}person_tags x JOIN {$P}tags t ON t.id = x.tag_id WHERE t.name = 'Fase6-tag'");
check('21 masseredigering: tags og kategorier tilføjes alle valgte', $st === 200 && $tagged === 4 && $run['selected'] === 4, (string) $tagged);
[, $run2] = rest('POST', '/bulk', ['type' => 'persons', 'uids' => $pids, 'ops' => ['tags_add' => ['Fase6-tag']]]);
check('21 masseredigering: uændrede rækker tælles som uændrede', $run2['changed'] === 0 && $run2['unchanged'] === 4);
[, $run3] = rest('POST', '/bulk', ['type' => 'persons', 'query' => ['q' => '', 'f' => ['tag' => 'Fase6-tag']], 'ops' => ['tags_remove' => ['Fase6-tag']]]);
check('21 masseredigering: "alle filtrerede" virker via filteret', $run3['changed'] === 4 && (int) $wpdb->get_var("SELECT COUNT(*) FROM {$P}person_tags x JOIN {$P}tags t ON t.id = x.tag_id WHERE t.name = 'Fase6-tag'") === 0);
[$st] = rest('POST', '/bulk', ['type' => 'persons', 'uids' => $pids, 'ops' => []]);
check('21 masseredigering: kræver mindst én ændring', $st === 400);
[$st] = rest('POST', '/bulk', ['type' => 'persons', 'uids' => $pids, 'ops' => ['visibility' => 'alle']]);
check('21 masseredigering: ugyldig synlighed afvises', $st === 400);
check('21 masseredigering: logges', (int) $wpdb->get_var("SELECT COUNT(*) FROM {$P}audit_log WHERE action = 'masseret'") === 3);

// ------------------------------------------------------------ 22. Import
$csv = "Navn;Profession;Nationalitet;Kategori;Synlighed\r\nFase Seks Testperson;Fotomodel;Danmark;Musikere;Offentlig\r\nAnden Importperson;;SE;Ukendtkategori;\r\n;;;;\r\n";
check('22 import: CSV-skabelon har overskrifter med semikolon og BOM', str_starts_with(Transfer::template('persons')['body'], "\xEF\xBB\xBFNavn;"));
$existing = $wpdb->get_row("SELECT uid, display_name, profession FROM {$P}persons WHERE deleted_at IS NULL AND profession IS NOT NULL LIMIT 1", ARRAY_A);
$rows = [['Fase Seks Testperson', 'Fotomodel', 'Danmark', 'Musikere', 'Offentlig'], ['Anden Importperson', '', 'SE', 'Ukendtkategori', ''], [$existing['display_name'], 'Ny profession', '', '', ''], ['Fase Seks Testperson', '', '', '', ''], ['', 'x', '', '', ''], ['Dårlig Synlighed', '', '', '', 'måske']];
$map = ['display_name' => 0, 'profession' => 1, 'nationalities' => 2, 'categories' => 3, 'visibility' => 4];
[$st, $pr] = rest('POST', '/import/preview', ['type' => 'persons', 'map' => $map, 'rows' => $rows]);
$act = array_column($pr['rows'], 'action');
check('22 import: forhåndsvisning skelner ny, findes, dublet i filen og fejl', $st === 200 && $act === ['ny', 'ny', 'match', 'dublet_i_fil', 'fejl', 'fejl'], implode(',', $act));
check('22 import: landenavn oversættes, ukendt kategori giver advarsel', in_array('Ukendt kategori springes over: Ukendtkategori', $pr['rows'][1]['warnings'], true));
check('22 import: konflikt med eksisterende værdi vises', ($pr['rows'][2]['conflicts'][0]['current'] ?? '') === $existing['profession']);
[$st] = rest('POST', '/import/preview', ['type' => 'persons', 'map' => $map, 'rows' => array_fill(0, 201, ['x'])]);
check('22 import: højst 200 rækker pr. bid', $st === 400);
[$st] = rest('POST', '/import/preview', ['type' => 'persons', 'map' => ['profession' => 1], 'rows' => $rows]);
check('22 import: kræver en navnekolonne', $st === 400);
$before = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$P}persons");
[$st, $imp] = rest('POST', '/import', ['type' => 'persons', 'filename' => 'fase6.csv', 'rows_total' => count($rows), 'map' => $map]);
[$st2, $res] = rest('POST', "/import/{$imp['uid']}/rows", ['type' => 'persons', 'map' => $map, 'rows' => $rows, 'offset' => 0, 'decisions' => []]);
check('22 import: nye oprettes, eksisterende springes over uden valg', $st2 === 200 && $res['created'] === 2 && $res['updated'] === 0 && (int) $wpdb->get_var("SELECT COUNT(*) FROM {$P}persons") === $before + 2, json_encode($res));
check('22 import: ingen automatisk overskrivning', $wpdb->get_var($wpdb->prepare("SELECT profession FROM {$P}persons WHERE uid = %s", $existing['uid'])) === $existing['profession']);
$new = $wpdb->get_row("SELECT * FROM {$P}persons WHERE display_name = 'Fase Seks Testperson'", ARRAY_A);
check('22 import: felter, lister og synlighed gemmes', $new && $new['profession'] === 'Fotomodel' && $new['visibility'] === 'offentlig'
    && $wpdb->get_var($wpdb->prepare("SELECT country_code FROM {$P}person_nationalities WHERE person_id = %d", $new['id'])) === 'DK'
    && (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$P}person_categories WHERE person_id = %d", $new['id'])) === 1);
[, $res2] = rest('POST', "/import/{$imp['uid']}/rows", ['type' => 'persons', 'map' => $map, 'rows' => [$rows[2]], 'offset' => 2, 'decisions' => ['2' => 'overskriv']]);
check('22 import: "overskriv" kun når den er valgt for rækken', $res2['updated'] === 1 && $wpdb->get_var($wpdb->prepare("SELECT profession FROM {$P}persons WHERE uid = %s", $existing['uid'])) === 'Ny profession');
[, $fin] = rest('POST', "/import/{$imp['uid']}/finish", []);
check('22 import: historik med tal og fejl', $fin['status'] === 'faerdig' && $fin['created'] === 2 && $fin['updated'] === 1 && count($fin['errors']) === 2);
[$st] = rest('POST', "/import/{$imp['uid']}/rows", ['type' => 'persons', 'map' => $map, 'rows' => $rows, 'offset' => 0]);
check('22 import: afsluttet import kan ikke fortsættes', $st === 404);
$ev = Transfer::preview(['type' => 'events', 'map' => ['name' => 0, 'start' => 1, 'location' => 2, 'city' => 3], 'rows' => [['Importkoncert', '21.06.2024', 'Pumpehuset', 'København'], ['Forkert dato', '2024-13-01', '', '']]]);
check('22 import: begivenheder med danske datoer; ugyldig dato afvises', $ev['rows'][0]['action'] === 'ny' && $ev['rows'][1]['action'] === 'fejl');
check('22 import: datoformater', Transfer::parseDate('2024') === [2024, null, null] && Transfer::parseDate('2024-06') === [2024, 6, null] && Transfer::parseDate('1.6.2024') === [2024, 6, 1] && Transfer::parseDate('45474') === [2024, 7, 1] && Transfer::parseDate('31-02-2024') === null);

// ------------------------------------------------------------ 23. Eksport
$x = Transfer::export('persons', 'xlsx');
$tmp = tempnam(sys_get_temp_dir(), 'fit');
file_put_contents($tmp, $x['body']);
$zip = new ZipArchive();
$opened = $zip->open($tmp) === true;
$sheet = $opened ? (string) $zip->getFromName('xl/worksheets/sheet1.xml') : '';
check('23 eksport: gyldig Excel-fil med alle personer', $opened && substr_count($sheet, '<row ') === $distinct + 2 + 1, (string) substr_count($sheet, '<row '));
check('23 eksport: Excel indeholder uid og danske tegn', str_contains($sheet, $existing['uid']) && str_contains($sheet, 'Fødselsår'));
$zip->close();
unlink($tmp);
$wpdb->update("{$P}persons", ['notes_internal' => '=HYPERLINK("http://x")'], ['uid' => $existing['uid']]);
$c = Transfer::export('persons', 'csv')['body'];
check('23 eksport: CSV med BOM og semikolon; formler neutraliseres', str_starts_with($c, "\xEF\xBB\xBFuid;Navn;") && str_contains($c, "'=HYPERLINK") && !str_contains($c, ';=HYPERLINK'));
$j = json_decode(Transfer::export('events', 'json')['body'], true);
check('23 eksport: JSON med feltnavne', is_array($j) && isset($j[0]['uid'], $j[0]['Navn']));
$filtered = Transfer::table('persons', ['f' => ['synlighed' => 'offentlig']]);
check('23 eksport: kun de filtrerede rækker', count($filtered['rows']) === (int) $wpdb->get_var("SELECT COUNT(*) FROM {$P}persons WHERE deleted_at IS NULL AND visibility = 'offentlig'"));
foreach (['persons', 'bands', 'organizations', 'events', 'images'] as $t) {
    $tb = Transfer::table($t);
    check("23 eksport: {$t} har lige mange kolonner i alle rækker", array_unique(array_map('count', $tb['rows'])) === [] || array_unique(array_map('count', $tb['rows'])) === [count($tb['headers'])]);
}

// ------------------------------------------------------------ 24. Dubletter og sammenlægning
[, $p1] = rest('POST', '/persons', ['display_name' => 'Kasper Dubletsen', 'profession' => 'Trommeslager', 'categories' => [catUid('Musikere')]]);
[, $p2] = rest('POST', '/persons', ['display_name' => 'Kasper Dubletson', 'artist_name' => 'KD', 'profession' => 'Slagtøj', 'nationalities' => ['DK'], 'notes_internal' => 'Importeret dublet']);
$evId = (int) $wpdb->get_var("SELECT id FROM {$P}events WHERE deleted_at IS NULL ORDER BY id LIMIT 1");
$evUid = (string) $wpdb->get_var("SELECT uid FROM {$P}events WHERE id = {$evId}");
rest('POST', "/events/{$evUid}/persons", ['person' => $p2['uid'], 'participation' => 'individuel', 'visibility' => 'offentlig']);
rest('POST', "/events/{$evUid}/persons", ['person' => $p1['uid'], 'participation' => 'relateret', 'visibility' => 'offentlig']);
[$st, $scan] = rest('GET', '/duplicates/persons');
$pair = array_values(array_filter($scan['pairs'], static fn(array $x): bool => in_array($p1['uid'], [$x['a']['uid'], $x['b']['uid']], true) && in_array($p2['uid'], [$x['a']['uid'], $x['b']['uid']], true)));
check('24 dubletter: lignende navne findes', $st === 200 && count($pair) === 1, (string) count($pair));
[$st, $mp] = rest('POST', '/merge/persons/preview', ['target' => $p1['uid'], 'source' => $p2['uid']]);
check('24 sammenlægning: forhåndsvisning ændrer intet', $st === 200 && !empty($mp['preview']) && $wpdb->get_var($wpdb->prepare("SELECT deleted_at FROM {$P}persons WHERE uid = %s", $p2['uid'])) === null);
check('24 sammenlægning: forskelle vises', in_array('profession', array_column($mp['conflicts'], 'field'), true));
[$st, $mr] = rest('POST', '/merge/persons', ['target' => $p1['uid'], 'source' => $p2['uid']]);
$t = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$P}persons WHERE uid = %s", $p1['uid']), ARRAY_A);
$s = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$P}persons WHERE uid = %s", $p2['uid']), ARRAY_A);
check('24 sammenlægning: kilden i papirkurven med merged_into', $st === 200 && $s['deleted_at'] !== null && (int) $s['merged_into'] === (int) $t['id']);
check('24 sammenlægning: tomme felter udfyldes, eksisterende bevares', $t['artist_name'] === 'KD' && $t['profession'] === 'Trommeslager' && str_contains((string) $t['notes_internal'], 'Importeret dublet'));
check('24 sammenlægning: navnet bliver alias, nationalitet flyttes', (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$P}person_aliases WHERE person_id = %d AND alias = 'Kasper Dubletson'", $t['id'])) === 1
    && $wpdb->get_var($wpdb->prepare("SELECT country_code FROM {$P}person_nationalities WHERE person_id = %d", $t['id'])) === 'DK');
check('24 sammenlægning: fælles begivenhed beholder den stærkeste deltagelse', $wpdb->get_var($wpdb->prepare("SELECT participation FROM {$P}event_persons WHERE event_id = %d AND person_id = %d", $evId, $t['id'])) === 'individuel'
    && (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$P}event_persons WHERE person_id = %d", $s['id'])) === 0);
check('24 sammenlægning: status genberegnes', $t['status_cached'] === 'individuel');
check('24 sammenlægning: logges', (int) $wpdb->get_var("SELECT COUNT(*) FROM {$P}audit_log WHERE action = 'saml'") === 1);
[$st] = rest('POST', '/merge/persons', ['target' => $p1['uid'], 'source' => $p1['uid']]);
check('24 sammenlægning: samme post afvises', $st === 400);
[, $p3] = rest('POST', '/persons', ['display_name' => 'Kasper Dubletsens']);
[, $scan2] = rest('GET', '/duplicates/persons');
$n1 = count($scan2['pairs']);
rest('POST', '/duplicates/persons/ignore', ['a' => $p1['uid'], 'b' => $p3['uid']]);
[, $scan3] = rest('GET', '/duplicates/persons');
check('24 dubletter: "ikke dubletter" skjuler parret', count($scan3['pairs']) === $n1 - 1 && $scan3['ignored'] === 1);

// ------------------------------------------------------------ Statistik
[$st, $stats] = rest('GET', '/stats');
$tt = $stats['totals'];
check('statistik: registrerede ≥ fotograferede ≥ individuelt', $st === 200 && $tt['persons_registered'] >= $tt['persons_photographed'] && $tt['persons_photographed'] >= $tt['persons_individual']);
check('statistik: registrerede tæller hver person én gang', $tt['persons_registered'] === (int) $wpdb->get_var("SELECT COUNT(*) FROM {$P}persons WHERE deleted_at IS NULL"));
check('statistik: deltagelser ≥ unikke personer pr. år', array_reduce($stats['years'], static fn(bool $ok, array $y): bool => $ok && $y['participations'] >= $y['persons'], true));
check('statistik: kategorier tæller fotograferede ≤ registrerede', array_reduce($stats['categories'], static fn(bool $ok, array $c): bool => $ok && $c['photographed'] <= $c['registered'], true));
check('statistik: personer med + uden billeder = registrerede', $tt['persons_with_images'] + $tt['persons_without_images'] === $tt['persons_registered']);
[, $sf] = rest('GET', '/stats', null, ['from' => '1900', 'to' => '1901']);
check('statistik: periodefilter', $sf['event_filtered'] && $sf['totals']['events'] === 0 && $sf['totals']['persons_photographed'] === 0);
[, $sc] = rest('GET', '/stats', null, ['category' => catUid('Musik')]);
check('statistik: kategorifilter', $sc['totals']['persons_registered'] < $tt['persons_registered'] && $sc['totals']['persons_registered'] > 0);
[$st] = rest('GET', '/stats', null, ['band' => '01ARZ3NDEKTSV4RRFFQ69G5FAV']);
check('statistik: ukendt band afvises', $st === 404);

// ------------------------------------------------------------ Papirkurv
[, $tr] = rest('GET', '/trash');
check('papirkurv: sammenlagt post vises med henvisning', (bool) array_filter($tr['items'], static fn(array $i): bool => $i['uid'] === $p2['uid'] && ($i['merged_into']['uid'] ?? '') === $p1['uid']));
[, $p4] = rest('POST', '/persons', ['display_name' => 'Slettes Endeligt']);
rest('POST', "/events/{$evUid}/persons", ['person' => $p4['uid'], 'participation' => 'individuel']);
rest('DELETE', '/persons/' . $p4['uid']);
[$st] = rest('POST', '/trash/persons/' . $p4['uid'] . '/restore');
check('papirkurv: gendannelse', $st === 200 && $wpdb->get_var($wpdb->prepare("SELECT deleted_at FROM {$P}persons WHERE uid = %s", $p4['uid'])) === null);
rest('DELETE', '/persons/' . $p4['uid']);
[$st] = rest('DELETE', '/trash/persons/' . $p4['uid']);
check('papirkurv: endelig sletning fjerner personen og dens koblinger, men ikke begivenheden', $st === 200 && $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$P}persons WHERE uid = %s", $p4['uid'])) === '0'
    && $wpdb->get_var("SELECT deleted_at FROM {$P}events WHERE id = {$evId}") === null && (int) $wpdb->get_var("SELECT COUNT(*) FROM {$P}event_persons ep LEFT JOIN {$P}persons p ON p.id = ep.person_id WHERE p.id IS NULL") === 0);
$imgEvent = $wpdb->get_var("SELECT e.uid FROM {$P}events e WHERE EXISTS (SELECT 1 FROM {$P}images i WHERE i.event_id = e.id) LIMIT 1");
if ($imgEvent) {
    rest('DELETE', '/events/' . $imgEvent);
    [$st, $err] = rest('DELETE', '/trash/events/' . $imgEvent);
    check('papirkurv: begivenhed med billeder kan ikke slettes endeligt', $st === 409 && str_contains((string) $err['message'], 'billede'));
    rest('POST', '/trash/events/' . $imgEvent . '/restore');
}
[$st] = rest('DELETE', '/trash/persons/' . $p1['uid']);
check('papirkurv: kun poster i papirkurven kan slettes endeligt', $st === 404);

// ------------------------------------------------------------ Datakvalitet og oprydning
[$st, $q] = rest('GET', '/quality');
$keys = array_column($q['checks'], 'count', 'key');
check('datakvalitet: rapport med tjek og antal', $st === 200 && count($q['checks']) >= 15 && isset($keys['persons_no_category'], $keys['events_no_participants'], $keys['duplicates_persons']));
check('datakvalitet: person uden kategori fundes', $keys['persons_no_category'] >= 1);
$wpdb->insert("{$P}audit_log", ['action' => 'gammel', 'summary' => 'meget gammel', 'created_at' => gmdate('Y-m-d H:i:s', strtotime('-25 months'))]);
$wpdb->insert("{$P}audit_log", ['action' => 'nyere', 'summary' => 'nyere', 'created_at' => gmdate('Y-m-d H:i:s', strtotime('-23 months'))]);
$mr2 = Maintenance::run();
check('oprydning: revisionslog ældre end 24 måneder slettes, nyere bevares', $mr2['audit_log'] === 1 && (int) $wpdb->get_var("SELECT COUNT(*) FROM {$P}audit_log WHERE action = 'nyere'") === 1);
check('oprydning: planlagt dagligt', (bool) wp_next_scheduled(Maintenance::HOOK));

// ------------------------------------------------------------ 25 og 34. Backup og gendannelse
// Et primært billede peger frem på images-tabellen; det skal også kunne gendannes.
$imgId = (int) $wpdb->get_var("SELECT id FROM {$P}images WHERE deleted_at IS NULL ORDER BY id LIMIT 1");
$wpdb->update("{$P}persons", ['primary_image_id' => $imgId], ['uid' => $p1['uid']]);
$data = Backup::data();
check('25 backup: alle tabeller undtagen sessioner, loginforsøg og søgeindeks', !isset($data['tables']['preview_sessions']) && !isset($data['tables']['search_index']) && isset($data['tables']['persons'], $data['tables']['saved_views']));
check('25 backup: ingen invitationstokens eller adgangskode', !str_contains((string) wp_json_encode($data), (string) get_option('fotoindeks_access_password_hash', 'xx-ingen')) && array_filter(array_column($data['tables']['preview_invitations'], 'token_hash')) === []);
$snapshot = [];
foreach (['persons', 'events', 'event_persons', 'band_memberships', 'images', 'archive_link_targets'] as $tb) {
    $snapshot[$tb] = $wpdb->get_results("SELECT * FROM {$P}{$tb} ORDER BY 1, 2", ARRAY_A);
}
$json = json_decode(Backup::json()['body'], true);
rest('POST', '/persons', ['display_name' => 'Efter Backup']);
$wpdb->query("DELETE FROM {$P}event_persons");
[$st, $ins] = rest('POST', '/backup/inspect', ['data' => $json]);
check('25 backup: inspektion viser tabeller og tal', $st === 200 && (bool) array_filter($ins['tables'], static fn(array $t): bool => $t['table'] === 'event_persons' && $t['now'] === 0 && $t['backup'] > 0));
[$st] = rest('POST', '/backup/restore', ['data' => $json]);
check('25 gendannelse: kræver bekræftelse', $st === 400);
[$st] = rest('POST', '/backup/inspect', ['data' => ['format' => 'noget-andet']]);
check('25 gendannelse: forkert filformat afvises', $st === 400);
$bad = $json;
$bad['schema'] = 1;
[$st] = rest('POST', '/backup/inspect', ['data' => $bad]);
check('25 gendannelse: anden databaseversion afvises', $st === 400);
[$st, $rr] = rest('POST', '/backup/restore', ['data' => $json, 'confirm' => 'GENDAN']);
check('25 gendannelse: gennemføres med sikkerhedskopi', $st === 200 && is_file(\Fotoindeks\Media\Storage::dir() . '/backups/' . $rr['safety_copy']));
$same = true;
foreach ($snapshot as $tb => $rowsBefore) {
    $now = $wpdb->get_results("SELECT * FROM {$P}{$tb} ORDER BY 1, 2", ARRAY_A);
    if ($tb === 'persons') {
        // tal genberegnes; sammenlign uid, navne og relationer
        $rowsBefore = array_map(static fn(array $r): array => [$r['uid'], $r['display_name'], $r['visibility']], $rowsBefore);
        $now = array_map(static fn(array $r): array => [$r['uid'], $r['display_name'], $r['visibility']], $now);
    }
    if ($rowsBefore != $now) {
        $same = false;
        echo "      forskel i {$tb}\n";
    }
}
check('25/34 gendannelse: uid\'er, relationer og billeder er identiske', $same);
check('25 gendannelse: primært billede bevares', (int) $wpdb->get_var($wpdb->prepare("SELECT primary_image_id FROM {$P}persons WHERE uid = %s", $p1['uid'])) === $imgId);
check('25/34 gendannelse: posten oprettet efter backup er væk', (int) $wpdb->get_var("SELECT COUNT(*) FROM {$P}persons WHERE display_name = 'Efter Backup'") === 0);
check('25 gendannelse: søgeindeks bygget op igen', (int) $wpdb->get_var("SELECT COUNT(*) FROM {$P}search_index") > 0 && rest('GET', '/search', null, ['q' => 'Ida'])[0] === 200);
check('25 gendannelse: gamle invitationer kan ikke bruges', (int) $wpdb->get_var("SELECT COUNT(*) FROM {$P}preview_invitations WHERE revoked_at IS NULL") === 0);
check('25 gendannelse: logges', (int) $wpdb->get_var("SELECT COUNT(*) FROM {$P}audit_log WHERE action = 'gendan_backup'") === 1);
$z = Backup::zipWithImages();
$zip = new ZipArchive();
$zip->open($z['path']);
$imgCount = count(array_filter($wpdb->get_col("SELECT attachment_id FROM {$P}images"), static fn($a): bool => is_file((string) get_attached_file((int) $a))));
$inZip = 0;
for ($i = 0; $i < $zip->numFiles; $i++) {
    $inZip += str_starts_with((string) $zip->getNameIndex($i), 'billeder/') ? 1 : 0;
}
check('25 backup med billeder: ZIP med backup.json og alle billedfiler', $zip->locateName('backup.json') !== false && $inZip === $imgCount, "{$inZip}/{$imgCount}");
$zip->close();
unlink($z['path']);

// Adgang: værktøjerne kræver administrator.
$me = get_current_user_id();
wp_set_current_user(0);
$denied = 0;
foreach ([['GET', '/overviews'], ['GET', '/stats'], ['GET', '/trash'], ['POST', '/bulk/preview'], ['POST', '/backup/inspect'], ['GET', '/quality'], ['GET', '/duplicates/persons']] as [$mth, $route]) {
    $denied += rest($mth, $route, $mth === 'POST' ? [] : null)[0] === 401 ? 1 : 0;
}
check('værktøjer kræver administratorlogin', $denied === 7, (string) $denied);
wp_set_current_user($me);
