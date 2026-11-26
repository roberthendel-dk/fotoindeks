# Fotoindeks

Et søgbart indeks over personer, bands, organisationer og begivenheder, som en fotograf har fotograferet. Indekset ligger oven på et eksisterende billedarkiv (primært Jottacloud). Der uploades ingen billeder; systemet gemmer kun oplysninger og eksterne links.

> Har jeg fotograferet denne person, hvornår har jeg gjort det, og hvor finder jeg billederne?

**Status:** Fase 1 (arkitektur og design) afventer godkendelse. Se [`docs/fase1/`](docs/fase1/README.md).

## Struktur

```
docs/kravspecifikation.md   Bindende kravspecifikation
docs/fase1/                 Uklarheder, Cloudflare-grænser, Jottacloud, datamodel, UX
migrations/                 D1-migrationer (versionsstyret skema)
mockups/                    Statiske mockups – åbn mockups/index.html
tests/schema/               Test af skema og femsbilledgrænse mod SQLite
```

## Teknik (planlagt)

Cloudflare Workers + Workers Static Assets + D1, TypeScript, Hono og en let frontend. Deployment med Wrangler. Der ligger ingen hemmeligheder i repositoriet.
