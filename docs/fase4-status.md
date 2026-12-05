# Statusrapport – fase 4 (billeder og links)

5. december 2026 · gren `fase-4` · plugin version 0.4.0

## Det virker

- **Beskyttet upload:**
  - Billederne ligger i `wp-content/uploads/fotoindeks/`, som er lukket med `.htaccess`.
  - Filnavnet er billedets id.
  - Billeder over 2560 px skaleres ned, og originalen gemmes ikke.
  - GPS og andre metadata fjernes fra alle størrelser.
  - Kun JPEG, PNG og WebP accepteres. Der laves kun de fire størrelser, Fotoindeks bruger.
- **Billed-endpointet `/fi-billede/{id}/{lille|mellem|stor|fuld}`:**
  - Det tjekker billedets effektive synlighed (billede, fotografering og begivenhed) mod den, der spørger.
  - Et billede fra en ikke-offentlig begivenhed giver 404 til alle udefra – samme svar som et billede, der ikke findes.
  - Offentlige billeder caches offentligt med ETag, alle andre kun privat.
- **WordPress' bagdøre er lukket:**
  - Medie-API'et viser ingen Fotoindeks-billeder.
  - Vedhæftningssider, brugerlisten i API'et, `?author=1` og feeds giver 404.
- **Billedgrænsen i lag:**
  - Den gælder i fire lag: personen eller bandet ved begivenheden, personen eller bandet, begivenheden og standarden.
  - Hvert lag er *arv*, et tal eller *ingen grænse*. Den forklares overalt, fx "4 / 5 – standard".
  - Det sjette billede afvises uden at efterlade filer.
  - Flere fotograferinger kan ikke bruges til at omgå grænsen. Band og medlem tælles hver for sig.
  - At sænke grænsen sletter intet.
  - På MySQL låses de berørte personer og bands under gem, så to samtidige uploads ikke tilsammen kan overskride grænsen.
- **Billedhåndtering** for en person eller et band ved en begivenhed:
  - Upload med træk-og-slip og fremdrift.
  - Genbrug af billeder, der allerede er uploadet ved begivenheden.
  - Markering af flere personer og bands på samme billede, med tællere som "Jonas 5/5" og advarsel om, hvem der er over grænsen.
  - Rækkefølge med træk eller pile, primært billede (★) og synlighed pr. billede.
  - Fælles Jottacloud-link.
  - **Gem billeder** gemmer alt eller intet.
- **Profilerne** viser billeder pr. begivenhed (de første 5 og "Vis alle"). Det primære billede vises i profilhovedet og i personlisten. Begivenheden har et galleri og upload med valg af, hvem der markeres. Et billede, hvis fil mangler, vises som "Billedet mangler".
- **Arkivlinks:**
  - Et eget register med titel, adresse, udbyder (Jottacloud genkendes), type, dato og synlighed.
  - Samme adresse gemmes kun én gang og genbruges. Ændringer slår igennem på alle profiler.
  - Et link kan knyttes til personer, bands, organisationer og begivenheder.
  - Fjernes det fra en profil, slettes det ikke, og det kan først slettes, når det ikke bruges nogen steder.
  - Det åbnes altid i en ny fane uden at sende Fotoindeks' adresse videre.
- **Registrér koncert:** trin 3 (fælles link) og trin 4 (billeder af bandet) er nu med.

## Tests

| Suite | Resultat |
|---|---|
| Enhedstests | 35 / 35 (9 nye: fjernelse af metadata, linknormalisering) |
| Integrationstests | 228 / 228 (71 nye, inkl. HTTP mod serveren) |
| Browsertest | 38 / 38, tre kørsler i træk på frisk database |
| Opdatering fra 0.3.0 | Data bevares, `/fi-billede/` virker uden at gemme permalinks, mappen lukkes |

Acceptkriterierne 11–20 og 29 er dækket, ud over 1–10, 26 og 31. Hele den kørbare specifikation fra fase 1 (`tests/fase1/billedgraense_spec.php`) er nu tests mod den rigtige kode.

## Rettet undervejs

WordPress tilføjer skråstreger til forespørgslens headere. Derfor genkendte endpointet aldrig et uændret billede (304), og billeder blev sendt igen hver gang. Det er rettet og testet.

## Mangler og kendte begrænsninger

- **Rigtig MySQL 8 og Apache på Simply.com er ikke testet.** Det gælder også låsningen ved samtidige uploads og `.htaccess`-beskyttelsen. Den sidste er afprøvet med en udviklingsserver, der efterligner Apache. LAESMIG beskriver, hvordan du selv kontrollerer det efter installation (én adresse i browseren).
- Kun GD var installeret. Med Imagick fjernes metadata af den samme kode, men det er ikke kørt.
- Billeder uden begivenhed har ingen grænse.
- Billeder i papirkurven slettes ikke permanent. Det kommer i fase 6 sammen med en egentlig papirkurv-side og billedoversigten.
- Preview (det, offentligheden og godkendte ser) kommer i fase 5. Indtil da kan kun administratorer se billeder, medmindre den offentlige del slås til.

## Næste fase

**Fase 5 – Preview og tema:**
- temaet,
- den offentlige del og delen kun for godkendte,
- fælles adgangskode og invitationer,
- preview-sessioner,
- synlighedsfiltrering med whitelist-serializere,
- "Vis som preview".
