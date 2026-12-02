# Fase 1 – arkitektur og design (til godkendelse)

*Omlagt 02.12.2026: Fotoindeks bygges som WordPress-tema og -plugin på Simply.com. Se [beslutningsloggen](00-beslutninger.md).*

| Dokument | Indhold |
|---|---|
| [00-beslutninger.md](00-beslutninger.md) | Hvad der er besluttet ud over kravspecifikationen |
| [01-uklarheder.md](01-uklarheder.md) | 26 uklarheder med forslag til beslutninger |
| [02-wordpress-arkitektur.md](02-wordpress-arkitektur.md) | Tema/plugin-opdeling, beskyttede billeder, preview-adgang, grænse i lag, sikkerhed, backup |
| [03-jottacloud.md](03-jottacloud.md) | Kun manuelle links |
| [04-datamodel.md](04-datamodel.md) | ER-diagram (Mermaid) og designvalg |
| [schema-mysql.sql](schema-mysql.sql) | MySQL-skema til pluginet |
| [06-sortering-og-filtre.md](06-sortering-og-filtre.md) | Sortering, gruppering og filtre i alle oversigter, inkl. ny billedoversigt |
| [05-brugeroplevelse.md](05-brugeroplevelse.md) | Hurtig oprettelse, musikarbejdsgang, billedupload, preview |
| [`../../tests/fase1/`](../../tests/fase1) | Kørbar specifikation af billedgrænsen: `php tests/fase1/billedgraense_spec.php` |
| [`../../mockups/`](../../mockups) | 17 mockups i lys og mørk tilstand. Åbn `mockups/index.html` |

## Det har jeg brug for fra dig før fase 2

1. **Svar på uklarhederne**, gerne med numre (fx "alle ok undtagen U11").
2. **Domæne:** Subdomæne (fx `fotoindeks.ditdomæne.dk`) eller eget domæne til den nye WordPress-installation.
3. **Godkendelse af mockups og datamodel.**
4. Gør gerne repositoriet **privat** (U17).

Der er endnu ikke skrevet applikationskode.
