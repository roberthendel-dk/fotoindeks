# Manuelle tests på Simply.com

Disse tests kræver det rigtige webhotel, rigtige telefoner eller en mailserver og kunne derfor ikke køres i udviklingsmiljøet (WordPress med SQLite, PHP 8.3, Chrome). De er **ikke gennemført**, før du har gjort dem. Brug fiktive testpersoner, og slet dem bagefter (Værktøjer → Papirkurv).

Markér hvert punkt: ☐ ikke gennemført · ✅ bestået · ❌ ikke bestået (skriv, hvad der skete).

## A. Server og database

| # | Test | Fremgangsmåde | Forventet |
|---|---|---|---|
| A1 | Systemtjek | `/admin` → Værktøjer → Systemtjek | Ingen *Fejl*. *Databaseserver* = MySQL 8.x. *Dansk sortering*, *Tabeltype InnoDB*, *Fremmednøgler* (≥ 40) og *Søgeindeks (FULLTEXT ngram)* er OK. |
| A2 | Billedmappen er lukket | Systemtjek: *Billedfiler kan ikke hentes direkte*. Kopiér desuden en billedadresse fra en profil (`/fi-billede/…/stor`), åbn den, og prøv derefter `https://ditdomæne.dk/wp-content/uploads/fotoindeks/` + filnavnet (uid + `.jpg`) | `/fi-billede/…` viser billedet; den direkte adresse giver **403 Forbidden** |
| A3 | Dansk sortering | Opret Åse Testesen, Ærø Testesen, Øster Testesen og Aage Testesen. Se Personer sorteret efter navn | Rækkefølgen er Aage, … Ærø, Øster, Åse (Æ, Ø, Å sidst, i den rækkefølge) |
| A4 | Søgning | Søg på "moeller", "Møller" og "Mölle" | Mette Møller (eller tilsvarende) findes i alle tre |
| A5 | Billedgrænse ved samtidige uploads | Sæt grænsen for en testperson ved en testbegivenhed til 1. Upload to forskellige billeder af personen samtidig fra to faner | Det ene gemmes, det andet afvises med "har nået grænsen" |
| A6 | Opdatering | Upload samme ZIP igen ("Erstat nuværende") | Data uændrede; Systemtjek OK |

## B. Sikkerhed og adgang (https)

| # | Test | Fremgangsmåde | Forventet |
|---|---|---|---|
| B1 | Secure-cookie | Log ind med den fælles adgangskode i et privat vindue. Se cookien `fi_preview` i browserens udviklerværktøjer | Flagene HttpOnly, Secure og SameSite=Lax er sat |
| B2 | Loginlås | Skriv forkert WordPress-adgangskode 5 gange for en testbruger, derefter den rigtige | "For mange forkerte forsøg" i 15 minutter |
| B3 | Ikke-offentlig begivenhed | Opret en ikke-offentlig begivenhed med en offentlig person og et offentligt billede. Åbn personens side i et privat vindue, søg på begivenhedens navn og sted, og åbn billedets adresse | Begivenhed, billede, dato og tal ses ingen steder; billedadressen giver 404 |
| B4 | Offentlig del fra | Slå den offentlige del fra. Åbn forsiden i et privat vindue | Login-siden vises; `/wp-json/fotoindeks/v1/preview/archive` giver 401 |

## C. Mobil og browsere

Udviklingsmiljøet har testet alle skærme i Chrome i 390, 412 og 768 pixels bredde. Rigtige enheder og andre browsere er ikke testet.

| # | Test | Fremgangsmåde | Forventet |
|---|---|---|---|
| C1 | iPhone, Safari: administration | Åbn `/admin` på telefonen. Tryk ☰, vælg Personer, åbn en person, tryk "‹ Til listen". Prøv Oversigter og Statistik | Ingen vandret rulning; menuen åbner og lukker; teksten er læsbar uden zoom |
| C2 | iPhone, Safari: upload | Upload et billede fra kamerarullen (HEIC konverteres af iOS til JPEG) | Billedet gemmes; GPS er fjernet (se det downloadede billedes oplysninger) |
| C3 | Android, Chrome | Som C1 | Som C1 |
| C4 | iPad | Som C1 i både stående og liggende format | Smal sidemenu med ikoner (stående: topbjælke) |
| C5 | Firefox og Safari på computer | Log ind, opret en person, importér en lille CSV-fil, eksportér til Excel | Alt virker; Excel-filen åbner i Excel/Numbers |
| C6 | Preview på telefon | Åbn forsiden, et profil og galleri på telefonen | Ingen vandret rulning; billeder indlæses |

## D. Mail og cron

| # | Test | Fremgangsmåde | Forventet |
|---|---|---|---|
| D1 | Invitation pr. mail | Brugere og adgang → + Ny invitation med din egen mailadresse → Send | Mailen kommer frem (tjek også spam); linket giver adgang |
| D3 | Login-link til mail (grupper) | Opret en testgruppe med dit eget maildomæne (ikke gmail.com o.l.). Log ud, gå til /login/ → *Med din arbejdsmail* → din mail → Send login-link | Mailen kommer frem; linket viser en side med **Log ind**; efter klik ser du gruppens udvalg; samme link virker ikke igen |
| D4 | Gruppe ser kun det delte | Del én begivenhed med testgruppen, log ind med gruppens kode i et privat vindue | Begivenheden og det offentlige vises; andre "Kun godkendte" sider giver "Ikke fundet"; tal på profiler tæller kun det delte |
| D5 | Redaktør | Opret en testbruger som Redaktør med en kode. Log ind i et privat vindue på /admin | Personer kan oprettes og rettes; Brugere og adgang mangler i menuen; Import og Eksport mangler under Værktøjer |
| D2 | Cron | Vent et døgn efter opsætning af cron. Se Værktøjer → Eksport og backup → Automatisk oprydning | "Seneste kørsel" er inden for det seneste døgn |

## E. Backup

| # | Test | Fremgangsmåde | Forventet |
|---|---|---|---|
| E1 | Backup med billeder | Hent backup med billeder (ZIP) | ZIP-filen indeholder `backup.json` og en `billeder/`-mappe med lige så mange filer som Statistik → Udvalgte billeder |
| E2 | Prøvegendannelse | Følg afsnit 5 i [backup-og-gendannelse.md](backup-og-gendannelse.md) | Tallene stemmer |
