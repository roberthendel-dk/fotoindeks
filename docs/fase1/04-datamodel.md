# Datamodel og ER-diagram (WordPress/MySQL)

Skemaet ligger i [`schema-mysql.sql`](schema-mysql.sql). Pluginet opretter tabellerne med præfikset `wp_fi_` ved aktivering. Skemaet er endnu ikke kørt mod MySQL. Det sker som det første i fase 2 på en lokal WordPress-installation. Reglen for billedgrænsen er dog afprøvet som kørbar specifikation: `php tests/fase1/billedgraense_spec.php` giver 11 beståede kontroller.

WordPress leverer selv **brugere og roller** (`wp_users`), **indstillinger** (`wp_options`, nøglen `fotoindeks_settings`) og **billedfiler** (vedhæftninger i `wp_posts` med automatiske størrelser).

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
    TAGS       ||--o{ PERSON_TAGS : ""

    EVENT_SERIES ||--o{ EVENTS : "samler"
    EVENT_TYPES  ||--o{ EVENTS : "type"
    LOCATIONS    ||--o{ EVENTS : "sted"
    EVENTS  ||--o{ EVENT_PERSONS : "deltagere + grænse niv. 1"
    PERSONS ||--o{ EVENT_PERSONS : ""
    EVENTS  ||--o{ EVENT_BANDS : "deltagere + grænse niv. 1"
    BANDS   ||--o{ EVENT_BANDS : ""
    EVENTS  ||--o{ PHOTOSHOOTS : "underopdelt i"

    ARCHIVE_LINKS ||--o{ ARCHIVE_LINK_TARGETS : "genbruges på person/band/org/begivenhed/fotografering"

    WP_ATTACHMENT ||--|| IMAGES : "fil + thumbnails"
    EVENTS  ||--o{ IMAGES : "grænsegruppe"
    PHOTOSHOOTS ||--o{ IMAGES : "valgfri"
    ARCHIVE_LINKS |o--o{ IMAGES : "link til original"
    IMAGES  ||--o{ IMAGE_PERSONS : "markeret"
    IMAGES  ||--o{ IMAGE_BANDS : "markeret"
    PERSONS ||--o{ IMAGE_PERSONS : ""
    BANDS   ||--o{ IMAGE_BANDS : ""

    PREVIEW_INVITATIONS ||--o{ PREVIEW_SESSIONS : ""
    WP_USERS ||--o{ AUDIT_LOG : ""

    PERSONS {
      bigint id PK
      char uid UK
      varchar display_name "eneste obligatoriske felt"
      enum status_override "valgfri manuel status"
      enum status_cached "beregnet status"
      enum image_limit_mode "arv / tal / ubegraenset (niv. 2)"
      enum visibility "privat / begraenset / synlig"
      datetime deleted_at "papirkurv"
    }
    EVENTS {
      bigint id PK
      varchar name "eneste obligatoriske felt"
      char sort_date "YYYY-MM-DD, 00 = ukendt"
      enum image_limit_mode "niv. 3"
    }
    IMAGES {
      bigint id PK
      bigint attachment_id UK "WordPress-vedhæftning"
      bigint event_id FK "NULL = uden begivenhed"
      enum visibility
    }
    ARCHIVE_LINKS {
      bigint id PK
      char url_hash UK "samme link kun én gang"
      varchar url "manuelt indsat"
      enum link_type
    }
```

Tabellerne for bands/organisationer/begivenheders kategorier og tags, fotograferingers deltagere, søgeindeks, login-forsøg, import-historik og audit-log følger samme mønstre og er udeladt af diagrammet.

## Designvalg

**Billedgrænsen i lag.** Felterne `image_limit` og `image_limit_mode` findes på `event_persons`/`event_bands` (niveau 1), `persons`/`bands` (niveau 2) og `events` (niveau 3). Standarden (niveau 4) ligger i indstillingerne. `arv` betyder "ingen værdi her". Grænsen tælles pr. person/band pr. `images.event_id`, så flere fotograferinger under samme begivenhed ikke kan omgå den. Håndhævelsen sker i PHP i en transaktion med låsning (se `02-wordpress-arkitektur.md`).

**Billeder er WordPress-vedhæftninger.** `images` peger på en vedhæftning (`attachment_id`) og tilføjer Fotoindeks' egne oplysninger: begivenhed, fotografering, billedtekst, synlighed og et valgfrit link til originalen i Jottacloud. Ét billede kan markeres med mange personer og bands uden at blive uploadet flere gange.

**Billeder kan sorteres selvstændigt.** `images` har egen `sort_date` og `location_id` (arvet fra begivenheden, kan overstyres) og egne tags (`image_tags`), så billedoversigten kan sorteres og grupperes efter dato, år, sted og tag (se `06-sortering-og-filtre.md`).

**Arkivlinks i én tilknytningstabel.** `archive_link_targets` erstatter de fem separate tabeller fra den tidligere model. Et link gemmes én gang (unik `url_hash`). Ændres linket, slår det igennem overalt.

**To slags identifikatorer.** `id` bruges internt. `uid` (ULID) bruges i eksport, backup og billedadresser. Preview-URL'er bruger læsbare `slug`'s ("ida-marstrand"), men adgang afgøres altid af synligheden, aldrig af om man kender adressen.

**Fotograferingsstatus** beregnes af data og gemmes i `status_cached`:
1. `individuel`, hvis personen er markeret på et billede eller deltager med `individuel` i en begivenhed eller fotografering.
2. ellers `gruppe`, hvis personen deltager med `gruppe`.
3. ellers den manuelle `status_override`, fx `ukendt_begivenhed`.
4. ellers `relateret`.

At et band er fotograferet, ændrer aldrig medlemmernes status.

**Historik bevares.** Medlemskaber har start/slut og `is_current`. Skift giver en ny række.

**Datoer med usikker præcision**: år/måned/dag hver for sig plus `sort_date`.

**Synlighed** (`ikke_offentlig`, `godkendte`, `offentlig`) findes på alle entiteter og relationer. Den effektive synlighed er den mest begrænsende af posten og de poster, den forbinder. Personer og bands har cachede tal pr. perspektiv (`pub_*` for offentlige besøgende og `gk_*` for godkendte), så ikke-offentlige begivenheder aldrig påvirker det, der vises udadtil. `basic_only` på personer, bands og organisationer viser kun basisoplysninger. Sorteringen `utf8mb4_da_0900_ai_ci` på navne giver korrekt A–Å-rækkefølge og accent-ufølsomme match.

**Soft delete.** `deleted_at` er sat for poster i papirkurven. Permanent sletning af en person fjerner kun personens egne relationer, aldrig begivenheder, arkivlinks eller billeder, som andre bruger.
