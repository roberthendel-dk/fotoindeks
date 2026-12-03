# Fotoindeks – plugin (version 0.2.0, fase 2)

Fotoindeks er et søgbart register over de personer, bands, organisationer og begivenheder, som en fotograf har fotograferet. Denne version indeholder **grundsystemet**: database, roller og adgang, personregistret, kategorier, dubletkontrol, søgning og administrationen på `/admin`.

## Installation

1. Upload `fotoindeks-0.2.0.zip` under **Plugins → Tilføj nyt → Upload plugin** og aktivér.
2. Gå til **Indstillinger → Permalinks**, og tryk **Gem** én gang. Det sikrer, at adressen `/admin` virker. Aktiveringen gør det normalt selv.
3. Åbn `https://ditdomæne.dk/admin`. Er du ikke logget ind, sendes du til WordPress-login og derefter tilbage til Fotoindeks.

**Krav:** WordPress 6.8+, PHP 8.2+ og MySQL 8.0+ (Simply.com opfylder dem). PHP-udvidelsen `intl` bruges til dansk sortering og fjernelse af accenter. Uden den bruges en reserve.

Ved aktivering oprettes:
- 44 tabeller med præfikset `wp_fi_`,
- 43 standardkategorier, 12 begivenhedstyper, 8 organisationstyper og Jottacloud som standardarkivudbyder,
- rollerne **Fotoindeks-administrator** (fuld adgang til Fotoindeks, ikke til resten af WordPress) og **Preview** (bruges fra fase 5). Administratorer får også adgang.

## Brug

| Handling | Sådan |
|---|---|
| Søg | Tryk `/`, og skriv. Søgningen finder navne, kunstnernavne, tidligere navne, stavemåder, kategorier, tags og profession, og hvert resultat forklarer, hvorfor det matcher. "moller", "moeller" og "Møller" finder hinanden, og mindre stavefejl rettes. |
| Ny person | Tryk `N` eller **+ Ny**. Kun navnet er obligatorisk. Mens du skriver, advares du om personer, der ligner. |
| Mange personer på én gang | **Indsæt liste**: ét navn pr. linje. Hver linje markeres som *Ny*, *Findes*, *Mulig dublet* eller *Gentaget*, og kun dem med flueben oprettes. |
| Redigér | Vælg en person, og tryk `E`. Gem med `Ctrl`/`⌘` + `Enter`, annullér med `Esc`. Søgning, filtre og placering i listen bevares. |
| Gå i listen | `↑` og `↓`. A–Å-linjen filtrerer på forbogstav, og bogstaver uden personer er grå. |
| Filtre og sortering | Kategori (en hovedkategori omfatter sine underkategorier), fotograferingsstatus, synlighed, uden kategori og papirkurven. Der kan sorteres på navn, efternavn, første/seneste fotografering, antal, oprettet og ændret. Det hele står i adressen, så en visning kan bogmærkes. |
| Papirkurv | **Læg i papirkurv** fjerner personen fra lister og søgning. Under *Flere filtre → Papirkurven* kan den gendannes. |
| Kategorier | Opret, omdøb, flyt, sammenlæg, deaktivér og slet. En kategori i brug kan ikke slettes, men skal sammenlægges eller deaktiveres. |

## Udvikling

```
plugin/fotoindeks/       Pluginet (PHP). includes/ er opdelt i Database, Domain, Rest, Admin, Security, Support.
admin-app/               Admin-appen i TypeScript. "npm install && npm run build" bygger til plugin/fotoindeks/assets/admin/.
tests/unit/run.php       Enhedstests uden WordPress (php tests/unit/run.php).
tests/integration/       Integrationstests mod en rigtig WordPress (run.sh).
tests/e2e/ui_test.py     Browsertest med Playwright mod en kørende installation.
tests/seed.php           Fiktive testdata.
```

REST-API: `/wp-json/fotoindeks/v1/admin/...` kræver rettigheden `fotoindeks_admin` og WordPress' REST-nonce. Preview-API'et (fase 5) bliver et separat modul.

## Antagelser (uklarheder, der ikke var besvaret)

Forslagene i `docs/fase1/01-uklarheder.md` er brugt, hvor de berører fase 2:

- **U1** Status beregnes ud fra registreringer. Manuel status vinder og vises som *manuel*, og den beregnede værdi vises ved siden af med knappen "Brug beregnet status".
- **U6** Profession er fritekst. Kategorierne er det strukturerede filter.
- **U7** Nationalitet gemmes som en eller flere landekoder (DK, SE …) og vises med danske landenavne.
- **U8** To niveauer af kategorier. Et filter på en hovedkategori omfatter dens underkategorier.
- **U15** Admin-sessioner følger WordPress' standard.
- **U26** Admin-appen ligger på `/admin` i fuld skærm.
- A–Å sorteres efter visningsnavnet (fx "Line Østergaard" under L). Tal og andre tegn samles under "0–9".

## Afvigelser fra udviklingsprompten

- **Byggeværktøj:** Admin-appen bygges med esbuild direkte i stedet for Vite (Vite bruger selv esbuild). Det giver én færdig JS-fil og én CSS-fil og kræver intet på serveren.
- **Arkivlink ved hurtig oprettelse** kommer i fase 4 sammen med arkivlinks og billeder.
- **Profilens faner:** Kun *Overblik* findes. *Begivenheder og billeder*, *Relationer* og *Arkivlinks* tilføjes i fase 3–4, når der er noget at vise.

## Kendte begrænsninger

- **Ikke kørt på rigtig MySQL endnu.** Udviklingsmiljøet kørte WordPress med WordPress' officielle SQLite-oversætter, fordi der ikke var en MySQL-server til rådighed. Alle 44 tabeller, migrationer, forespørgsler og tests er kørt igennem oversætteren, men MySQL-specifikke dele er **ikke afprøvet**: søgning med `FULLTEXT … WITH PARSER ngram` (koden bruger den kun på MySQL), den danske sortering `utf8mb4_da_0900_ai_ci` og fremmednøgler. Det skal testes på Simply.com eller en lokal MySQL 8, før pluginet tages i brug.
- Oversættelsesfiler (`.pot`/`.po`) laves i fase 7. Teksterne er indtil da på dansk direkte i koden.
- Tal pr. perspektiv (offentlig / kun godkendte) og synlighedsfiltrering til preview bygges i fase 5. I fase 2 findes der ingen preview, så intet vises udadtil.
- Personer i papirkurven slettes ikke permanent automatisk. Permanent sletning og en egentlig papirkurv-side kommer i fase 6.

## Testrapport (3. december 2026)

| Suite | Resultat | Miljø |
|---|---|---|
| Enhedstests (`tests/unit/run.php`) | **26 bestået**, 0 fejlet | PHP 8.3 |
| Integrationstests (`tests/integration/run.sh`) | **70 bestået**, 0 fejlet | WordPress 7.3-alpha, PHP 8.3, SQLite-oversætter |
| Browsertest (`tests/e2e/ui_test.py`) | **13 bestået**, 0 fejlet (kørt 3 gange i træk) | Chrome via Playwright, 1440×900 og 390×844 |
| HTTP-kontrol med curl | Bestået | Anonym → 401/omdirigering til login. Cookie uden nonce → 401. Med nonce → 200. Sikkerhedsheaders (CSP, X-Frame-Options, noindex) er sat. |
| `php -l` på alle PHP-filer | Ingen fejl | |
| TypeScript (`tsc --strict`) | Ingen fejl | |

Acceptkriterier fra kravspecifikationens afsnit 50, der dækkes nu:
- **1** Person uden billeder ✔
- **2** Person med flere kategorier ✔
- **26** Administratorlogin ✔ (inkl. låsning efter 5 forkerte forsøg)
- **31** Beskyttelse mod uautoriserede API-kald ✔ (anonym, abonnent og Preview-rolle afvises)

**Ikke testet:** rigtig MySQL 8, Simply.com, Safari/Firefox og rigtige mobiltelefoner.
