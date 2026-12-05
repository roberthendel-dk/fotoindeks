<?php
/**
 * Enhedstests uden WordPress: tekstnormalisering, varianter, sortering, slugs, lighed og ULID.
 * Kør: php tests/unit/run.php
 */
declare(strict_types=1);

require __DIR__ . '/../../plugin/fotoindeks/includes/Support/Text.php';
require __DIR__ . '/../../plugin/fotoindeks/includes/Support/Ulid.php';
require __DIR__ . '/../../plugin/fotoindeks/includes/Domain/ValidationError.php';
require __DIR__ . '/../../plugin/fotoindeks/includes/Media/Storage.php';
require __DIR__ . '/../../plugin/fotoindeks/includes/Domain/ArchiveLinks.php';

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

// ---- Fase 4: metadata fjernes (EXIF/GPS, XMP, IPTC), farveprofil bevares
use Fotoindeks\Media\Storage;
use Fotoindeks\Domain\ArchiveLinks;
use Fotoindeks\Domain\ValidationError;

$seg = static fn(int $m, string $payload): string => "\xFF" . chr($m) . pack('n', strlen($payload) + 2) . $payload;
$jpeg = "\xFF\xD8" . $seg(0xE0, "JFIF\x00\x01\x01") . $seg(0xE1, "Exif\x00\x00GPSDATA") . $seg(0xE2, "ICC_PROFILE\x00xx") . $seg(0xED, "Photoshop 3.0\x00IPTC") . $seg(0xFE, 'kommentar') . "\xFF\xDA\x00\x02SCANDATA\xFF\xD9";
$out = Storage::stripJpeg($jpeg);
check('JPEG: EXIF, IPTC og kommentar fjernes', !str_contains($out, 'Exif') && !str_contains($out, 'IPTC') && !str_contains($out, 'kommentar'));
check('JPEG: JFIF, farveprofil og billeddata bevares', str_contains($out, 'JFIF') && str_contains($out, 'ICC_PROFILE') && str_ends_with($out, "SCANDATA\xFF\xD9"));
check('JPEG: ødelagt fil røres ikke', Storage::stripJpeg("\xFF\xD8garbage") === "\xFF\xD8garbage");
$chunk = static fn(string $t, string $d): string => pack('N', strlen($d)) . $t . $d . pack('N', crc32($t . $d));
$png = "\x89PNG\r\n\x1A\n" . $chunk('IHDR', str_repeat("\x00", 13)) . $chunk('eXIf', 'GPS') . $chunk('tEXt', "Comment\x00hej") . $chunk('IDAT', 'data') . $chunk('IEND', '');
$out = Storage::stripPng($png);
check('PNG: eXIf og tekst fjernes, billeddata bevares', !str_contains($out, 'eXIf') && !str_contains($out, 'tEXt') && str_contains($out, 'IDAT') && str_contains($out, 'IEND'));
$wchunk = static fn(string $t, string $d): string => $t . pack('V', strlen($d)) . $d . (strlen($d) % 2 ? "\x00" : '');
$body = $wchunk('VP8X', chr(0x08 | 0x04 | 0x10) . str_repeat("\x00", 9)) . $wchunk('VP8 ', 'imagedata') . $wchunk('EXIF', 'GPSDATA') . $wchunk('XMP ', '<x/>');
$webp = 'RIFF' . pack('V', strlen($body) + 4) . 'WEBP' . $body;
$out = Storage::stripWebp($webp);
check('WebP: EXIF og XMP fjernes, flag ryddes, RIFF-længde passer', !str_contains($out, 'GPSDATA') && !str_contains($out, 'XMP ') && (ord($out[20]) & 0x0C) === 0 && unpack('V', substr($out, 4, 4))[1] === strlen($out) - 8 && str_contains($out, 'imagedata'));

// ---- Arkivlinks: normalisering
check('link: skema og vært med små bogstaver, uden fragment og afsluttende /', ArchiveLinks::normalize('HTTPS://JottaCloud.COM/s/AbC/#x') === 'https://jottacloud.com/s/AbC');
check('link: uden skema får https://', ArchiveLinks::normalize('www.jottacloud.com/s/x') === 'https://www.jottacloud.com/s/x');
check('link: forespørgsel bevares', ArchiveLinks::normalize('https://x.dk/a?b=1') === 'https://x.dk/a?b=1');
$bad = 0;
foreach (['javascript:alert(1)', 'data:text/html,x', 'ftp://x.dk/a', 'https://user:pw@x.dk', 'https://localhost/x', ''] as $u) {
    try { ArchiveLinks::normalize($u); } catch (ValidationError) { $bad++; }
}
check('link: farlige og ugyldige adresser afvises', $bad === 6, (string) $bad);

echo "\n{$pass} bestået, {$fail} fejlet\n";
exit($fail > 0 ? 1 : 0);
