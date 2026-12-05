# Fotoindeks – plugin (version 0.4.0, fase 4)

Fotoindeks er et søgbart register over de personer, bands, organisationer og begivenheder, som en fotograf har fotograferet. Denne version indeholder **grundsystemet** (database, roller og adgang, personregistret, kategorier, dubletkontrol, søgning og administrationen på `/admin`) og **relationerne**: bands og medlemskaber med perioder, organisationer, begivenheder, serier, steder, fotograferinger, deltagelse, fotograferingsstatus og "Registrér koncert" – og **billeder og links**: beskyttet upload, billed-endpointet `/fi-billede/`, markeringer, billedgrænsen i lag, rækkefølge, primære billeder og arkivlinks.

## Installation

1. Upload `fotoindeks-0.4.0.zip` under **Plugins → Tilføj nyt → Upload plugin** og aktivér.
2. Gå til **Indstillinger → Permalinks**, og tryk **Gem** én gang. Det sikrer, at adresserne `/admin` og `/fi-billede/` virker. Aktiveringen og opdateringer gør det normalt selv.
   Billeder lægges i `wp-content/uploads/fotoindeks/`, som lukkes med en `.htaccess` (Apache, som Simply.com bruger). **Kør efter installation:** åbn adressen på en af filerne i mappen direkte i browseren – den skal give "Forbidden". Svarer den med billedet, er `.htaccess` ikke slået til.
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
| Sådan registrerer du en koncert | **Registrér koncert** (på et band, en begivenhed eller i listerne): vælg eller opret bandet, vælg en eksisterende begivenhed eller skriv navn, dato og sted på en ny, markér medlemmerne, tilføj eventuelle nye medlemmer, indsæt evt. et fælles Jottacloud-link og vælg billeder af bandet, og vælg synlighed. **Gem koncerten** gemmer band, begivenhed, medlemmer og deltagelse på én gang – fejler noget, gemmes intet. Linket og billederne gemmes lige efter (billedgrænsen gælder; afviste billeder vises i dialogen). |
| Billeder | På en profil: **Billeder pr. begivenhed → Billeder …** åbner billedhåndteringen for den person/det band ved den begivenhed. Træk filer ind (JPEG, PNG, WebP – upload én version, fx 1600–2000 px). Billeder over 2560 px skaleres ned, GPS og andre metadata fjernes, og filnavnet bliver billedets id. Tælleren viser fx "4 / 5 – standard". Fra begivenheden: **+ Upload billeder** med valg af, hvem der markeres, eller tallet under *Billeder / grænse* ud for en deltager. |
| Billedgrænsen | Gælder pr. person/band pr. begivenhed på tværs af fotograferinger. Mest specifik vinder: *personen ved begivenheden* → *personen* → *begivenheden* → *standarden* (Indstillinger, standard 5). Hvert niveau er *arv*, et tal eller *ingen grænse*. Et billede, der ville overskride grænsen, afvises med forklaring ("Ida har nået grænsen ved Nordlys 2025 (5, standard)"). At sænke en grænse sletter intet – der kan bare ikke tilføjes flere. |
| Markeringer og genbrug | Ét billede kan markeres med mange personer og bands uden ny upload. **Genbrug billede fra begivenheden** tilføjer profilen til et billede, der allerede er uploadet. Mærkaterne viser hver persons/bands antal ved begivenheden, fx "Jonas 5/5", og hvem der er over grænsen. **Gem billeder** gemmer alt samlet – fejler én regel, gemmes ingen af markeringerne. |
| Rækkefølge og primært billede | Træk billederne, eller brug ← →. Profilen viser de første 5 pr. begivenhed (indstilling), resten under "Vis alle". ★ vælger det primære billede (gul ramme), som også vises i lister og profilhovedet. |
| Arkivlinks | **Arkivlinks** i menuen, eller **+ Link** på en profil. Indsæt adressen på et Jottacloud-album, en mappe eller et galleri. Samme adresse gemmes kun én gang – findes den, genbruges linket. Ret adressen ét sted, så slår det igennem på alle profiler. Et link kan først slettes, når det ikke bruges nogen steder. Fotoindeks henter aldrig noget fra linket. |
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
- **Registrér koncert:** Trin 3 (link) og 4 (billeder) gemmes efter selve koncerten (filer kan ikke indgå i samme databasetransaktion). Billederne markeres med bandet; medlemmerne markeres bagefter.
- **Arkivlinkets begivenhed:** Feltet sættes automatisk, når linket knyttes til en begivenhed, i stedet for at vælges i formularen.

## Kendte begrænsninger

- **Ikke kørt på rigtig MySQL endnu.** Udviklingsmiljøet kørte WordPress med WordPress' officielle SQLite-oversætter, fordi der ikke var en MySQL-server til rådighed. Alle 44 tabeller, migrationer, forespørgsler og tests er kørt igennem oversætteren, men MySQL-specifikke dele er **ikke afprøvet**: søgning med `FULLTEXT … WITH PARSER ngram` (koden bruger den kun på MySQL), den danske sortering `utf8mb4_da_0900_ai_ci` og fremmednøgler. Det skal testes på Simply.com eller en lokal MySQL 8, før pluginet tages i brug.
- Oversættelsesfiler (`.pot`/`.po`) laves i fase 7. Teksterne er indtil da på dansk direkte i koden.
- Tal pr. perspektiv (`pub_*` og `gk_*`) beregnes og opdateres nu ved hver ændring af deltagelse, synlighed, dato og papirkurv, og administrationen viser dem ("Set udefra: …"). Selve preview-visningen og dens filtrering bygges i fase 5 – indtil da vises intet udadtil.
- **Låsning ved samtidige uploads** (`SELECT … FOR UPDATE`) bruges kun på MySQL og er derfor ikke afprøvet her. SQLite har kun én skriver ad gangen.
- **Billeder uden begivenhed** har ingen grænse (grænsen tælles pr. begivenhed).
- **`.htaccess`-beskyttelsen** er afprøvet med en udviklingsserver, der efterligner Apache. Den skal kontrolleres på Simply.com (se Installation).
- Billeder i papirkurven slettes ikke permanent automatisk. Filerne bliver liggende (beskyttet), indtil permanent sletning kommer i fase 6.
- Masseupload kører én fil ad gangen i browseren. Webhotellets uploadgrænse (`upload_max_filesize`) gælder pr. fil.
- Global søgning på tværs af typer findes i API'et (`/search`), men har endnu ingen egen skærm.
- Personer i papirkurven slettes ikke permanent automatisk. Permanent sletning og en egentlig papirkurv-side kommer i fase 6.

## Testrapport (5. december 2026, fase 4)

| Suite | Resultat | Miljø |
|---|---|---|
| Enhedstests (`tests/unit/run.php`) | **35 bestået**, 0 fejlet | PHP 8.3 |
| Integrationstests (`tests/integration/run.sh`) | **228 bestået**, 0 fejlet (157 fra fase 2–3 + 71 nye i `images.php`) | WordPress 7.3-alpha, PHP 8.3, SQLite-oversætter, GD |
| Browsertest (`tests/e2e/run.sh`) | **38 bestået**, 0 fejlet (kørt 3 gange i træk på frisk database) | Chrome via Playwright, 1440×900 og 390×844 |
| HTTP mod udviklingsserveren | Bestået (indgår i integrationstestene) | PHP's indbyggede server med en router, der efterligner Apaches `.htaccess` |
| `php -l` og `tsc --strict` | Ingen fejl | |

Nyt i fase 4:
- **Lagring:** filerne ligger i den lukkede mappe med billedets id som navn; over 2560 px skaleres ned, og originalen gemmes ikke; GPS fjernes fra alle størrelser (også når der ikke skaleres); kun JPEG, PNG og WebP – GIF og en tekstfil forklædt som `.jpg` afvises.
- **Endpointet:** offentligt billede → 200 med `Cache-Control: public` og ETag, 304 ved uændret; ikke-offentligt, i papirkurven, fra en ikke-offentlig begivenhed, eller når den offentlige del er slået fra → 404 (samme svar som et billede, der ikke findes); administrator → 200 med privat cache.
- **Lukkede veje:** direkte fil-adresse → 403; `/wp-json/wp/v2/media` viser ingen Fotoindeks-billeder (heller ikke for administratorer), enkeltopslag og vedhæftningsside → 404; `/wp-json/wp/v2/users`, `?author=1` og feeds → 404.
- **Billedgrænsen:** alle tilfælde fra `tests/fase1/billedgraense_spec.php` (standard, begivenhed, person ubegrænset, person ved begivenhed, grænse 0, standard ubegrænset, sænket grænse) er nu tests mod den rigtige kode; det sjette billede afvises uden at efterlade fil eller række; flere fotograferinger omgår ikke grænsen; band og medlem tælles hver for sig; gendannelse fra papirkurven over grænsen afvises; samlet gem er alt eller intet.
- **Arkivlinks:** normalisering, genbrug af samme adresse, udbyder genkendes, farlige adresser (`javascript:`, brugernavn i adressen m.fl.) afvises, kan ikke slettes i brug, effektiv synlighed følger profilen.

Acceptkriterier fra kravspecifikationens afsnit 50, der dækkes nu:
- **1–10** ✔ (fase 2–3)
- **11** Genbrug af et fælles Jottacloud-link ✔
- **12** Fem individuelle billeder ✔ (upload, i stedet for billedlinks, jf. beslutningen om manuelle links)
- **13** Afvisning af et sjette billede fra samme begivenhed ✔
- **14** Ingen omgåelse af grænsen gennem flere fotograferinger ✔
- **15** Fem bandbilleder og fem individuelle billeder pr. medlem ✔
- **16** Samme billede på flere personprofiler ✔
- **17** Fotografering uden billeder ✔
- **18** Visning af et billede, hvis fil mangler ("Billedet mangler") ✔ – eksterne billedadresser bruges ikke
- **19** Ændring af rækkefølgen ✔
- **20** Valg af primært billede ✔
- **26** Administratorlogin ✔
- **29** Beskyttelse af private billeder ✔ (fil-URL, medie-API, vedhæftningssider)
- **31** Beskyttelse mod uautoriserede API-kald ✔
- **30** Private relationer: delvist – tallene udadtil er korrekte; preview kommer i fase 5.

**Ikke testet:** rigtig MySQL 8 (herunder låsningen), Apache på Simply.com, Imagick (kun GD var installeret), Safari/Firefox og rigtige mobiltelefoner.

## Changelog

- **0.4.0** (fase 4): beskyttet billedlagring og `/fi-billede/`, metadata fjernes, billedgrænse i lag med låsning, markeringer, genbrug, rækkefølge, primære billeder, billedhåndtering i admin, arkivlinks (gemt én gang), trin 3–4 i Registrér koncert, lukning af medie-API, brugerliste, forfattersider og feeds.
- **0.3.0** (fase 3): bands, organisationer, medlemskaber med perioder, begivenheder, serier, steder, deltagelse, fotograferinger, status og tal pr. perspektiv, Registrér koncert, opslag og global søge-API. Migration 0003. Indlejrede transaktioner deltager nu i den ydre transaktion (rettelse: "Indsæt liste" var ikke "alt eller intet" på MySQL).
- **0.2.0** (fase 2): grundsystem, personregister, kategorier, søgning og administration på `/admin`.
