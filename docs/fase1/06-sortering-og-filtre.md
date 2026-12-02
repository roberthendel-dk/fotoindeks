# Sortering, gruppering og filtre

*Tilføjet 02.12.2026. Udvider kravspecifikationens afsnit 22.*

Alle oversigter, både i administrationen og i preview, kan **sorteres**, **grupperes** og **filtreres** på de samme dimensioner. Et valg huskes i adressen, så en bestemt visning kan bogmærkes eller sendes til andre.

## Oversigter

| Oversigt | Viser | Typisk brug |
|---|---|---|
| **Personer** | én række pr. person | "Hvem har jeg fotograferet i Sport, nyeste først?" |
| **Bands** | én række pr. band | "Bands fotograferet i Næstved" |
| **Organisationer** | én række pr. klub, parti, virksomhed … | "Klubber med flest fotograferede spillere" |
| **Begivenheder** | én række pr. begivenhed | "Alle koncerter i 2024 grupperet efter sted" |
| **Billeder** *(ny)* | ét felt pr. billede | "Alle billeder med tagget 'portræt' fra 2025, grupperet efter person" |

Personprofiler, bandprofiler og begivenheder har de samme valg for deres egne lister over begivenheder og billeder.

## Dimensioner

| Dimension | Sortér | Gruppér | Filtrér | Bemærkning |
|---|:-:|:-:|:-:|---|
| Dato | ✓ | – | fra–til | Usikre datoer sorteres efter det kendte: "juli 2019" før "2019" før "ukendt" |
| År | ✓ | ✓ | ✓ | Fra begivenhedens startår eller billedets fotodato |
| Måned | ✓ | ✓ | ✓ | |
| Begivenhed | ✓ | ✓ | ✓ | |
| Serie | ✓ | ✓ | ✓ | Fx alle år af Nordlys Festival |
| Begivenhedstype | ✓ | ✓ | ✓ | Koncert, festival, kamp … |
| Sted | ✓ | ✓ | ✓ | Spillested/sted |
| By | ✓ | ✓ | ✓ | |
| Land | ✓ | ✓ | ✓ | |
| Person | ✓ | ✓ | ✓ | |
| Band | ✓ | ✓ | ✓ | |
| Organisation | ✓ | ✓ | ✓ | Klub, parti, arbejdsplads – nuværende eller historisk |
| Kategori / underkategori | ✓ | ✓ | ✓ | |
| Tag | ✓ | ✓ | ✓ | Tags findes nu også på billeder |
| Fotograferingsstatus | ✓ | ✓ | ✓ | |
| Nationalitet | ✓ | ✓ | ✓ | |
| Navn / efternavn | ✓ | A–Å | ✓ | Dansk alfabetisk orden |
| Antal begivenheder / billeder | ✓ | – | min–maks | |
| Første / seneste fotografering | ✓ | – | ✓ | |
| Oprettet / senest ændret | ✓ | – | ✓ | Kun i administrationen |
| Synlighed | ✓ | ✓ | ✓ | Kun i administrationen |

## Regler

- **To sorteringsniveauer.** Fx *År (nyeste først)* og derefter *Sted (A–Å)*. Alle niveauer kan vendes (stigende/faldende).
- **Gruppering giver overskrifter** i listen (fx "2025", "2024" …) med antal pr. gruppe, og grupper kan foldes sammen.
- **Felter med flere værdier** (person, band, tag, kategori, organisation): Grupperer man efter en af dem, vises et billede eller en begivenhed under *hver* af sine værdier. Et billede med Ida og Jonas står derfor både under "Ida Marstrand" og "Jonas Brix". Antallet øverst tæller hvert billede kun én gang. Sorterer man efter et sådant felt uden at gruppere, bruges den første værdi alfabetisk.
- **Manglende værdi** samles i en gruppe sidst: "Ukendt år", "Uden sted", "Uden tag".
- **Filtre kombineres** med OG mellem dimensioner og ELLER inden for samme dimension (fx *Tag: portræt ELLER presse* OG *År: 2024–2025*).
- **Gemte visninger.** En kombination af sortering, gruppering og filtre kan gemmes med navn i administrationen (fx "Musik i Næstved, nyeste først").
- **Preview** har de samme valg, men kun for data, brugeren må se. Interne felter (oprettet, ændret, synlighed) vises ikke, og grupper med kun skjult indhold vises slet ikke.

## Ydelse

Sortering, gruppering og filtrering sker på serveren med indekser og sidevisning (50–100 rækker ad gangen). Gruppeoverskrifter med antal hentes i en separat, let forespørgsel. Skemaet har indeks på alle sorterbare kolonner. Billeder har egen dato (`sort_date`) og eget sted (`location_id`, arvet fra begivenheden), så billedoversigten kan sorteres uden at slå op i begivenheder for hver række.
