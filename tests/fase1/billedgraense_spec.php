<?php
/**
 * Fase 1: kørbar specifikation af billedgrænsen i lag.
 * Kør: php tests/fase1/billedgraense_spec.php
 *
 * Et niveau er ['arv'] (ingen værdi), ['tal', n] eller ['ubegraenset'].
 * Mest specifik vinder: person/band ved begivenheden → person/band → begivenhed → standard.
 * Resultat: [grænse (int|null for ubegrænset), kilde].
 */

function resolve_limit(array $personAtEvent, array $person, array $event, ?int $default): array {
    $levels = [
        'person ved begivenhed' => $personAtEvent,
        'person'                => $person,
        'begivenhed'            => $event,
    ];
    foreach ($levels as $source => $lvl) {
        if ($lvl[0] === 'tal')         return [$lvl[1], $source];
        if ($lvl[0] === 'ubegraenset') return [null, $source];
    }
    return [$default, 'standard'];
}

/** Må der tilføjes ét billede mere? (Håndhæves i PHP i en transaktion med SELECT … FOR UPDATE.) */
function can_add(int $current, ?int $limit): bool {
    return $limit === null || $current < $limit;
}

$arv = ['arv'];
$cases = [
    // [beskrivelse, personVedBeg, person, begivenhed, standard, forventet grænse, forventet kilde]
    ['Alt arver → standard 5',                    $arv, $arv, $arv, 5,    5,    'standard'],
    ['Standard ubegrænset',                       $arv, $arv, $arv, null, null, 'standard'],
    ['Festival sat til 3',                        $arv, $arv, ['tal', 3], 5, 3, 'begivenhed'],
    ['Kunstner ubegrænset slår festivalens 3',    $arv, ['ubegraenset'], ['tal', 3], 5, null, 'person'],
    ['Person ved begivenhed (20) slår alt',       ['tal', 20], ['ubegraenset'], ['tal', 3], 5, 20, 'person ved begivenhed'],
    ['Portrætsession 30, kunstner arver',         $arv, $arv, ['tal', 30], 5, 30, 'begivenhed'],
    ['Grænse 0 er gyldig (ingen billeder)',       ['tal', 0], $arv, $arv, 5, 0, 'person ved begivenhed'],
];

$ok = 0;
foreach ($cases as [$name, $pe, $p, $e, $d, $expLimit, $expSrc]) {
    [$limit, $src] = resolve_limit($pe, $p, $e, $d);
    if ($limit !== $expLimit || $src !== $expSrc) {
        fwrite(STDERR, "FEJL: $name → " . var_export($limit, true) . " ($src)\n"); exit(1);
    }
    echo "ok   $name\n"; $ok++;
}

// Tilføjelse og sænkning
$checks = [
    ['4 af 5 → må tilføje',                          can_add(4, 5) === true],
    ['5 af 5 → afvises',                             can_add(5, 5) === false],
    ['40 billeder, ubegrænset → må tilføje',         can_add(40, null) === true],
    ['Grænse sænket til 3 med 5 billeder → afvises', can_add(5, 3) === false],
];
foreach ($checks as [$name, $pass]) {
    if (!$pass) { fwrite(STDERR, "FEJL: $name\n"); exit(1); }
    echo "ok   $name\n"; $ok++;
}
echo "\n$ok kontroller bestået\n";
