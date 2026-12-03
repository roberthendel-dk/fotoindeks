# Fotoindeks – plugin (version 0.3.0, fase 3)

Fotoindeks er et søgbart register over de personer, bands, organisationer og begivenheder, som en fotograf har fotograferet. Denne version indeholder **grundsystemet** (database, roller og adgang, personregistret, kategorier, dubletkontrol, søgning og administrationen på `/admin`) og **relationerne**: bands og medlemskaber med perioder, organisationer, begivenheder, serier, steder, fotograferinger, deltagelse, fotograferingsstatus og "Registrér koncert".

## Installation

1. Upload `fotoindeks-0.3.0.zip` under **Plugins → Tilføj nyt → Upload plugin** og aktivér.
2. Gå til **Indstillinger → Permalinks**, og tryk **Gem** én gang. Det sikrer, at adressen `/admin` virker. Aktiveringen gør det normalt selv.
3. Åbn `https://ditdomæne.dk/admin`. Er du ikke logget ind, sendes du til WordPress-login og derefter tilbage til Fotoindeks.

**Krav:** WordPress 6.8+, PHP 8.2+ og MySQL 8.0+ (Simply.com opfylder dem). PHP-udvidelsen `intl` bruges til dansk sortering og fjernelse af accenter. Uden den bruges en reserve.

Ved aktivering oprettes:
- 44 tabeller med præfikset `wp_fi_` (migrationerne 0001–0003),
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
| Kategorier | Opret, omdøb, flyt, sammenlæg, deaktivér og slet. En kategori i brug (af personer, bands eller organisationer) kan ikke slettes, men skal sammenlægges eller deaktiveres. |
| Bands og organisationer | Samme liste som personerne: søgning, A–Å, filtre, sortering, `N`, `E` og papirkurv. Søgning på et medlems navn finder bandet ("Medlem: Selma Krogh"), og søgning på et band eller en klub finder personerne ("Medlem af Lavvande", "Tidligere tilknyttet Næstved Boldklub"). |
| Medlemmer | På bandets profil: **+ Eksisterende person** eller **+ Ny person**, med rolle, instrument og periode (år, måned, dag – kun det, du kender). **Afslut** sætter en slutdato og flytter personen til *Tidligere medlemmer*. Skifter en person rolle, så afslut det gamle medlemskab og opret et nyt – historikken overskrives aldrig. **Fjern** er kun til fejlregistreringer. Fra personens profil: **+ Band** / **+ Organisation**. |
| Begivenheder | Listen er sorteret med de nyeste først og kan filtreres på år, type, serie og synlighed. Datoer kan være usikre ("juli 2022", "2019"). Sted og serie genbruges automatisk, når navnet er det samme. Ved oprettelse foreslås serien ud fra navnet ("Nordlys Festival 2026" → *Nordlys Festival*), og der advares om en begivenhed med samme navn i samme år. |
| Deltagere | På begivenheden: **+ Tilføj deltager** søger i personer, bands og organisationer på én gang og kan oprette nye. Vælges et band, markerer du for hvert medlem *Individuelt*, *I gruppe*, *Ikke bekræftet* eller *Ikke med*. Fotograferingen kan skiftes direkte i tabellen, og billedgrænsen kan sættes for den enkelte deltager ved netop denne begivenhed. |
| Fotograferinger | **+ Fotografering** underopdeler en begivenhed (fx en scene). Deltagere vælges blandt begivenhedens deltagere. |
| Sådan registrerer du en koncert | **Registrér koncert** (på et band, en begivenhed eller i listerne): vælg eller opret bandet, vælg en eksisterende begivenhed eller skriv navn, dato og sted på en ny, markér medlemmerne, tilføj eventuelle nye medlemmer, og vælg synlighed. **Gem koncerten** gemmer alt på én gang – fejler noget, gemmes intet. Fælles link og billeder (trin 3–4) kommer i fase 4. |
| Synlighed på relationer | Hver deltagelse og hvert medlemskab har sin egen synlighed, og nye er *ikke-offentlige*. Udadtil gælder den strengeste af begivenheden, relationen og profilen ("Gælder: ikke-offentlig"). **Alle relationer → Anvend** sætter samme synlighed på alle deltagelser og fotograferinger i begivenheden. |

## Udvikling

```
plugin/fotoindeks/       Pluginet (PHP). includes/ er opdelt i Database, Domain, Rest, Admin, Security, Support.
admin-app/               Admin-appen i TypeScript. "npm install && npm run build" bygger til plugin/fotoindeks/assets/admin/.
tests/unit/run.php       Enhedstests uden WordPress (php tests/unit/run.php).
tests/integration/       Integrationstests mod en rigtig WordPress (run.sh).
tests/e2e/run.sh         Browsertest med Playwright mod en kørende installation (nulstiller databasen og indlæser testdata).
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
- **U3** Begivenheden er det bærende niveau. En fotografering er en valgfri underopdeling, og en deltager i en fotografering tilføjes også selve begivenheden.
- **U9** Klubber, landshold, partier, virksomheder m.m. er én tabel (organisationer) med en redigerbar type. Bands er en selvstændig tabel.
- **U11** Antallet af skjulte bandmedlemmer vises ikke udadtil (forberedt i de cachede tal; selve preview kommer i fase 5).
- Fotograferingsstatus pr. perspektiv: en manuel status gælder i alle perspektiver. Uden manuel status beregnes den kun ud fra det, perspektivet må se.
- "Ikke bekræftet" deltagelse tæller ikke som en fotografering (hverken i antal begivenheder eller datoer).
- Begivenheder uden dato sorteres sidst og samles under "Uden år".
- A–Å sorteres efter visningsnavnet (fx "Line Østergaard" under L). Tal og andre tegn samles under "0–9".

## Afvigelser fra udviklingsprompten

- **Byggeværktøj:** Admin-appen bygges med esbuild direkte i stedet for Vite (Vite bruger selv esbuild). Det giver én færdig JS-fil og én CSS-fil og kræver intet på serveren.
- **Arkivlink ved hurtig oprettelse** kommer i fase 4 sammen med arkivlinks og billeder.
- **Profilens faner:** Profilerne viser relationer og begivenheder som sektioner under hinanden i stedet for faner. Arkivlinks og billeder tilføjes i fase 4.
- **Registrér koncert:** Trin 3 (fælles Jottacloud-link) og 4 (billeder) kommer i fase 4. Trin 1, 2 og 5 er bygget.

## Kendte begrænsninger

- **Ikke kørt på rigtig MySQL endnu.** Udviklingsmiljøet kørte WordPress med WordPress' officielle SQLite-oversætter, fordi der ikke var en MySQL-server til rådighed. Alle 44 tabeller, migrationer, forespørgsler og tests er kørt igennem oversætteren, men MySQL-specifikke dele er **ikke afprøvet**: søgning med `FULLTEXT … WITH PARSER ngram` (koden bruger den kun på MySQL), den danske sortering `utf8mb4_da_0900_ai_ci` og fremmednøgler. Det skal testes på Simply.com eller en lokal MySQL 8, før pluginet tages i brug.
- Oversættelsesfiler (`.pot`/`.po`) laves i fase 7. Teksterne er indtil da på dansk direkte i koden.
- Tal pr. perspektiv (`pub_*` og `gk_*`) beregnes og opdateres nu ved hver ændring af deltagelse, synlighed, dato og papirkurv, og administrationen viser dem ("Set udefra: …"). Selve preview-visningen og dens filtrering bygges i fase 5 – indtil da vises intet udadtil.
- Billedgrænsen kan sættes på alle fire niveauer, men håndhæves først, når der kan uploades billeder (fase 4).
- Global søgning på tværs af typer findes i API'et (`/search`), men har endnu ingen egen skærm.
- Personer i papirkurven slettes ikke permanent automatisk. Permanent sletning og en egentlig papirkurv-side kommer i fase 6.

## Testrapport (3. december 2026, fase 3)

| Suite | Resultat | Miljø |
|---|---|---|
| Enhedstests (`tests/unit/run.php`) | **26 bestået**, 0 fejlet | PHP 8.3 |
| Integrationstests (`tests/integration/run.sh`) | **157 bestået**, 0 fejlet (70 fra fase 2 + 87 nye i `relations.php`) | WordPress 7.3-alpha, PHP 8.3, SQLite-oversætter |
| Browsertest (`tests/e2e/run.sh`) | **26 bestået**, 0 fejlet (kørt 3 gange i træk på frisk database) | Chrome via Playwright, 1440×900 og 390×844 |
| Opdatering fra 0.2.0 | Bestået: migration 0003 kører automatisk, og eksisterende data bevares | Installeret fra ZIP-filerne |
| Integrationstests mod den udpakkede `fotoindeks-0.3.0.zip` | 157 bestået | |
| `php -l` på alle PHP-filer | Ingen fejl | |
| TypeScript (`tsc --strict`) | Ingen fejl | |

Nyt i fase 3 – blandt de 87 integrationstests:
- Flere perioder for samme person i samme band; afsluttede medlemskaber; slutdato før startdato afvises.
- "Medlem af", "Tidligere medlem af", "Tilknyttet" og "Medlem: …" som forklaring i søgningen.
- Serie og sted genbruges uafhængigt af store/små bogstaver; serieforslag; dubletter kun i samme år.
- At bandet deltager, gør ikke medlemmerne fotograferede; individuel/gruppe/ikke bekræftet.
- **Ikke-offentlig begivenhed:** tæller i administrationen, men hverken i antal, seneste dato eller status set af offentligheden eller godkendte. "Kun godkendte" tæller kun for godkendte. Papirkurv og gendannelse genberegner.
- Registrér koncert opretter alt i én transaktion, og en fejl ruller alt tilbage (også nye personer).
- Rettigheder: anonym får 401 på de nye endpoints.

Acceptkriterier fra kravspecifikationens afsnit 50, der dækkes nu:
- **1** Person uden billeder ✔
- **2** Person med flere kategorier ✔
- **3** Oprettelse af et band ✔
- **4** Eksisterende personer som bandmedlemmer ✔
- **5** Nye personer direkte fra bandprofilen ✔
- **6** Historiske bandmedlemskaber ✔
- **7** Søgning efter et individuelt bandmedlem ✔
- **8** Søgning efter et band via et medlems navn ✔
- **9** Søgning efter en sportsudøver via en tidligere klub ✔
- **10** Begivenhed med flere kunstnere ✔
- **17** Fotografering uden billedlinks ✔
- **26** Administratorlogin ✔
- **31** Beskyttelse mod uautoriserede API-kald ✔
- **30** Beskyttelse af private relationer: delvist – tallene udadtil er korrekte; selve preview kommer i fase 5.

**Ikke testet:** rigtig MySQL 8, Simply.com, Safari/Firefox og rigtige mobiltelefoner.

## Changelog

- **0.3.0** (fase 3): bands, organisationer, medlemskaber med perioder, begivenheder, serier, steder, deltagelse, fotograferinger, status og tal pr. perspektiv, Registrér koncert, opslag og global søge-API. Migration 0003. Indlejrede transaktioner deltager nu i den ydre transaktion (rettelse: "Indsæt liste" var ikke "alt eller intet" på MySQL).
- **0.2.0** (fase 2): grundsystem, personregister, kategorier, søgning og administration på `/admin`.
