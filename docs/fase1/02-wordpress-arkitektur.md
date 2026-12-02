# Arkitektur: WordPress-tema + plugin på Simply.com

Erstatter `02-cloudflare-graenser.md` og `06-webhotel.md` (fjernet 02.12.2026).

## Overblik

```
WordPress (ny installation, Simply.com, PHP 8.4, MySQL 8)
│
├── Plugin: fotoindeks          ← al data, alle regler, al adgangskontrol
│   ├── Egne MySQL-tabeller (wp_fi_*)
│   ├── Domænelag i PHP: personer, bands, begivenheder, billeder, grænser, synlighed, status
│   ├── REST-API under /wp-json/fotoindeks/v1/  (admin-endpoints + preview-endpoints, adskilt)
│   ├── Admin-app (den hurtige trekolonne-flade fra mockups) på /admin
│   ├── Beskyttet billedlagring + billed-endpoint med adgangstjek
│   ├── Preview-adgang: fælles adgangskode, personlige invitationer, udløb
│   └── Import/eksport, backup, audit-log, dubletkontrol, statistik
│
└── Tema: fotoindeks-tema       ← kun præsentation af preview
    ├── Liste, galleri, person-, band- og begivenhedsprofil, kontakt
    ├── Login-/adgangskodeside i samme design
    └── Henter kun data via pluginets preview-funktioner – aldrig direkte fra tabellerne
```

**Arbejdsdelingen er en sikkerhedsregel:** Temaet må ikke selv læse tabellerne. Al filtrering efter synlighed sker ét sted i pluginet, så temaet aldrig kan komme til at vise private oplysninger. Temaet er udskifteligt, mens reglerne bliver i pluginet.

## Hvorfor egne tabeller og ikke "indlæg"

WordPress' egne indlægstyper med metafelter egner sig ikke til mange-til-mange-relationer med perioder (medlemskaber), en grænse pr. person pr. begivenhed eller synlighed pr. relation. Det ville blive langsomt ved 50.000 personer og svært at holde korrekt. Pluginet opretter derfor egne tabeller ved aktivering (`dbDelta`) og opdaterer dem med versionsnummererede migrationer. Billedfilerne er derimod almindelige WordPress-vedhæftninger, så thumbnails, beskæring og metadata kommer fra WordPress.

## Administration

- Admin-appen åbnes på `/admin` (temaet leverer en tom app-skal, og pluginet tjekker rettigheden `fotoindeks_admin` på serveren, før noget sendes). Den ligger uden for wp-admin, så WordPress' egen menu ikke står ved siden af Fotoindeks' menu.
- Login sker via WordPress. Rollen **Fotoindeks-administrator** har rettighederne til appen. WordPress' normale kontrolpanel bruges kun til opdateringer og plugins.
- Frontenden er en let app i TypeScript, bygget til én JS- og én CSS-fil, der ligger i pluginet. Den taler kun med REST-API'et (med WordPress-nonce mod CSRF).

## Preview

- Temaet viser preview på sidens forside og undersider (`/`, `/person/ida-marstrand`, `/band/lavvande` …).
- **Tre niveauer** pr. post: *Ikke-offentlig* (ses af ingen udefra, kun i administrationen), *Kun godkendte* (godkendte brugere) og *Offentlig* (alle uden login). Besøgende har et af to perspektiver: *offentlig besøgende* eller *godkendt bruger*. Pluginet afgør perspektivet ved hver forespørgsel og filtrerer alle data efter det.
- **Effektiv synlighed** er den mest begrænsende af posten selv og de poster, den forbinder. Et offentligt billede af Ida fra en ikke-offentlig begivenhed vises ikke for nogen udefra. Et medlemskab vises offentligt, kun hvis medlemskabet, personen og bandet alle er offentlige.
- **Ikke-offentlige begivenheder må ikke kunne udledes.** Antal begivenheder og billeder, første og seneste fotografering, fotograferingsstatus, søgning (navn, sted, år), filtre, gruppe-overskrifter, "Vis alle"-tal, statistik og sitemap beregnes kun af det, perspektivet må se. Personer og bands har derfor cachede tal pr. perspektiv (`pub_*` og `gk_*`), som opdateres ved hver ændring af indhold eller synlighed. En person, der kun er fotograferet ved ikke-offentlige begivenheder, vises udadtil uden fotograferingsstatus.
- **Offentlig del til/fra:** Er den slået fra, kræver hele frontenden login, og *Offentlig* behandles som *Kun godkendte*. En offentlig besøgende, der beder om en side kun for godkendte, sendes til login. Beder nogen om en ikke-offentlig side, er svaret det samme som for en adresse, der ikke findes.
- Godkendte brugere er WordPress-brugere med rollen **Preview** eller besøgende med en gyldig invitation eller fælles adgangskode. De sidste får en signeret, HttpOnly session-cookie, som gemmes hashet i `wp_fi_preview_sessions`. Godkendte brugere ser en diskret mærkat "Kun godkendte" på det, der ikke må deles videre.
- Offentlige sider må indekseres af søgemaskiner (indstilling). Sider kun for godkendte har altid `noindex` og `Cache-Control: private`. Billeder fra offentlige poster må caches offentligt, mens andre billeder kun caches privat.
- **Vis kun basisoplysninger** (tidligere "Begrænset") kan sættes på personer, bands og organisationer og viser kun navn, kategori, profession og land.
- Administratorens "Vis som preview" kan vælge perspektiv: offentlig besøgende, godkendt bruger eller en bestemt invitation. Den bruger de samme endpoints, så der er ingen særlig kodevej.

## Billeder: upload, lagring og beskyttelse

**Kritisk punkt:** Almindelige WordPress-uploads i `/wp-content/uploads/` kan hentes af alle, der kender adressen, uanset login. Det ville bryde kravet om, at private billeder ikke må kunne ses.

Løsning:
1. Fotoindeks-billeder lægges i en separat mappe, `wp-content/uploads/fotoindeks/`, via filteret `upload_dir`. Mappen lukkes for direkte adgang med `.htaccess` (`Require all denied`). Simply.com bruger Apache og understøtter `.htaccess`.
2. Billederne vises via pluginets endpoint `/fi-billede/{uid}/{størrelse}`. Endpointet tjekker billedets synlighed og brugerens adgang, før filen sendes (med `Cache-Control: private` og ETag).
3. Vedhæftningssider og `/wp-json/wp/v2/media` slås fra for Fotoindeks-billeder. Det samme gælder `/wp-json/wp/v2/users` og forfattersider, så brugernavne ikke afsløres.
4. Filnavne omdøbes ved upload til billedets `uid`, så originalnavne ikke afslører personer.
5. Upload accepterer JPEG, PNG og WebP. Store billeder skaleres ned (WordPress' grænse er 2560 px), og EXIF-GPS fjernes.

**Pladsforbrug på Simply.com:** Med de automatiske størrelser fylder hvert billede ca. 0,5–0,7 MB. Basic Suite (10 GB) rummer ca. 15.000 billeder, Standard (20 GB) ca. 30.000 og Pro (100 GB) ca. 150.000. Dashboardet viser forbruget.

## Billedgrænsen i lag

| Niveau (mest specifik vinder) | Eksempel |
|---|---|
| 1. Person/band ved en bestemt begivenhed | Ida Marstrand ved Nordlys 2025: 20 |
| 2. Person/band generelt | Ida Marstrand: ingen grænse |
| 3. Begivenhed | Nordlys 2025: 3 pr. person/band |
| 4. Standard for hele arkivet | 5 |

- Et niveau uden værdi arver fra niveauet under (i tabellens rækkefølge).
- Grænsen tælles pr. person/band pr. begivenhed på tværs af alle fotograferinger under begivenheden, så den ikke kan omgås.
- Håndhæves i PHP i en MySQL-transaktion (InnoDB) med `SELECT … FOR UPDATE` på de berørte personer/bands. To samtidige uploads kan derfor ikke tilsammen overskride grænsen. UI'et viser grænsen og dens kilde ("12 / 20 – sat for Ida ved Nordlys 2025").
- Sænkes en grænse under det antal billeder, der allerede er tilknyttet, slettes intet. Status bliver "over grænsen", og der kan ikke tilføjes flere billeder, før antallet er under grænsen.
- Visning: indstillingen *Billeder vist pr. begivenhed* (standard 5) styrer profilerne. Resten vises under "Vis alle".

## Søgning

MySQL 8 med `FULLTEXT … WITH PARSER ngram` på en søgetabel (navne, aliasser, kontekst) og normaliserede navnefelter med indeks til præfikssøgning og A–Å. Navnekolonner bruger sorteringen `utf8mb4_da_0900_ai_ci`, så æ/ø/å sorteres dansk, og "Björk"/"Bjork" matcher hinanden. Varianter som "Møller/Moeller" lægges i søgetabellen. Simple stavefejl håndteres ved at score kandidater med Levenshtein i PHP. Der er ingen rækkekvoter som hos Cloudflare, så tællinger må gerne være direkte forespørgsler med indeks.

## Sikkerhed

- WordPress-login med pluginets egen begrænsning af loginforsøg (låsning efter 5 forsøg i 15 min. pr. IP+bruger). Der skal ikke bruges noget tredjeparts-plugin til det.
- Adgangskoder hashes af WordPress (bcrypt fra WordPress 6.8). Invitationstokens og preview-sessioner gemmes som SHA-256-hash.
- Alle REST-endpoints har `permission_callback`. Preview-endpoints returnerer kun felter fra en whitelist.
- Al SQL går gennem `$wpdb->prepare`. Al output escapes (`esc_html`, `esc_url`), og eksterne links valideres (kun `http`/`https`).
- Audit-log over væsentlige handlinger.
- Automatiske sikkerhedsopdateringer af WordPress er slået til. Der installeres så få tredjeparts-plugins som muligt, ideelt set ingen.

## Mail

Simply.com har SMTP. Invitationer kan derfor sendes som mail fra Fotoindeks med `wp_mail`, eller linket kan kopieres manuelt.

## Backup og gendannelse

- **I appen:** Fuld JSON-eksport af alle Fotoindeks-data med stabile `uid`'er. Billedfilerne følger med som en ZIP, valgfrit, fordi de kan fylde meget. JSON-import bevarer `uid`'er og relationer. Sessioner og invitationer medtages ikke.
- **På webhotellet:** Simply.com's egen backup af filer og database og `mysqldump` via SSH. Den dokumenterede procedure kommer i fase 7.

## Udvikling, versionsstyring og deployment

- Repo-struktur: `plugin/fotoindeks/`, `theme/fotoindeks-tema/`, `admin-app/` (TypeScript, bygges ind i pluginet), `docs/`, `tests/`.
- Lokal udvikling i en lokal WordPress-installation (fx Local eller wp-env). Testdata er fiktive og indlæses med et seed-script.
- Deployment til Simply.com via SSH/rsync eller SFTP. Databaseændringer håndteres udelukkende af pluginets migrationer, som kører ved opdatering, aldrig destruktivt.
- Hemmeligheder (fx SMTP) ligger i `wp-config.php` på serveren, aldrig i repoet.

## Udgifter

Ingen ud over webhotellet hos Simply.com. Pakken vælges ud fra pladsbehovet til billeder. Der bruges ingen betalte plugins eller tjenester.

## Acceptkriterier, der ændres (afsnit 50)

- 12–15 ("fem billeder", "sjette afvises") testes nu mod den gældende grænse i lag, inkl. "ingen grænse" og sænkning af en grænse.
- 18 ("defekt ekstern billedadresse") erstattes af "billedfil mangler på serveren", som skal vise en pladsholder.
- 29 ("beskyttelse af private billedlinks") udvides til: Private billeder kan ikke hentes via direkte fil-URL, `/wp-json/wp/v2/media` eller vedhæftningssider.
- 34 ("bevarelse af data ved deployment") testes som opdatering af plugin og tema.
