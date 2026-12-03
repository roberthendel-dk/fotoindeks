# Statusrapport – fase 3 (relationer)

3. december 2026 · gren `fase-3` · plugin version 0.3.0

## Det virker

- **Bands:** liste med A–Å, filtre (kategori, aktive/opløste) og søgning. Søgning på et medlems navn finder bandet. Profilen har medlemmer med periode, egne billeder, fotograferingsstatus og synlighed, og tidligere medlemmer kan foldes ud. Profilen viser også de fotograferede begivenheder med de medlemmer, der var individuelt fotograferet.
- **Medlemskaber med perioder:** Usikre datoer (kun år eller år og måned) er tilladt, og den samme person kan have flere perioder i samme band. **Afslut** bevarer historikken. Personer tilføjes fra bandet (eksisterende eller nye) eller fra personens profil.
- **Organisationer:** klubber, partier, virksomheder m.m. med redigerbar type, by, land, aliasser og tilknytninger med rolle og titel.
- **Begivenheder:** liste med de nyeste først, årsnavigation og filtre på type, serie og synlighed. Datoer kan strække sig over flere dage og kan være usikre. Sted og serie genbruges. Serien foreslås ud fra navnet, og der advares om en dublet i samme år.
- **Deltagelse:** personer, bands og organisationer kan tilføjes med én søgning. For et band markeres hvert medlem *individuelt*, *i gruppe*, *ikke bekræftet* eller *ikke med*. Fotograferingen kan skiftes direkte i tabellen, og billedgrænsen kan sættes pr. deltager ved begivenheden.
- **Fotograferinger** kan oprettes som en underopdeling af en begivenhed, med deltagere.
- **Fotograferingsstatus** beregnes af data: individuel → gruppe → manuel → ikke bekræftet. At et band er fotograferet, gør aldrig medlemmerne fotograferede.
- **Synlighed (vigtigst):**
  - Hver relation har sin egen synlighed, og nye relationer er ikke-offentlige.
  - Udadtil gælder den strengeste af begivenheden, relationen og profilen.
  - Tal, datoer og status beregnes særskilt for offentligheden og for godkendte. En ikke-offentlig begivenhed tæller derfor kun i administrationen.
  - Profilerne viser forskellen ("Set udefra: …").
- **Registrér koncert** er ét panel, der gemmer band, begivenhed, medlemmer, nye personer og synlighed i én transaktion.
- **Overblikket** har nu tal for bands, organisationer, begivenheder og fotograferinger. Det viser også begivenheder uden deltagere eller dato og de seneste begivenheder.

## Tests

| Suite | Resultat |
|---|---|
| Enhedstests | 26 / 26 |
| Integrationstests | 157 / 157 (87 nye) |
| Browsertest | 26 / 26, tre kørsler i træk på frisk database |

Acceptkriterierne 3–10 og 17 er nu dækket, ud over 1, 2, 26 og 31 fra fase 2. Kriterie 30 (private relationer) er delvist dækket: tallene udadtil er rigtige, og selve preview-visningen kommer i fase 5.

## Rettet undervejs

En indlejret transaktion ville på MySQL have committet den ydre. "Indsæt liste" var derfor ikke "alt eller intet", og "Registrér koncert" ville heller ikke have været det. Transaktioner er nu re-entrante, og testen af Registrér koncert bekræfter, at en fejl ruller alt tilbage.

## Mangler og kendte begrænsninger

- **Rigtig MySQL 8 er stadig ikke testet** (søgeindekset `FULLTEXT ngram`, dansk sortering, fremmednøgler). Det bør ske, før pluginet tages i brug.
- Registrér koncert: trin 3 (fælles Jottacloud-link) og trin 4 (billeder) kommer i fase 4.
- Billedgrænsen kan sættes på alle niveauer, men håndhæves først ved upload i fase 4.
- Den globale søgning findes i API'et, men har endnu ingen egen skærm. Den kommer sammen med oversigterne i fase 6.

## Næste fase

**Fase 4 – Billeder og links:** beskyttet upload, billed-endpoint, markering af personer og bands på billeder, håndhævelse af billedgrænsen i lag (med låsning), primære billeder, arkivlinks (manuelle Jottacloud-links, gemt én gang og genbrugt) og trin 3–4 i Registrér koncert.
