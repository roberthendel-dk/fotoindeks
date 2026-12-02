# Uklarheder og forslag til beslutninger

Hvert punkt har et forslag. Svar "ok" til listen samlet, eller ret enkelte punkter med nummer. **Fed** markerer de punkter, jeg mest har brug for svar på.

*Opdateret 02.12.2026 til WordPress-planen: U3, U4, U5, U10, U13, U14, U15, U16, U19, U20 og U24 er ændret, og U25–U27 er nye.*

## Datamodel og regler

**U1 – Fotograferingsstatus: beregnet eller manuel?** Afsnit 9 siger, at status så vidt muligt skal udledes af data, men afsnit 23 og 25 lader dig sætte den manuelt.
*Forslag:* Status beregnes altid af data. Du kan overstyre manuelt, og det vises som "manuel". Hvis data senere giver en højere status (fx et billede bliver tilføjet), spørger systemet, om overstyringen skal fjernes.

**U2 – "Fotograferet, men begivenheden er ukendt".** Hvordan registreres det?
*Forslag:* Som manuel status uden begivenhed. Personen vises med mærket "begivenhed ukendt" og indgår i "fotograferede personer" i statistikken.

**U3 – Begivenhed eller fotografering (afsnit 12)?** Kravet er, at man ikke skal oprette begge, hvis det ikke giver mening, og billedgrænsen gælder pr. begivenhed.
*Forslag:* **Begivenheden er det bærende niveau. En fotografering er en valgfri underopdeling af en begivenhed** (fx "Lavvande, Store Scene" under "Nordlys Festival 2025"). En selvstændig portrætsession oprettes som en begivenhed af typen "Portrætfotografering". Den enkle arbejdsgang opretter kun en begivenhed. Det gør billedgrænsen entydig og umulig at omgå.

**U4 – Billeder uden begivenhed.** Udvalgte billeder er defineret pr. begivenhed, men et billede kan mangle begivenhed.
*Forslag:* Tilladt. Billeder uden begivenhed samles i gruppen "Uden begivenhed", som følger standardgrænsen og personens/bandets egen grænse.

**U5 – Billede markeret med både band og medlem.** *Forslag:* Det tæller både i bandets og i medlemmets grænse, i tråd med afsnit 16.

**U6 – Profession eller kategori?** Begge står i specifikationen.
*Forslag:* Kategorier er det strukturerede filter. Profession er en fritekst med autocomplete ("sanger og sangskriver") til visning.

**U7 – Nationalitet.** *Forslag:* En eller flere ISO-landekoder pr. person, vist med danske landenavne. Bands og organisationer har ét land.

**U8 – Underkategorier.** *Forslag:* To niveauer (kategori → underkategori). "Flytte" betyder at skifte overkategori. Personer kan knyttes til både over- og underkategorier. Vælger man en underkategori, følger overkategorien automatisk med i filtre.

**U9 – Organisationstyper.** *Forslag:* Sportsklubber, landshold, partier, virksomheder, kulturinstitutioner, medier, foreninger og organisationer er én tabel med en redigerbar type. Bands er en selvstændig tabel, som specifikationen kræver.

## Synlighed og sikkerhed

**U10 – Hvad viser "Vis kun basisoplysninger"?** (tidligere "Begrænset", jf. beslutningen om offentlig/ikke-offentlig) *Forslag:* Navn, kunstnernavn, kategorier, profession og land. Ikke begivenheder, billeder, arkivlinks, beskrivelse eller relationer.

**U11 – Private bandmedlemmer på et synligt band.** Navnet må ikke afsløres, men skal antallet også skjules?
*Forslag:* Ja. Preview viser kun de synlige medlemmer og ingen tekst som "+2 skjulte". Et antal ville afsløre, at der findes skjulte registreringer.

**U12 – Billede med en privat person på.** Navnet skjules, men personen kan stadig genkendes på selve billedet.
*Forslag:* Billedet vises kun, hvis billedet selv er "synlig". Private personers markeringer fjernes fra preview-svaret. Ved offentliggørelse advarer administrationen: "Billedet viser 1 privat person".

**U13 – Synlighed på relationer.** *Forslag:* En relation vises på det mest begrænsende niveau af relationen og dens to ender. Nye relationer arver ikke synlighed, men når en profil gøres offentlig eller ikke-offentlig, tilbydes det at gøre relationer og billeder det samme på én gang, med forhåndsvisning af hvad der ændres.

**U27 – Offentlige Jottacloud-links.** Et offentligt arkivlink kan ses og deles af alle. *Forslag:* Arkivlinks kan godt gøres offentlige, men der vises en advarsel, første gang det sker, og de er som standard højst ikke-offentlige.

**U14 – Inviterede brugere.** Simply.com har SMTP, så WordPress kan sende mail.
*Forslag:* Du opretter en invitation og vælger, om Fotoindeks skal sende den som mail, eller om du selv kopierer linket til mail eller sms. Linket giver en session uden adgangskode, med udløbsdato og mulighed for tilbagekaldelse. Den fælles preview-adgangskode (standard) og individuelle invitationer kan køre samtidig.

**U15 – Hvor længe holder sessioner?** *Forslag:* Preview: 30 dage, forlænges ved brug. Admin: WordPress' standard (2 dage, 14 dage med "Husk mig"). Preview-varigheden kan ændres under Indstillinger.

**U16 – To-faktor-login for administrator** står ikke i specifikationen. *Forslag:* Ikke nu. Det kan tilføjes senere med TOTP i pluginet uden at ændre data. Det anbefales, fordi WordPress-login er et hyppigt mål for angreb.

**U17 – Repositoriet er offentligt.** **Specifikationen siger privat GitHub-repository, men `roberthendel-dk/fotoindeks` er offentligt.** Der lægges ingen hemmeligheder i repoet, men kravspecifikationen og koden er synlige for alle. *Forslag:* Gør repoet privat under Settings → General → Danger Zone på GitHub.

## Brugerflade

**U18 – Tilpasselig menu (afsnit 30).** *Forslag:* Du kan skjule og ændre rækkefølgen af menupunkter, men ikke oprette nye.

**U19 – Test af links.** *Udgået:* Billeder uploades, og Jottacloud-links testes ikke automatisk. Dashboardet viser i stedet billeder, hvis fil mangler på serveren.

**U20 – Excel.** *Forslag:* Import og eksport laves i browseren med SheetJS (Community Edition, Apache 2.0). Den bundtes i admin-appen, så der ikke hentes noget fra eksterne servere. Serveren håndterer kun JSON og CSV.

**U21 – Mobil.** *Forslag:* Mobil prioriterer søgning og opslag (fuld funktionalitet til læsning, hurtig oprettelse og tilføjelse af links). Bulk edit, import og statistik er tilgængelige, men optimeret til desktop.

## Afgrænsning

**U22 – Audit-log.** *Forslag:* Logger oprettelse, ændring, sletning, gendannelse, sammenlægning, import, eksport, login og ændringer af adgang. Den slettes efter 24 måneder for at spare plads.

**U23 – Statistik "pr. år".** *Forslag:* Året for en fotografering er begivenhedens startår. Begivenheder uden kendt år vises som "ukendt år".

**U24 – Jottacloud-adresser.** *Afklaret:* Links indsættes manuelt og gemmes præcis som indtastet. Ændrer Jottacloud en adresse, retter du linket ét sted, og ændringen slår igennem på alle profiler.

## Nye punkter (WordPress)

**U25 – Billedstørrelse ved upload.** *Forslag:* Upload én version pr. billede, fx 1600–2000 px på den lange led. Større billeder skaleres ned til 2560 px. WordPress laver selv thumbnails. GPS-data fjernes fra filen.

**U26 – Hvor ligger admin-appen?** *Forslag:* På `/admin` i fuld skærm, uden WordPress' egen menu. WordPress' kontrolpanel (`/wp-admin`) bruges kun til opdateringer. Alternativet er en side inde i wp-admin, men så står to menuer ved siden af hinanden.
