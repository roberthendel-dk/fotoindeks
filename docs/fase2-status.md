# Statusrapport – fase 2 (grundsystem)

3. december 2026 · gren `fase-2` · plugin version 0.2.0

## Det virker

- **Plugin** med versionsnummererede migrationer (44 tabeller), standarddata (43 kategorier m.m.), roller (*Fotoindeks-administrator*, *Preview*) og begrænsning af loginforsøg (5 forsøg → 15 min.).
- **Administration på `/admin`** i fuld skærm efter mockup-designet, med Fira Sans lagt på serveren:
  - *Overblik:* nøgletal pr. status, opmærksomhedspunkter og aktivitet.
  - *Personregister:* liste, søgning, filtre og sortering, A–Å, detaljer, redigering af alle felter, hurtig oprettelse, indsæt liste, papirkurv og gendannelse.
  - *Kategorier:* opret, omdøb, flyt, sammenlæg, deaktivér og slet.
  - Tastatur: `/ N E ↑ ↓ Esc Ctrl+Enter`.
  - Lys og mørk tilstand. Mobil med liste og detaljer som to skærme.
- **Søgning** med forklaring på hvert match, danske varianter (møller/moller/moeller, århus/aarhus), accenter, delvise ord, flere ord og stavefejl.
- **Dubletkontrol** ved oprettelse, redigering og indsat liste.
- **Sikkerhed:** Rettighed tjekkes på serveren, REST kræver nonce, Content Security Policy på admin-siden, al output escapes, URL'er valideres, og beskrivelser renses for scripts.

## Tests

| Suite | Resultat |
|---|---|
| Enhedstests | 26 / 26 |
| Integrationstests (WordPress, også installeret fra ZIP-filen) | 70 / 70 |
| Browsertest (Playwright, desktop og mobil) | 13 / 13, tre kørsler i træk |
| HTTP-kontrol (login, nonce, headers) | Bestået |

Acceptkriterierne 1, 2, 26 og 31 fra kravspecifikationen er dækket.

## Mangler og kendte begrænsninger

- **Rigtig MySQL 8 er ikke testet.** Udviklingsmiljøet kørte WordPress på WordPress' officielle SQLite-oversætter. Søgningens `FULLTEXT ngram`-kodevej, dansk databasesortering og fremmednøgler er derfor ikke afprøvet. **Første skridt i fase 3 bør være en test på Simply.com eller en lokal MySQL.**
- Arkivlink ved hurtig oprettelse og profilens faner for begivenheder, relationer og arkivlinks kommer i fase 3–4.
- Oversættelsesfiler i fase 7. Permanent sletning og en egentlig papirkurv-side i fase 6.
- Byggeværktøjet er esbuild direkte i stedet for Vite (samme motor, færre afhængigheder).

## Antagelser

Ubesvarede uklarheder er afgjort efter forslagene i `docs/fase1/01-uklarheder.md` (U1, U6, U7, U8, U15, U26). Detaljer står i `plugin/fotoindeks/LAESMIG.md`.

## Næste fase

**Fase 3 – Relationer:** bands og medlemskaber med perioder, organisationer, begivenheder og serier, fotograferinger og deltagelse. Fotograferingsstatus beregnes derefter af rigtige data.
