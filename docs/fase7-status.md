# Statusrapport – fase 7 (test og levering)

5. december 2026 · gren `fase-7` · plugin og tema version **1.0.0**

## Leveret

- **`fotoindeks-1.0.0.zip`** og **`fotoindeks-tema-1.0.0.zip`**, udpakket og kontrolleret: rigtig mappestruktur, `php -l` uden fejl på alle 69 PHP-filer, ingen kildekode til admin-appen, ingen `.git`, `node_modules` eller hemmeligheder.
- **Vejledninger** (ligger også i plugin-ZIP'en under `docs/`):
  - [Deployment på Simply.com](../plugin/fotoindeks/docs/deployment-simply.md) – PHP, MySQL 8, `wp-config.php`, SSL, installation, cron via Simply.com's kontrolpanel eller SSH, mail/SMTP, opdatering, rsync,
  - [Backup og gendannelse](../plugin/fotoindeks/docs/backup-og-gendannelse.md) – Fotoindeks' JSON og ZIP, `mysqldump`, Simply.com's backup, gendannelse, flytning og prøvegendannelse,
  - [Manuelle tests på serveren](../plugin/fotoindeks/docs/manuelle-tests.md) – tjekliste med fremgangsmåde og forventet resultat for alt, der ikke kunne testes her.
- **LAESMIG** samlet til version 1.0.0 med installation, brugervejledning ("Sådan registrerer du en koncert", "Sådan giver du en billedredaktør adgang"), arkitektur, backup, antagelser, afvigelser, begrænsninger, testrapport og changelog.
- **Systemtjek** (Værktøjer → Systemtjek): kontrollerer på den rigtige server det, udviklingsmiljøet ikke kunne – PHP- og MySQL-version, dansk sortering, FULLTEXT ngram, InnoDB og fremmednøgler, https, at billedfilerne ikke kan hentes direkte, billedbehandling, upload- og tidsgrænser, sikkerhedsnøgler, permalinks, cron, seneste backup og mail. Hvert punkt har et konkret råd.

## Test

| Suite | Resultat |
|---|---|
| `php -l` og `tsc --strict` | 0 fejl |
| Enhedstests | 35 bestået |
| Integrationstests | 393 bestået (32 nye sikkerhedstests) |
| Browsertests | 45 + 21 + 9 bestået, to gange i træk |
| Opgradering 0.6.1 → 1.0.0 | Data uændrede |

Sikkerhedstestene dækker XSS (gemt og reflekteret, tema og administration), SQL-injektion (600+ ondsindede parametre), CSRF og adgang over HTTP, upload af forklædte filer, stinavigation, URL-validering, WordPress' egne udgange og hemmeligheder. Mobiltesten gennemgår alle 21 skærme i administrationen i iPhone-, Android- og tabletbredde, alle preview-sider, mobilmenuen, tryk-flader og reduceret bevægelse.

## Rettet i fasen

- Skjult skærmlæsertekst i tabeller kunne gøre siden bredere end skærmen på mobil (fx på bandsider).
- For små tryk-flader i temaets menu og A–Å-linjen på mobil.
- XML-RPC var slået til (WordPress' standard) og kunne bruges til at gætte adgangskoder uden om loginbegrænsningen. Nu slået fra.

## Afvigelser

- **Ingen oversættelsesfiler** (`.pot`, `da_DK.po/.mo`, JS-oversættelser). Brugerfladen er på dansk direkte i koden. At lægge alle tekster om til engelske kildetekster med en dansk oversættelse giver stor risiko for nye fejl og ingen gevinst for en dansk enkeltbruger. Sig til, hvis det alligevel skal laves.
- **Egne testkørere** i stedet for PHPUnit/wp-env, og kun **PHP 8.3** var tilgængelig. Koden bruger intet fra efter PHP 8.2.

## Ikke gennemført

Kræver webhotellet, enheder eller mail. Står med præcis fremgangsmåde i `manuelle-tests.md`: MySQL 8 og Apache hos Simply.com, PHP 8.2/8.4, Safari, Firefox og rigtige telefoner, og afsendelse af mail. Systemtjekket dækker de fleste serverpunkter med ét klik.

## Næste skridt

1. Godkend og flet `fase-7` ind i hovedgrenen.
2. Installér 1.0.0 på `index.roberthendel.dk` (eller opdatér), og kør **Systemtjek**.
3. Gennemgå `manuelle-tests.md`, og hent den første backup.
