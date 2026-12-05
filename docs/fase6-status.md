# Statusrapport – fase 6 (værktøjer)

5. december 2026 · gren `fase-6` · plugin og tema version 0.6.1

## Det virker

- **Oversigter** (nyt menupunkt) for personer, bands, organisationer, begivenheder og billeder:
  - gruppering med antal pr. gruppe, fx personer pr. kategori, begivenheder pr. år eller billeder pr. person,
  - felter med flere værdier: en post står under hver af sine værdier med "Også under …", men tælles én gang i totalen; poster uden værdi samles sidst,
  - to sorteringsniveauer med retning, filtre med flere værdier (eller) på flere felter (og), intervaller for tal, år og datoer,
  - sammenfoldelige grupper, sider, fritekstsøgning og hele tilstanden i adressen,
  - gemte visninger og eksport af præcis de filtrerede rækker.
- **Masseredigering** af markerede rækker eller alle filtrerede (op til 2.000):
  - synlighed, kategori til/fra, tags til/fra, status, grundoplysninger og billedgrænse.
  - **Se konsekvenser** udfører ændringen i en transaktion, måler før og efter og ruller tilbage. Du ser derfor, hvor mange der faktisk ændres, og hvad der ændrer sig udefra – fx at personer mister deres sidste offentlige begivenhed, eller at billeder bliver skjult – før noget gemmes.
- **Import** af CSV og Excel (.xlsx) for personer, bands, organisationer og begivenheder:
  - filen læses i browseren, og kolonnerne matches automatisk efter overskriften,
  - hver række vises som *Ny*, *Findes* (uid, navn eller alias), *Dublet i filen* eller *Fejl*, med advarsler, mulige dubletter og forskelle til det, der står i Fotoindeks,
  - **intet overskrives automatisk**: fundne rækker springes over, medmindre du vælger *Udfyld tomme felter* eller *Overskriv* for netop dem,
  - danske datoer, Excel-datoer og landenavne forstås; ukendte kategorier springes over med advarsel,
  - bidder á 200 rækker, importhistorik med fejl, og en CSV-skabelon.
- **Eksport** til Excel, CSV (semikolon og BOM til dansk Excel) og JSON – hele registret eller det filtrerede udsnit. Formler i celler gøres ufarlige.
- **Dubletter og sammenlægning** af personer og bands:
  - navne og aliaser, der ligner hinanden mindst 85 %,
  - forhåndsvisning af, hvad der flyttes, og hvilke felter der er forskellige,
  - intet datatab: alle relationer flyttes, den stærkeste deltagelse beholdes ved fælles begivenheder, tomme felter udfyldes, og den anden post lægges i papirkurven med henvisning og bliver et alias,
  - "Ikke dubletter" skjuler et par.
- **Statistik**, der skelner mellem registrerede personer, unikke personer ved begivenheder, faktisk fotograferede og individuelt fotograferede – og mellem deltagelser og unikke personer pr. år. Pr. år, pr. kategori, mest fotograferede personer, bands og serier, billeder og links, offentligt synlige. Filtrér på periode, kategori, band og person.
- **Papirkurv** for alle typer med gendannelse, endelig sletning og "Tøm papirkurven". Endelig sletning rører aldrig fælles begivenheder, billeder eller links, og en begivenhed med billeder kan ikke slettes endeligt.
- **Datakvalitet**: 17 tjek med antal og links (bl.a. personer uden kategori, offentlige personer der står tomme udefra, begivenheder uden år eller deltagere, umarkerede billeder, ubrugte links og mulige dubletter).
- **Backup og gendannelse**:
  - fuld JSON-backup med alle id'er og uid'er og ZIP med billederne,
  - adgangskode, sessioner og invitationstokens er aldrig med,
  - gendannelse kræver samme databaseversion og at du skriver GENDAN, gemmer først en sikkerhedskopi, sker i én transaktion og bygger søgeindeks og tal op igen,
  - proceduren er beskrevet i pluginets LAESMIG.
- **Daglig oprydning** (WP-Cron): revisionslog ældre end 24 måneder, udløbne sessioner, gamle loginforsøg og afbrudte importer. Kan også køres manuelt.

## Rettet undervejs

- **0.6.1 – mobil:** Administrationen blev klemt ind i en smal kolonne på telefoner. Nu fylder indholdet hele bredden, og en topbjælke med menuknap åbner sidemenuen. Alle 18 skærme er kontrolleret i 390 px bredde.
- Gendannelse fejlede på SQLite, fordi underkategorier og personers primære billede peger på rækker, der slettes eller indsættes senere. Rækkefølgen håndteres nu eksplicit, så det virker med fremmednøgler slået til.
- Oversigternes værdier blev gemt mellem to forespørgsler i samme PHP-kørsel og kunne derfor være forældede. Nu beregnes de pr. forespørgsel.
- Tosøjlede administrationsskærme (Overblik, Kategorier, Brugere og adgang) brugte kun en smal kolonne på mobil. Det er rettet.

## Tests

| Suite | Resultat |
|---|---|
| Enhedstests | 35 bestået, 0 fejlet |
| Integrationstests | 361 bestået, 0 fejlet (87 nye for fase 6) |
| Browsertest | 64 bestået, 0 fejlet (19 nye for fase 6, desktop og 390 px) |
| Opgradering 0.5.0 → 0.6.0 | Data uændrede (kontrolsum), migration 0004 kørt |

Acceptkriterierne **21–25** og **34** er dækket af tests. Dermed er alle acceptkriterier undtagen de dele, der kræver Simply.com, gennemført.

## Afvigelser og antagelser

- Excel læses og skrives uden SheetJS (kunne ikke installeres): en lille indbygget .xlsx-læser i browseren og en .xlsx-skriver på serveren. Gamle .xls-filer understøttes ikke.
- Oversigternes sortering og gruppering sker i PHP efter SQL-filtrering. Det er hurtigt på testdata; på 50.000 personer skal det måles på Simply.com.
- Statistikken kan filtreres på periode, kategori, band og person. Filtrering på én begivenhed klares bedre i Oversigter.

## Mangler og kendte begrænsninger

- Ikke kørt på rigtig MySQL 8 og Apache (Simply.com), herunder gendannelse med `SET FOREIGN_KEY_CHECKS` og tidsgrænser ved store importer og masseredigeringer.
- JSON-backuppen gendanner data, men ikke WordPress' vedhæftninger til billederne. Ved flytning til en ny server bruges Simply.com's samlede backup; ZIP-filen er et arkiv af billederne.

## Næste fase

Fase 7: samlet testkørsel, sikkerhedstests, mobiltest (inkl. mobilmenu), dokumentation, endelige ZIP-filer og vejledninger til installation på Simply.com og backup.
