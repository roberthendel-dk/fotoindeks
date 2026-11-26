# Uklarheder og forslag til beslutninger

Hvert punkt har et forslag. Svar "ok" til listen samlet, eller ret enkelte punkter med nummer. **Fed** markerer de punkter, jeg mest har brug for svar på.

## Datamodel og regler

**U1 – Fotograferingsstatus: beregnet eller manuel?** Afsnit 9 siger, at status så vidt muligt skal udledes af data, men afsnit 23 og 25 lader dig sætte den manuelt.
*Forslag:* Status beregnes altid af data. Du kan overstyre manuelt, og det vises som "manuel". Hvis data senere giver en højere status (fx et billede bliver tilføjet), spørger systemet, om overstyringen skal fjernes.

**U2 – "Fotograferet, men begivenheden er ukendt".** Hvordan registreres det?
*Forslag:* Som manuel status uden begivenhed. Personen vises med mærket "begivenhed ukendt" og indgår i "fotograferede personer" i statistikken.

**U3 – Begivenhed eller fotografering (afsnit 12)?** Kravet er, at man ikke skal oprette begge, hvis det ikke giver mening, og grænsen på fem gælder pr. begivenhed.
*Forslag:* **Begivenheden er det bærende niveau. En fotografering er en valgfri underopdeling af en begivenhed** (fx "Lavvande, Store Scene" under "Nordlys Festival 2025"). En selvstændig portrætsession oprettes som en begivenhed af typen "Portrætfotografering". Den enkle arbejdsgang opretter kun en begivenhed. Det gør grænsen entydig og umulig at omgå.

**U4 – Billeder uden begivenhed.** Udvalgte billeder er defineret pr. begivenhed, men et billede kan mangle begivenhed.
*Forslag:* Tilladt. Billeder uden begivenhed samles i gruppen "Uden begivenhed" med samme grænse på fem pr. person/band.

**U5 – Billede markeret med både band og medlem.** *Forslag:* Det tæller både i bandets og i medlemmets kvote, i tråd med afsnit 16.

**U6 – Profession eller kategori?** Begge står i specifikationen.
*Forslag:* Kategorier er det strukturerede filter. Profession er en fritekst med autocomplete ("sanger og sangskriver") til visning.

**U7 – Nationalitet.** *Forslag:* En eller flere ISO-landekoder pr. person, vist med danske landenavne. Bands og organisationer har ét land.

**U8 – Underkategorier.** *Forslag:* To niveauer (kategori → underkategori). "Flytte" betyder at skifte overkategori. Personer kan knyttes til både over- og underkategorier. Vælger man en underkategori, følger overkategorien automatisk med i filtre.

**U9 – Organisationstyper.** *Forslag:* Sportsklubber, landshold, partier, virksomheder, kulturinstitutioner, medier, foreninger og organisationer er én tabel med en redigerbar type. Bands er en selvstændig tabel, som specifikationen kræver.

## Synlighed og sikkerhed

**U10 – Hvad viser "Begrænset"?** *Forslag:* Navn, kunstnernavn, kategorier, profession og land. Ikke begivenheder, billeder, arkivlinks, beskrivelse eller relationer.

**U11 – Private bandmedlemmer på et synligt band.** Navnet må ikke afsløres, men skal antallet også skjules?
*Forslag:* Ja. Preview viser kun de synlige medlemmer og ingen tekst som "+2 skjulte". Et antal ville afsløre, at der findes skjulte registreringer.

**U12 – Billede med en privat person på.** Navnet skjules, men personen kan stadig genkendes på selve billedet.
*Forslag:* Billedet vises kun, hvis billedet selv er "synlig". Private personers markeringer fjernes fra preview-svaret. Ved offentliggørelse advarer administrationen: "Billedet viser 1 privat person".

**U13 – Synlighed på relationer.** *Forslag:* En relation (medlemskab, deltagelse) vises kun, hvis relationen og begge ender er synlige. Nye relationer arver ikke synlighed, men "Synlig"-knappen på en profil kan tilbyde at gøre relationerne synlige på én gang, med forhåndsvisning.

**U14 – Inviterede brugere.** Der er ingen gratis e-mailtjeneste i løsningen.
*Forslag:* Du opretter en invitation og kopierer selv linket til mail eller sms. Linket giver en session uden adgangskode, med udløbsdato og mulighed for tilbagekaldelse. Den fælles preview-adgangskode (standard) og individuelle invitationer kan køre samtidig.

**U15 – Hvor længe holder sessioner?** *Forslag:* Preview: 30 dage, forlænges ved brug. Admin: 12 timer. Begge kan ændres under Indstillinger.

**U16 – To-faktor-login for administrator** står ikke i specifikationen. *Forslag:* Ikke nu. Vi kan tilføje TOTP senere uden datamigration.

**U17 – Repositoriet er offentligt.** **Specifikationen siger privat GitHub-repository, men `roberthendel-dk/fotoindeks` er offentligt.** Der lægges ingen hemmeligheder i repoet, men kravspecifikationen og koden er synlige for alle. *Forslag:* Gør repoet privat under Settings → General → Danger Zone på GitHub.

## Brugerflade

**U18 – Tilpasselig menu (afsnit 30).** *Forslag:* Du kan skjule og ændre rækkefølgen af menupunkter, men ikke oprette nye.

**U19 – Test af billedlinks.** Server-side test er begrænset til 50 eksterne kald pr. request på gratisplanen, og Jottacloud ville blive kaldt fra Cloudflares servere.
*Forslag:* Testen sker i din browser (billedet forsøges indlæst), og resultatet gemmes. Dashboardet viser links med fejl.

**U20 – Excel.** *Forslag:* Import og eksport laves i browseren med SheetJS (Community Edition, Apache 2.0, hentes fra cdn.sheetjs.com, da npm-pakken er forældet). Serveren håndterer kun JSON.

**U21 – Mobil.** *Forslag:* Mobil prioriterer søgning og opslag (fuld funktionalitet til læsning, hurtig oprettelse og tilføjelse af links). Bulk edit, import og statistik er tilgængelige, men optimeret til desktop.

## Afgrænsning

**U22 – Audit-log.** *Forslag:* Logger oprettelse, ændring, sletning, gendannelse, sammenlægning, import, eksport, login og ændringer af adgang. Den slettes efter 24 måneder for at spare plads.

**U23 – Statistik "pr. år".** *Forslag:* Året for en fotografering er begivenhedens startår. Begivenheder uden kendt år vises som "ukendt år".

**U24 – Jottacloud-adresser.** **Jottacloud er ved at flytte direkte links til `content.jottacloud.com`** (se `03-jottacloud.md`). *Forslag:* Vi gemmer links præcis som indtastet og bygger et værktøj til at omskrive værtsnavne i bulk. Thumbnails vises kun, når der er angivet en let thumbnail-adresse.
