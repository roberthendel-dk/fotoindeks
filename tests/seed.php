<?php
/**
 * Indlæser fiktive testdata (kun til udvikling og skærmbilleder). Alle navne er opdigtede.
 * Kør: WP_LOAD=/sti/til/wp-load.php php tests/seed.php
 */
declare(strict_types=1);

$_SERVER['HTTP_HOST'] = 'localhost:8890';
$_SERVER['REQUEST_URI'] = '/';
require getenv('WP_LOAD') ?: '/home/claude/wpdev/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

if (!is_plugin_active('fotoindeks/fotoindeks.php')) {
    activate_plugin('fotoindeks/fotoindeks.php');
}
wp_set_current_user(1);

use Fotoindeks\Domain\Persons;

global $wpdb;
$cat = static fn(string $name): string => (string) $wpdb->get_var($wpdb->prepare('SELECT uid FROM ' . $wpdb->prefix . 'fi_categories WHERE name = %s', $name));

$people = [
    ['Ida Marstrand', 'Ida', 'Marstrand', 'Sanger og sangskriver', ['Sangere', 'Sangskrivere'], 'individuel', 'offentlig', [['Ida Marstrand Holm', 'tidligere_navn']], 1991],
    ['Jonas Brix', 'Jonas', 'Brix', 'Guitarist', ['Musikere'], 'individuel', 'offentlig', [], 1988],
    ['Selma Krogh', 'Selma', 'Krogh', 'Bassist', ['Musikere'], 'gruppe', 'godkendte', [], 1994],
    ['Malte Riis', 'Malte', 'Riis', 'Trommeslager', ['Musikere'], null, 'ikke_offentlig', [], null],
    ['Anton Dahl', 'Anton', 'Dahl', 'Trommeslager', ['Musikere'], 'gruppe', 'ikke_offentlig', [], null],
    ['Freja Holm-Lauridsen', 'Freja', 'Holm-Lauridsen', 'DJ og producer', ['DJs', 'Producere'], 'individuel', 'offentlig', [['FREJ', 'kunstnernavn']], 1996],
    ['Mikkel Juhl', 'Mikkel', 'Juhl', 'Producer', ['Producere'], 'individuel', 'godkendte', [], null],
    ['Sofie Lind', 'Sofie', 'Lind', 'Sangskriver', ['Sangskrivere'], null, 'ikke_offentlig', [], null],
    ['Kasper Vind', 'Kasper', 'Vind', 'Fodboldspiller', ['Fodbold'], 'individuel', 'godkendte', [['Kasper Wind', 'stavemaade']], 1997],
    ['Karla Juul Winther', 'Karla', 'Winther', 'Håndboldspiller', ['Håndbold'], 'individuel', 'offentlig', [], 1999],
    ['Kenneth Nørgaard', 'Kenneth', 'Nørgaard', 'Fodboldtræner', ['Trænere'], 'individuel', 'ikke_offentlig', [], 1975],
    ['Kim Aalund', 'Kim', 'Aalund', 'Cykelrytter', ['Cykling'], 'individuel', 'offentlig', [], 1993],
    ['Lasse Mørch', 'Lasse', 'Mørch', 'Rallykører', ['Motorsport'], 'individuel', 'ikke_offentlig', [], null],
    ['Line Østergaard', 'Line', 'Østergaard', 'Tennisspiller', ['Tennis'], 'individuel', 'offentlig', [], 2001],
    ['Nanna Fiil', 'Nanna', 'Fiil', 'Håndboldspiller', ['Håndbold'], 'gruppe', 'ikke_offentlig', [], null],
    ['Emil Strøm', 'Emil', 'Strøm', 'Cykelrytter', ['Cykling'], null, 'ikke_offentlig', [], null],
    ['Hanne Overgaard', 'Hanne', 'Overgaard', 'Landspolitiker', ['Landspolitikere', 'Ministre'], 'individuel', 'offentlig', [], 1968],
    ['Bo Kjærsgaard', 'Bo', 'Kjærsgaard', 'Borgmester', ['Borgmestre'], 'ukendt_begivenhed', 'ikke_offentlig', [], 1961],
    ['Ali Rahimi', 'Ali', 'Rahimi', 'Landspolitiker', ['Landspolitikere'], 'individuel', 'godkendte', [], 1980],
    ['Tove Lindholm', 'Tove', 'Lindholm', 'Europa-Parlamentariker', ['Europa-Parlamentarikere'], null, 'ikke_offentlig', [], null],
    ['Mette Møller', 'Mette', 'Møller', 'Byrådsmedlem', ['Lokalpolitikere'], 'gruppe', 'ikke_offentlig', [], null],
    ['Signe Vestergaard', 'Signe', 'Vestergaard', 'Minister', ['Ministre'], 'individuel', 'offentlig', [], 1972],
    ['Ahmad Nasser', 'Ahmad', 'Nasser', 'Skuespiller', ['Skuespillere'], 'individuel', 'offentlig', [], 1985],
    ['Oliver Tang', 'Oliver', 'Tang', 'Komiker', ['Komikere'], 'individuel', 'ikke_offentlig', [], 1990],
    ['Laura Bech', 'Laura', 'Bech', 'Tv-vært', ['Værter', 'Tv-personligheder'], null, 'ikke_offentlig', [], null],
    ['Sigrid Aasted', 'Sigrid', 'Aasted', 'Forfatter', ['Forfattere'], null, 'ikke_offentlig', [], null],
    ['Ruth Ahlgren', 'Ruth', 'Ahlgren', 'Billedkunstner', ['Kunstnere'], 'individuel', 'godkendte', [], 1958],
    ['Peter Søgaard', 'Peter', 'Søgaard', 'Tidligere minister', ['Tidligere politikere'], 'individuel', 'offentlig', [], 1950],
    ['Theo Lund', 'Theo', 'Lund', 'Journalist', ['Journalister'], null, 'ikke_offentlig', [], null],
    ['Åse Bjerre', 'Åse', 'Bjerre', 'Forsker', ['Forskere'], 'individuel', 'ikke_offentlig', [], null],
    ['Ærø Brass Band-dirigent Ib Holm', 'Ib', 'Holm', 'Dirigent', ['Musikere'], null, 'ikke_offentlig', [], null],
    ['2Pac-imitatoren Mads Kold', 'Mads', 'Kold', 'Musiker', ['Musikere'], null, 'ikke_offentlig', [], null],
];
$n = 0;
foreach ($people as [$display, $first, $last, $prof, $cats, $status, $vis, $aliases, $born]) {
    if ($wpdb->get_var($wpdb->prepare('SELECT id FROM ' . $wpdb->prefix . 'fi_persons WHERE display_name = %s', $display))) {
        continue;
    }
    Persons::create([
        'display_name' => $display, 'first_name' => $first, 'last_name' => $last, 'profession' => $prof,
        'categories' => array_map($cat, $cats), 'status_override' => $status, 'visibility' => $vis,
        'aliases' => array_map(static fn(array $a): array => ['alias' => $a[0], 'type' => $a[1]], $aliases),
        'birth' => ['year' => $born], 'nationalities' => ['DK'],
        'description_public' => $display === 'Ida Marstrand' ? "Sanger og sangskriver, forsanger i Lavvande siden 2016 og solist siden 2021.\nFotograferet til koncerter, festivaler og portrætsessioner." : null,
        'description_visible' => $display === 'Ida Marstrand',
        'notes_internal' => $display === 'Ida Marstrand' ? 'Manager: kontakt via pladeselskabet. Foretrækker portrætter i dagslys.' : null,
        'tags' => $display === 'Ida Marstrand' ? ['portræt', 'festival'] : [],
    ]);
    $n++;
}
echo "{$n} fiktive personer oprettet\n";
