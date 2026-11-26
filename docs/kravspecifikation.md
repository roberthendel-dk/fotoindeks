# Kravspecifikation – Fotoindeks

## 1. Rolle og opgave

Du er senior fullstack-udvikler, databasearkitekt og UX/UI-designer med erfaring inden for professionelle fotografiske arkiver, relationsdatabaser og webapplikationer.

Du skal udvikle en komplet, responsiv webapplikation med arbejdstitlen **Fotoindeks**.

Webapplikationen skal fungere som et professionelt, søgbart register over personer, kunstnere, bands, sportsudøvere, politikere, kulturpersonligheder og andre personer, som en fotograf gennem sin karriere har fotograferet.

Formålet er at gøre det hurtigt at undersøge, om fotografen tidligere har fotograferet en bestemt person, i hvilken sammenhæng det er sket, og hvor billederne befinder sig.

Systemet skal samtidig kunne fungere som en kurateret, ekstern visning af fotografens arkiv.

Det er ikke et traditionelt billedarkiv eller et Digital Asset Management-system. Det er et intelligent indeks oven på et eksisterende billedarkiv.

## 2. Grundlæggende principper

- Systemet skal være webbaseret.
- Brugerfladen skal være på dansk.
- Systemet skal være hurtigt, enkelt og visuelt professionelt.
- Personer skal kun oprettes én gang.
- Personer skal kunne have flere kategorier og relationer.
- Der skal ikke uploades billeder.
- Billeder skal fortsat ligge i fotografens eksisterende billedarkiv, primært Jottacloud.
- Systemet skal kunne fungere helt uden billedlinks.
- Der skal ikke etableres en egentlig API-integration med Jottacloud.
- Der skal ikke integreres Photo Mechanic, IPTC, EXIF, XMP eller ansigtsgenkendelse.
- Data skal gemmes centralt i en database.
- Løsningen skal som udgangspunkt kunne drives gratis inden for de valgte tjenesters gratisgrænser.
- Administration og ekstern preview skal være klart adskilt.

## 3. Systemets hovedområder

Webapplikationen skal bestå af to overordnede områder:

### Administration

Fotografens arbejdsområde, hvor alle oplysninger kan oprettes, redigeres, organiseres og slettes.

### Preview

En ekstern, skrivebeskyttet visning, hvor godkendte brugere kan søge i de dele af arkivet, som administratoren har gjort tilgængelige.

Eksterne brugere må aldrig have adgang til administrationsområdet eller kunne ændre oplysninger.

## 4. Personregistret

Personregistret skal være systemets centrale element.

Hver person skal kunne registreres med følgende oplysninger:

- Fornavn.
- Mellemnavn.
- Efternavn.
- Visningsnavn.
- Kunstnernavn.
- Tidligere navne.
- Alternative stavemåder.
- Nationalitet.
- Fødselsdato eller fødselsår.
- Eventuelt dødsår.
- Professioner.
- Kategorier.
- Underkategorier.
- Bands.
- Organisationer.
- Sportsklubber.
- Politiske partier.
- Virksomheder.
- Tags.
- Kort offentlig beskrivelse.
- Interne noter.
- Eksterne links.
- Fotograferede begivenheder.
- Udvalgte billedlinks.
- Primært referencebillede.
- Synlighed i preview.

Kun personens navn skal være obligatorisk.

Systemet skal understøtte personer, der alene er kendt under ét navn eller et kunstnernavn.

En person skal kunne oprettes, selv om fotografen ikke kender datoen eller sammenhængen for en tidligere fotografering.

Det skal også være muligt at registrere en person, som endnu ikke er individuelt fotograferet, men som har en relevant relation til en anden registrering.

## 5. Kategorier og underkategorier

Systemet skal understøtte et fleksibelt kategorisystem.

Følgende kategorier skal være oprettet fra begyndelsen:

### Musik

- Solister.
- Sangere.
- Musikere.
- Bands.
- Komponister.
- Sangskrivere.
- DJs.
- Producere.

### Sport

- Fodbold.
- Håndbold.
- Cykling.
- Tennis.
- Motorsport.
- Atletik.
- Øvrige sportsgrene.
- Trænere.
- Sportsledere.

### Politik

- Landspolitikere.
- Lokalpolitikere.
- Europa-Parlamentarikere.
- Ministre.
- Borgmestre.
- Tidligere politikere.

### Kultur

- Skuespillere.
- Instruktører.
- Forfattere.
- Kunstnere.
- Komikere.
- Tv-personligheder.
- Værter.
- Content creators.

### Samfund og erhverv

- Erhvervspersonligheder.
- Journalister.
- Mediepersonligheder.
- Organisationspersoner.
- Kongehus.
- Forskere.
- Andre offentlige personer.

Administrator skal kunne oprette, omdøbe, flytte, sammenlægge, deaktivere og slette kategorier.

Kategorier og underkategorier må ikke være hardkodet i brugerfladen.

En person skal kunne tilhøre flere kategorier samtidig.

## 6. Bands og musikgrupper

Bands skal være selvstændige enheder i databasen.

Et band skal kunne registreres med:

- Bandnavn.
- Alternative navne.
- Tidligere navne.
- Nationalitet.
- Genre.
- Etableringsår.
- Eventuelt opløsningsår.
- Beskrivelse.
- Nuværende medlemmer.
- Tidligere medlemmer.
- Begivenheder.
- Arkivlinks.
- Udvalgte billeder.
- Interne noter.
- Tags.
- Synlighed i preview.

Et band skal kunne have et ubegrænset antal medlemmer.

Alle bandmedlemmer skal være selvstændige personer i personregistret.

Det skal være muligt at oprette et nyt bandmedlem direkte fra bandprofilen eller tilknytte en eksisterende person.

## 7. Bandmedlemmer og historiske medlemskaber

Systemet skal understøtte mange-til-mange-relationer mellem personer og bands.

En person skal kunne:

- Være medlem af flere bands samtidig.
- Have været medlem af tidligere bands.
- Have en sideløbende solokarriere.
- Skifte rolle eller instrument.
- Have flere medlemsperioder i samme band.

Et medlemskab skal kunne registreres med rolle, instrument, startdato, slutdato og eventuelle noter.

Alle oplysninger bortset fra relationen mellem personen og bandet skal være valgfrie.

Historiske medlemskaber skal bevares.

Ved søgning efter et bandmedlem skal personen kunne findes individuelt, også selv om fotograferingen er registreret under bandets navn.

Ved søgning efter et band skal systemet kunne vise bandet og dets registrerede medlemmer.

Medlemskab af et fotograferet band må ikke automatisk betyde, at personen er individuelt fotograferet.

## 8. Organisationer, klubber og politiske partier

Samme relationsprincip skal gælde uden for musikområdet.

Systemet skal understøtte selvstændige registreringer af:

- Sportsklubber.
- Landshold.
- Politiske partier.
- Virksomheder.
- Kulturinstitutioner.
- Medier.
- Foreninger.
- Organisationer.

En person skal kunne have flere samtidige og historiske tilknytninger.

Relationerne skal kunne indeholde rolle, titel, startdato, slutdato og noter.

Eksempelvis skal en fodboldspiller kunne findes via sit navn og sine nuværende og tidligere klubber.

En politiker skal kunne findes via sit navn og sine nuværende og tidligere partipolitiske tilknytninger.

Historiske relationer må ikke overskrives, når en person skifter klub, parti, band eller arbejdsplads.

## 9. Fotograferingsstatus

Systemet skal tydeligt skelne mellem følgende statusser:

- Individuelt fotograferet.
- Fotograferet som del af et band, hold eller en gruppe.
- Registreret som relateret person, men ikke bekræftet fotograferet.
- Fotograferet, men begivenheden er ukendt.

Status skal så vidt muligt kunne udledes af registrerede fotograferinger og billedrelationer.

Administratoren skal kunne registrere en fotografering uden billedlinks.

Et bandmedlem må ikke automatisk få status som fotograferet, blot fordi bandet er fotograferet.

Administrator skal kunne markere, hvilke personer der faktisk optræder på billederne fra en begivenhed.

## 10. Begivenheder

Systemet skal understøtte selvstændige begivenheder.

En begivenhed kan eksempelvis være:

- En koncert.
- En festival.
- En fodboldkamp.
- En pressekonference.
- Et politisk møde.
- En prisuddeling.
- En filmpremiere.
- En portrætfotografering.
- Et interview.
- En reportage.
- En anden fotografisk opgave.

En begivenhed skal kunne registreres med:

- Navn.
- Begivenhedstype.
- Dato.
- Start- og slutdato.
- Årstal.
- Lokation.
- By.
- Land.
- Arrangør.
- Tilknyttede personer.
- Tilknyttede bands.
- Tilknyttede organisationer.
- Eksterne arkivlinks.
- Interne noter.
- Offentlig beskrivelse.
- Tags.
- Synlighed.

Kun begivenhedens navn skal være obligatorisk.

Systemet skal understøtte præcise datoer, måned og år, alene årstal samt ukendte datoer.

En begivenhed skal kunne knyttes til et ubegrænset antal personer, bands og organisationer.

## 11. Tilbagevendende begivenheder

Systemet skal kunne gruppere tilbagevendende begivenheder under en fælles serie.

Eksempelvis:

- Roskilde Festival.
  - Roskilde Festival 2019.
  - Roskilde Festival 2022.
  - Roskilde Festival 2025.
- Grøn Koncert.
  - Grøn Koncert 2024, Næstved.
  - Grøn Koncert 2025, København.
- Folkemødet.
  - Folkemødet 2024.
  - Folkemødet 2025.

Det skal være muligt at søge efter både den samlede serie og den enkelte begivenhed.

## 12. Fotograferinger

En fotografering skal kunne registreres selvstændigt eller som en del af en større begivenhed.

Eksempelvis kan Roskilde Festival være begivenheden, mens en koncert med et bestemt band er fotograferingen.

Fotograferinger skal kunne knyttes til flere personer, bands og organisationer.

Det skal være muligt at registrere:

- Individuelle portrætter.
- Koncertfotograferinger.
- Gruppebilleder.
- Pressefotograferinger.
- Sportsfotograferinger.
- Reportagefotograferinger.

Det må ikke være nødvendigt at oprette både en begivenhed og en separat fotografering, hvis det ikke giver mening.

Systemet skal understøtte både en enkel og en mere detaljeret registreringsmetode.

## 13. Jottacloud og eksterne billedarkiver

Jottacloud skal være den primære arkivudbyder.

Systemet skal fungere uafhængigt af, hvordan billeder og albummer er organiseret i Jottacloud.

Det må ikke være en forudsætning, at Jottaclouds albummer er sorteret efter kunstnere, begivenheder, årstal eller kategorier.

Fotoindeks skal skabe den nødvendige struktur gennem sin egen database.

Systemet skal også understøtte links til andre arkivtjenester, hjemmesider og onlinegallerier.

Systemet må ikke:

- Flytte billeder.
- Omdøbe billeder.
- Kopiere billeder.
- Ændre albummer.
- Synkronisere billedfiler.
- Kræve adgang til fotografens Jottacloud-konto.
- Kræve upload af billedfiler.

Der skal ikke etableres et selvstændigt albumregister som en obligatorisk del af arbejdsgangen.

Arkivlinks skal kunne oprettes direkte fra en personprofil, bandprofil, begivenhed eller fotografering.

## 14. Flere arkivlinks pr. person og band

Hver person, hvert band og hver organisation skal kunne have et ubegrænset antal arkivhenvisninger.

En arkivhenvisning skal kunne være:

- Et link til et helt album.
- Et link til en mappe.
- Et link til en bestemt begivenhed.
- Et link til et enkelt billede.
- Et link til et onlinegalleri.
- En anden ekstern arkivreference.

Hver arkivhenvisning skal kunne registreres med:

- Titel.
- URL.
- Arkivudbyder.
- Linktype.
- Dato eller årstal.
- Begivenhed.
- Lokation.
- Interne noter.
- Synlighed i preview.

Kun titel og URL skal være obligatoriske.

Det skal være muligt at genbruge eksisterende arkivlinks på flere profiler.

Det samme link skal kun lagres én gang i databasen, men kunne knyttes til flere registreringer.

Hvis et fælles link ændres, skal ændringen automatisk slå igennem på alle tilknyttede profiler.

Administrator skal kunne redigere, fjerne, genbruge og ændre rækkefølgen af arkivlinks.

Arkivlinks skal som udgangspunkt være private.

## 15. Maksimalt fem udvalgte billeder pr. begivenhed

Hver person og hvert band skal kunne have op til fem individuelt udvalgte billeder fra hver begivenhed.

Grænsen gælder pr. person eller band pr. begivenhed og ikke pr. begivenhed samlet.

Eksempel:

En kunstner kan have fem billeder fra Roskilde Festival 2025, fem billeder fra Smukfest 2024 og tre billeder fra en koncert i Tivoli.

Et band kan have fem billeder af bandet samlet fra en koncert.

Hvert individuelt bandmedlem kan samtidig have op til fem egne billeder fra den samme koncert.

Der må ikke kunne omgås billedgrænsen ved at oprette flere fotograferinger under samme begivenhed.

Der skal være et ubegrænset antal begivenheder pr. person og band.

Det skal være muligt at registrere en begivenhed uden billeder.

## 16. Individuelle billedlinks

Hvert udvalgt billede skal kunne registreres med:

- Ekstern billedadresse.
- Eventuel separat thumbnail-adresse.
- Eventuelt link til originalbilledet.
- Billedtekst.
- Fotodato.
- Rækkefølge.
- Tilknyttede personer.
- Tilknyttede bands.
- Begivenhed.
- Interne noter.
- Synlighed i preview.

Administrator skal kunne:

- Tilføje billedlinks.
- Redigere billedlinks.
- Fjerne billedlinks.
- Ændre rækkefølgen med drag and drop.
- Vælge et primært referencebillede.
- Genbruge et allerede registreret billedlink.
- Markere flere personer på samme billede.

Samme billede skal kunne være tilknyttet flere personer uden at blive registreret flere gange i databasen.

Et billede, der er tilknyttet flere personer, skal tælle med i hver af de pågældende personers grænse på fem billeder for begivenheden.

Systemet skal håndhæve grænsen både i brugerfladen og på serveren.

## 17. Visning af eksterne billeder

Hvis Jottaclouds billed- eller thumbnail-adresser teknisk understøtter direkte visning, skal billederne kunne vises i Fotoindeks.

Billeder skal indlæses direkte fra den eksterne tjeneste.

Der må ikke etableres lokal billedlagring eller permanent billedcache.

Hvis en ekstern billedadresse ikke kan vises, skal systemet vise en diskret pladsholder og eventuelt et klikbart arkivlink.

Systemet skal understøtte lazy loading.

Administrator skal kunne teste, om et billedlink fungerer.

Inden implementeringen skal det undersøges, om Jottaclouds delingslinks og thumbnail-adresser er permanente og understøtter ekstern visning.

Hvis direkte visning ikke er teknisk mulig, skal resten af systemet fortsat fungere.

Der må ikke etableres løsninger, der omgår Jottaclouds adgangskontrol.

## 18. Personprofiler

En personprofil skal give et hurtigt overblik over personens fotografiske historik.

Profilen skal kunne vise:

- Navn.
- Kunstnernavn.
- Profession.
- Kategorier.
- Primært referencebillede, hvis tilgængeligt.
- Kort beskrivelse.
- Fotograferingsstatus.
- Første kendte fotografering.
- Seneste kendte fotografering.
- Antal begivenheder.
- Antal udvalgte billeder.
- Nuværende og tidligere relationer.
- Begivenheder.
- Arkivhenvisninger.

Begivenheder skal som udgangspunkt vises kronologisk med den nyeste først.

Under hver begivenhed skal der være plads til op til fem thumbnails.

Der skal være en diskret knap til det samlede eksterne album, hvis et sådant link er registreret.

Profilen skal skelne mellem individuelle fotograferinger, gruppefotograferinger og relaterede begivenheder.

## 19. Bandprofiler

En bandprofil skal kunne vise:

- Bandnavn.
- Genre.
- Nationalitet.
- Etableringsår.
- Primært referencebillede.
- Nuværende medlemmer.
- Tidligere medlemmer.
- Fotograferede begivenheder.
- Op til fem bandbilleder pr. begivenhed.
- Arkivlinks.
- Interne noter.

Bandmedlemmernes navne skal være klikbare og føre til deres individuelle personprofiler.

Det skal være muligt at navigere direkte fra en personprofil til et band og omvendt.

På en bandprofil skal det være tydeligt, hvilke medlemmer der er individuelt fotograferet.

## 20. Relationer og genbrug af oplysninger

Systemet skal anvende en normaliseret relationsdatabase.

En person skal kun eksistere én gang, uanset antallet af kategorier, bands, organisationer, begivenheder og fotograferinger.

En begivenhed skal kun eksistere én gang, selv om mange personer er fotograferet ved den.

Et arkivlink skal kunne genbruges på tværs af profiler.

Et billedlink skal kunne knyttes til flere personer og bands.

Relationer skal fungere begge veje.

Ændringer af et navn, en begivenhed eller et arkivlink skal automatisk slå igennem alle relevante steder.

## 21. Søgefunktion

Søgefunktionen skal være en af systemets vigtigste funktioner.

Der skal være en global søgning, som søger på tværs af:

- Personnavne.
- Kunstnernavne.
- Tidligere navne.
- Alternative stavemåder.
- Bands.
- Bandmedlemmer.
- Organisationer.
- Sportsklubber.
- Politiske partier.
- Begivenheder.
- Lokationer.
- Årstal.
- Kategorier.
- Tags.
- Arkivhenvisninger.

Søgningen skal understøtte:

- Live-søgning.
- Autocomplete.
- Delvise søgeord.
- Flere samtidige søgeord.
- Mindre stavefejl.
- Danske og internationale specialtegn.
- Søgning på tværs af relationer.

Eksakte navnematch skal prioriteres over indirekte relationsmatch.

Ved søgning efter et bandmedlem skal personens egen profil kunne findes, selv om fotograferingen er registreret under bandet.

Ved søgning efter et band skal både bandet og relevante medlemmer kunne findes.

Søgeresultater skal forklare, hvorfor en person eller et band matcher søgningen.

Private oplysninger må aldrig kunne afsløres gennem søgeresultater i preview.

## 22. Filtrering og sortering

Det skal være muligt at filtrere efter:

- Personer.
- Bands.
- Organisationer.
- Kategorier.
- Underkategorier.
- Nationalitet.
- Årstal.
- Begivenheder.
- Lokationer.
- Fotograferingsstatus.
- Personer med billeder.
- Personer uden billeder.
- Personer med arkivlinks.
- Personer uden arkivlinks.
- Nuværende medlemskaber.
- Historiske medlemskaber.
- Synlighed i preview.
- Tags.

Flere filtre skal kunne kombineres.

Systemet skal understøtte sortering efter navn, efternavn, første fotografering, seneste fotografering, antal begivenheder, antal billeder, oprettelsesdato og seneste ændring.

Der skal være en alfabetisk navigationslinje fra A til Å samt en gruppe for tal og øvrige tegn.

## 23. Hurtig oprettelse

Det skal være muligt at oprette en person med ganske få klik.

Den enkleste arbejdsgang skal være:

1. Indtast navn.
2. Vælg eventuelt kategori.
3. Markér fotograferingsstatus.
4. Indsæt eventuelt arkivlink.
5. Gem.

Alle yderligere oplysninger skal kunne tilføjes senere.

Det skal også være muligt at oprette en begivenhed direkte fra en personprofil.

Fra en begivenhed skal det være muligt hurtigt at tilføje flere personer og bands.

Administrator skal kunne indsætte en liste med flere navne på én gang, eksempelvis ét navn pr. linje.

Systemet skal kontrollere listen for eksisterende personer og foreslå relevante matches.

## 24. Effektiv arbejdsgang for musikfotografering

Systemet skal understøtte følgende arbejdsgang:

1. Opret et band eller vælg et eksisterende band.
2. Tilknyt bandets medlemmer.
3. Opret eller vælg en begivenhed.
4. Indsæt eventuelt det fælles Jottacloud-link.
5. Markér, hvilke medlemmer der er fotograferet.
6. Tilføj op til fem billeder af bandet samlet.
7. Tilføj op til fem individuelle billeder pr. medlem.
8. Vælg, hvilke oplysninger og billeder der må vises i preview.
9. Gem.

Det skal være muligt at springe valgfrie trin over.

Systemet må ikke kræve, at samtlige bandmedlemmer registreres, før bandet kan oprettes.

## 25. Bulk edit

Administration skal understøtte masseredigering.

Administrator skal kunne markere flere registreringer og:

- Tilføje kategorier.
- Fjerne kategorier.
- Tilføje tags.
- Fjerne tags.
- Tilknytte en begivenhed.
- Tilknytte et band.
- Tilknytte en organisation.
- Tilknytte et fælles arkivlink.
- Ændre fotograferingsstatus.
- Ændre synlighed.
- Arkivere registreringer.
- Slette registreringer.

Systemet skal vise, hvor mange registreringer der påvirkes, inden ændringer gennemføres.

Masseredigering skal respektere billedgrænser og øvrige valideringsregler.

## 26. Import fra Excel og CSV

Systemet skal understøtte import af eksisterende registre fra Excel og CSV.

Importfunktionen skal understøtte:

- Personer.
- Bands.
- Kategorier.
- Organisationer.
- Begivenheder.
- Arkivlinks.
- Medlemskaber.
- Relationer.

Administrator skal kunne matche kolonner fra importfilen med felterne i databasen.

Inden importen gennemføres, skal systemet vise en forhåndsvisning.

Systemet skal identificere:

- Mulige dubletter.
- Manglende obligatoriske oplysninger.
- Ugyldige datoer.
- Ugyldige links.
- Ukendte kategorier.
- Konflikter med eksisterende registreringer.
- Overskridelser af billedgrænsen.

Importen må ikke automatisk overskrive eksisterende oplysninger uden administratorens godkendelse.

Der skal kunne hentes en importskabelon.

## 27. Eksport

Administrator skal kunne eksportere hele eller dele af registret.

Følgende formater skal understøttes:

- Excel.
- CSV.
- JSON.

Det skal være muligt at eksportere aktuelle søgeresultater og filtrerede lister.

Excel-eksport skal kunne indeholde separate faner for personer, bands, organisationer, begivenheder, relationer, arkivlinks og billedlinks.

Relationer skal kunne bevares gennem stabile identifikatorer.

Eksportfunktionen skal kun være tilgængelig i administrationen.

## 28. Dubletkontrol

Systemet skal aktivt forsøge at forhindre dubletter.

Ved oprettelse af en person skal systemet undersøge, om der allerede findes en person med samme eller lignende navn.

Der skal også kontrolleres for dubletter blandt bands, organisationer, begivenheder og arkivlinks.

Administrator skal kunne sammenlægge dubletter.

Ved sammenlægning skal relationer, begivenheder, kategorier, tags, arkivlinks og noter bevares.

Hvis sammenlægningen medfører mere end fem udvalgte billeder pr. begivenhed, skal administrator vælge, hvilke billeder der skal beholdes.

Systemet må ikke automatisk slette oplysninger uden godkendelse.

## 29. Administrationens dashboard

Administrationen skal have et overskueligt dashboard.

Dashboardet skal kunne vise:

- Antal registrerede personer.
- Antal individuelt fotograferede personer.
- Antal personer fotograferet som del af en gruppe.
- Antal registrerede, men ikke bekræftet fotograferede personer.
- Antal bands.
- Antal organisationer.
- Antal begivenheder.
- Antal arkivlinks.
- Antal udvalgte billedlinks.
- Senest oprettede registreringer.
- Senest redigerede registreringer.
- Mulige dubletter.
- Registreringer med manglende oplysninger.
- Eventuelle defekte billedlinks.

Statistikken skal være korrekt og må ikke tælle samme person eller begivenhed flere gange på grund af relationer.

Dashboardet skal være funktionelt og ikke fyldt med overflødige grafiske elementer.

## 30. Administrationens navigation

Administrationen skal have en fast venstremenu med følgende hovedpunkter:

- Overblik.
- Personer.
- Bands.
- Organisationer.
- Begivenheder.
- Fotograferinger.
- Arkivlinks.
- Kategorier.
- Tags.
- Statistik.
- Import og eksport.
- Brugere og adgang.
- Preview.
- Indstillinger.

Arkivlinks skal kunne administreres samlet, men det skal ikke være nødvendigt at benytte dette menupunkt for at registrere billeder eller albumlinks.

Menuen skal kunne tilpasses gennem administrationen.

## 31. Ekstern preview

Preview skal være en selvstændig, professionel og skrivebeskyttet visning af arkivet.

Preview skal kunne fungere som et søgbart katalog for eksempelvis billedredaktører, journalister, kunder og andre godkendte eksterne brugere.

Eksterne brugere skal kunne:

- Søge efter personer.
- Søge efter bands.
- Søge efter bandmedlemmer.
- Søge efter organisationer.
- Filtrere efter kategorier.
- Filtrere efter årstal.
- Se godkendte personprofiler.
- Se godkendte bandprofiler.
- Se godkendte begivenheder.
- Se godkendte billeder.
- Se godkendte arkivlinks.
- Se fotografens kontaktoplysninger.

Eksterne brugere må ikke kunne:

- Oprette registreringer.
- Redigere registreringer.
- Slette registreringer.
- Tilgå administrationen.
- Se interne noter.
- Se private arkivlinks.
- Se private billeder.
- Eksportere databasen.
- Se private relationer.
- Tilgå skjulte registreringer gennem direkte URL'er.

Preview skal som udgangspunkt være listebaseret med mulighed for at skifte til en mere visuel gallerivisning.

Personer uden billeder skal fortsat kunne vises på en professionel måde.

## 32. Synlighedsindstillinger

Administrator skal kunne styre synligheden individuelt.

Der skal være tre overordnede synlighedsniveauer:

### Privat

Registreringen er kun tilgængelig i administrationen.

### Begrænset

Eksterne brugere kan se grundlæggende oplysninger, eksempelvis navn og kategori, men ikke nødvendigvis begivenheder, billeder eller arkivlinks.

### Synlig

Registreringen kan vises i preview med de oplysninger, administrator har godkendt.

Derudover skal synlighed kunne styres individuelt for:

- Personer.
- Bands.
- Organisationer.
- Relationer.
- Begivenheder.
- Fotograferinger.
- Billedlinks.
- Albumlinks.
- Beskrivelser.
- Kontaktoplysninger.

Nye registreringer skal som udgangspunkt være private.

Private oplysninger må ikke blive synlige som følge af relationer eller automatisk nedarvning.

Hvis en person er privat, må personens navn ikke afsløres via et synligt band, en begivenhed eller et billede.

## 33. Brugerroller

Systemet skal have to grundlæggende brugerroller.

### Administrator

Administrator har adgang til hele administrationsområdet og kan administrere registreringer, relationer, billeder, links, indstillinger og adgangsrettigheder.

### Preview-bruger

Preview-brugeren har alene læseadgang til godkendte oplysninger.

Eksterne brugere skal ikke kunne tildeles redigeringsrettigheder gennem preview.

Adgangskontrol skal håndhæves på serverniveau og ikke alene gennem skjulte knapper i brugerfladen.

## 34. Adgang til preview

Administrator skal kunne vælge mellem følgende adgangsformer:

- Offentligt tilgængeligt preview.
- Passwordbeskyttet preview.
- Adgang for individuelt inviterede brugere.
- Midlertidige invitationslinks.

Passwordbeskyttet preview skal være standard.

Administrator skal kunne:

- Oprette adgang.
- Tilbagekalde adgang.
- Ændre adgangskoder.
- Angive udløbsdato.
- Se aktive invitationer.
- Deaktivere preview helt.

Brugere skal ikke nødvendigvis logge ind på ny ved hvert besøg.

Sessionens varighed skal kunne konfigureres.

Adgangskoder og invitationstokens skal opbevares sikkert og må ikke lagres som almindelig tekst.

## 35. Administratorens preview-funktion

Administrator skal kunne åbne en preview-visning direkte fra administrationen.

Denne funktion skal vise præcis det, en ekstern bruger kan se.

Der skal være mulighed for at teste preview med forskellige adgangsniveauer.

Administratoren skal kunne se, hvilke oplysninger der er skjult, inden en registrering offentliggøres.

Den eksterne visning skal benytte samme serverbaserede adgangskontrol som almindelige preview-brugere.

## 36. Statistik

Systemet skal kunne generere statistik over fotografens arkiv.

Statistikken skal blandt andet omfatte:

- Antal unikke fotograferede personer.
- Antal fotograferede bands.
- Antal fotograferede personer pr. kategori.
- Antal fotograferede personer pr. år.
- Antal begivenheder pr. år.
- Antal fotograferinger pr. år.
- Mest fotograferede personer.
- Mest fotograferede bands.
- Mest fotograferede begivenhedsserier.
- Antal personer med billeder.
- Antal personer uden billeder.
- Antal personer med arkivlinks.
- Antal personer uden arkivlinks.
- Antal udvalgte billeder.
- Antal offentligt synlige registreringer.

Det skal være muligt at filtrere statistikken efter periode, kategori, person, band og begivenhed.

Systemet skal skelne mellem antal registreringer, antal unikke personer og antal faktisk fotograferede personer.

## 37. Datakvalitet og papirkurv

Systemet skal have funktioner til vedligeholdelse af datakvaliteten.

Administrator skal kunne finde:

- Mulige dubletter.
- Personer uden kategori.
- Personer uden fotograferingsstatus.
- Begivenheder uden deltagere.
- Registreringer uden arkivlinks.
- Defekte links.
- Billedlinks uden fungerende thumbnails.
- Ufuldstændige relationer.

Manglende valgfrie oplysninger skal ikke behandles som fejl.

Slettede registreringer skal som udgangspunkt placeres i en papirkurv.

Administrator skal kunne gendanne eller permanent slette registreringer.

Sletning af en person må ikke automatisk slette en begivenhed eller et arkivlink, som andre personer benytter.

## 38. Visuelt design

Designet skal være professionelt, afdæmpet og gennemarbejdet.

Webapplikationen skal ligne et specialudviklet værktøj til en professionel fotograf og ikke en generisk AI-genereret dashboard-skabelon.

Designretningen skal være inspireret af moderne redaktionelle værktøjer, professionelle fotoarkiver og veldesignede desktopapplikationer.

Anvend:

- Neutral farvepalette.
- Mørk eller lys fast venstremenu.
- God typografi.
- Diskrete skillelinjer.
- Tydeligt visuelt hierarki.
- Kompakte tabeller.
- Behersket brug af farver.
- God luft omkring indholdet.
- Diskrete ikoner.
- Ensartede billedformater.
- Professionelle tomme tilstande.

Undgå:

- Overdrevne afrundede kort.
- Store farvede informationsbokse.
- Gradienter.
- Glasmorfisme.
- Unødvendige animationer.
- Emojis i navigationen.
- Overdimensionerede overskrifter.
- Dekorative elementer uden funktion.

Systemet skal understøtte både lys og mørk tilstand.

## 39. Administrationens layout

På desktop skal administrationen som udgangspunkt anvende et layout med tre kolonner.

### Venstre kolonne

Fast navigation med systemets hovedområder.

### Midterste kolonne

Søgefelt, filtre, alfabetisk navigation og liste over personer, bands eller andre registreringer.

### Højre kolonne

Detaljer om den valgte registrering.

Personprofilen skal kunne vise følgende faner:

- Overblik.
- Begivenheder og billeder.
- Relationer.
- Arkivlinks.
- Noter.

Begivenheder og billeder skal være et centralt element på personprofilen.

Det skal være muligt at redigere en registrering uden at forlade det aktuelle søgeresultat.

Brugerens søgning, filtre og placering i listen skal bevares ved redigering.

## 40. Visuel præsentation af begivenheder

Begivenheder på en personprofil skal præsenteres som en kronologisk oversigt.

Hver begivenhed skal kunne vise:

- Begivenhedens navn.
- Dato eller årstal.
- Lokation.
- Op til fem thumbnails.
- Antal registrerede billeder.
- Link til det samlede album, hvis tilgængeligt.
- Eventuelle relationer.

I administrationen skal tomme billedpladser kunne vises diskret, så det er nemt at tilføje billeder.

I preview skal tomme billedpladser ikke vises.

Hvis der kun er ét billede, skal layoutet tilpasse sig.

Ved klik på et billede skal der kunne åbnes en større visning, hvis den eksterne billedadresse understøtter det.

## 41. Responsivt design og tilgængelighed

Systemet skal fungere på:

- Desktop.
- Laptop.
- Tablet.
- iPhone.
- Android.

På mindre skærme skal trekolonnelayoutet tilpasses til en naturlig navigation mellem oversigt og detaljer.

Søgefunktionen skal være let tilgængelig på alle skærmstørrelser.

Systemet skal understøtte tastaturnavigation, tydelige fokusmarkeringer, læsbar kontrast og tilgængelige formularer.

## 42. Indstillinger

Administrator skal kunne ændre:

- Systemets navn.
- Logo.
- Kontaktoplysninger.
- Introduktionstekst i preview.
- Kategorier.
- Underkategorier.
- Begivenhedstyper.
- Organisationstyper.
- Arkivudbydere.
- Standardvisning.
- Standardsortering.
- Synlighedsindstillinger.
- Adgangsform.
- Sessionsvarighed.
- Menuens indhold.
- Visuelle indstillinger.

Jottacloud skal være oprettet som standardarkivudbyder.

Indstillinger skal gemmes i databasen og må ikke kræve ændringer i kildekoden.

Grænsen på fem billeder pr. person eller band pr. begivenhed skal fastholdes som en central systemregel.

## 43. Teknisk arkitektur

Anvend en enkel, vedligeholdelsesvenlig og økonomisk løsning.

Foretrukken teknologi:

- Cloudflare Workers til backend og API.
- Cloudflare Workers Static Assets til frontend.
- Cloudflare D1 som relationsdatabase.
- TypeScript.
- En let og vedligeholdelsesvenlig frontend.
- GitHub til versionsstyring.
- Wrangler til deployment og databaseadministration.

Der skal ikke anvendes Cloudflare R2, da billedfiler ikke skal opbevares i systemet.

Undgå unødvendige tredjepartstjenester og betalingsafhængigheder.

Undersøg de aktuelle gratisgrænser for Cloudflare Workers og D1 inden implementering.

Hvis en teknisk beslutning kan medføre løbende udgifter, skal dette fremgå tydeligt.

## 44. Databasestruktur

Udarbejd en normaliseret relationsdatabase.

Databasen skal som minimum understøtte følgende tabeller eller tilsvarende strukturer:

- users
- sessions
- preview_invitations
- persons
- person_aliases
- bands
- band_memberships
- organizations
- organization_memberships
- categories
- person_categories
- band_categories
- organization_categories
- event_series
- events
- event_persons
- event_bands
- event_organizations
- photoshoots
- photoshoot_persons
- photoshoot_bands
- photoshoot_organizations
- locations
- archive_providers
- archive_links
- archive_link_persons
- archive_link_bands
- archive_link_organizations
- archive_link_events
- archive_link_photoshoots
- image_references
- image_persons
- image_bands
- tags
- person_tags
- band_tags
- organization_tags
- event_tags
- settings
- import_history
- audit_log

Den endelige struktur skal tilpasses de tekniske behov.

Anvend eksplicitte relationstabeller og fremmednøgler, hvor det er muligt.

Databasen skal understøtte:

- Mange-til-mange-relationer.
- Historiske medlemskaber.
- Unikke registreringer.
- Stabile identifikatorer.
- Synlighedsindstillinger.
- Soft delete.
- Oprettelsesdatoer.
- Ændringsdatoer.
- Indekseret søgning.
- Effektiv filtrering.

Udarbejd et ER-diagram, inden databasen implementeres.

Billedgrænsen på fem pr. person eller band pr. begivenhed skal håndhæves transaktionelt eller gennem tilsvarende robuste database- og serverregler.

## 45. Sikkerhed

Systemet skal udvikles efter moderne sikkerhedsprincipper.

Implementer:

- Serverbaseret autentifikation.
- Rollebaseret adgangskontrol.
- Sikre sessionscookies.
- Sikker hashing af adgangskoder.
- Beskyttelse mod brute force.
- Rate limiting.
- Inputvalidering.
- Beskyttelse mod SQL-injection.
- Beskyttelse mod XSS.
- Relevant CSRF-beskyttelse.
- Sikker håndtering af hemmeligheder.
- Logning af væsentlige administrative handlinger.
- Validering af eksterne URL'er.

Private data må ikke sendes til preview-brugerens browser.

Eksterne brugere må ikke kunne hente private oplysninger gennem direkte API-kald.

Preview-API'et skal kun returnere de felter og relationer, som brugeren har adgang til.

Private Jottacloud-links må ikke indgå i HTML, metadata, skjulte felter eller API-responser til eksterne brugere.

Vær opmærksom på, at et eksternt Jottacloud-delingslink kan kopieres og videredistribueres, når det først er gjort synligt.

Systemets adgangskontrol kan ikke tilbagekalde et eksternt link hos Jottacloud.

## 46. Backup og gendannelse

Systemet skal understøtte komplet backup af databasen.

Administrator skal kunne eksportere:

- Samtlige personer.
- Bands.
- Organisationer.
- Medlemskaber.
- Begivenheder.
- Fotograferinger.
- Relationer.
- Arkivlinks.
- Billedlinks.
- Kategorier.
- Tags.
- Indstillinger.

Backup skal kunne gemmes i JSON og som databaseeksport.

Der skal være en dokumenteret procedure for gendannelse.

Gendannelse skal kunne bevare identifikatorer og relationer.

Aktive sessioner, invitationstokens og andre midlertidige adgangsoplysninger skal ikke kunne genaktiveres gennem en almindelig backup.

Backup indeholder alene registrerede oplysninger og links, ikke de originale billeder.

## 47. Performance og skalerbarhed

Systemet skal være designet til et fotografisk arkiv opbygget gennem flere årtier.

Som tekniske designmål skal systemet kunne håndtere:

- 50.000 personer.
- 10.000 bands og organisationer.
- 100.000 begivenheder og fotograferinger.
- Et stort antal medlemskaber og øvrige relationer.
- Et stort antal eksterne billedlinks.

Disse tal er designmål og ikke en garanti for, at alle mængder kan håndteres inden for Cloudflares gratis abonnement.

Anvend:

- Databaseindekser.
- Serverbaseret filtrering.
- Pagination.
- Lazy loading.
- Effektive SQL-forespørgsler.
- Debounced søgning.
- Begrænset datamængde pr. API-kald.

Hele databasen må ikke indlæses i browseren ved opstart.

Eksterne billeder må først indlæses, når de er relevante for den aktuelle visning.

## 48. Hosting og domæne

Systemet skal kunne hostes på Cloudflare Workers.

Det skal kunne anvendes via:

- En gratis workers.dev-adresse.
- Et selvstændigt domæne.
- Et subdomæne på et eksisterende domæne.

Det skal være muligt at anvende separate adresser eller ruter til administration og preview.

Eksempel:

- fotoindeks.eksempel.dk/admin
- fotoindeks.eksempel.dk/preview

Adskillelsen skal være funktionel og sikkerhedsmæssig, ikke blot visuel.

## 49. GitHub og deployment

Projektet skal kunne placeres i et privat GitHub-repository.

Lever:

- Komplet projektstruktur.
- Frontend.
- Backend.
- API.
- Databaseskema.
- Databasemigrationer.
- Wrangler-konfiguration.
- Eksempel på miljøvariabler.
- Deploymentvejledning.
- Backupvejledning.
- Dokumentation.

Det skal være muligt at opdatere applikationen uden at overskrive eller slette eksisterende data.

Databaseændringer skal håndteres gennem versionsstyrede migrationer.

Adgangskoder, API-nøgler og andre hemmeligheder må ikke placeres i GitHub-repositoriet.

## 50. Test og acceptkriterier

Følgende funktioner skal som minimum testes:

1. Oprettelse af en person uden billeder.
2. Oprettelse af en person med flere kategorier.
3. Oprettelse af et band.
4. Tilknytning af eksisterende personer som bandmedlemmer.
5. Oprettelse af nye personer direkte fra bandprofilen.
6. Historiske bandmedlemskaber.
7. Søgning efter et individuelt bandmedlem.
8. Søgning efter et band via et medlems navn.
9. Søgning efter en sportsudøver via en tidligere klub.
10. Oprettelse af en begivenhed med flere kunstnere.
11. Genbrug af et fælles Jottacloud-link.
12. Tilføjelse af fem individuelle billedlinks.
13. Afvisning af et sjette billede fra samme begivenhed.
14. Afvisning af forsøg på at omgå billedgrænsen gennem flere fotograferinger.
15. Fem bandbilleder og fem individuelle billeder pr. medlem fra samme begivenhed.
16. Genbrug af samme billede på flere personprofiler.
17. Registrering af en fotografering uden billedlinks.
18. Visning af en defekt ekstern billedadresse.
19. Ændring af rækkefølgen på billeder.
20. Valg af primært referencebillede.
21. Masseredigering.
22. Excel- og CSV-import.
23. Eksport.
24. Dubletsammenlægning.
25. Backup og gendannelse.
26. Administratorlogin.
27. Preview-login.
28. Tilbagekaldelse af preview-adgang.
29. Beskyttelse af private billedlinks.
30. Beskyttelse af private relationer.
31. Beskyttelse mod uautoriserede API-kald.
32. Søgning uden afsløring af private oplysninger.
33. Responsivt layout.
34. Bevarelse af data ved deployment.

Der skal anvendes fiktive testdata under udviklingen.

## 51. Mockups før implementering

Inden selve udviklingen påbegyndes, skal der udarbejdes gennemarbejdede mockups af:

1. Administrationens dashboard.
2. Personregistret.
3. En individuel kunstnerprofil.
4. En bandprofil med individuelle bandmedlemmer.
5. En begivenhed med flere fotograferede kunstnere.
6. Registrering af op til fem billedlinks.
7. Administration af fælles Jottacloud-links.
8. Global søgning.
9. Bulk edit.
10. Excel-import.
11. Statistik.
12. Bruger- og adgangsadministration.
13. Ekstern preview i listevisning.
14. Ekstern preview i gallerivisning.
15. Ekstern personprofil.
16. Mobilversionen.

Mockups skal have et sammenhængende visuelt udtryk.

Vis især, hvordan en personprofil med flere begivenheder og op til fem billeder under hver begivenhed kan præsenteres elegant og kompakt.

Vis også, hvordan et bandmedlem kan findes individuelt og navigere mellem egne fotograferinger og bandets fotograferinger.

## 52. Udviklingsproces

Opdel udviklingen i følgende faser:

### Fase 1 – Arkitektur og design

- Gennemgå kravspecifikationen.
- Identificer tekniske usikkerheder.
- Undersøg Jottacloud-links.
- Undersøg Cloudflares aktuelle gratisgrænser.
- Udarbejd databasestruktur.
- Udarbejd ER-diagram.
- Udarbejd mockups.
- Beskriv den forventede brugeroplevelse.

### Fase 2 – Grundsystem

- Database.
- Autentifikation.
- Administration.
- Personregister.
- Kategorier.
- Grundlæggende søgning.

### Fase 3 – Relationer

- Bands.
- Bandmedlemmer.
- Organisationer.
- Historiske medlemskaber.
- Begivenheder.
- Fotograferinger.

### Fase 4 – Billedarkiv

- Jottacloud-links.
- Genbrug af arkivlinks.
- Individuelle billedlinks.
- Maksimalt fem billeder pr. begivenhed.
- Thumbnail-visning.
- Primære referencebilleder.

### Fase 5 – Preview

- Ekstern søgning.
- Personprofiler.
- Bandprofiler.
- Synlighedsindstillinger.
- Adgangskontrol.
- Invitationer.

### Fase 6 – Administrative værktøjer

- Bulk edit.
- Import.
- Eksport.
- Statistik.
- Dubletkontrol.
- Backup.
- Datakvalitet.

### Fase 7 – Test og deployment

- Funktionstest.
- Sikkerhedstest.
- Performancetest.
- Mobiltest.
- Dokumentation.
- Deployment.

Afvent godkendelse af arkitektur og mockups, inden den fulde implementering påbegyndes.

## 53. Endelig leverance

Lever en komplet, fungerende webapplikation.

Der må ikke alene leveres en statisk prototype, et visuelt dashboard eller en samling mockups.

Alle centrale funktioner skal være implementeret og tilknyttet den permanente database.

Leverancen skal indeholde:

- Fungerende administration.
- Fungerende preview.
- Personregister.
- Bandregister.
- Individuelt søgbare bandmedlemmer.
- Historiske relationer.
- Begivenhedsregister.
- Eksterne arkivlinks.
- Op til fem billeder pr. person eller band pr. begivenhed.
- Global søgning.
- Filtrering.
- Bulk edit.
- Import og eksport.
- Statistik.
- Adgangskontrol.
- Backup.
- Komplet kildekode.
- Teknisk dokumentation.
- Deploymentvejledning.

Prioriter enkelhed, hastighed, datakvalitet og en professionel brugeroplevelse.

Fotoindeks skal gøre det muligt for fotografen på få sekunder at besvare spørgsmålet:

**Har jeg fotograferet denne person, hvornår har jeg gjort det, og hvor finder jeg billederne?**