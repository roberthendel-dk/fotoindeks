<?php
/**
 * Fase 3: bands, organisationer, medlemskaber med perioder, begivenheder, serier, steder,
 * deltagelse, fotograferinger, status og tal pr. perspektiv, "Registrér koncert".
 * Indlæses af run.php (bruger check() og rest() derfra) med en Fotoindeks-administrator logget ind.
 */
declare(strict_types=1);

global $wpdb;
$P = $wpdb->prefix . 'fi_';
$person = static function (string $name, array $extra = []): string {
    [$st, $p] = rest('POST', '/persons', ['display_name' => $name] + $extra);
    return $st === 201 ? $p['uid'] : '';
};
$get = static fn(string $uid): array => rest('GET', '/persons/' . $uid)[1];

// ------------------------------------------------------------ Bands
[$st, $band] = rest('POST', '/bands', ['name' => 'Lavvande', 'genre' => 'Indiepop', 'country' => 'dk', 'founded_year' => 2016, 'aliases' => [['alias' => 'Lavvande & Co.', 'type' => 'tidligere_navn']], 'tags' => ['festival']]);
check('opret band med alias og genre', $st === 201 && $band['name'] === 'Lavvande' && $band['country'] === 'DK' && $band['aliases'][0]['type'] === 'tidligere_navn', wp_json_encode($band));
$lav = $band['uid'];
[$st] = rest('POST', '/bands', ['name' => '']);
check('band uden navn afvises', $st === 400, (string) $st);
[$st, $err] = rest('PUT', '/bands/' . $lav, ['founded_year' => 2016, 'dissolved_year' => 2010]);
check('opløst før dannet afvises', $st === 400 && str_contains($err['message'], 'opløst'), wp_json_encode($err));
[$st, $d] = rest('GET', '/bands/duplicates', null, ['name' => 'Lavande']);
check('dubletkontrol finder band med stavefejl', $st === 200 && ($d[0]['uid'] ?? '') === $lav, wp_json_encode($d));
[$st, $d] = rest('GET', '/bands/duplicates', null, ['name' => 'Lavvande & Co']);
check('dubletkontrol finder band via tidligere navn', ($d[0]['via'] ?? '') === 'alias', wp_json_encode($d));

// ------------------------------------------------------------ Medlemskaber med perioder
$jonas = $person('Jonas Brix');
$selma = $person('Selma Krogh');
$anton = $person('Anton Dahl');
[$st, $m1] = rest('POST', '/memberships/band', ['person' => $jonas, 'group' => $lav, 'detail' => 'Bas', 'start' => ['year' => 2016], 'end' => ['year' => 2018]]);
[$st2] = rest('POST', '/memberships/band', ['person' => $jonas, 'group' => $lav, 'detail' => 'Guitar', 'start' => ['year' => 2018]]);
rest('POST', '/memberships/band', ['person' => $selma, 'group' => $lav, 'detail' => 'Bas', 'start' => ['year' => 2019, 'month' => 3]]);
rest('POST', '/memberships/band', ['person' => $anton, 'group' => $lav, 'detail' => 'Trommer', 'start' => ['year' => 2016], 'end' => ['year' => 2021]]);
[, $band] = rest('GET', '/bands/' . $lav);
$jonasRows = array_values(array_filter($band['members'], static fn(array $m): bool => $m['person']['uid'] === $jonas));
check('samme person kan have flere perioder i samme band (historik bevares)', $st === 201 && $st2 === 201 && count($jonasRows) === 2, (string) count($jonasRows));
check('medlemskab med slutdato er afsluttet', count(array_filter($band['members'], static fn(array $m): bool => !$m['is_current'])) === 2);
check('nuværende medlemmer står først', $band['members'][0]['is_current'] === true && end($band['members'])['is_current'] === false);
[$st, $err] = rest('POST', '/memberships/band', ['person' => $selma, 'group' => $lav, 'start' => ['year' => 2020], 'end' => ['year' => 2019]]);
check('slutdato før startdato afvises', $st === 400, (string) $st);
[$st] = rest('PUT', '/memberships/band/' . $m1['id'], ['notes' => 'Skiftede til guitar']);
check('medlemskab kan rettes (noter)', $st === 200);
[$st] = rest('PUT', '/memberships/band/' . $m1['id'], ['start' => ['year' => 2019]]);
check('ændret startdato tjekkes mod den gemte slutdato', $st === 400, (string) $st);

[, $l] = rest('GET', '/persons', null, ['q' => 'Lavvande']);
$byUid = array_column($l['items'], 'match', 'uid');
check('personsøgning på band forklarer "Medlem af Lavvande"', ($byUid[$jonas] ?? '') === 'Medlem af Lavvande', wp_json_encode($byUid));
check('tidligere medlem forklares som tidligere', ($byUid[$anton] ?? '') === 'Tidligere medlem af Lavvande');
[, $bl] = rest('GET', '/bands', null, ['q' => 'Selma']);
check('bandsøgning på medlem forklarer "Medlem: Selma Krogh"', ($bl['items'][0]['match'] ?? '') === 'Medlem: Selma Krogh', wp_json_encode($bl['items']));
[, $bl] = rest('GET', '/bands');
check('bandlisten viser nuværende og tidligere medlemmer', $bl['items'][0]['members_current'] === 2 && $bl['items'][0]['members_former'] === 1 && $bl['letters']['L'] === 1, wp_json_encode($bl['items'][0]));
[, $j] = $get($jonas) ? [0, $get($jonas)] : [0, []];
check('personprofil viser bandmedlemskaber', count($j['bands']) === 2 && $j['bands'][0]['group']['name'] === 'Lavvande');

// ------------------------------------------------------------ Begivenheder, serier og steder
[$st, $ev] = rest('POST', '/events', ['name' => 'Nordlys Festival 2025', 'start' => ['year' => 2025, 'month' => 7, 'day' => 3], 'end' => ['year' => 2025, 'month' => 7, 'day' => 5],
    'location' => ['name' => 'Strandparken', 'city' => 'Næstved', 'country' => 'DK'], 'series' => ['name' => 'Nordlys Festival'], 'organizer' => 'Nordlys Foreningen', 'visibility' => 'offentlig']);
check('opret begivenhed med periode, sted og serie', $st === 201 && $ev['sort_date'] === '2025-07-03' && $ev['date_label'] === '3.–5. juli 2025' && $ev['location']['label'] === 'Strandparken, Næstved' && $ev['series']['name'] === 'Nordlys Festival', wp_json_encode([$ev['sort_date'] ?? null, $ev['date_label'] ?? null]));
$n25 = $ev['uid'];
[$st, $ev22] = rest('POST', '/events', ['name' => 'Nordlys Festival 2022', 'start' => ['year' => 2022, 'month' => 7], 'location' => ['name' => 'strandparken', 'city' => 'NÆSTVED'], 'series' => ['name' => 'nordlys festival'], 'visibility' => 'offentlig']);
check('samme serie og sted genbruges (uden forskel på store/små bogstaver)', $ev22['series']['uid'] === $ev['series']['uid'] && $ev22['location']['uid'] === $ev['location']['uid'] && $ev22['sort_date'] === '2022-07-00');
check('usikker dato: kun år og måned', $ev22['date_label'] === 'juli 2022');
$n22 = $ev22['uid'];
[, $sug] = rest('GET', '/events/suggest', null, ['name' => 'Nordlys Festival 2026', 'year' => 2026]);
check('serie foreslås ud fra navnet', ($sug['series']['name'] ?? '') === 'Nordlys Festival' && $sug['duplicates'] === [], wp_json_encode($sug));
[, $sug] = rest('GET', '/events/suggest', null, ['name' => 'Nordlys festival 2025', 'year' => 2025]);
check('dublet af begivenhed findes kun i samme år', count($sug['duplicates']) === 1 && $sug['duplicates'][0]['uid'] === $n25, wp_json_encode($sug['duplicates']));
[$st] = rest('POST', '/events', ['name' => 'Forkert', 'start' => ['year' => 2025, 'month' => 7], 'end' => ['year' => 2025, 'month' => 6]]);
check('slutdato før startdato afvises på begivenhed', $st === 400, (string) $st);
[$st] = rest('POST', '/events', ['name' => 'Forkert', 'start' => ['year' => 2025, 'month' => 2, 'day' => 30]]);
check('ugyldig dag afvises', $st === 400);
[$st] = rest('PUT', '/events/' . $n25, ['image_limit_mode' => 'tal', 'image_limit' => -1]);
check('negativ billedgrænse afvises', $st === 400);
[$st, $e] = rest('PUT', '/events/' . $n25, ['image_limit_mode' => 'tal', 'image_limit' => 8]);
check('billedgrænse på begivenheden gemmes', $st === 200 && $e['image_limit']['mode'] === 'tal' && $e['image_limit']['value'] === 8);
[, $e] = rest('GET', '/events/' . $n22);
check('andre år i serien vises', count($e['series_events']) === 1 && $e['series_events'][0]['uid'] === $n25);

// ------------------------------------------------------------ Deltagelse og fotograferingsstatus
[$st, $e] = rest('POST', '/events/' . $n25 . '/bands', ['band' => $lav, 'members' => [
    ['person' => $jonas, 'participation' => 'individuel'], ['person' => $selma, 'participation' => 'gruppe'], ['person' => $anton, 'participation' => 'ikke_med'],
]]);
check('band tilføjes med udvalgte medlemmer', $st === 200 && count($e['bands']) === 1 && count($e['persons']) === 2, wp_json_encode(array_column(array_column($e['persons'], 'person'), 'name')));
check('ny deltagelse er ikke-offentlig', $e['bands'][0]['visibility'] === 'ikke_offentlig' && $e['persons'][0]['effective'] === 'ikke_offentlig');
check('individuelt fotograferet', $get($jonas)['status']['value'] === 'individuel');
check('fotograferet i gruppe', $get($selma)['status']['value'] === 'gruppe');
check('at bandet deltager, gør ikke medlemmer fotograferede', $get($anton)['status']['value'] === 'relateret');
rest('POST', '/events/' . $n22 . '/bands', ['band' => $lav]);
[, $b] = rest('GET', '/bands/' . $lav);
check('bandets tal: 2 begivenheder, seneste 2025', $b['counts']['admin']['events'] === 2 && $b['counts']['admin']['last_photo'] === '2025-07-03' && $b['counts']['admin']['first_photo'] === '2022-07-00', wp_json_encode($b['counts']['admin']));
check('bandprofilen viser individuelt fotograferede medlemmer pr. begivenhed', $b['events'][0]['individual_members'] === ['Jonas Brix'], wp_json_encode($b['events'][0]));
check('Anton er stadig ikke fotograferet efter bandets 2. begivenhed', $get($anton)['status']['value'] === 'relateret');
$jj = $get($jonas);
check('personens tal: 1 begivenhed, datoer fra begivenheden', $jj['counts']['events'] === 1 && $jj['counts']['first_photo'] === '2025-07-03' && $jj['counts']['last_photo'] === '2025-07-03');
check('personprofil viser begivenheden', count($jj['events']) === 1 && $jj['events'][0]['participation'] === 'individuel' && $jj['events'][0]['event']['date_label'] === '3.–5. juli 2025');

// ------------------------------------------------------------ Synlighed pr. perspektiv (vigtigst)
check('udefra tæller intet, før deltagelsen er offentlig', $jj['perspectives']['pub']['events'] === 0 && $jj['perspectives']['pub']['status'] === 'relateret', wp_json_encode($jj['perspectives']));
[$st, $e] = rest('POST', '/events/' . $n25 . '/visibility-all', ['visibility' => 'offentlig']);
check('"følg begivenheden" sætter alle relationer', $st === 200 && $e['persons'][0]['visibility'] === 'offentlig' && $e['bands'][0]['visibility'] === 'offentlig');
$jj = $get($jonas);
check('offentlig deltagelse tæller udefra', $jj['perspectives']['pub']['events'] === 1 && $jj['perspectives']['pub']['status'] === 'individuel' && $jj['perspectives']['gk']['events'] === 1);

[, $hid] = rest('POST', '/events', ['name' => 'Privat fest', 'start' => ['year' => 2026, 'month' => 1, 'day' => 10]]);
check('ny begivenhed er ikke-offentlig', $hid['visibility'] === 'ikke_offentlig');
rest('POST', '/events/' . $hid['uid'] . '/persons', ['person' => $jonas, 'participation' => 'individuel', 'visibility' => 'offentlig']);
rest('POST', '/events/' . $hid['uid'] . '/persons', ['person' => $anton, 'participation' => 'individuel', 'visibility' => 'offentlig']);
$jj = $get($jonas);
$aa = $get($anton);
check('administrationen ser den ikke-offentlige begivenhed', $jj['counts']['events'] === 2 && $jj['counts']['last_photo'] === '2026-01-10');
check('ikke-offentlig begivenhed påvirker ikke tal eller seneste dato udefra', $jj['perspectives']['pub']['events'] === 1 && $jj['perspectives']['pub']['last_photo'] === '2025-07-03' && $jj['perspectives']['gk']['last_photo'] === '2025-07-03', wp_json_encode($jj['perspectives']));
check('ikke-offentlig begivenhed påvirker ikke status udefra', $aa['status']['value'] === 'individuel' && $aa['perspectives']['pub']['status'] === 'relateret' && $aa['perspectives']['gk']['status'] === 'relateret', wp_json_encode($aa['perspectives']));
check('cachede kolonner i databasen er korrekte', $wpdb->get_var($wpdb->prepare("SELECT CONCAT(pub_event_count, gk_event_count, event_count) FROM {$P}persons WHERE uid = %s", $anton)) === '001');
rest('PUT', '/events/' . $hid['uid'], ['visibility' => 'godkendte']);
$aa = $get($anton);
check('kun godkendte: tæller for godkendte, ikke for offentligheden', $aa['perspectives']['gk']['events'] === 1 && $aa['perspectives']['pub']['events'] === 0 && $aa['perspectives']['gk']['status'] === 'individuel');
rest('PUT', '/events/' . $hid['uid'], ['visibility' => 'ikke_offentlig']);
check('synligheden kan sættes tilbage, og tallene følger med', $get($anton)['perspectives']['gk']['events'] === 0);

rest('DELETE', '/events/' . $hid['uid']);
$aa = $get($anton);
check('begivenhed i papirkurven tæller ikke med', $aa['counts']['events'] === 0 && $aa['status']['value'] === 'relateret');
rest('POST', '/events/' . $hid['uid'] . '/restore');
check('gendannet begivenhed tæller igen', $get($anton)['counts']['events'] === 1);

// ------------------------------------------------------------ Fotograferinger
$laura = $person('Laura Bech');
[$st, $e] = rest('POST', '/events/' . $n25 . '/photoshoots', ['name' => 'Comedy-scenen', 'shoot_type' => 'reportage', 'date' => ['year' => 2025, 'month' => 7, 'day' => 5], 'persons' => [['person' => $laura, 'participation' => 'relateret']], 'bands' => [$lav]]);
check('opret fotografering med deltagere', $st === 201 && count($e['photoshoots']) === 1 && $e['photoshoots'][0]['persons'][0]['participation'] === 'relateret');
$lauraIn = array_values(array_filter($e['persons'], static fn(array $p): bool => $p['person']['uid'] === $laura));
check('deltager i fotografering tilføjes også begivenheden', count($lauraIn) === 1);
check('ikke bekræftet deltagelse giver ikke status', $get($laura)['status']['value'] === 'relateret' && $get($laura)['counts']['events'] === 0);
$shoot = $e['photoshoots'][0]['uid'];
[$st] = rest('PUT', '/photoshoots/' . $shoot, ['persons' => [['person' => $laura, 'participation' => 'individuel']]]);
rest('POST', '/events/' . $n25 . '/persons', ['person' => $laura, 'participation' => 'relateret']);
check('individuel i fotografering giver individuel status (selv om deltagelse i begivenheden er ikke bekræftet)', $st === 200 && $get($laura)['status']['value'] === 'individuel');
$lp = $get($laura);
check('profilen viser fotograferingen under begivenheden', $lp['events'][0]['photoshoots'] === ['Comedy-scenen'], wp_json_encode($lp['events']));
[$st, $e] = rest('DELETE', '/events/' . $n25 . '/persons/' . $laura);
check('fjern deltager fjerner også fra begivenhedens fotograferinger', $st === 200 && $e['photoshoots'][0]['persons'] === [] && $get($laura)['status']['value'] === 'relateret');
[$st] = rest('DELETE', '/photoshoots/' . $shoot);
[, $e] = rest('GET', '/events/' . $n25);
check('fotografering kan fjernes, deltagelse i begivenheden bevares', $st === 200 && $e['photoshoots'] === [] && count($e['bands']) === 1);

// ------------------------------------------------------------ Registrér koncert
[$st, $c] = rest('POST', '/concerts', [
    'band' => ['name' => 'Lørdagsskolen'],
    'event' => ['name' => 'Kystfestival 2024', 'start' => ['year' => 2024, 'month' => 8, 'day' => 16], 'location' => ['name' => 'Havnescenen', 'city' => 'Korsør']],
    'members' => [['name' => 'Malte Riis', 'participation' => 'individuel', 'role' => 'Trommer'], ['name' => 'Ny Bassist', 'participation' => 'ikke_med']],
    'visibility' => 'godkendte',
]);
check('Registrér koncert opretter band, begivenhed, medlemmer og deltagelse', $st === 201 && $c['created'] === ['bands' => 1, 'events' => 1, 'persons' => 2, 'memberships' => 2], wp_json_encode($c));
[, $e] = rest('GET', '/events/' . $c['event']);
check('koncertens type er Koncert, og alt har den valgte synlighed', $e['type']['name'] === 'Koncert' && $e['visibility'] === 'godkendte' && $e['bands'][0]['visibility'] === 'godkendte' && $e['persons'][0]['visibility'] === 'godkendte');
check('kun medlemmer, der var med, deltager', count($e['persons']) === 1 && $e['persons'][0]['person']['name'] === 'Malte Riis' && $e['persons'][0]['participation'] === 'individuel');
check('nyt medlem står i bandet', count($e['bands'][0]['members']) === 2);
$before = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$P}bands");
$beforeP = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$P}persons");
[$st] = rest('POST', '/concerts', ['band' => ['name' => 'Rollback Band'], 'event' => ['name' => 'Fejlkoncert', 'start' => ['year' => 2024, 'month' => 13]], 'members' => [['name' => 'Rollback Person', 'participation' => 'individuel']]]);
check('fejl i Registrér koncert: intet gemmes (én transaktion)', $st === 400 && (int) $wpdb->get_var("SELECT COUNT(*) FROM {$P}bands") === $before && (int) $wpdb->get_var("SELECT COUNT(*) FROM {$P}persons") === $beforeP, (string) $st);
[$st] = rest('POST', '/concerts', ['band' => ['uid' => $lav], 'event' => ['uid' => $n22], 'members' => [['person' => $anton, 'participation' => 'gruppe']]]);
check('Registrér koncert med eksisterende band og begivenhed', $st === 201 && $get($anton)['status']['value'] === 'individuel');

// ------------------------------------------------------------ Organisationer
$types = rest('GET', '/meta')[1]['organization_types'];
[$st, $org] = rest('POST', '/organizations', ['name' => 'Næstved Boldklub', 'type' => $types[0]['id'], 'city' => 'Næstved', 'aliases' => ['NB']]);
check('opret organisation med type og alias', $st === 201 && $org['type']['id'] === $types[0]['id'] && $org['aliases'] === ['NB'], wp_json_encode($org));
[$st] = rest('POST', '/organizations', ['name' => 'X', 'type' => 99999]);
check('ukendt organisationstype afvises', $st === 400);
rest('POST', '/memberships/organization', ['person' => $selma, 'group' => $org['uid'], 'role' => 'Spiller', 'detail' => 'Anfører', 'start' => ['year' => 2020]]);
[, $o] = rest('GET', '/organizations/' . $org['uid']);
check('tilknytning med rolle og titel', $o['members'][0]['role'] === 'Spiller' && $o['members'][0]['detail'] === 'Anfører');
[, $l] = rest('GET', '/persons', null, ['q' => 'Næstved Boldklub']);
check('personsøgning forklarer "Tilknyttet Næstved Boldklub"', ($l['items'][0]['match'] ?? '') === 'Tilknyttet Næstved Boldklub', wp_json_encode($l['items']));
[$st, $e] = rest('POST', '/events/' . $n25 . '/organizations', ['organization' => $org['uid'], 'visibility' => 'offentlig']);
check('organisation deltager i begivenhed; effektiv synlighed følger den ikke-offentlige organisation', $st === 200 && $e['organizations'][0]['visibility'] === 'offentlig' && $e['organizations'][0]['effective'] === 'ikke_offentlig', wp_json_encode($e['organizations']));
check('organisationsprofil viser begivenheden', count(rest('GET', '/organizations/' . $org['uid'])[1]['events']) === 1);

// ------------------------------------------------------------ Lister, filtre og søgning
[, $el] = rest('GET', '/events');
check('begivenheder sorteres nyeste først som standard', $el['items'][0]['sort_date'] >= $el['items'][1]['sort_date'] && $el['order'] === 'desc');
check('antal pr. år til årsnavigationen', ($el['years']['2025'] ?? 0) === 1 && ($el['years']['2022'] ?? 0) === 1, wp_json_encode($el['years']));
[, $el] = rest('GET', '/events', null, ['year' => 2025]);
check('filtrér begivenheder på år', $el['total'] === 1 && $el['items'][0]['uid'] === $n25);
[, $el] = rest('GET', '/events', null, ['series' => $ev['series']['uid']]);
check('filtrér begivenheder på serie', $el['total'] === 2);
[, $el] = rest('GET', '/events', null, ['location' => $ev['location']['uid']]);
check('filtrér begivenheder på sted', $el['total'] === 2);
[, $el] = rest('GET', '/events', null, ['q' => 'Lavvande']);
check('begivenhedssøgning på deltager forklarer "Deltager: Lavvande"', $el['total'] === 2 && $el['items'][0]['match'] === 'Deltager: Lavvande', wp_json_encode($el['items']));
[, $el] = rest('GET', '/events', null, ['q' => 'Korsør']);
check('begivenhedssøgning på by', $el['total'] === 1 && str_starts_with($el['items'][0]['match'], 'Sted:'), wp_json_encode($el['items']));
[, $lk] = rest('GET', '/lookup', null, ['type' => 'person', 'q' => 'jonas']);
$hit = array_values(array_filter($lk, static fn(array $x): bool => $x['uid'] === $jonas));
check('opslag til vælgere skelner personer med samme navn via band', count($hit) === 1 && $hit[0]['sub'] === 'Lavvande', wp_json_encode($lk));
[$st] = rest('GET', '/lookup', null, ['type' => 'hemmelig', 'q' => 'x']);
check('opslag i ukendt type afvises', $st === 400);
[, $all] = rest('GET', '/search', null, ['q' => 'nordlys']);
check('global søgning grupperer pr. type', count($all['event']) === 2 && $all['person'] === [], wp_json_encode(array_map('count', $all)));
[, $ser] = rest('GET', '/series');
check('serier med antal og år', $ser[0]['events'] === 2 && $ser[0]['first_year'] === 2022 && $ser[0]['last_year'] === 2025);
[$st] = rest('PUT', '/series/' . $ser[0]['uid'], ['name' => 'Nordlys']);
[, $el] = rest('GET', '/events', null, ['q' => 'nordlys']);
check('omdøbt serie: begivenhederne findes stadig', $st === 200 && $el['total'] === 2);

// ------------------------------------------------------------ Kategorier, papirkurv og rettigheder
$musik = catUid('Bands');
if ($musik === '') { $musik = rest('POST', '/categories', ['name' => 'Bands'])[1]['uid']; }
rest('PUT', '/bands/' . $lav, ['categories' => [$musik]]);
[, $tree] = rest('GET', '/categories');
$cnt = 0;
foreach ($tree as $t) { foreach (array_merge([$t], $t['children'] ?? []) as $c) { if ($c['uid'] === $musik) { $cnt = $c['band_count']; } } }
check('kategoritræet tæller bands', $cnt === 1);
[$st] = rest('DELETE', '/categories/' . $musik);
check('kategori brugt af et band kan ikke slettes', $st === 409, (string) $st);
[, $bl] = rest('GET', '/bands', null, ['category' => $musik]);
check('filtrér bands på kategori', $bl['total'] === 1);

[$st] = rest('DELETE', '/bands/' . $lav);
[, $bl] = rest('GET', '/bands');
[, $l] = rest('GET', '/persons', null, ['q' => 'Lavvande']);
check('band i papirkurven: forsvinder fra listen, medlemmerne bevares', $st === 200 && !in_array($lav, array_column($bl['items'], 'uid'), true) && $get($jonas)['display_name'] === 'Jonas Brix');
check('band i papirkurven giver ikke længere "Medlem af" i søgning', $l['total'] === 0, (string) $l['total']);
rest('POST', '/bands/' . $lav . '/restore');
[, $l] = rest('GET', '/persons', null, ['q' => 'Lavvande']);
check('gendannet band findes igen via medlemmerne', $l['total'] === 3, (string) $l['total']);
rest('PUT', '/persons/' . $jonas, ['display_name' => 'Jonas Brix Holm']);
[, $el] = rest('GET', '/events', null, ['q' => 'Holm']);
check('omdøbt person: begivenhederne findes på det nye navn', $el['total'] >= 1);

$me = get_current_user_id();
wp_set_current_user(0);
[$st] = rest('GET', '/bands');
[$st2] = rest('POST', '/concerts', ['band' => ['name' => 'Hack'], 'event' => ['name' => 'Hack']]);
check('anonym får 401 på bands og Registrér koncert', $st === 401 && $st2 === 401);
wp_set_current_user($me);
