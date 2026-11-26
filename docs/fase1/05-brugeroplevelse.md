# Forventet brugeroplevelse

## Grundidé

Fotoindeks skal føles som et opslagsværk: Du åbner det, skriver et navn, og inden for et sekund ved du, om du har fotograferet personen, hvornår og hvor billederne ligger. Al anden funktionalitet tjener det spørgsmål.

Administrationen er bygget som en tre-kolonne-arbejdsflade (navigation | liste | detaljer), som et redaktionelt værktøj eller et mailprogram. Du redigerer i højre kolonne uden at miste søgning, filtre og placering i listen. Tastaturet er førsteklasses: `/` fokuserer søgningen, `↑/↓` bevæger sig i listen, `Enter` åbner, `E` redigerer, `N` opretter ny, og `Esc` lukker.

## Det centrale opslag

1. Tryk `/` og skriv "marstr".
2. Efter 150 ms ses resultater grupperet som Personer, Bands og Begivenheder. Hvert resultat har en forklaring: *Ida Marstrand – navn*, *Lavvande – medlem: Ida Marstrand*.
3. Hvert personresultat viser status direkte i listen: ● individuelt fotograferet, ◐ som del af gruppe, ○ relateret / ikke bekræftet, samt seneste fotografering og antal begivenheder.
4. `Enter` åbner profilen. Begivenhederne står kronologisk med de nyeste først, hver som én kompakt række: dato, navn, sted, op til fem thumbnails og knappen "Album ↗".

## Hurtig oprettelse (afsnit 23)

Knappen **+ Ny** (eller `N`) åbner en smal formular øverst i listen, ikke en ny side:

1. **Navn** – mens du skriver, vises mulige dubletter nedenunder ("Findes allerede: Ida Marstrand, sanger, Lavvande"). Klik på et forslag for at åbne den eksisterende person i stedet.
2. **Kategori** – valgfri, autocomplete på tværs af under- og overkategorier.
3. **Status** – tre knapper: *Individuelt* · *I gruppe* · *Ikke bekræftet* (standard).
4. **Arkivlink** – valgfrit. Indsætter du en Jottacloud-adresse, genkendes udbyderen. Findes linket i forvejen, vises "Linket bruges allerede på 3 profiler – genbrug".
5. **Gem** (`Ctrl+Enter`). Personen åbnes i højre kolonne, klar til at få flere oplysninger.

**Flere navne på én gang:** Feltet "Indsæt liste" tager ét navn pr. linje. Hver linje får et af tre mærker: *Ny*, *Findes (eksakt)* eller *Mulig dublet (92 %)*. Du vælger pr. linje, og først derefter oprettes noget.

## Musikarbejdsgangen (afsnit 24)

Fra en bandprofil eller begivenhed vælger du **Registrér koncert**, som åbner et panel i fem trin. Alle trin efter det første kan springes over:

1. **Band og begivenhed** – vælg eller opret bandet, vælg eller opret begivenheden (fx "Nordlys Festival 2025"). Serien foreslås automatisk ud fra navnet.
2. **Medlemmer** – bandets nuværende medlemmer står med afkrydsning for "fotograferet individuelt". Tidligere medlemmer kan foldes ud. Mangler et medlem, kan det oprettes direkte i listen.
3. **Fælles link** – indsæt Jottacloud-albummets adresse én gang. Det knyttes til begivenheden, bandet og de afkrydsede medlemmer, men lagres kun én gang.
4. **Udvalgte billeder** – fem pladser til bandet og fem pr. afkrydset medlem. Tælleren viser "3 / 5". Den sjette plads findes ikke. Et billede kan markeres med flere personer, og tælleren opdateres for hver af dem.
5. **Synlighed** – en samlet oversigt over, hvad preview vil vise. Alt er privat, indtil du vælger andet.

**Gem** udfører hele registreringen som én atomisk batch. Fejler noget (fx billedgrænsen), gemmes intet, og trinnet med problemet markeres.

## Preview

Preview er rolig og redaktionel: en søgelinje, få filtre (kategori, årstal) og en liste. Der er også en gallerivisning til personer med billeder. Personer uden billeder vises med en neutral initialblok og den samme typografi, så de ikke ser ufærdige ud. Der vises aldrig tomme billedpladser, interne noter eller private links.

Fra administrationen åbner **Vis som preview** den samme side gennem det samme preview-API. Under "Vis skjult" kan du se en liste over, hvad der er filtreret fra og hvorfor ("Selma Krogh – privat person").

## Tomme tilstande og fejl

- Ingen begivenheder: "Ingen registrerede fotograferinger endnu. + Tilføj begivenhed".
- Billede kan ikke vises: en grå pladsholder med kameraikon og "Åbn i arkiv ↗".
- Billedgrænse nået: knappen "Tilføj billede" bliver inaktiv med forklaringen "5 af 5 billeder fra denne begivenhed".
- Manglende valgfrie felter behandles ikke som fejl og vises bare ikke.
