# Fotoindeks – plugin (version 1.6.0)

Fotoindeks er et søgbart register over de personer, bands, organisationer og begivenheder, som en fotograf har fotograferet: *Har jeg fotograferet denne person, hvornår, og hvor finder jeg billederne?* Det består af dette WordPress-plugin (data, regler, administration på `/admin` og API'er) og temaet **Fotoindeks-tema** (preview-siderne for offentlige besøgende og godkendte brugere). Originalbillederne bliver i Jottacloud, som der linkes til; i Fotoindeks lægges kun de udvalgte billeder, der skal vises.

Funktioner: personregister med aliaser, kategorier og dubletkontrol · bands, organisationer og medlemskaber med perioder · begivenheder, serier, steder og fotograferinger · fotograferingsstatus · beskyttede billeder med billedgrænse i lag · arkivlinks · preview med tre perspektiver (administrator, godkendt, offentlig), fælles adgangskode og invitationer · oversigter med gruppering, masseredigering, import, eksport, dubletsammenlægning, statistik, papirkurv, datakvalitet, backup og systemtjek.

**Vejledninger:** [Deployment på Simply.com](docs/deployment-simply.md) · [Backup og gendannelse](docs/backup-og-gendannelse.md) · [Manuelle tests på serveren](docs/manuelle-tests.md)

## Installation

Den fulde vejledning til Simply.com (PHP, database, `wp-config.php`, SSL, cron og mail) står i [deployment-simply.md](docs/deployment-simply.md). Kort:

1. Upload `fotoindeks-1.6.0.zip` under **Plugins → Tilføj nyt → Upload plugin** og aktivér.
2. Gå til **Indstillinger → Permalinks**, og tryk **Gem** én gang. Det sikrer, at adresserne `/admin` og `/fi-billede/` virker. Aktiveringen og opdateringer gør det normalt selv.
   Billeder lægges i `wp-content/uploads/fotoindeks/`, som lukkes med en `.htaccess` (Apache, som Simply.com bruger). **Kør efter installation:** åbn adressen på en af filerne i mappen direkte i browseren – den skal give "Forbidden". Svarer den med billedet, er `.htaccess` ikke slået til.
3. Åbn `https://ditdomæne.dk/admin`. Er du ikke logget ind, sendes du til WordPress-login og derefter tilbage til Fotoindeks.
4. Installér og aktivér temaet `fotoindeks-tema-1.6.0.zip`.
5. **Værktøjer → Systemtjek:** alle punkter skal være OK, før siden tages i brug. Tjekket kontrollerer bl.a. PHP- og MySQL-version, dansk sortering, søgeindeks, fremmednøgler, https, at billedfilerne ikke kan hentes direkte, permalinks og cron.

**Krav:** WordPress 6.8+, PHP 8.2+ og MySQL 8.0+ (Simply.com opfylder dem). PHP-udvidelsen `intl` bruges til dansk sortering og fjernelse af accenter. Uden den bruges en reserve.

Ved aktivering oprettes:
- 52 tabeller med præfikset `wp_fi_` (migrationerne 0001–0007),
- en daglig oprydning (WP-Cron `fotoindeks_daily`),
- 43 standardkategorier, 12 begivenhedstyper, 8 organisationstyper og Jottacloud som standardarkivudbyder,
- rollerne **Fotoindeks-administrator** (fuld adgang til Fotoindeks, ikke til resten af WordPress), **Fotoindeks-medarbejder** (Læser, Redaktør eller Tilpasset – se *Brugere og rettigheder*) og **Preview** (kan se de sider og oplysninger, der er markeret *Kun godkendte*). WordPress-administratorer har også fuld adgang.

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
| Motiver (genrefotos m.m.) | **Motiver** i menuen er til billeder, der ikke handler om en bestemt person: genrefotos, steder og byer, bygninger, natur og landskab, stemning, dyr og trafik – fx *Politibiler*, *Næstved bymidte* eller *Efterår i skoven*. Et motiv har navn, type, sted, emneord, beskrivelse, synlighed og arkivlinks, og det kan deles med adgangsgrupper. **+ Tilføj billeder** på motivet uploader (eller henter fra mediebiblioteket) med fælles emneord, sted, dato og billedtekst. ★ vælger forsidebilledet. Et billede kan have flere motiver og samtidig være markeret med personer og bands: klik på billedet → **+ Markér** → vælg et motiv. Der er ingen billedgrænse for motiver. |
| Løse billeder og billedarkivet | **Billeder** i menuen viser hele billedarkivet. Søg i billedtekst, emneord, sted og motivnavn ("Axeltorv regn" finder billeder med begge ord), og filtrér på år, synlighed og **Løse billeder** (uden person, band, motiv og begivenhed). **+ Upload løse billeder** gemmer billeder uden tilknytning – med emneord, sted, dato og evt. motiver. Løse billeder uden motiv vises ikke i preview; giv dem et motiv, hvis de skal kunne ses udefra. |
| Arkivlinks | **Arkivlinks** i menuen, eller **+ Link** på en profil. Indsæt adressen på et Jottacloud-album, en mappe eller et galleri. Samme adresse gemmes kun én gang – findes den, genbruges linket. Ret adressen ét sted, så slår det igennem på alle profiler. Et link kan først slettes, når det ikke bruges nogen steder. Fotoindeks henter aldrig noget fra linket. |
| Preview (temaet) | Installér og aktivér temaet **Fotoindeks-tema** (`fotoindeks-tema-1.6.0.zip`, se temaets LAESMIG). Forsiden viser arkivet som liste eller galleri; desuden bands, begivenheder, profiler, søgning, kontakt og login. Alt filtreres efter den besøgendes perspektiv. |
| Brugere og adgang | Menupunktet **Brugere og adgang**: offentlig del til/fra (standard fra = hele siden bag login), adgangsmåder (fælles adgangskode, invitationer, rollen Preview), loginvarighed (standard 30 dage), indeksering, kontaktoplysninger med egen synlighed og introtekst. **Skift fælles adgangskode** logger alle ud, der brugte den gamle. **Log alle ud** lukker alle preview-sessioner. |
| Invitationer | **+ Ny invitation** med modtager, udløb og evt. maks. antal besøg. Linket vises kun én gang – kopiér det, eller send det som mail (`wp_mail`; SMTP opsættes i `wp-config.php`/hos Simply.com). **Tilbagekald** lukker linket og modtagerens session med det samme. **Forny** genåbner samme link med ny udløbsdato. |
| Adgangsgrupper | **Brugere og adgang → + Ny gruppe**, fx *Kollegaer*. En gruppe ser alt **Offentligt** plus det **Kun godkendte**, der er delt med den – aldrig noget **Ikke-offentligt**, heller ikke når det er delt. Del fra posten selv: knappen **Del med gruppe …** i hovedet på en person, et band, en organisation, en begivenhed eller et arkivlink (*Delt med Kollegaer*, grøn, når delingen har betydning). Ved en begivenhed kan du sætte flueben ved *Del også deltagerne*. Hvad gruppen ser af en delt post: selve posten og det "Kun godkendte", der hører til den (deltagelser, billeder af den delte person eller ved den delte begivenhed, links). Andre "Kun godkendte" poster, der nævnes, vises ikke, før de også er delt. Tal, år og datoer udadtil tæller kun det, gruppen kan se. **Se delt** viser alt, der er delt med gruppen, og **Vis som** åbner preview som gruppen. |
| Login for en gruppe | Fire måder, der kan bruges samtidig: **1)** Gruppens egen kode (sæt den i gruppen; mindst 8 tegn og forskellig fra den fælles adgangskode og andre gruppers koder – ny kode logger alle ud, der brugte den gamle). **2)** **Brugere med egen kode**: **+ Ny bruger** med navn, mail, kode og hvad brugeren ser (en gruppe eller alle godkendte). Brugeren logger ind på login-siden med mail og kode; koden gemmes kun som hash. **3)** **Login-link til mail**: skriv maildomæner på gruppen (fx `avisen.dk`). Skriver nogen en mail på domænet på login-siden, sendes et link, der virker én gang i 30 minutter; man trykker **Log ind** på siden, så mailprogrammers linkscannere ikke bruger linket. Login-siden svarer det samme, uanset om domænet giver adgang. Offentlige mailtjenester (gmail.com, hotmail.com …) kan ikke bruges. **4)** **Invitation** til gruppen: vælg gruppen under *Ser* i invitationen. Sletter du en gruppe, bliver alle i den logget ud, delingerne fjernes, og brugerne ser intet, før de får en ny gruppe. |
| Brugere og rettigheder | **Brugere og adgang → Brugere → + Ny bruger**. Vælg **Rettighed**: **Kun se siden (preview)** – ser preview (en gruppe eller alt "Kun godkendte"); **Læser i administrationen** – ser alt i administrationen, også ikke-offentligt, men kan ikke rette; **Redaktør** – kan registrere og rette personer, bands, organisationer og begivenheder, billeder, arkivlinks, kategorier, masseredigering og dubletter; **Tilpasset** – du krydser selv af under *Må rette i* (registrere, billeder, arkivlinks, kategorier, masseredigering, dubletter, import, eksport og backup, slette endeligt, dele med grupper, brugere/adgang/indstillinger). Ændrer du krydserne på en Læser eller Redaktør, bliver den til Tilpasset. Serveren afviser alt, brugeren ikke har ret til ("Du har ikke rettighed til dette (Import)"), og knapperne skjules i appen. Medarbejdere logger ind med mail og kode på `/admin` (eller login-siden). Skifter du rettighed fra/til preview, logges brugeren ud. Administratorer oprettes stadig i WordPress og kan ikke ændres herfra. |
| Kode eller login-link | **Der sendes aldrig mail, når du opretter en bruger.** Vælg **Med en kode, som jeg laver og giver videre** – skriv koden, eller tryk **Lav en kode** (fx `k7m2-p9xq-4tbn`), og giv den selv til personen. Eller vælg **Med login-link** (kun preview-brugere): brugeren har ingen kode, men skriver sin mail på login-siden og får et engangslink (30 minutter). Login-link virker ikke til administrationen. |
| Vis som preview | **Vis som offentlig/godkendt** på adgangsskærmen og **Se i preview** på profilerne åbner temaet. Administratorer ser en bjælke øverst, hvor perspektivet kan skiftes (også til en gruppe eller en bestemt invitation), og **Vis skjulte** viser, hvad der er skjult på siden og hvorfor. |
| Oversigter | Menupunktet **Oversigter**: personer, bands, organisationer, begivenheder og billeder. **Gruppér** (fx kategori, år, sted, person), **Sortér** og **Derefter** (to niveauer, ↑/↓ skifter retning) og **+ Filter** (flere værdier = *eller*, flere felter = *og*; tal, år og datoer som interval). En post med flere værdier (fx to kategorier) står under hver gruppe med "Også under …", men tælles kun én gang i totalen. Klik på en gruppe for at folde den sammen. Hele visningen står i adressen. |
| Gemte visninger | **Gem visning** gemmer type, søgning, filtre, gruppering og sortering under et navn; vælg den igen i **Gemte visninger**. |
| Masseredigering | Markér rækker (eller **Vælg alle N** for alle filtrerede, højst 2.000), og tryk **Masseredigér**: synlighed, kategori til/fra, tags til/fra, status, grundoplysninger og billedgrænse. **Se konsekvenser** viser, hvor mange der faktisk ændres, og hvad der ændrer sig udefra (fx "3 personer viser færre begivenheder offentligt", "10 billeder bliver skjult offentligt") – før noget gemmes. Ændringen logges. |
| Eksport | Fra en oversigt: **Eksportér → Excel/CSV/JSON** med de aktuelle filtre. Hele registret: **Værktøjer → Eksport og backup**. CSV bruger semikolon og UTF-8 med BOM (åbner korrekt i dansk Excel). Celler, der ligner formler, gøres ufarlige. |
| Import | **Værktøjer → Import**: vælg type og en CSV- eller Excel-fil (.xlsx; læses i browseren). Kolonnerne matches automatisk efter overskrifterne og kan rettes. **Gennemgå** viser hver række som *Ny*, *Findes* (uid, navn eller alias), *Dublet i filen* eller *Fejl*, med advarsler, mulige dubletter og forskelle. Intet overskrives automatisk: fundne rækker springes over, medmindre du vælger *Udfyld tomme felter* eller *Overskriv* for dem. Lister lægges altid til. Gemmes i bidder á 200 med importhistorik. **Hent skabelon** giver en CSV med kolonnerne. |
| Dubletter | **Værktøjer → Dubletter** finder personer og bands med navne eller aliaser, der ligner hinanden (≥ 85 %). **Behold denne** viser først, hvad der flyttes, og hvilke forskelle der er (værdien fra den beholdte vinder), og lægger så sammen: aliaser, nationaliteter, kategorier, tags, medlemskaber, deltagelser (den stærkeste beholdes), fotograferinger, billeder og arkivlinks flyttes; tomme felter udfyldes; den anden post lægges i papirkurven, og dens navn bliver et alias. **Ikke dubletter** skjuler parret. |
| Statistik | **Værktøjer → Statistik**: registrerede personer, unikke personer ved begivenheder, faktisk fotograferede (individuelt eller i gruppe) og individuelt fotograferede; bands, begivenheder, fotograferinger, deltagelser og offentligt synlige; pr. år (begivenheder, fotograferinger, billeder, deltagelser, unikke og nye personer, bands), pr. kategori, mest fotograferede personer, bands og serier, og billeder/links. Filtrér på periode, kategori, band eller person. |
| Papirkurv | **Værktøjer → Papirkurv** samler alt slettet (personer, bands, organisationer, begivenheder, billeder). **Gendan** eller **Slet endeligt**. Endelig sletning fjerner kun posten og dens egne koblinger – aldrig fælles begivenheder, billeder eller links. En begivenhed med billeder kan først slettes endeligt, når billederne er slettet eller flyttet. |
| Datakvalitet | **Værktøjer → Datakvalitet**: personer uden kategori, nationalitet eller begivenheder, offentlige personer der står tomme udefra, manuel status, bands uden medlemmer, begivenheder uden år, sted, type eller deltagere, umarkerede billeder, ubrugte arkivlinks og mulige dubletter – med links til posterne. |
| Standardsynlighed | Nye registreringer – personer, bands, organisationer, begivenheder, deltagelser, fotograferinger, billeder, arkivlinks og eksterne links – får **Kun godkendte**, når du ikke vælger andet. Standarden ændres under **Brugere og adgang → Synlighed for nye registreringer** og gælder straks. Eksisterende registreringer ændres aldrig af indstillingen. |
| Link til originalen pr. billede | Klik på et billede (fx i begivenhedens galleri) og indsæt adressen i **Link til originalen (fx i Jottacloud)** – fx et delingslink til netop det billede. **Åbn ↗** tester linket. En adresse, der allerede findes, genbruges; ellers oprettes et nyt arkivlink af typen *Enkelt billede* med billedets synlighed. Ændrer du adressen på et billede, der deler album-link med andre, får kun dette billede det nye link. Tøm feltet for at fjerne linket, eller brug **Vælg eksisterende …**. I preview åbner et klik på billedet originalen i en ny fane, og billedet er mærket **Original ↗** – kun for dem, der må se linket (linkets egen synlighed gælder). Billeder uden link kan ikke klikkes; den store udgave på WordPress åbnes aldrig fra preview. |
| Billeder fra mediebiblioteket | Billeder, der allerede ligger i WordPress' mediebibliotek, kan hentes ind tre steder: i en deltagers **Billeder / grænse**, under begivenhedens **+ Tilføj billeder** og i **Registrér koncert**. Tryk **Vælg fra mediebiblioteket …**, søg, og markér et eller flere billeder. Billedet **kopieres** ind i Fotoindeks som en upload: EXIF og GPS fjernes, store billeder skaleres til 2.560 px (WordPress' fulde original bruges, ikke den nedskalerede "-scaled"-udgave), billedteksten følger med, og billedgrænsen gælder. Billeder, der er hentet ind før, er markeret. **Vigtigt:** originalen i mediebiblioteket ligger stadig i den almindelige uploadmappe og kan hentes af alle, der kender adressen. Vælg *Slet originalerne fra mediebiblioteket bagefter*, hvis det ikke må ske – originaler, der bruges i et indlæg, en side eller som udvalgt billede, slettes aldrig og vises med begrundelse. |
| Systemtjek | **Værktøjer → Systemtjek** viser for hvert punkt *OK*, *Advarsel* eller *Fejl* med et konkret råd. Kør det efter installation, efter opdateringer og når noget opfører sig mærkeligt. |
| Mobil | På telefonen åbner ☰ øverst menuen. Lister og profiler vises som to skærme ("‹ Til listen"). |
| Backup | **Værktøjer → Eksport og backup → Hent backup (JSON)** (alle data med uid'er) eller **med billeder (ZIP)**. Se *Backup og gendannelse* nedenfor. |
| Synlighed på relationer | Hver deltagelse og hvert medlemskab har sin egen synlighed, og nye får standardsynligheden (*Kun godkendte*, se nedenfor). Udadtil gælder den strengeste af begivenheden, relationen og profilen ("Gælder: ikke-offentlig"). **Alle relationer → Anvend** sætter samme synlighed på alle deltagelser og fotograferinger i begivenheden. |

## Sådan giver du en billedredaktør adgang

En billedredaktør eller assistent, der skal registrere og redigere i Fotoindeks, men ikke røre resten af WordPress:

1. Gå til WordPress' kontrolpanel (`/wp-admin`) → **Brugere → Tilføj ny**.
2. Udfyld brugernavn og mail, og vælg rollen **Fotoindeks-administrator**. Brug en stærk adgangskode (WordPress foreslår en).
3. Send adgangen til personen. De logger ind på `https://ditdomæne.dk/admin` og ser kun Fotoindeks – ikke indlæg, plugins, temaer eller indstillinger.
4. Alt, de gør, står i revisionsloggen (Overblik → Aktivitet).
5. Når samarbejdet stopper: **Brugere** → vælg personen → **Slet**, og overfør eventuelt indholdet til dig selv. Registreringerne i Fotoindeks bevares.

Skal en person kun **se** ikke-offentlige oplysninger markeret *Kun godkendte* (fx en redaktion, der skal finde billeder), så giv dem i stedet en **invitation** under *Brugere og adgang* (personligt link med udløb, kan tilbagekaldes) eller rollen **Preview**. De kan aldrig se det, der er *Ikke-offentligt*, og kommer ikke ind i administrationen.

## Arkitektur

- **Plugin** (`plugin/fotoindeks/`): PHP 8.2 med namespace `Fotoindeks\`. `Database` (migrationer, transaktioner), `Domain` (regler og forespørgsler pr. emne – personer, bands, begivenheder, deltagelse, status, billeder, grænser, oversigter, import/eksport, backup …), `Rest` (administrationens API under `fotoindeks/v1/admin`, alle med `permission_callback` og nonce), `Preview` (temaets data via whitelist-serializere, adgangsstyring og ruter), `Access` (adgangskode, invitationer, sessioner), `Media` (beskyttet lagring og `/fi-billede/`), `Security` (roller, loginbegrænsning, lukning af WordPress' egne udgange), `Tools` (downloads, oprydning, systemtjek).
- **Data** ligger i egne tabeller med præfikset `wp_fi_` (45 tabeller, versionsnummererede migrationer 0001–0004, InnoDB, fremmednøgler). Alle poster har et stabilt `uid` (ULID). Sletning er blød (papirkurv). Tal og status pr. perspektiv (admin, godkendt, offentlig) caches på personer og bands, så en ikke-offentlig begivenhed aldrig kan skinne igennem i tal eller datoer.
- **Billeder** er almindelige WordPress-vedhæftninger i `wp-content/uploads/fotoindeks/` (lukket med `.htaccess`, metadata fjernet) og vises kun via `/fi-billede/{uid}/{størrelse}`, der tjekker synligheden.
- **Administrationen** er en TypeScript-app (bygget med esbuild til én JS- og én CSS-fil) i en egen side på `/admin` med streng Content Security Policy.
- **Temaet** læser aldrig databasen selv; det får alle data fra pluginets preview-lag, som kun udleverer whitelistede felter.

## Backup og gendannelse

**Hvad er med:** alle Fotoindeks-tabeller (personer, bands, organisationer, begivenheder, relationer, medlemskaber, kategorier, tags, steder, serier, billedregistreringer, arkivlinks, gemte visninger, importhistorik og revisionslog) med deres id'er og uid'er, samt indstillingerne. **Ikke med:** den fælles adgangskode, aktive sessioner, loginforsøg og invitationstokens (gamle invitationer kan ikke genaktiveres – lav nye), og søgeindekset, som bygges igen. JSON-backuppen indeholder ikke billedfilerne; ZIP-varianten har dem i mappen `billeder/` (fuld størrelse, uden EXIF/GPS, navngivet efter billedets uid).

**Anbefaling:** Hent en JSON-backup jævnligt, og tag desuden Simply.com's database- og filbackup. Gem filerne et sikkert sted (de indeholder interne noter).

Den fulde vejledning – også `mysqldump`, Simply.com's backup og flytning til en ny server – står i [backup-og-gendannelse.md](docs/backup-og-gendannelse.md).

**Gendannelse på samme installation**
1. **Værktøjer → Eksport og backup → Gendan fra backup**, og vælg JSON-filen (eller `backup.json` fra ZIP-filen).
2. Tjek oversigten (antal pr. tabel nu og i backuppen). Backuppen skal have samme databaseversion som pluginet; ellers afvises den.
3. Skriv **GENDAN**, og tryk **Gendan**. Alle nuværende Fotoindeks-data erstattes i én transaktion; fejler noget, ændres intet. Før gendannelsen gemmes en sikkerhedskopi i `wp-content/uploads/fotoindeks/backups/` (beskyttet med `.htaccess`).
4. Søgeindeks og tal bygges op igen automatisk.

**Gendannelse på en ny installation** (fx efter flytning): installér samme pluginversion, gendan JSON-filen som ovenfor, og læg billederne tilbage: Billedregistreringerne peger på WordPress-vedhæftninger, som ikke er med i JSON-filen. Brug derfor Simply.com's fil- og databasebackup til at flytte hele WordPress (anbefalet), eller kontakt udvikleren for at genindlæse billederne fra ZIP-filen. Skærmen viser, hvor mange billeder der mangler en fil.

## Udvikling

```
plugin/fotoindeks/       Pluginet (PHP). includes/ er opdelt i Database, Domain, Rest, Admin, Security, Support.
admin-app/               Admin-appen i TypeScript. "npm install && npm run build" bygger til plugin/fotoindeks/assets/admin/.
tests/unit/run.php       Enhedstests uden WordPress (php tests/unit/run.php).
tests/integration/       Integrationstests mod en rigtig WordPress (run.sh).
tests/e2e/run.sh         Browsertest med Playwright mod en kørende installation (nulstiller databasen og indlæser testdata).
tests/seed.php           Fiktive testdata.
```

REST-API: `/wp-json/fotoindeks/v1/admin/...` kræver rettigheden `fotoindeks_admin` og WordPress' REST-nonce. Preview-API'et ligger under `/wp-json/fotoindeks/v1/preview/...` og deler ingen kode med administrationens API.

Testsuiten køres med en lokal WordPress og udviklingsserveren på `http://localhost:8890`: `php tests/unit/run.php`, `tests/integration/run.sh` og `tests/e2e/run.sh` (Playwright og Chrome). Testdata er fiktive (`tests/seed.php`).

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
- **Excel i browseren uden SheetJS:** Importen læser .xlsx med en lille indbygget læser (browserens egen `DecompressionStream` + XML), og eksporten laver .xlsx på serveren med PHP's ZipArchive. SheetJS kunne ikke installeres i udviklingsmiljøet, og løsningen kræver ingen tredjepartskode. Gamle .xls-filer understøttes ikke (gem som .xlsx eller CSV).
- **Oversigternes motor:** Filtre hentes med SQL pr. felt, mens sortering, gruppering og sidedeling sker i PHP. Det er enkelt og hurtigt nok til arkivets størrelse (målt ~60 ms på testdata); ved meget store arkiver (50.000 personer) bør det måles på Simply.com.
- **Ingen oversættelsesfiler (`.pot`/`.po`/`.mo`):** Brugerfladen er på dansk direkte i koden. Fotoindeks er et dansk værktøj til én fotograf, og at lægge de mange hundrede tekster om til engelske kildetekster med danske oversættelser ville give en stor risiko for fejl uden gevinst for brugeren. Skal systemet på et andet sprog, er det et selvstændigt stykke arbejde.
- **Tests:** I stedet for PHPUnit og wp-env bruges egne testkørere mod en rigtig WordPress (samme dækning, ingen ekstra afhængigheder). Kun PHP 8.3 var tilgængelig; koden bruger ingen funktioner fra efter PHP 8.2 (kontrolleret), men 8.2 og 8.4 er ikke kørt.
- **Statistikfiltre:** Periode, kategori, band og person. Filtrering på en enkelt begivenhed giver ikke mening i statistikken – brug Oversigter (fx personer filtreret på begivenhed).
- **Arkivlinkets begivenhed:** Feltet sættes automatisk, når linket knyttes til en begivenhed, i stedet for at vælges i formularen.

## Kendte begrænsninger

- **Ikke kørt på rigtig MySQL endnu.** Udviklingsmiljøet kørte WordPress med WordPress' officielle SQLite-oversætter, fordi der ikke var en MySQL-server til rådighed. Alle 45 tabeller, migrationer, forespørgsler og tests er kørt igennem oversætteren, men MySQL-specifikke dele er **ikke afprøvet**: søgning med `FULLTEXT … WITH PARSER ngram` (koden bruger den kun på MySQL), den danske sortering `utf8mb4_da_0900_ai_ci` og fremmednøgler. Det kontrolleres på serveren med **Værktøjer → Systemtjek** og tjeklisten i `docs/manuelle-tests.md`, før pluginet tages i brug.
- Tal pr. perspektiv (`pub_*` og `gk_*`) beregnes og opdateres nu ved hver ændring af deltagelse, synlighed, dato og papirkurv, og administrationen viser dem ("Set udefra: …"). Selve preview-visningen og dens filtrering bygges i fase 5 – indtil da vises intet udadtil.
- **Låsning ved samtidige uploads** (`SELECT … FOR UPDATE`) bruges kun på MySQL og er derfor ikke afprøvet her. SQLite har kun én skriver ad gangen.
- **Gendannelse af billedfiler:** JSON-backuppen gendanner alle data, men billedfilerne følger med WordPress' vedhæftninger. Flyt hele WordPress med Simply.com's backup ved en ny server; ZIP-filen er et arkiv af billederne, ikke en automatisk genindlæsning.
- **Masseredigering** er begrænset til 2.000 rækker ad gangen, så den kan nå at blive færdig inden for Simply.com's tidsgrænse for PHP.
- **Billeder uden begivenhed** har ingen grænse (grænsen tælles pr. begivenhed).
- **`.htaccess`-beskyttelsen** er afprøvet med en udviklingsserver, der efterligner Apache. Den skal kontrolleres på Simply.com (se Installation).
- Billeder i papirkurven slettes ikke permanent automatisk. Filerne bliver liggende (beskyttet), indtil permanent sletning kommer i fase 6.
- Masseupload kører én fil ad gangen i browseren. Webhotellets uploadgrænse (`upload_max_filesize`) gælder pr. fil.
- Global søgning på tværs af typer findes i API'et (`/search`), men har endnu ingen egen skærm.
- Personer i papirkurven slettes ikke permanent automatisk. Permanent sletning og en egentlig papirkurv-side kommer i fase 6.

## Testrapport (6. december 2026, version 1.6.0)

Hver test er markeret som bestået, ikke bestået eller ikke gennemført. Intet er påstået testet, som ikke er kørt.

| Suite | Resultat | Miljø |
|---|---|---|
| `php -l` på alle 80 PHP-filer (og de 69 i ZIP-filerne efter udpakning) | **0 fejl** | PHP 8.3 |
| `tsc --strict` (admin-appen) | **0 fejl** | TypeScript 5 |
| Enhedstests (`php tests/unit/run.php`) | **35 bestået**, 0 ikke bestået | PHP 8.3 |
| Integrationstests (`tests/integration/run.sh`) | **528 bestået**, 0 ikke bestået (heraf 21 for mediebiblioteket i 1.1.0, 4 for billedlinks i 1.2.0, 9 for standardsynlighed i 1.3.0, 53 for adgangsgrupper i 1.4.0, 25 for brugerrettigheder i 1.5.0 og 23 for motiver og løse billeder i 1.6.0) | WordPress 7.3-alpha, PHP 8.3, SQLite-oversætter, udviklingsserver |
| – heraf sikkerhed (`security.php`, nye i 1.0.0) | **32 bestået** | se nedenfor |
| Browsertest, administration (`ui_test.py`) | **45 bestået**, 0 ikke bestået | Chrome via Playwright |
| Browsertest, værktøjer (`tools_test.py`) | **30 bestået**, 0 ikke bestået (heraf 2 for mediebiblioteket i 1.1.0, 1 for billedlinks i 1.2.0, 1 for standardsynlighed i 1.3.0, 1 for billedklik i 1.3.1, 2 for adgangsgrupper i 1.4.0, 1 for brugerrettigheder i 1.5.0 og 1 for motiver i 1.6.0) | Chrome via Playwright |
| Mobil- og tablettest (`mobile_test.py`, nye i 1.0.0) | **9 bestået**, 0 ikke bestået | Chrome, 390 × 844, 412 × 915 og 768 × 1024 |
| Browsertestene samlet | Kørt 2 gange i træk på frisk database, begge bestået | |
| Opgradering 0.6.1 → 1.0.0 | **Bestået**: data uændrede (kontrolsum), versioner opdateret | ZIP-filerne |

**Sikkerhedstestene** viser bl.a.:
- *XSS:* Navne, aliaser, professioner, tags, steder og beskrivelser med `<script>` og `onerror` escapes på alle preview-sider, i søgning og login, og i administrationen (ingen dialog eller indsat element i browseren). Preview-siderne og administrationen sender en streng Content Security Policy uden inline-scripts samt `nosniff` og `X-Frame-Options`.
- *SQL-injektion:* 600+ ondsindede parametre (anførselstegn, `OR 1=1`, `DROP TABLE`, `SLEEP`, nulbytes, 5.000 tegn, stinavigation) til alle liste-, filter-, søge- og statistik-endpoints og preview-siderne giver hverken databasefejl eller 500, og "OR 1=1" afslører ingen skjulte personer.
- *CSRF og adgang:* Administrationens API afviser kald uden eller med forkert nonce (intet oprettes). Downloads (backup og eksport) kræver nonce og administrator. Abonnent og preview-bruger kommer hverken ind i administrationen, API'et eller downloads. Login-siden sender aldrig videre til et andet domæne.
- *Upload:* PHP forklædt som JPEG, GIF med PHP, SVG og falske billeder afvises. Ingen PHP-filer i billedmappen (bortset fra den tomme `index.php`), billedfiler kan ikke hentes direkte (403), og `/fi-billede/` kan ikke bruges til stinavigation.
- *URL'er:* `javascript:`, `data:`, `vbscript:`, `ftp:` og brugernavn/kode i adressen afvises i arkivlinks og eksterne links.
- *WordPress' egne udgange:* brugerliste, medie-API, forfattersider, feeds, kerne-sitemap og XML-RPC afslører intet.
- *Hemmeligheder:* ingen nøgler eller tokens i repoet; ingen adgangskoder i revisionsloggen; backup uden adgangskode-hash, sessioner og loginforsøg.
- *Systemtjek:* finder manglende https og bekræfter, at billedfilerne er lukket; kræver administrator.

**Acceptkriterier** fra kravspecifikationens afsnit 50: 1–34 er dækket af automatiske tests i udviklingsmiljøet. **33** (responsivt layout) er testet i Chrome i tre bredder; rigtige telefoner står på den manuelle tjekliste. **34** (data bevares ved deployment) er testet med opgraderinger 0.2 → … → 1.0.0 og gendannelse af backup.

**Ikke gennemført (kræver webhotellet, enheder eller mail)** – se den præcise fremgangsmåde i [docs/manuelle-tests.md](docs/manuelle-tests.md):
- MySQL 8 og Apache hos Simply.com: dansk sortering, FULLTEXT ngram, fremmednøgler, `SELECT … FOR UPDATE` ved samtidige uploads, `.htaccess`, https og Secure-cookie, tidsgrænser ved store importer. **Værktøjer → Systemtjek** kontrollerer de fleste automatisk på serveren.
- PHP 8.2 og 8.4 (koden bruger ingen funktioner fra efter 8.2; kontrolleret ved gennemsyn).
- Safari, Firefox, rigtige iPhones, Android-telefoner og iPads.
- Afsendelse af invitationer og login-links med mail (i testene opfanges mailen; selve afsendelsen kræver SMTP hos Simply.com).

## Changelog

- **1.6.0**: Genrefotos og lignende: nyt register **Motiver** (8 typer, fx genrefoto, sted, natur og stemning) med billeder, forsidebillede, emneord, sted, arkivlinks og deling med grupper, og nyt **Billeder**-arkiv med søgning i billedtekst, emneord, sted og motiv og filteret *Løse billeder*. Billeder kan uploades uden begivenhed med fælles emneord, sted og dato. I preview: siden **Motiver** (vises i menuen, når der er noget at se) og en side pr. motiv; motiver findes også i søgningen. Migration 0007 (4 nye tabeller). 23 nye integrationstests og 1 ny browsertest.
- **1.5.0**: Rettigheder pr. bruger: Læser (se alt i administrationen), Redaktør og Tilpasset med afkrydsning af 11 områder. Håndhæves på serveren for hvert kald og hver download; knapperne skjules i appen. Pr. bruger vælges kode (som du laver – knappen "Lav en kode" – uden mail) eller login-link til brugerens egen mail. Ny rolle Fotoindeks-medarbejder. Migration 0006. 25 nye integrationstests og 1 ny browsertest.
- **1.4.0**: Adgangsgrupper (fx *Kollegaer*), der ser det offentlige plus det, du deler med dem: personer, bands, organisationer, begivenheder (evt. med deltagerne) og arkivlinks. Ikke-offentligt ses aldrig af en gruppe. Login med gruppens kode, med egen bruger og kode, med login-link til en mail på gruppens domæne og med invitation til gruppen. Tal, år, søgning, billeder og links tæller kun det, gruppen må se. Ny kode eller sletning af gruppen logger gruppens medlemmer ud. Gruppekoder og login-links kommer aldrig med i backup. Migration 0005 (3 nye tabeller). 53 nye integrationstests (med fokus på, at intet ikke-delt slipper ud) og 2 nye browsertests.
- **1.3.1**: I preview åbner et klik på et billede nu originalen (fx i Jottacloud) i en ny fane i stedet for WordPress' store udgave i samme vindue. Billeder uden link kan ikke klikkes. 1 ny browsertest.
- **1.3.0**: "Kun godkendte" er standardsynlighed for alt nyt (før: ikke-offentlig), og standarden kan ændres under Brugere og adgang. Eksisterende registreringer ændres ikke. 9 nye integrationstests og 1 ny browsertest.
- **1.2.0**: Eget link til originalen pr. billede direkte i billedvinduet (indsæt adressen, Åbn ↗ og Vælg eksisterende), og "Original ↗" på billedet i preview, når linket må ses. 4 nye integrationstests og 1 ny browsertest.
- **1.1.0**: Hent eksisterende billeder fra WordPress' mediebibliotek ind i Fotoindeks (deltagerens billeder, begivenhedens "+ Tilføj billeder" – tidligere "+ Upload billeder" – og Registrér koncert). Billedet kopieres gennem samme vej som en upload (beskyttet mappe, uden EXIF/GPS, billedgrænse), kilden huskes, og originalen kan slettes bagefter, hvis den ikke bruges andre steder. 21 nye integrationstests og 2 nye browsertests.
- **1.0.0** (fase 7): Systemtjek under Værktøjer (PHP, MySQL, dansk sortering, søgeindeks, fremmednøgler, https, lukket billedmappe, billedbehandling, grænser, permalinks, cron, backup og mail – med råd ved hver fejl). XML-RPC slået fra. Større tryk-flader i temaets menu og A–Å på mobil. Skjult skærmlæsertekst kunne gøre siden bredere end skærmen på mobil – rettet. Sikkerhedstests (XSS, SQL-injektion, CSRF, adgang, upload, URL'er, WordPress' egne udgange, hemmeligheder) og mobil- og tablettest af alle skærme. Vejledninger: deployment på Simply.com, backup og gendannelse, manuelle tests på serveren. Afsnittene "Sådan giver du en billedredaktør adgang" og "Arkitektur".
- **0.6.1**: Administrationen på mobil: indholdet fylder hele bredden (før blev det klemt ind i en smal kolonne), ny topbjælke med menuknap, der åbner sidemenuen, og rettelser af brede elementer (tal på begivenheder, kategorier, statistik). Testet i 390 px bredde på alle skærme.
- **0.6.0** (fase 6): Oversigter med gruppering, felter med flere værdier, to sorteringsniveauer, filtre, gemte visninger og URL-tilstand; masseredigering med konsekvensvisning; import af CSV/Excel med gennemsyn; eksport til Excel, CSV og JSON; dubletter og sammenlægning af personer og bands; statistik; samlet papirkurv med endelig sletning; datakvalitet; fuld backup (JSON og ZIP med billeder) og gendannelse; daglig oprydning (revisionslog efter 24 måneder, udløbne sessioner). Migration 0004 (gemte visninger, `merged_into`). Rettelse: tosøjlede administrationsskærme fylder nu hele bredden på mobil.
- **0.5.0** (fase 5): preview-API med whitelist-serializere (fotoindeks/v1/preview), preview-sider og adgangskontrol, fælles adgangskode, invitationer og sessioner, "Vis som preview" med skjulte poster og årsag, sitemap og robots.txt, skærmen Brugere og adgang, og temaet fotoindeks-tema. Billeder tæller udadtil kun, når også deltagelsen er synlig.
- **0.4.0** (fase 4): beskyttet billedlagring og `/fi-billede/`, metadata fjernes, billedgrænse i lag med låsning, markeringer, genbrug, rækkefølge, primære billeder, billedhåndtering i admin, arkivlinks (gemt én gang), trin 3–4 i Registrér koncert, lukning af medie-API, brugerliste, forfattersider og feeds.
- **0.3.0** (fase 3): bands, organisationer, medlemskaber med perioder, begivenheder, serier, steder, deltagelse, fotograferinger, status og tal pr. perspektiv, Registrér koncert, opslag og global søge-API. Migration 0003. Indlejrede transaktioner deltager nu i den ydre transaktion (rettelse: "Indsæt liste" var ikke "alt eller intet" på MySQL).
- **0.2.0** (fase 2): grundsystem, personregister, kategorier, søgning og administration på `/admin`.
