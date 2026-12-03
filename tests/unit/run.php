<?php
/**
 * Enhedstests uden WordPress: tekstnormalisering, varianter, sortering, slugs, lighed og ULID.
 * Kør: php tests/unit/run.php
 */
declare(strict_types=1);

require __DIR__ . '/../../plugin/fotoindeks/includes/Support/Text.php';
require __DIR__ . '/../../plugin/fotoindeks/includes/Support/Ulid.php';

use Fotoindeks\Support\Text;
use Fotoindeks\Support\Ulid;

$pass = 0;
$fail = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "ok    {$name}\n"; }
    else { $fail++; echo "FEJL  {$name} {$detail}\n"; }
}

check('fold: Björk → bjork', Text::fold('Björk') === 'bjork');
check('fold: Møller → moller', Text::fold('Møller') === 'moller');
check('fold: Ærø → aero', Text::fold('Ærø') === 'aero');
check('fold: Århus → arhus', Text::fold('Århus') === 'arhus');
check('fold: tegnsætning fjernes', Text::fold("  Brix & Bølgen! ") === 'brix bolgen', Text::fold("  Brix & Bølgen! "));
check('varianter: Møller giver moller og moeller', Text::variants('Møller') === ['moller', 'moeller'], implode(',', Text::variants('Møller')));
check('varianter: Århus giver arhus og aarhus', Text::variants('Århus') === ['arhus', 'aarhus']);
check('varianter: navn uden danske tegn giver én variant', Text::variants('Kasper Vind') === ['kasper vind']);
check('bogstav: Ida → I', Text::letter(Text::sortKey('Ida Marstrand')) === 'I');
check('bogstav: Ørsted → Ø', Text::letter(Text::sortKey('Ørsted')) === 'Ø');
check('bogstav: Åse → Å', Text::letter(Text::sortKey('Åse')) === 'Å');
check('bogstav: Émile → E', Text::letter(Text::sortKey('Émile')) === 'E');
check('bogstav: 2Pac → #', Text::letter(Text::sortKey('2Pac')) === '#');
check('bogstav: "The Band" (anførselstegn) → T', Text::letter(Text::sortKey('"The Band"')) === 'T');
check('slug: Freja Holm-Lauridsen', Text::slug('Freja Holm-Lauridsen') === 'freja-holm-lauridsen', Text::slug('Freja Holm-Lauridsen'));
check('slug: tomt navn', Text::slug('!!!') === 'uden-navn');
check('lighed: ens efter foldning = 1', Text::similarity('Kasper Vind', 'kasper vind') === 1.0);
check('lighed: Kasper Wind ~ Kasper Vind ≥ 0,85', Text::similarity('Kasper Wind', 'Kasper Vind') >= 0.85, (string) Text::similarity('Kasper Wind', 'Kasper Vind'));
check('lighed: omvendt rækkefølge ≥ 0,95', Text::similarity('Vind Kasper', 'Kasper Vind') >= 0.95);
check('lighed: forskellige navne < 0,8', Text::similarity('Ida Marstrand', 'Jonas Brix') < 0.8);
check('stavefejl-tolerance: kort ord = 0', Text::typoTolerance('ida') === 0);
check('stavefejl-tolerance: 4–7 tegn = 1', Text::typoTolerance('marstr') === 1);
check('stavefejl-tolerance: 8+ tegn = 2', Text::typoTolerance('marstrand') === 2);
$u = Ulid::generate();
check('ULID: 26 tegn og gyldigt alfabet', strlen($u) === 26 && Ulid::isValid($u), $u);
check('ULID: tidsordnet', strcmp(Ulid::generate(1000), Ulid::generate(2000)) < 0);
$set = [];
for ($i = 0; $i < 2000; $i++) { $set[Ulid::generate()] = true; }
check('ULID: 2.000 unikke', count($set) === 2000);

echo "\n{$pass} bestået, {$fail} fejlet\n";
exit($fail > 0 ? 1 : 0);
