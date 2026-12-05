# Fotoindeks – plugin (version 0.5.0, fase 5)

Fotoindeks er et søgbart register over de personer, bands, organisationer og begivenheder, som en fotograf har fotograferet. Denne version indeholder **grundsystemet** (database, roller og adgang, personregistret, kategorier, dubletkontrol, søgning og administrationen på `/admin`) og **relationerne**: bands og medlemskaber med perioder, organisationer, begivenheder, serier, steder, fotograferinger, deltagelse, fotograferingsstatus og "Registrér koncert" – og **billeder og links**: beskyttet upload, billed-endpointet `/fi-billede/`, markeringer, billedgrænsen i lag, rækkefølge, primære billeder og arkivlinks.

## Installation

1. Upload `fotoindeks-0.5.0.zip` under **Plugins → Tilføj nyt → Upload plugin** og aktivér.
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
| Preview (temaet) | Installér og aktivér temaet **Fotoindeks-tema** (`fotoindeks-tema-0.5.0.zip`, se temaets LAESMIG). Forsiden viser arkivet som liste eller galleri; desuden bands, begivenheder, profiler, søgning, kontakt og login. Alt filtreres efter den besøgendes perspektiv. |
| Brugere og adgang | Menupunktet **Brugere og adgang**: offentlig del til/fra (standard fra = hele siden bag login), adgangsmåder (fælles adgangskode, invitationer, rollen Preview), loginvarighed (standard 30 dage), indeksering, kontaktoplysninger med egen synlighed og introtekst. **Skift fælles adgangskode** logger alle ud, der brugte den gamle. **Log alle ud** lukker alle preview-sessioner. |
| Invitationer | **+ Ny invitation** med modtager, udløb og evt. maks. antal besøg. Linket vises kun én gang – kopiér det, eller send det som mail (`wp_mail`; SMTP opsættes i `wp-config.php`/hos Simply.com). **Tilbagekald** lukker linket og modtagerens session med det samme. **Forny** genåbner samme link med ny udløbsdato. |
| Vis som preview | **Vis som offentlig/godkendt** på adgangsskærmen og **Se i preview** på profilerne åbner temaet. Administratorer ser en bjælke øverst, hvor perspektivet kan skiftes (også til en bestemt invitation), og **Vis skjulte** viser, hvad der er skjult på siden og hvorfor. |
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

## Testrapport (5. december 2026, fase 5)

| Suite | Resultat | Miljø |
|---|---|---|
| Enhedstests | **35 bestået**, 0 fejlet | PHP 8.3 |
| Integrationstests (`tests/integration/run.sh`) | **274 bestået**, 0 fejlet (229 fra fase 2–4 + 45 nye kontrakttests over HTTP i `preview.php`) | WordPress 7.3-alpha, PHP 8.3, SQLite-oversætter, udviklingsserver |
| Browsertest (`tests/e2e/run.sh`) | **45 bestået**, 0 fejlet (kørt 3 gange i træk på frisk database) | Chrome via Playwright, desktop og 390×844 |
| `php -l` (plugin og tema) og `tsc --strict` | Ingen fejl | |

Kontrakttestene (offentlig besøgende, godkendt bruger, invitation, administrator) beviser bl.a.:
- **Ikke-offentlig begivenhed med offentlige deltagere, offentligt billede og offentligt link** kan hverken ses eller spores: ikke i profiler, tal, første/seneste år, status, søgning (navn, sted, gammelt navn), årsfilter og årsliste, sitemap, billedadresser (404), `/wp-json/wp/v2/search` eller som direkte URL (samme 404 som en ukendt adresse – også byte for byte).
- Ingen interne noter, uid'er, private links, skjulte medlemmer eller ikke-offentlige billeder i nogen HTML-side eller API-svar; alle API-svar indeholder kun felter fra whitelisten (`Preview::ALLOWED_KEYS`).
- Et offentligt medlem med ikke-offentligt medlemskab nævnes ikke på bandets side, og skjulte medlemmer tælles ikke.
- "Vis kun basisoplysninger" giver kun navn, kategori, profession og land.
- Side kun for godkendte → login; godkendte ser den med mærkat, `noindex` og privat cache; offentlige sider må indekseres og caches offentligt.
- Session-cookie er HttpOnly og SameSite=Lax (Secure på https); kun hashen gemmes. Skift af adgangskode, tilbagekaldelse og udløb lukker adgang; maks. antal besøg overholdes; ukendt token giver samme neutrale svar.
- 5 forkerte adgangskoder låser IP'en i 15 minutter – også for den rigtige adgangskode.
- Offentlig del slået fra: forside → login, preview-API 401, billeder 404, intet sitemap, `robots.txt` lukker alt.
- Godkendte og offentlige kan ikke kalde administrationens API (401).

Acceptkriterier fra kravspecifikationens afsnit 50, der dækkes nu, ud over 1–20, 26, 29 og 31: **27** preview-login, **28** tilbagekaldelse af preview-adgang, **30** beskyttelse af private relationer, **32** søgning uden afsløring af private oplysninger og **33** responsivt layout (preview; testet i Chrome på desktop og 390 px) ✔. Tilbage til fase 6–7: 21–25 og 34. Se `docs/fase5-status.md`.

**Ikke testet:** rigtig MySQL 8 og Apache på Simply.com (herunder `.htaccess` og https/Secure-cookie), afsendelse af mail (kræver SMTP), Safari/Firefox og rigtige mobiltelefoner.

## Changelog

- **0.5.0** (fase 5): preview-API med whitelist-serializere (fotoindeks/v1/preview), preview-sider og adgangskontrol, fælles adgangskode, invitationer og sessioner, "Vis som preview" med skjulte poster og årsag, sitemap og robots.txt, skærmen Brugere og adgang, og temaet fotoindeks-tema. Billeder tæller udadtil kun, når også deltagelsen er synlig.
- **0.4.0** (fase 4): beskyttet billedlagring og `/fi-billede/`, metadata fjernes, billedgrænse i lag med låsning, markeringer, genbrug, rækkefølge, primære billeder, billedhåndtering i admin, arkivlinks (gemt én gang), trin 3–4 i Registrér koncert, lukning af medie-API, brugerliste, forfattersider og feeds.
- **0.3.0** (fase 3): bands, organisationer, medlemskaber med perioder, begivenheder, serier, steder, deltagelse, fotograferinger, status og tal pr. perspektiv, Registrér koncert, opslag og global søge-API. Migration 0003. Indlejrede transaktioner deltager nu i den ydre transaktion (rettelse: "Indsæt liste" var ikke "alt eller intet" på MySQL).
- **0.2.0** (fase 2): grundsystem, personregister, kategorier, søgning og administration på `/admin`.
