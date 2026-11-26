# Senere flytning til webhotel (Simply.com)

**Beslutning (26.11.2026):** Fotoindeks bygges og kører på Cloudflare Workers + D1 nu. Det bygges sådan, at det senere kan flyttes til et webhotel hos Simply.com uden at starte forfra.

## Hvad Simply.com kan køre

- **Ingen Node.js-server.** Simply.com tillader kun statiske sider bygget med Node/NPM. Apps, der kører på serveren eller lytter på en port, er ikke understøttet. Vores TypeScript-backend kan altså ikke flyttes, som den er.
- **PHP** 5.6 til 8.x, valgfrit via kontrolpanel eller `.htaccess`. Der er SSH-adgang.
- **MySQL 8** på alle webhoteller (2–15 databaser afhængigt af pakke). PostgreSQL findes kun på Pro og Enterprise.
- **SQLite via PHP** (pdo_sqlite) er slået til, men i en gammel version (3.26.0 på den testserver, Simply selv henviser til). Den har ikke trigram-søgning (kræver 3.34+).

## Konsekvens: frontend flytter direkte, backend skal oversættes

| Del | På Cloudflare nu | På Simply.com senere | Flytbar? |
|---|---|---|---|
| Frontend (HTML/CSS/TS bygget til statiske filer) | Workers Static Assets | `public_html` | Direkte, uændret |
| API | TypeScript (Hono) | PHP 8.4 | Skal omskrives, men efter samme kontrakt |
| Database | D1 (SQLite) | MySQL 8 (anbefalet) eller SQLite-fil | Data flyttes med eksport/import |
| Excel/CSV | I browseren | I browseren | Direkte, uændret |
| Billeder | Eksterne links | Eksterne links | Intet at flytte |

## Regler for fase 2+, så flytningen bliver billig

1. **Frontenden er en ren statisk app.** Den taler kun med serveren via `/api/...` og ved intet om Cloudflare. Ingen server-rendering.
2. **API-kontrakten er dokumenteret** (OpenAPI-fil i repoet) og dækket af **kontrakttests, der kører over HTTP**. Samme tests kan senere køres mod PHP-versionen og bevise, at den opfører sig ens, især på synlighedsregler og billedgrænsen.
3. **Forretningsregler ligger ét sted.** Billedgrænse, synlighedsfiltrering og statusberegning skrives som små, rene funktioner med tests, der dokumenterer reglen præcist. Så kan de oversættes til PHP linje for linje.
4. **SQL holdes portabel.** Kun almindelig SQL i forespørgsler. Det, der er SQLite-specifikt (triggers med `RAISE`, `IS` som null-sikker sammenligning, FTS5, delvise indekser), samles i migrationerne og ét søgemodul, med en noteret MySQL-oversættelse (`SIGNAL SQLSTATE`, `<=>`, `FULLTEXT ... WITH PARSER ngram`).
5. **Kun portable sikkerhedsfunktioner:** PBKDF2-SHA256 til adgangskoder (findes som `hash_pbkdf2` i PHP), SHA-256 til tokens og HttpOnly-cookies. Eksisterende adgangskoder virker derfor også efter flytningen.
6. **Konfiguration via miljøvariabler/indstillinger,** aldrig via Cloudflare-specifikke API'er i forretningskoden. Cloudflare-afhængigheder (D1-binding, `ctx`) holdes i ét tyndt adaptermodul.
7. **Backup i neutralt format.** JSON-backuppen (afsnit 46) bliver også flyttefilen: Simply-versionen får en importfunktion, der læser den og bevarer `uid`'er og relationer.

## Fordele ved webhotellet

- Der er ingen kvote for læste og skrevne rækker, og CPU-grænsen på 10 ms forsvinder (PHP må køre op til 300 sek.). De to risici for gratisplanen falder dermed væk.
- Domæne, mail og app samles ét sted.

## Ulemper og udgifter

- Webhotellet koster abonnement (Basic Suite fra 69,95 kr./md. ved fornyelse), hvis du ikke allerede betaler for et.
- API'et skal skrives i PHP: et overskueligt, men reelt stykke arbejde. Kontrakttestene gør det sikkert.
- Søgningen på MySQL bruger ngram-fuldtekst i stedet for FTS5. Kvaliteten skal testes ved flytningen.

## Mellemløsning, som virker med det samme

Indtil flytningen kan dit domæne hos Simply.com pege på Cloudflare-appen via en DNS-post (fx `fotoindeks.ditdomæne.dk`). Det kræver ingen ændring af appen (afsnit 48).
