# Datamodel og ER-diagram

Skemaet ligger i `migrations/0001_init.sql`, og standarddata (43 kategorier, begivenheds- og organisationstyper, Jottacloud som standardudbyder og indstillinger) ligger i `migrations/0002_standarddata.sql`. Begge er kørt og testet mod SQLite 3.53 med `tests/schema/test_schema.py`, som giver 15 beståede kontroller (bl.a. acceptkriterierne 12–17).

## Overblik

```mermaid
erDiagram
    PERSONS ||--o{ PERSON_ALIASES : "har"
    PERSONS ||--o{ PERSON_NATIONALITIES : "har"
    PERSONS ||--o{ BAND_MEMBERSHIPS : "medlem"
    BANDS   ||--o{ BAND_MEMBERSHIPS : "har medlemmer"
    PERSONS ||--o{ ORGANIZATION_MEMBERSHIPS : "tilknyttet"
    ORGANIZATIONS ||--o{ ORGANIZATION_MEMBERSHIPS : "har"
    ORGANIZATION_TYPES ||--o{ ORGANIZATIONS : "type"

    CATEGORIES ||--o{ CATEGORIES : "underkategori"
    CATEGORIES ||--o{ PERSON_CATEGORIES : ""
    PERSONS    ||--o{ PERSON_CATEGORIES : ""
    BANDS      ||--o{ BAND_CATEGORIES : ""
    ORGANIZATIONS ||--o{ ORGANIZATION_CATEGORIES : ""
    TAGS ||--o{ PERSON_TAGS : ""
    TAGS ||--o{ BAND_TAGS : ""
    TAGS ||--o{ ORGANIZATION_TAGS : ""
    TAGS ||--o{ EVENT_TAGS : ""

    EVENT_SERIES ||--o{ EVENTS : "samler"
    EVENT_TYPES  ||--o{ EVENTS : "type"
    LOCATIONS    ||--o{ EVENTS : "sted"
    EVENTS ||--o{ EVENT_PERSONS : "deltagere"
    EVENTS ||--o{ EVENT_BANDS : ""
    EVENTS ||--o{ EVENT_ORGANIZATIONS : ""
    PERSONS ||--o{ EVENT_PERSONS : "individuel / gruppe / relateret"
    BANDS   ||--o{ EVENT_BANDS : ""
    ORGANIZATIONS ||--o{ EVENT_ORGANIZATIONS : ""

    EVENTS ||--o{ PHOTOSHOOTS : "underopdelt i"
    PHOTOSHOOTS ||--o{ PHOTOSHOOT_PERSONS : ""
    PHOTOSHOOTS ||--o{ PHOTOSHOOT_BANDS : ""
    PHOTOSHOOTS ||--o{ PHOTOSHOOT_ORGANIZATIONS : ""

    ARCHIVE_PROVIDERS ||--o{ ARCHIVE_LINKS : "udbyder"
    ARCHIVE_LINKS ||--o{ ARCHIVE_LINK_PERSONS : "genbruges på"
    ARCHIVE_LINKS ||--o{ ARCHIVE_LINK_BANDS : ""
    ARCHIVE_LINKS ||--o{ ARCHIVE_LINK_ORGANIZATIONS : ""
    ARCHIVE_LINKS ||--o{ ARCHIVE_LINK_EVENTS : ""
    ARCHIVE_LINKS ||--o{ ARCHIVE_LINK_PHOTOSHOOTS : ""

    EVENTS ||--o{ IMAGE_REFERENCES : "grænsegruppe (max 5)"
    PHOTOSHOOTS ||--o{ IMAGE_REFERENCES : "valgfri"
    IMAGE_REFERENCES ||--o{ IMAGE_PERSONS : "markeret"
    IMAGE_REFERENCES ||--o{ IMAGE_BANDS : "markeret"
    PERSONS ||--o{ IMAGE_PERSONS : ""
    BANDS   ||--o{ IMAGE_BANDS : ""
    IMAGE_REFERENCES |o--o{ PERSONS : "primært referencebillede"

    USERS ||--o{ SESSIONS : ""
    PREVIEW_INVITATIONS ||--o{ SESSIONS : ""
    USERS ||--o{ AUDIT_LOG : ""
    USERS ||--o{ IMPORT_HISTORY : ""

    PERSONS {
      int id PK
      text uid UK
      text display_name "eneste obligatoriske felt"
      text artist_name
      text sort_name
      text status_override "valgfri manuel status"
      text status_cached "beregnet status"
      text visibility "privat / begraenset / synlig"
      text deleted_at "papirkurv"
    }
    IMAGE_REFERENCES {
      int id PK
      text url_norm UK "samme billede kun én gang"
      text thumbnail_url
      int event_id FK "NULL = uden begivenhed"
      int photoshoot_id FK
      text visibility
    }
    ARCHIVE_LINKS {
      int id PK
      text url_norm UK "samme link kun én gang"
      text title
      text link_type
      text visibility "standard privat"
    }
    BAND_MEMBERSHIPS {
      int id PK
      text role
      text instrument
      int start_year
      int end_year
      int is_current
    }
```

Tabellerne `settings`, `stats_cache`, `login_attempts`, `search_index` (FTS5) og opslagstabellerne er udeladt af diagrammet for overskuelighedens skyld.

## Vigtige designvalg

**To slags identifikatorer.** `id` er et internt heltal, som bruges i relationer, fordi det er hurtigt i SQLite. `uid` er en stabil, ikke-gætbar identifikator (ULID), som bruges i URL'er, eksport og backup. Fortløbende heltal i preview-URL'er ville afsløre, hvor mange registreringer der findes, og gøre det let at prøve sig frem.

**Femsbilledgrænsen sidder i databasen.** Triggers tæller aktive billeder pr. person/band pr. `event_id`. Fordi grænsen tælles på begivenheden og ikke på fotograferingen, kan den ikke omgås ved at oprette flere fotograferinger. Den håndhæves også ved flytning af et billede og ved gendannelse fra papirkurven. API og UI validerer også, så du får en venlig fejlmeddelelse, før databasen siger nej.

**Fotograferingsstatus** udledes af data og gemmes i `status_cached`, så filtrering er hurtig:
1. `individuel`, hvis personen er markeret på et billede eller er deltager med `participation='individuel'` i en begivenhed eller fotografering.
2. ellers `gruppe`, hvis personen er deltager med `participation='gruppe'`.
3. ellers `ukendt_begivenhed`, hvis det er sat manuelt.
4. ellers `relateret`.

`status_override` kan sætte status manuelt (hurtig oprettelse, bulk edit) og vises med mærket "manuel". At et band er fotograferet, ændrer aldrig medlemmernes status. Det kræver en eksplicit markering.

**Historik bevares.** Medlemskaber har start/slut og `is_current`. Et klubskift er en ny række, og den gamle bliver stående.

**Datoer med usikker præcision** gemmes som år/måned/dag hver for sig plus en sorteringsnøgle (`2019-07-00` = juli 2019, `2019-00-00` = kun årstal, `NULL` = ukendt).

**Synlighed** findes på alle entiteter og på relationerne (medlemskaber, deltagelser). Preview viser kun en relation, hvis *både* relationen *og* begge ender er synlige (eller begrænsede for navnet). Dermed kan en privat person aldrig afsløres via et synligt band.

**Søgeindekset** (`search_index`, FTS5 trigram) vedligeholdes af applikationen. Den normaliserer: små bogstaver, diakritiske tegn fjernet, og danske bogstaver gemmes i flere varianter (`møller moller moeller`, `århus arhus aarhus`, `æble aeble`), og søgeordet normaliseres på samme måde. Indekset dækker navne, aliasser og en kort kontekst (bands, klubber, partier, kategorier, tags, steder, årstal). Søgeresultatets forklaring ("medlem af Lavvande") bygges bagefter ud fra den kolonne, der matchede. Søgeord på 1–2 tegn bruger præfiks-opslag på `sort_name`.

**Tal til dashboard og statistik** (`event_count`, `image_count`, `first_photo_date`, `last_photo_date` på personer/bands samt `stats_cache`) holdes opdaterede af applikationen ved hver skrivning, så visninger ikke skal tælle hele tabeller.

**Soft delete.** `deleted_at` er sat for poster i papirkurven. Sletning af en person rører ikke begivenheder og arkivlinks. Kun relationsrækkerne fjernes, og først ved permanent sletning.
