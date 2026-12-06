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
// Testdataene er lavet med den strengeste standard (alt uden valgt synlighed er ikke-offentligt).
// Til sidst sættes standarden tilbage til den, en ny installation har ("Kun godkendte").
$fiSeedDefaultVis = get_option('fotoindeks_settings', [])['default_visibility'] ?? null;
\Fotoindeks\Support\Settings::update(['default_visibility' => 'ikke_offentlig']);
register_shutdown_function(static function () use ($fiSeedDefaultVis): void {
    \Fotoindeks\Support\Settings::update(['default_visibility' => $fiSeedDefaultVis ?? \Fotoindeks\Support\Settings::defaults()['default_visibility']]);
});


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

// ------------------------------------------------------------ Fase 3: bands, organisationer, begivenheder (alt fiktivt)
use Fotoindeks\Domain\Bands;
use Fotoindeks\Domain\Events;
use Fotoindeks\Domain\Memberships;
use Fotoindeks\Domain\Organizations;
use Fotoindeks\Domain\Participation;

if ((int) $wpdb->get_var('SELECT COUNT(*) FROM ' . $wpdb->prefix . 'fi_bands') === 0) {
    $pid = static fn(string $name): string => (string) $wpdb->get_var($wpdb->prepare('SELECT uid FROM ' . $wpdb->prefix . 'fi_persons WHERE display_name = %s', $name));
    // Musikerne får deres status fra registreringerne i stedet for en manuel værdi.
    foreach (['Ida Marstrand', 'Jonas Brix', 'Selma Krogh', 'Malte Riis', 'Anton Dahl', 'Freja Holm-Lauridsen'] as $name) {
        Persons::update($pid($name), ['status_override' => null]);
    }
    $lav = Bands::create(['name' => 'Lavvande', 'genre' => 'Indiepop', 'country' => 'DK', 'founded_year' => 2016, 'visibility' => 'offentlig', 'categories' => [$cat('Bands')], 'aliases' => [['alias' => 'Lavvande & Co.', 'type' => 'tidligere_navn']]])['uid'];
    foreach ([
        ['Ida Marstrand', 'Vokal, keys', 2016, null], ['Jonas Brix', 'Bas', 2016, 2018], ['Jonas Brix', 'Guitar', 2018, null],
        ['Selma Krogh', 'Bas', 2019, null], ['Malte Riis', 'Trommer', 2021, null], ['Anton Dahl', 'Trommer', 2016, 2021],
    ] as [$who, $instr, $from, $to]) {
        Memberships::add('band', ['person' => $pid($who), 'group' => $lav, 'detail' => $instr, 'start' => ['year' => $from], 'end' => ['year' => $to], 'visibility' => $who === 'Malte Riis' || $who === 'Anton Dahl' ? 'ikke_offentlig' : 'offentlig']);
    }
    Bands::create(['name' => 'Lyset Over Mosen', 'genre' => 'Folk', 'founded_year' => 2012, 'dissolved_year' => 2020, 'categories' => [$cat('Bands')]]);
    $nb = Organizations::create(['name' => 'Næstved Boldklub', 'type' => (int) $wpdb->get_var('SELECT id FROM ' . $wpdb->prefix . "fi_organization_types ORDER BY sort_order LIMIT 1"), 'city' => 'Næstved', 'country' => 'DK', 'aliases' => ['NB']])['uid'];
    Memberships::add('organization', ['person' => $pid('Selma Krogh'), 'group' => $nb, 'role' => 'Spiller', 'detail' => 'Anfører', 'start' => ['year' => 2012], 'end' => ['year' => 2014]]);

    $n25 = Participation::registerConcert(['band' => ['uid' => $lav], 'event' => ['name' => 'Nordlys Festival 2025', 'start' => ['year' => 2025, 'month' => 7, 'day' => 4], 'location' => ['name' => 'Strandparken', 'city' => 'Næstved', 'country' => 'DK'], 'series' => ['name' => 'Nordlys Festival']],
        'members' => [['person' => $pid('Ida Marstrand'), 'participation' => 'individuel'], ['person' => $pid('Jonas Brix'), 'participation' => 'individuel'], ['person' => $pid('Selma Krogh'), 'participation' => 'gruppe'], ['person' => $pid('Malte Riis'), 'participation' => 'relateret']],
        'visibility' => 'offentlig'])['event'];
    Events::update($n25, ['end' => ['year' => 2025, 'month' => 7, 'day' => 6], 'organizer' => 'Nordlys Foreningen', 'type' => Events::typeIdByName('Festival'), 'notes_internal' => 'Akkreditering via festivalens pressekontor.']);
    $e25 = Events::idForUid($n25);
    Participation::setPerson($e25, ['person' => $pid('Freja Holm-Lauridsen'), 'participation' => 'individuel', 'visibility' => 'offentlig']);
    Participation::createShoot($e25, ['name' => 'Lavvande, Strandscenen', 'shoot_type' => 'koncert', 'date' => ['year' => 2025, 'month' => 7, 'day' => 4], 'visibility' => 'offentlig', 'bands' => [$lav], 'persons' => [['person' => $pid('Ida Marstrand'), 'participation' => 'individuel'], ['person' => $pid('Jonas Brix'), 'participation' => 'individuel']]]);
    Participation::createShoot($e25, ['name' => 'FREJ, DJ-teltet', 'shoot_type' => 'koncert', 'date' => ['year' => 2025, 'month' => 7, 'day' => 4], 'visibility' => 'offentlig', 'persons' => [['person' => $pid('Freja Holm-Lauridsen'), 'participation' => 'individuel']]]);
    Participation::registerConcert(['band' => ['uid' => $lav], 'event' => ['name' => 'Nordlys Festival 2022', 'start' => ['year' => 2022, 'month' => 7], 'location' => ['name' => 'Strandparken', 'city' => 'Næstved'], 'series' => ['name' => 'Nordlys Festival']],
        'members' => [['person' => $pid('Ida Marstrand'), 'participation' => 'individuel'], ['person' => $pid('Anton Dahl'), 'participation' => 'gruppe']], 'visibility' => 'offentlig']);
    Participation::registerConcert(['band' => ['uid' => $lav], 'event' => ['name' => 'Kystfestival 2024', 'start' => ['year' => 2024, 'month' => 8, 'day' => 16], 'location' => ['name' => 'Havnescenen', 'city' => 'Korsør']],
        'members' => [['person' => $pid('Selma Krogh'), 'participation' => 'gruppe']], 'visibility' => 'godkendte']);
    // Ikke-offentlig begivenhed: må aldrig kunne ses eller spores udefra.
    $priv = Events::create(['name' => 'Lukket pressemøde, Rådhuset', 'type' => Events::typeIdByName('Pressekonference'), 'start' => ['year' => 2026, 'month' => 3, 'day' => 12], 'location' => ['name' => 'Rådhuset', 'city' => 'Næstved']])['uid'];
    Participation::setPerson(Events::idForUid($priv), ['person' => $pid('Ida Marstrand'), 'participation' => 'individuel', 'visibility' => 'offentlig']);
    Participation::setOrganization(Events::idForUid($priv), ['organization' => $nb]);
    echo "Fiktive bands, organisationer og begivenheder oprettet\n";
}

// ------------------------------------------------------------ Fase 4: billeder og arkivlinks (genererede, fiktive "scenebilleder")
use Fotoindeks\Domain\ArchiveLinks;
use Fotoindeks\Domain\Images;

if ((int) $wpdb->get_var('SELECT COUNT(*) FROM ' . $wpdb->prefix . 'fi_images') === 0) {
    $pid = static fn(string $name): string => (string) $wpdb->get_var($wpdb->prepare('SELECT uid FROM ' . $wpdb->prefix . 'fi_persons WHERE display_name = %s', $name));
    $bid = static fn(string $name): string => (string) $wpdb->get_var($wpdb->prepare('SELECT uid FROM ' . $wpdb->prefix . 'fi_bands WHERE name = %s', $name));
    $eid = static fn(string $name): string => (string) $wpdb->get_var($wpdb->prepare('SELECT uid FROM ' . $wpdb->prefix . 'fi_events WHERE name = %s', $name));
    $scene = static function (int $seed): string {
        mt_srand($seed);
        $w = 1600; $h = 1067;
        $im = imagecreatetruecolor($w, $h);
        $a = [mt_rand(10, 60), mt_rand(10, 50), mt_rand(30, 90)];
        $b = [mt_rand(120, 230), mt_rand(60, 160), mt_rand(40, 140)];
        for ($y = 0; $y < $h; $y += 4) {
            $t = $y / $h;
            $c = imagecolorallocate($im, (int) ($a[0] + ($b[0] - $a[0]) * $t), (int) ($a[1] + ($b[1] - $a[1]) * $t), (int) ($a[2] + ($b[2] - $a[2]) * $t));
            imagefilledrectangle($im, 0, $y, $w, $y + 4, $c);
        }
        imagealphablending($im, true);
        for ($i = 0; $i < 5; $i++) {
            $c = imagecolorallocatealpha($im, mt_rand(200, 255), mt_rand(170, 240), mt_rand(80, 200), 95);
            imagefilledellipse($im, mt_rand(0, $w), mt_rand(0, (int) ($h * .5)), mt_rand(300, 700), mt_rand(300, 700), $c);
        }
        $sil = imagecolorallocate($im, 12, 12, 16);
        for ($i = 0; $i < mt_rand(1, 4); $i++) {
            $x = mt_rand(200, $w - 200);
            imagefilledellipse($im, $x, 640, 110, 130, $sil);
            imagefilledrectangle($im, $x - 90, 700, $x + 90, $h, $sil);
        }
        $path = sys_get_temp_dir() . '/fi-seed-' . $seed . '.jpg';
        imagejpeg($im, $path, 82);
        imagedestroy($im);
        return $path;
    };
    $n25 = $eid('Nordlys Festival 2025');
    $lav = $bid('Lavvande');
    $ida = $pid('Ida Marstrand');
    $jonas = $pid('Jonas Brix');
    $freja = $pid('Freja Holm-Lauridsen');
    $shoot = (string) $wpdb->get_var($wpdb->prepare('SELECT uid FROM ' . $wpdb->prefix . 'fi_photoshoots WHERE name = %s', 'Lavvande, Strandscenen'));
    $made = [];
    $plan = [
        [['bands' => [$lav]], 1], [['bands' => [$lav], 'persons' => [$ida, $jonas]], 2], [['bands' => [$lav]], 3],
        [['persons' => [$ida]], 4], [['persons' => [$ida]], 5], [['persons' => [$ida], 'caption' => 'Ida Marstrand under ekstranummeret'], 6],
        [['persons' => [$jonas]], 7], [['persons' => [$freja]], 8], [['persons' => [$freja]], 9],
    ];
    foreach ($plan as [$d, $seed]) {
        $made[] = Images::create($scene($seed), 'scene.jpg', $d + ['photoshoot' => $seed <= 6 ? $shoot : null, 'event' => $n25, 'visibility' => 'offentlig'])['uid'];
    }
    Images::setPrimary('person', $ida, $made[5]);
    Images::setPrimary('band', $lav, $made[0]);
    $n22 = $eid('Nordlys Festival 2022');
    Images::create($scene(10), 'scene.jpg', ['event' => $n22, 'bands' => [$lav], 'persons' => [$ida], 'visibility' => 'offentlig']);
    // Ikke-offentlig begivenhed: billedet må aldrig kunne ses udefra.
    Images::create($scene(11), 'scene.jpg', ['event' => $eid('Lukket pressemøde, Rådhuset'), 'persons' => [$ida], 'visibility' => 'offentlig']);
    ArchiveLinks::create(['url' => 'https://www.jottacloud.com/s/eksempel-nordlys-2025', 'title' => 'Nordlys 2025 – alle udvalgte', 'link_type' => 'album', 'date' => ['year' => 2025, 'month' => 7], 'visibility' => 'godkendte',
        'targets' => [['type' => 'event', 'uid' => $n25], ['type' => 'band', 'uid' => $lav], ['type' => 'person', 'uid' => $ida], ['type' => 'person', 'uid' => $jonas]]]);
    ArchiveLinks::create(['url' => 'https://www.jottacloud.com/s/eksempel-ida-portraet', 'title' => 'Ida Marstrand – albumportræt', 'link_type' => 'mappe', 'date' => ['year' => 2024], 'targets' => [['type' => 'person', 'uid' => $ida]]]);
    ArchiveLinks::create(['url' => 'https://fotograf-eksempel.dk/musik', 'title' => 'Portfolio: Musik', 'link_type' => 'galleri', 'visibility' => 'offentlig']);
    // Almindelige billeder i WordPress' mediebibliotek (ikke Fotoindeks), som kan hentes ind.
    require_once ABSPATH . 'wp-admin/includes/image.php';
    foreach ([21 => 'Arkiv – scene fra 2019', 22 => 'Arkiv – backstage', 23 => 'Arkiv – publikum'] as $seed => $title) {
        $dest = wp_upload_dir()['path'] . '/arkiv-' . $seed . '.jpg';
        copy($scene($seed), $dest);
        $att = wp_insert_attachment(['post_mime_type' => 'image/jpeg', 'post_title' => $title, 'post_status' => 'inherit'], $dest);
        wp_update_attachment_metadata($att, wp_generate_attachment_metadata($att, $dest));
    }
    echo "Fiktive billeder og arkivlinks oprettet (og 3 billeder i mediebiblioteket)\n";
}

// ------------------------------------------------------------ Fase 5: preview (fiktive indstillinger til udvikling og test)
if (!\Fotoindeks\Access\Access::hasPassword()) {
    \Fotoindeks\Support\Settings::update([
        'public_part_enabled' => true,
        'contact' => ['name' => 'Robert Hendel', 'email' => 'kontakt@eksempel.dk', 'phone' => '+45 12 34 56 78', 'web' => 'https://fotograf-eksempel.dk', 'visibility' => 'offentlig'],
        'preview_intro' => 'Et udvalg af de musikere, sportsfolk, politikere og kulturpersoner, der er fotograferet siden 2011.',
    ]);
    // Kun til udvikling – aldrig en rigtig adgangskode.
    \Fotoindeks\Access\Access::setPassword('udvikling-preview-123');
    \Fotoindeks\Access\Access::createInvitation(['label' => 'Billedredaktion, Dagbladet Syd (fiktiv)', 'email' => 'redaktion@eksempel.dk', 'expires' => gmdate('Y-m-d', time() + 60 * DAY_IN_SECONDS)]);
    echo "Preview: offentlig del slået til, fælles adgangskode og én invitation oprettet\n";
}
