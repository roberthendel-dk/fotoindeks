<?php
/**
 * Standardsynlighed for nye registreringer: "Kun godkendte" ved en ny installation, kan ændres under Brugere og adgang,
 * og bruges kun, når der ikke er valgt noget. Indlæses af run.php som administrator.
 */
declare(strict_types=1);

use Fotoindeks\Support\Settings;

global $wpdb;
$P = $wpdb->prefix . 'fi_';
$vis = static fn(string $table, string $uid): string => (string) $wpdb->get_var($wpdb->prepare("SELECT visibility FROM {$P}{$table} WHERE uid = %s", $uid));

$before = Settings::get('default_visibility');
Settings::update(['default_visibility' => Settings::defaults()['default_visibility']]);
check('standardsynlighed: "Kun godkendte" ved ny installation', Settings::defaultVisibility() === 'godkendte' && Settings::defaults()['default_visibility'] === 'godkendte');
[, $p] = rest('POST', '/persons', ['display_name' => 'Standard Synlighedsen']);
[, $b] = rest('POST', '/bands', ['name' => 'Standardbandet']);
[, $o] = rest('POST', '/organizations', ['name' => 'Standardforeningen']);
[, $e] = rest('POST', '/events', ['name' => 'Standardkoncerten', 'start' => ['year' => 2026, 'month' => 5, 'day' => 1]]);
[, $l] = rest('POST', '/archive-links', ['url' => 'https://www.jottacloud.com/s/standard-synlighed', 'title' => 'Standard']);
check('standardsynlighed: nye personer, bands, organisationer, begivenheder og links er "Kun godkendte"',
    $vis('persons', $p['uid']) === 'godkendte' && $vis('bands', $b['uid']) === 'godkendte' && $vis('organizations', $o['uid']) === 'godkendte' && $vis('events', $e['uid']) === 'godkendte' && $vis('archive_links', $l['uid']) === 'godkendte');
rest('POST', "/events/{$e['uid']}/persons", ['person' => $p['uid'], 'participation' => 'individuel']);
rest('POST', "/events/{$e['uid']}/bands", ['band' => $b['uid']]);
$eid = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$P}events WHERE uid = %s", $e['uid']));
check('standardsynlighed: nye deltagelser er "Kun godkendte"', $wpdb->get_var("SELECT visibility FROM {$P}event_persons WHERE event_id = {$eid}") === 'godkendte' && $wpdb->get_var("SELECT visibility FROM {$P}event_bands WHERE event_id = {$eid}") === 'godkendte');
[, $sh] = rest('POST', "/events/{$e['uid']}/photoshoots", ['name' => 'Standardscenen']);
check('standardsynlighed: nye fotograferinger er "Kun godkendte"', $wpdb->get_var("SELECT visibility FROM {$P}photoshoots WHERE name = 'Standardscenen'") === 'godkendte');
require_once __DIR__ . '/fixtures.php';
$img = \Fotoindeks\Domain\Images::create(fi_fixture('jpg', 400, 300), 'std.jpg', ['event' => $e['uid'], 'persons' => [$p['uid']]]);
check('standardsynlighed: nye billeder er "Kun godkendte"', $img['visibility'] === 'godkendte');
[, $p2] = rest('POST', '/persons', ['display_name' => 'Valgt Synlighedsen', 'visibility' => 'ikke_offentlig']);
check('standardsynlighed: et udtrykkeligt valg vinder', $vis('persons', $p2['uid']) === 'ikke_offentlig');
rest('PUT', '/persons/' . $p2['uid'], ['profession' => 'Fotograf']);
check('standardsynlighed: redigering uden synlighed ændrer ikke eksisterende registreringer', $vis('persons', $p2['uid']) === 'ikke_offentlig');
[$st] = rest('PUT', '/settings', ['default_visibility' => 'ikke_offentlig']);
[, $p3] = rest('POST', '/persons', ['display_name' => 'Streng Synlighedsen']);
check('standardsynlighed: kan ændres under indstillinger og bruges straks', $st === 200 && $vis('persons', $p3['uid']) === 'ikke_offentlig' && Settings::defaultVisibility() === 'ikke_offentlig');
[$st] = rest('PUT', '/settings', ['default_visibility' => 'alle']);
check('standardsynlighed: ugyldig værdi afvises', $st === 400 && Settings::defaultVisibility() === 'ikke_offentlig');
// Oprydning: helt væk, så de ikke påvirker andre tests.
rest('DELETE', '/images/' . $img['uid']);
rest('DELETE', '/archive-links/' . $l['uid']);
rest('DELETE', '/events/' . $e['uid']);
foreach ([$p, $p2, $p3] as $x) {
    rest('DELETE', '/persons/' . $x['uid']);
}
rest('DELETE', '/bands/' . $b['uid']);
rest('DELETE', '/organizations/' . $o['uid']);
\Fotoindeks\Domain\Trash::empty();
Settings::update(['default_visibility' => $before]);
