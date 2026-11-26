# Fase 1 – arkitektur og design (til godkendelse)

| Dokument | Indhold |
|---|---|
| [01-uklarheder.md](01-uklarheder.md) | 24 uklarheder i kravspecifikationen med forslag til beslutninger |
| [02-cloudflare-graenser.md](02-cloudflare-graenser.md) | Aktuelle gratisgrænser, skøn ved designmålene, hvad der kan koste penge |
| [03-jottacloud.md](03-jottacloud.md) | Delingslinks, billedvisning, adresseomlægning og testplan |
| [04-datamodel.md](04-datamodel.md) | ER-diagram (Mermaid) og designvalg |
| [05-brugeroplevelse.md](05-brugeroplevelse.md) | Hurtig oprettelse, musikarbejdsgang, preview, tomme tilstande |
| [06-webhotel.md](06-webhotel.md) | Cloudflare nu, Simply.com senere: hvad der kan flyttes, og regler der gør det billigt |
| [`../../migrations/`](../../migrations) | `0001_init.sql` (skema, triggers, søgeindeks) og `0002_standarddata.sql` |
| [`../../tests/schema/`](../../tests/schema) | Skematest: `python3 -I tests/schema/test_schema.py` (15 kontroller) |
| [`../../mockups/`](../../mockups) | 16 mockups i lys og mørk tilstand. Åbn `mockups/index.html` |

## Det har jeg brug for fra dig, før fase 2

1. **Godkendelse eller rettelser** til uklarhederne (svar med numre, fx "U3 ok, U11 vis antal").
2. **To Jottacloud-testlinks** (et enkelt billede og et album) til billedtesten.
3. **Godkendelse af mockups og datamodel.**
4. Gør gerne repositoriet **privat** (U17).

Der er endnu ikke skrevet applikationskode. Fase 2 starter først efter din godkendelse.
