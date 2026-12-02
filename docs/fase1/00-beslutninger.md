# Beslutningslog

Ændringer i forhold til kravspecifikationen (`docs/kravspecifikation.md`). Hvor denne log og specifikationen er uenige, gælder loggen.

| Dato | Beslutning | Erstatter i specifikationen |
|---|---|---|
| 26.11.2026 | Løsningen skal på sigt ligge på et webhotel hos Simply.com. | Afsnit 43 og 48 (Cloudflare) |
| 02.12.2026 | **Fotoindeks bygges som et WordPress-tema og et WordPress-plugin** på en ny WordPress-installation hos Simply.com (PHP 8.4 og MySQL 8). Cloudflare Workers og D1 udgår. | Afsnit 43, 48 og 49 (Wrangler, D1) |
| 02.12.2026 | **Billeder uploades** af fotografen selv til WordPress. WordPress laver automatisk thumbnails. Der uploades webversioner, ikke originaler. | Afsnit 2 ("Der skal ikke uploades billeder"), 16 og 17 (eksterne billedadresser) |
| 02.12.2026 | **Jottacloud bruges kun via manuelle links.** Ingen API, ingen visning af billeder fra Jottacloud, ingen automatisk linktest. | Afsnit 13, 14 og 17 (direkte visning, test af billedlinks) |
| 02.12.2026 | **Billedgrænsen er en indstilling i lag.** Det mest specifikke niveau vinder: person/band ved en begivenhed → person/band → begivenhed → standard for hele arkivet. Hvert niveau kan være et tal eller "ingen grænse". | Afsnit 15 og 42 (fast grænse på fem) |
| 02.12.2026 | **Alle oversigter kan sorteres, grupperes og filtreres** på begivenhed, person, band, organisation, tag, dato, år, sted, by, kategori m.m., i både admin og preview. Der kommer en ny oversigt over billeder, og tags kan også sættes på billeder (se `06-sortering-og-filtre.md`). | Afsnit 22 (udvidet) |
| 02.12.2026 | **Tre synlighedsniveauer:** *Ikke-offentlig* (ses af ingen uden for administrationen, heller ikke af godkendte brugere), *Kun godkendte* (fælles adgangskode, invitation eller Preview-rolle) og *Offentlig* (alle på nettet uden login). Niveauet sættes pr. person, band, organisation, begivenhed, fotografering, billede, arkivlink, relation, beskrivelse og kontaktoplysninger. Nye registreringer er ikke-offentlige. Det tidligere "Begrænset" bliver valget *Vis kun basisoplysninger* (navn, kategori, profession, land). | Afsnit 32 og 34 |
| 02.12.2026 | **Ikke-offentlige begivenheder er usynlige for alle udefra**, også indirekte: deres billeder, fotograferinger, arkivlinks, deltagere, sted og dato vises ikke, og de indgår ikke i antal, første/seneste fotografering, fotograferingsstatus, søgning, filtre, grupper eller statistik. Profiler har derfor egne tal pr. perspektiv (offentlig / kun godkendte). | Afsnit 32 |
| 02.12.2026 | **Visning er adskilt fra grænsen.** Profiler viser de første *N* billeder pr. begivenhed (standard 5, også en indstilling) og derefter "Vis alle". | Afsnit 18 og 40 ("op til fem thumbnails") |

## Fortsat gældende fra specifikationen

Personregister, bands, organisationer, historiske relationer, begivenheder, serier og fotograferinger, fotograferingsstatus, søgning, filtre, bulk edit, import/eksport, dubletkontrol, statistik, synlighed, preview med adgangskontrol, papirkurv, design, tilgængelighed og acceptkriterierne i afsnit 50 (tilpasset de nye beslutninger, se `02-wordpress-arkitektur.md`).

## Åbent

- Ny WordPress-installation er antaget. Skal den ligge på et subdomæne (fx `fotoindeks.ditdomæne.dk`) eller sit eget domæne?
- Uklarhederne i `01-uklarheder.md` mangler stadig dit svar.
