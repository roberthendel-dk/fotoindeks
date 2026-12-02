# Fotoindeks

Et søgbart indeks over personer, bands, organisationer og begivenheder, som en fotograf har fotograferet. Bygges som et **WordPress-tema og -plugin** til et webhotel hos Simply.com. Fotografen uploader selv de billeder, der skal vises. Originalerne bliver i Jottacloud, som der linkes manuelt til.

> Har jeg fotograferet denne person, hvornår har jeg gjort det, og hvor finder jeg billederne?

**Status:** Fase 1 (arkitektur og design) afventer godkendelse. Se [`docs/fase1/`](docs/fase1/README.md) og [beslutningsloggen](docs/fase1/00-beslutninger.md).

## Struktur

```
docs/kravspecifikation.md   Oprindelig kravspecifikation (ændringer i docs/fase1/00-beslutninger.md)
docs/fase1/                 Beslutninger, uklarheder, arkitektur, datamodel, MySQL-skema, UX
mockups/                    Statiske mockups – åbn mockups/index.html
tests/fase1/                Kørbar specifikation af billedgrænsen (php)
```

Fra fase 2: `plugin/fotoindeks/`, `theme/fotoindeks-tema/` og `admin-app/`.
