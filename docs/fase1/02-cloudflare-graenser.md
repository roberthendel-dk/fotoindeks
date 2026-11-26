# Cloudflare – aktuelle gratisgrænser og konsekvenser for Fotoindeks

Undersøgt 26. november 2026 i Cloudflares egen dokumentation. Grænserne kan ændre sig – tjek igen før deployment.

## Grænser på Workers Free

| Ressource | Gratisgrænse | Betydning for Fotoindeks |
|---|---|---|
| Worker-requests | 100.000 pr. døgn (nulstilles kl. 00 UTC) | Rigeligt. Statiske filer (frontend) tæller ikke med og er gratis og ubegrænsede. |
| CPU-tid pr. request | 10 ms | **Den stramme grænse.** Ventetid på D1 tæller ikke med, men hashing af adgangskoder, Excel-generering og tung JSON-behandling gør. |
| Hukommelse | 128 MB | Uproblematisk. |
| Subrequests | 50 pr. request | Begrænser server-side test af mange billedlinks i ét kald. |
| D1-forespørgsler pr. Worker-kald | 50 | API-endpoints skal samle forespørgsler i `db.batch()`. |
| D1 rækker læst | 5 mio. pr. døgn | Se beregning nedenfor. Fra 1. september 2026 fejler forespørgsler, når grænsen er nået. |
| D1 rækker skrevet | 100.000 pr. døgn | Begrænser store importer. |
| D1 databasestørrelse | 500 MB pr. database (5 GB pr. konto) | Se skøn nedenfor. |
| D1 Time Travel | 7 dage | Gratis point-in-time-gendannelse – et godt supplement til egen backup. |

Kilder: developers.cloudflare.com/workers/platform/limits, /d1/platform/limits, /d1/platform/pricing og changelog 2026-09-01 (håndhævelse af D1's daglige grænser).

## Skøn ved designmålene (afsnit 47)

**Lagerplads.** 50.000 personer, 10.000 bands/organisationer, 100.000 begivenheder/fotograferinger, ca. 600.000 relationsrækker, ca. 150.000 billedlinks (lange URL'er) og 50.000 arkivlinks giver groft 200–350 MB inkl. indekser og søgeindeks. Det er under 500 MB, men ikke med stor margen. Derfor:
- `audit_log` får en opbevaringsperiode (forslag: 24 måneder, derefter sammenfatning).
- Søgeindekset (FTS5 trigram) dækker kun navne, aliasser og korte kontekstfelter – ikke noter og beskrivelser.

**Rækker læst (5 mio./døgn).** Almindelig brug er langt under grænsen, *hvis* forespørgsler rammer indekser. Faldgruben er tællinger: `SELECT COUNT(*) FROM persons` læser 50.000 rækker hver gang. Et dashboard med 14 nøgletal kunne læse 500.000+ rækker pr. visning, og ti visninger om dagen ville bruge en femtedel af kvoten. Beslutning: dashboard- og statistiktal beregnes én gang og gemmes i `stats_cache`, og de genberegnes kun, når data er ændret, og cachen er ældre end et par minutter.

**Rækker skrevet (100.000/døgn).** Hver indsat række tæller, og opdatering af indekser tæller også som skrevne rækker. Det samme gælder søgeindekset og audit-loggen. En person med 3 kategorier, 2 aliasser og en søgeindeksrække giver let 10–15 skrevne rækker. En import af 10.000 personer kan derfor ramme dagsgrænsen. Beslutning: importen kører i bidder og viser forventet antal skrevne rækker, før den gennemføres. Meget store importer fordeles over flere dage eller køres lokalt mod databasen med `wrangler d1 execute --file` (som også tæller med, men ikke rammer CPU-grænsen).

## CPU-grænsen på 10 ms

- **Adgangskoder.** PBKDF2 via WebCrypto er den eneste indbyggede, CPU-effektive løsning. Med 100.000+ iterationer risikerer et login at overskride 10 ms. Login sker sjældent, og Cloudflare tolererer enkelte overskridelser, men det er ikke garanteret. Fase 2 starter med en måling i en rigtig Worker. Hvis grænsen ikke kan overholdes med forsvarlige iterationstal, er der to muligheder: (a) færre iterationer kombineret med krav om lange adgangskoder, rate limiting og låsning, eller (b) Workers Paid til 5 USD pr. måned. **Dette er det mest sandsynlige punkt, hvor gratisplanen kommer i klemme.**
- **Excel/CSV.** Import parses i browseren og sendes som JSON i bidder. Eksport hentes som JSON og konverteres til .xlsx i browseren. Worker'en laver aldrig Excel-filer.
- **Backup.** JSON-backup hentes side for side (pagination), så intet enkelt kald bliver tungt. Den fulde SQL-eksport laves med `wrangler d1 export` fra din egen computer.

## D1 og transaktioner

D1 tillader ikke `BEGIN TRANSACTION`. Til gengæld kører `db.batch([...])` alle sætninger i én transaktion, så hvis én fejler, rulles alle tilbage. Grænsen på fem billeder håndhæves derfor af SQLite-triggers med `RAISE(ABORT, ...)`. Triggeren afbryder hele batchen, uanset om skrivningen kommer fra UI'et, importen, bulk edit eller sammenlægning af dubletter. Bemærk at triggers skal skrives med store bogstaver i `BEGIN … END`, da små bogstaver fejler på den rigtige D1.

## Søgning

FTS5 er slået til i D1 som standard. Trigram-tokenizeren giver delvise match ("arst" finder "Marstrand"), men matcher ikke søgeord på under tre tegn – dem håndterer vi med et præfiks-opslag på et indekseret, normaliseret navnefelt. Indstillingen `remove_diacritics` på trigram kræver en ny SQLite-version; den testes på den rigtige D1 i fase 2. Uanset resultatet normaliserer applikationen selv teksten (se `04-datamodel.md`), fordi ø og æ ikke kan opløses af diakritik-fjernelse.

## Løbende udgifter

Med ovenstående beslutninger kan Fotoindeks efter alt at dømme køre gratis. De to punkter, der kan udløse Workers Paid (5 USD/md.), er (1) CPU-tid ved login og (2) meget store importer på én dag. Ingen andre tjenester koster penge. Der bruges ingen e-mailtjeneste – invitationslinks kopieres og sendes af dig selv.
