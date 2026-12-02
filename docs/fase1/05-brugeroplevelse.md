# Forventet brugeroplevelse

## Grundidé

Fotoindeks skal føles som et opslagsværk: Du åbner det, skriver et navn, og inden for et sekund ved du, om du har fotograferet personen, hvornår og hvor billederne ligger. Al anden funktionalitet tjener det spørgsmål.

Administrationen er bygget som en tre-kolonne-arbejdsflade (navigation | liste | detaljer), som et redaktionelt værktøj eller et mailprogram. Du redigerer i højre kolonne uden at miste søgning, filtre og placering i listen. Tastaturet er førsteklasses: `/` fokuserer søgningen, `↑/↓` bevæger sig i listen, `Enter` åbner, `E` redigerer, `N` opretter ny, og `Esc` lukker.

## Det centrale opslag

1. Tryk `/` og skriv "marstr".
2. Efter 150 ms ses resultater grupperet som Personer, Bands og Begivenheder. Hvert resultat har en forklaring: *Ida Marstrand – navn*, *Lavvande – medlem: Ida Marstrand*.
3. Hvert personresultat viser status direkte i listen: ● individuelt fotograferet, ◐ som del af gruppe, ○ relateret / ikke bekræftet, samt seneste fotografering og antal begivenheder.
4. `Enter` åbner profilen. Begivenhederne står kronologisk med de nyeste først, hver som én kompakt række: dato, navn, sted, de første fem billeder (antallet er en indstilling), "Vis alle 34", hvis der er flere, og knappen "Album ↗" til Jottacloud.

## Hurtig oprettelse (afsnit 23)

Knappen **+ Ny** (eller `N`) åbner en smal formular øverst i listen, ikke en ny side:

1. **Navn** – mens du skriver, vises mulige dubletter nedenunder ("Findes allerede: Ida Marstrand, sanger, Lavvande"). Klik på et forslag for at åbne den eksisterende person i stedet.
2. **Kategori** – valgfri, autocomplete på tværs af under- og overkategorier.
3. **Status** – tre knapper: *Individuelt* · *I gruppe* · *Ikke bekræftet* (standard).
4. **Arkivlink** – valgfrit. Indsætter du en Jottacloud-adresse manuelt, genkendes udbyderen. Findes linket i forvejen, vises "Linket bruges allerede på 3 profiler – genbrug".
5. **Gem** (`Ctrl+Enter`). Personen åbnes i højre kolonne, klar til at få flere oplysninger.

**Flere navne på én gang:** Feltet "Indsæt liste" tager ét navn pr. linje. Hver linje får et af tre mærker: *Ny*, *Findes (eksakt)* eller *Mulig dublet (92 %)*. Du vælger pr. linje, og først derefter oprettes noget.

## Musikarbejdsgangen (afsnit 24)

Fra en bandprofil eller begivenhed vælger du **Registrér koncert**, som åbner et panel i fem trin. Alle trin efter det første kan springes over:

1. **Band og begivenhed** – vælg eller opret bandet, vælg eller opret begivenheden (fx "Nordlys Festival 2025"). Serien foreslås automatisk ud fra navnet.
2. **Medlemmer** – bandets nuværende medlemmer står med afkrydsning for "fotograferet individuelt". Tidligere medlemmer kan foldes ud. Mangler et medlem, kan det oprettes direkte i listen.
3. **Fælles link** – indsæt Jottacloud-albummets adresse én gang. Det knyttes til begivenheden, bandet og de afkrydsede medlemmer, men lagres kun én gang.
4. **Billeder** – træk filer ind (flere ad gangen), eller vælg dem. Hvert billede markeres med bandet og/eller medlemmer. Tælleren viser den gældende grænse og dens kilde, fx "Bandet 3 / 5 (standard)" og "Ida 12 / 20 (sat for Ida ved Nordlys 2025)". Grænsen kan ændres direkte her for netop denne begivenhed. Et billede markeret med flere personer tæller hos hver af dem.
5. **Synlighed** – en samlet oversigt over, hvad preview vil vise. Alt er privat, indtil du vælger andet.

**Gem** udfører hele registreringen som én transaktion. Filerne uploades først, men knyttes til profilerne samtidig. Fejler noget (fx billedgrænsen), gemmes intet, og trinnet med problemet markeres.

## Billedgrænse i lag

På begivenheder, personer og bands findes feltet **Billedgrænse** med tre valg: *Arv* (standard), *Tal* eller *Ingen grænse*. Under Indstillinger sættes standarden for hele arkivet og antallet af billeder, der vises pr. begivenhed på en profil. Ved et billede vises altid, hvilken grænse der gælder, og hvorfra den kommer.

## Preview

Preview er rolig og redaktionel: en søgelinje, få filtre (kategori, årstal) og en liste. Der er også en gallerivisning til personer med billeder. Personer uden billeder vises med en neutral initialblok og den samme typografi, så de ikke ser ufærdige ud. Der vises aldrig tomme billedpladser, interne noter eller private links.

Fra administrationen åbner **Vis som preview** den samme side gennem det samme preview-API. Under "Vis skjult" kan du se en liste over, hvad der er filtreret fra og hvorfor ("Selma Krogh – privat person").

## Tomme tilstande og fejl

- Ingen begivenheder: "Ingen registrerede fotograferinger endnu. + Tilføj begivenhed".
- Billedfil mangler på serveren: en grå pladsholder med kameraikon og evt. "Åbn original i Jottacloud ↗".
- Billedgrænse nået: knappen "Tilføj billede" bliver inaktiv med forklaringen "5 af 5 – standardgrænse" og et link til "Hæv grænsen for denne begivenhed".
- Grænse sænket under antallet af billeder: "7 af 5 – over grænsen". Intet slettes, men der kan ikke tilføjes flere.
- Manglende valgfrie felter behandles ikke som fejl og vises bare ikke.
