# Fotoindeks

Et søgbart indeks over personer, bands, organisationer og begivenheder, som en fotograf har fotograferet. Bygges som et **WordPress-tema og -plugin** til et webhotel hos Simply.com. Fotografen uploader selv de billeder, der skal vises. Originalerne bliver i Jottacloud, som der linkes manuelt til.

> Har jeg fotograferet denne person, hvornår har jeg gjort det, og hvor finder jeg billederne?

**Status:** Fase 4 (billeder og links) er færdig og afventer godkendelse. Se [statusrapporten](docs/fase4-status.md) og [LAESMIG for pluginet](plugin/fotoindeks/LAESMIG.md). Fase 1: [`docs/fase1/`](docs/fase1/README.md).

## Struktur

```
docs/kravspecifikation.md   Oprindelig kravspecifikation (ændringer i docs/fase1/00-beslutninger.md)
docs/fase1/                 Beslutninger, uklarheder, arkitektur, datamodel, MySQL-skema, UX
mockups/                    Statiske mockups – åbn mockups/index.html
tests/fase1/                Kørbar specifikation af billedgrænsen (php)
plugin/fotoindeks/          WordPress-pluginet (data, regler, REST, admin på /admin)
admin-app/                  Admin-appen i TypeScript (bygges ind i pluginet)
tests/unit, integration, e2e  Testsuiter
```

Temaet (`theme/fotoindeks-tema/`) kommer i fase 5.
