# Backup og gendannelse

Fotoindeks bør sikres på tre måder, der supplerer hinanden. Hent dem jævnligt, og gem dem et andet sted end på webhotellet, fx på din egen computer og i Jottacloud. Filerne indeholder interne noter og ikke-offentlige oplysninger, så del dem ikke.

| Backup | Indhold | Hvornår | Bruges til |
|---|---|---|---|
| **Fotoindeks' JSON-backup** | Alle registreringer, relationer, kategorier, tags, links, billedregistreringer, gemte visninger, import- og revisionslog og indstillinger – med stabile id'er og uid'er | Mindst en gang om måneden og før opdateringer | Gendan data i samme installation på få minutter |
| **ZIP med billeder** | JSON-backuppen + alle udvalgte billeder i fuld størrelse (uden EXIF/GPS), navngivet efter billedets uid | Hver måned eller efter mange nye billeder | Arkiv af billederne uafhængigt af WordPress |
| **Simply.com's backup / `mysqldump` + filer** | Hele WordPress: database, plugin, tema og alle filer | Simply.com tager selv backup; tag også din egen før store ændringer | Flytning til ny server og fuld genopretning |

Ikke med i Fotoindeks' egne backups – med vilje: den fælles adgangskode, aktive sessioner, loginforsøg og invitationstokens. Efter en gendannelse skal du sætte adgangskoden igen og lave nye invitationer. Det sikrer, at ingen kan få adgang igen med en gammel fil.

## 1. Hent en backup i Fotoindeks

1. Åbn `/admin` → **Værktøjer → Eksport og backup**.
2. Tryk **Hent backup (JSON)** – eller **Hent backup med billeder (ZIP)**.
3. Gem filen. Systemtjekket viser, hvornår der sidst blev hentet en backup, og advarer efter en måned.

Vil du også have regnearksudgaver, så eksportér de enkelte registre som Excel eller CSV på samme side. Det er ikke en backup (relationerne følger ikke med), men praktisk til at læse dataene uden Fotoindeks.

## 2. Databasebackup med `mysqldump` (SSH)

```bash
mysqldump --single-transaction --default-character-set=utf8mb4 \
  -h VÆRT -u BRUGER -p DATABASE > fotoindeks-$(date +%F).sql
```

Værdierne står i `wp-config.php` og i kontrolpanelet. Hent også mappen `wp-content/uploads/fotoindeks/` (billedfilerne), fx med `rsync -av bruger@server:/sti/wp-content/uploads/fotoindeks/ ./billeder/`.

Simply.com tager desuden selv backup af webhotellet; se kontrolpanelet for, hvordan du gendanner derfra.

## 3. Gendan Fotoindeks' data (samme installation)

Bruges, hvis data er blevet ødelagt eller slettet ved en fejl, mens WordPress og billedfilerne er intakte.

1. **Værktøjer → Eksport og backup → Gendan fra backup** → vælg JSON-filen (eller `backup.json` fra ZIP-filen).
2. Tjek oversigten: antal pr. tabel nu og i backuppen. Backuppen skal være lavet med samme databaseversion som det installerede plugin; ellers afvises den med en forklaring. Installér i så fald samme pluginversion som backuppen, gendan, og opdatér derefter.
3. Skriv **GENDAN**, og tryk **Gendan**.
   - Først gemmes en sikkerhedskopi af de nuværende data i `wp-content/uploads/fotoindeks/backups/` (lukket for direkte adgang).
   - Derefter erstattes alle Fotoindeks-data i én transaktion. Fejler noget undervejs, ændres intet.
   - Søgeindeks, status og tal bygges op igen automatisk.
4. Sæt den fælles adgangskode igen under **Brugere og adgang**, og send nye invitationer.

Filen må højst være så stor som `post_max_size` (se Systemtjek → Største upload). Er den større, så hæv grænsen i PHP-indstillingerne.

## 4. Fuld genopretning eller flytning til ny server

Billedregistreringerne peger på WordPress-vedhæftninger (filerne i uploads og deres poster i WordPress' egne tabeller). Flyt derfor hele WordPress, ikke kun Fotoindeks' data:

1. Opret den nye database (MySQL 8) og installér WordPress som i [deploymentvejledningen](deployment-simply.md).
2. Indlæs databasen: `mysql -h VÆRT -u BRUGER -p DATABASE < fotoindeks-ÅÅÅÅ-MM-DD.sql`.
3. Læg `wp-content/uploads/` (mindst `fotoindeks/`), pluginet og temaet tilbage.
4. Har domænet ændret sig, så ret `siteurl` og `home` i tabellen `wp_options`.
5. Gå til **Indstillinger → Permalinks** og tryk **Gem**, og kør **Systemtjek**.

Alternativt: gendan med Simply.com's egen backupfunktion.

Har du kun JSON-backuppen og ZIP-filen med billeder (fx fordi webhotellet er tabt helt), kan alle data gendannes fra JSON, men billederne skal lægges ind igen. Skærmen viser, hvor mange billeder der mangler en fil. Kontakt udvikleren for en genindlæsning fra ZIP-filens `billeder/`-mappe, hvor hver fil er navngivet efter billedets uid.

## 5. Prøv en gendannelse

En backup er først tryg, når den er prøvet. Gør det mindst én gang, fx på en kopi:

1. Installér WordPress, Fotoindeks og temaet lokalt eller på et testunderdomæne.
2. Gendan den seneste JSON-backup.
3. Kontrollér, at antallet af personer, begivenheder og billeder svarer til Statistik på den rigtige side, og at en tilfældig person har sine bands, begivenheder og links.

Automatiske tests gør det samme ved hver ændring af koden (`tests/integration/tools.php`: uid'er, relationer og primære billeder er identiske efter gendannelse).
