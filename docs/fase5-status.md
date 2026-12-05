# Statusrapport – fase 5 (preview og tema)

5. december 2026 · gren `fase-5` · plugin og tema version 0.5.0

## Det virker

- **Temaet `fotoindeks-tema`** følger mockups 13–16 og viser:
  - arkivet som liste eller galleri, med kategorier, år, sortering, A–Å og sider,
  - bands, begivenheder pr. år, person-, band- og begivenhedsprofiler med billeder pr. begivenhed og "Vis alle",
  - søgning, kontakt, login og en 404-side.
  - Lys og mørk tilstand huskes, siderne virker på mobil, og filtrene virker også uden JavaScript.
  - Temaet læser aldrig databasen og kører med en streng Content Security Policy uden indlejrede scripts.
- **Preview-API'et** `fotoindeks/v1/preview/*` leverer samme data som temaet, bygget felt for felt (whitelist).
- **To perspektiver samtidig:**
  - Offentlige besøgende og godkendte brugere får hver deres filtrerede data, tal, datoer og status.
  - En ikke-offentlig side giver samme 404 som en ukendt adresse.
  - En side kun for godkendte sender offentlige besøgende til login.
  - Godkendte ser mærkaten "Kun godkendte". Deres sider har altid `noindex` og privat cache.
  - Slås den offentlige del fra (standard), ligger hele siden bag login.
- **Godkendt adgang** på tre måder:
  - rollen Preview,
  - en fælles adgangskode, der er versioneret: et skift logger alle ud,
  - personlige invitationslinks med udløb, maks. antal besøg, tilbagekaldelse, fornyelse og afsendelse med `wp_mail`.
  - Tokens og sessioner gemmes kun som SHA-256. Cookien er HttpOnly, SameSite=Lax og Secure på https.
  - 5 forkerte adgangskoder låser IP-adressen i 15 minutter.
- **Brugere og adgang** i administrationen samler:
  - offentlig del, adgangsmåder og loginvarighed,
  - indeksering, kontakt med egen synlighed og introtekst,
  - billedgrænse-standard, invitationer og "Log alle ud".
- **Vis som preview:**
  - **Se i preview** åbner profilen i temaet.
  - Administratorer får en bjælke, hvor perspektivet kan skiftes til offentlig, godkendt eller en bestemt invitation.
  - **Vis skjulte** viser, hvad der er skjult på siden og hvorfor, fx "Begivenheden er ikke-offentlig".
- **Søgemaskiner:**
  - Eget sitemap (`/fi-sitemap.xml`) med kun offentlige sider. WordPress' eget sitemap er slået fra.
  - `robots.txt` lukker alt, når den offentlige del eller indekseringen er slået fra.

## Rettet undervejs

- **Billedantallet udadtil kunne afsløre en skjult deltagelse.** Et offentligt billede fra en offentlig begivenhed talte med i en persons antal billeder udadtil, også når personens deltagelse i begivenheden var ikke-offentlig. Det talte billede kunne derfor afsløre den skjulte deltagelse. Nu tæller billedet kun, når deltagelsen også er synlig, og det er testet.
- **Søgning kunne afsløre skjulte relationer.** Søgeindekset rummer medlemmer og deltagere, og en søgning på et skjult medlems navn ville have fundet bandet. Preview søger derfor kun i navne og andre navne.

## Tests

| Suite | Resultat |
|---|---|
| Enhedstests | 35 / 35 |
| Integrationstests | 274 / 274 (45 nye kontrakttests over HTTP fra begge perspektiver) |
| Browsertest | 45 / 45, tre kørsler i træk på frisk database |

Den særskilte testserie for en ikke-offentlig begivenhed med offentlige deltagere består. Begivenheden har både et offentligt billede og et offentligt link, og den kan hverken ses eller spores nogen af de steder, kravet nævner:
- profiler, tal, datoer og status,
- søgning, filtre og årsliste,
- sitemap og billedadresser,
- `/wp-json/` og direkte URL'er.

Den ikke-offentlige begivenhed giver byte for byte samme svar som en adresse, der ikke findes.

Acceptkriterierne 27, 28, 30, 32 og 33 er nu dækket, ud over 1–20, 26, 29 og 31.

## Mangler og kendte begrænsninger

- **Rigtig MySQL 8 og Apache/https på Simply.com er stadig ikke testet.** Det gælder `.htaccess`, Secure-cookien og mailafsendelse (kræver SMTP i `wp-config.php`). Det hører til fase 7's deploymentvejledning.
- Søgning i preview finder kun navne og andre navne. Den finder ikke via medlemmer, steder eller tags, fordi de kan rumme skjulte relationer.
- Tidligere navne og stavemåder vises ikke på profiler, kun kunstnernavne ("Også kendt som"). Søgning på et tidligere navn finder stadig personen.
- Administratorer ser temaet som "godkendt bruger" som standard, ikke "alt". Det er bevidst, så administratoren ser det samme som modtagerne.
- Statistik, oversigter, import, eksport, backup og papirkurv kommer i fase 6.

## Næste fase

**Fase 6 – Værktøjer:**
- oversigter med sortering, gruppering, filtre og gemte visninger,
- bulk edit, import og eksport (Excel og CSV),
- dubletkontrol og sammenlægning,
- statistik, papirkurv med permanent sletning, backup og datakvalitet.
