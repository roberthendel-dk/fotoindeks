-- Fotoindeks – initialt skema (fase 1, til godkendelse)
-- Mål: Cloudflare D1 (SQLite). Ingen BEGIN TRANSACTION – D1 kører migrationen samlet.
-- Konventioner:
--   id          INTEGER PRIMARY KEY  (intern nøgle, bruges i relationer)
--   uid         TEXT UNIQUE          (stabil, offentlig identifikator, ULID – bruges i URL'er, eksport og backup)
--   visibility  'privat' | 'begraenset' | 'synlig'  (standard: privat)
--   datoer med usikker præcision: *_year, *_month, *_day (alle valgfrie) + sort_date 'YYYY-MM-DD' med 00 for ukendt
--   soft delete: deleted_at (NULL = aktiv). Papirkurv = rækker med deleted_at sat.
--   tider: ISO-8601 UTC-tekst

PRAGMA foreign_keys = ON;

-- ============================================================
-- Brugere, sessioner og adgang
-- ============================================================

CREATE TABLE users (
  id                  INTEGER PRIMARY KEY,
  uid                 TEXT NOT NULL UNIQUE,
  email               TEXT NOT NULL UNIQUE COLLATE NOCASE,
  name                TEXT NOT NULL,
  role                TEXT NOT NULL CHECK (role IN ('admin','preview')),
  password_hash       TEXT,                 -- PBKDF2, base64
  password_salt       TEXT,
  password_iterations INTEGER,
  is_active           INTEGER NOT NULL DEFAULT 1,
  expires_at          TEXT,                 -- for preview-brugere med udløb
  last_login_at       TEXT,
  created_at          TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now')),
  updated_at          TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now'))
);

CREATE TABLE preview_invitations (
  id            INTEGER PRIMARY KEY,
  uid           TEXT NOT NULL UNIQUE,
  label         TEXT NOT NULL,              -- fx "Billedredaktion, Dagbladet"
  token_hash    TEXT NOT NULL UNIQUE,       -- SHA-256 af token; selve tokenet gemmes aldrig
  kind          TEXT NOT NULL DEFAULT 'link' CHECK (kind IN ('link','password')),
  max_uses      INTEGER,
  use_count     INTEGER NOT NULL DEFAULT 0,
  expires_at    TEXT,
  revoked_at    TEXT,
  last_used_at  TEXT,
  created_by    INTEGER REFERENCES users(id) ON DELETE SET NULL,
  created_at    TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now'))
);

CREATE TABLE sessions (
  id             TEXT PRIMARY KEY,          -- SHA-256 af cookie-token
  kind           TEXT NOT NULL CHECK (kind IN ('admin','preview')),
  user_id        INTEGER REFERENCES users(id) ON DELETE CASCADE,
  invitation_id  INTEGER REFERENCES preview_invitations(id) ON DELETE CASCADE,
  csrf_token     TEXT NOT NULL,
  expires_at     TEXT NOT NULL,
  last_seen_at   TEXT NOT NULL,
  user_agent     TEXT,
  created_at     TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now')),
  CHECK (user_id IS NOT NULL OR invitation_id IS NOT NULL OR kind = 'preview')
);
CREATE INDEX idx_sessions_expires ON sessions(expires_at);

-- Brute force / rate limiting (nøgle = hash af IP + evt. brugernavn)
CREATE TABLE login_attempts (
  id           INTEGER PRIMARY KEY,
  key_hash     TEXT NOT NULL,
  scope        TEXT NOT NULL CHECK (scope IN ('admin','preview')),
  success      INTEGER NOT NULL,
  attempted_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now'))
);
CREATE INDEX idx_login_attempts_key ON login_attempts(key_hash, attempted_at);

-- ============================================================
-- Opslagstabeller (redigerbare under Indstillinger)
-- ============================================================

CREATE TABLE categories (
  id          INTEGER PRIMARY KEY,
  uid         TEXT NOT NULL UNIQUE,
  parent_id   INTEGER REFERENCES categories(id) ON DELETE RESTRICT,
  name        TEXT NOT NULL,
  sort_order  INTEGER NOT NULL DEFAULT 0,
  is_active   INTEGER NOT NULL DEFAULT 1,
  created_at  TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now')),
  updated_at  TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now')),
  deleted_at  TEXT
);
CREATE UNIQUE INDEX uq_categories_name ON categories(COALESCE(parent_id,0), name COLLATE NOCASE) WHERE deleted_at IS NULL;

CREATE TABLE organization_types (
  id INTEGER PRIMARY KEY, name TEXT NOT NULL UNIQUE, sort_order INTEGER NOT NULL DEFAULT 0, is_active INTEGER NOT NULL DEFAULT 1
);

CREATE TABLE event_types (
  id INTEGER PRIMARY KEY, name TEXT NOT NULL UNIQUE, sort_order INTEGER NOT NULL DEFAULT 0, is_active INTEGER NOT NULL DEFAULT 1
);

CREATE TABLE archive_providers (
  id          INTEGER PRIMARY KEY,
  name        TEXT NOT NULL UNIQUE,
  hosts       TEXT,                         -- kommasepareret, bruges til automatisk genkendelse
  is_default  INTEGER NOT NULL DEFAULT 0,
  is_active   INTEGER NOT NULL DEFAULT 1
);

CREATE TABLE tags (
  id          INTEGER PRIMARY KEY,
  name        TEXT NOT NULL,
  name_norm   TEXT NOT NULL UNIQUE,
  created_at  TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now'))
);

CREATE TABLE locations (
  id           INTEGER PRIMARY KEY,
  uid          TEXT NOT NULL UNIQUE,
  name         TEXT NOT NULL,               -- spillested / sted
  city         TEXT,
  country_code TEXT,                        -- ISO 3166-1 alpha-2
  name_norm    TEXT NOT NULL,
  created_at   TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now')),
  updated_at   TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now'))
);
CREATE UNIQUE INDEX uq_locations ON locations(name_norm, COALESCE(city,''), COALESCE(country_code,''));

-- ============================================================
-- Billedreferencer (defineres før personer pga. primary_image_id)
-- ============================================================

CREATE TABLE image_references (
  id             INTEGER PRIMARY KEY,
  uid            TEXT NOT NULL UNIQUE,
  image_url      TEXT NOT NULL,             -- ekstern billedadresse
  url_norm       TEXT NOT NULL UNIQUE,      -- samme billede registreres kun én gang
  thumbnail_url  TEXT,
  original_url   TEXT,
  caption        TEXT,
  photo_year     INTEGER, photo_month INTEGER, photo_day INTEGER,
  event_id       INTEGER REFERENCES events(id) ON DELETE RESTRICT,     -- NULL = "uden begivenhed"
  photoshoot_id  INTEGER REFERENCES photoshoots(id) ON DELETE SET NULL,
  notes_internal TEXT,
  visibility     TEXT NOT NULL DEFAULT 'privat' CHECK (visibility IN ('privat','begraenset','synlig')),
  check_status   TEXT CHECK (check_status IN ('ok','fejl','ukendt')),
  checked_at     TEXT,
  created_at     TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now')),
  updated_at     TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now')),
  deleted_at     TEXT
);
CREATE INDEX idx_images_event ON image_references(event_id) WHERE deleted_at IS NULL;

-- ============================================================
-- Personer
-- ============================================================

CREATE TABLE persons (
  id                  INTEGER PRIMARY KEY,
  uid                 TEXT NOT NULL UNIQUE,
  first_name          TEXT,
  middle_name         TEXT,
  last_name           TEXT,
  display_name        TEXT NOT NULL,        -- eneste obligatoriske felt (udfyldes af app'en hvis tomt)
  artist_name         TEXT,
  sort_name           TEXT NOT NULL,        -- normaliseret, til A–Å-navigation og sortering
  birth_year          INTEGER, birth_month INTEGER, birth_day INTEGER,
  death_year          INTEGER,
  profession          TEXT,                 -- fritekst med autocomplete
  description_public  TEXT,
  description_visible INTEGER NOT NULL DEFAULT 0,
  notes_internal      TEXT,
  -- Fotograferingsstatus: beregnes af data; manuel overstyring er valgfri og vises som "manuel"
  status_override     TEXT CHECK (status_override IN ('individuel','gruppe','relateret','ukendt_begivenhed')),
  status_cached       TEXT NOT NULL DEFAULT 'relateret'
                       CHECK (status_cached IN ('individuel','gruppe','relateret','ukendt_begivenhed')),
  first_photo_date    TEXT,                 -- cachet 'YYYY-MM-DD' (00 for ukendt)
  last_photo_date     TEXT,
  event_count         INTEGER NOT NULL DEFAULT 0,
  image_count         INTEGER NOT NULL DEFAULT 0,
  primary_image_id    INTEGER REFERENCES image_references(id) ON DELETE SET NULL,
  visibility          TEXT NOT NULL DEFAULT 'privat' CHECK (visibility IN ('privat','begraenset','synlig')),
  created_at          TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now')),
  updated_at          TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now')),
  deleted_at          TEXT
);
CREATE INDEX idx_persons_sort ON persons(sort_name) WHERE deleted_at IS NULL;
CREATE INDEX idx_persons_last ON persons(last_name COLLATE NOCASE) WHERE deleted_at IS NULL;
CREATE INDEX idx_persons_status ON persons(status_cached) WHERE deleted_at IS NULL;
CREATE INDEX idx_persons_visibility ON persons(visibility) WHERE deleted_at IS NULL;
CREATE INDEX idx_persons_updated ON persons(updated_at);
CREATE INDEX idx_persons_lastphoto ON persons(last_photo_date);

CREATE TABLE person_aliases (
  id          INTEGER PRIMARY KEY,
  person_id   INTEGER NOT NULL REFERENCES persons(id) ON DELETE CASCADE,
  alias       TEXT NOT NULL,
  alias_type  TEXT NOT NULL CHECK (alias_type IN ('tidligere_navn','stavemaade','kunstnernavn','andet')),
  alias_norm  TEXT NOT NULL,
  UNIQUE (person_id, alias_norm)
);
CREATE INDEX idx_person_aliases_norm ON person_aliases(alias_norm);

CREATE TABLE person_nationalities (
  person_id    INTEGER NOT NULL REFERENCES persons(id) ON DELETE CASCADE,
  country_code TEXT NOT NULL,
  PRIMARY KEY (person_id, country_code)
) WITHOUT ROWID;
CREATE INDEX idx_person_nat_code ON person_nationalities(country_code);

CREATE TABLE person_external_links (
  id         INTEGER PRIMARY KEY,
  person_id  INTEGER NOT NULL REFERENCES persons(id) ON DELETE CASCADE,
  label      TEXT,
  url        TEXT NOT NULL,
  sort_order INTEGER NOT NULL DEFAULT 0,
  visibility TEXT NOT NULL DEFAULT 'privat' CHECK (visibility IN ('privat','begraenset','synlig'))
);

-- ============================================================
-- Bands
-- ============================================================

CREATE TABLE bands (
  id                  INTEGER PRIMARY KEY,
  uid                 TEXT NOT NULL UNIQUE,
  name                TEXT NOT NULL,
  sort_name           TEXT NOT NULL,
  genre               TEXT,
  country_code        TEXT,
  founded_year        INTEGER,
  dissolved_year      INTEGER,
  description_public  TEXT,
  description_visible INTEGER NOT NULL DEFAULT 0,
  notes_internal      TEXT,
  event_count         INTEGER NOT NULL DEFAULT 0,
  image_count         INTEGER NOT NULL DEFAULT 0,
  primary_image_id    INTEGER REFERENCES image_references(id) ON DELETE SET NULL,
  visibility          TEXT NOT NULL DEFAULT 'privat' CHECK (visibility IN ('privat','begraenset','synlig')),
  created_at          TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now')),
  updated_at          TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now')),
  deleted_at          TEXT
);
CREATE INDEX idx_bands_sort ON bands(sort_name) WHERE deleted_at IS NULL;

CREATE TABLE band_aliases (
  id         INTEGER PRIMARY KEY,
  band_id    INTEGER NOT NULL REFERENCES bands(id) ON DELETE CASCADE,
  alias      TEXT NOT NULL,
  alias_type TEXT NOT NULL CHECK (alias_type IN ('tidligere_navn','stavemaade','andet')),
  alias_norm TEXT NOT NULL,
  UNIQUE (band_id, alias_norm)
);
CREATE INDEX idx_band_aliases_norm ON band_aliases(alias_norm);

-- Flere perioder i samme band er tilladt (ingen UNIQUE på band_id+person_id)
CREATE TABLE band_memberships (
  id          INTEGER PRIMARY KEY,
  band_id     INTEGER NOT NULL REFERENCES bands(id) ON DELETE CASCADE,
  person_id   INTEGER NOT NULL REFERENCES persons(id) ON DELETE CASCADE,
  role        TEXT,
  instrument  TEXT,
  start_year  INTEGER, start_month INTEGER, start_day INTEGER,
  end_year    INTEGER, end_month INTEGER, end_day INTEGER,
  is_current  INTEGER NOT NULL DEFAULT 1,   -- sættes til 0 ved slutdato eller manuelt
  notes       TEXT,
  visibility  TEXT NOT NULL DEFAULT 'privat' CHECK (visibility IN ('privat','begraenset','synlig')),
  created_at  TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now')),
  updated_at  TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now'))
);
CREATE INDEX idx_bm_band ON band_memberships(band_id);
CREATE INDEX idx_bm_person ON band_memberships(person_id);

-- ============================================================
-- Organisationer (klubber, landshold, partier, virksomheder, medier …)
-- ============================================================

CREATE TABLE organizations (
  id                  INTEGER PRIMARY KEY,
  uid                 TEXT NOT NULL UNIQUE,
  name                TEXT NOT NULL,
  sort_name           TEXT NOT NULL,
  type_id             INTEGER REFERENCES organization_types(id) ON DELETE SET NULL,
  country_code        TEXT,
  city                TEXT,
  description_public  TEXT,
  description_visible INTEGER NOT NULL DEFAULT 0,
  notes_internal      TEXT,
  visibility          TEXT NOT NULL DEFAULT 'privat' CHECK (visibility IN ('privat','begraenset','synlig')),
  created_at          TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now')),
  updated_at          TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now')),
  deleted_at          TEXT
);
CREATE INDEX idx_orgs_sort ON organizations(sort_name) WHERE deleted_at IS NULL;
CREATE INDEX idx_orgs_type ON organizations(type_id);

CREATE TABLE organization_aliases (
  id              INTEGER PRIMARY KEY,
  organization_id INTEGER NOT NULL REFERENCES organizations(id) ON DELETE CASCADE,
  alias           TEXT NOT NULL,
  alias_norm      TEXT NOT NULL,
  UNIQUE (organization_id, alias_norm)
);

CREATE TABLE organization_memberships (
  id              INTEGER PRIMARY KEY,
  organization_id INTEGER NOT NULL REFERENCES organizations(id) ON DELETE CASCADE,
  person_id       INTEGER NOT NULL REFERENCES persons(id) ON DELETE CASCADE,
  role            TEXT,
  title           TEXT,
  start_year      INTEGER, start_month INTEGER, start_day INTEGER,
  end_year        INTEGER, end_month INTEGER, end_day INTEGER,
  is_current      INTEGER NOT NULL DEFAULT 1,
  notes           TEXT,
  visibility      TEXT NOT NULL DEFAULT 'privat' CHECK (visibility IN ('privat','begraenset','synlig')),
  created_at      TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now')),
  updated_at      TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now'))
);
CREATE INDEX idx_om_org ON organization_memberships(organization_id);
CREATE INDEX idx_om_person ON organization_memberships(person_id);

-- ============================================================
-- Kategorier og tags (mange-til-mange)
-- ============================================================

CREATE TABLE person_categories (
  person_id INTEGER NOT NULL REFERENCES persons(id) ON DELETE CASCADE,
  category_id INTEGER NOT NULL REFERENCES categories(id) ON DELETE CASCADE,
  PRIMARY KEY (person_id, category_id)) WITHOUT ROWID;
CREATE INDEX idx_pc_cat ON person_categories(category_id);

CREATE TABLE band_categories (
  band_id INTEGER NOT NULL REFERENCES bands(id) ON DELETE CASCADE,
  category_id INTEGER NOT NULL REFERENCES categories(id) ON DELETE CASCADE,
  PRIMARY KEY (band_id, category_id)) WITHOUT ROWID;

CREATE TABLE organization_categories (
  organization_id INTEGER NOT NULL REFERENCES organizations(id) ON DELETE CASCADE,
  category_id INTEGER NOT NULL REFERENCES categories(id) ON DELETE CASCADE,
  PRIMARY KEY (organization_id, category_id)) WITHOUT ROWID;

CREATE TABLE person_tags (
  person_id INTEGER NOT NULL REFERENCES persons(id) ON DELETE CASCADE,
  tag_id INTEGER NOT NULL REFERENCES tags(id) ON DELETE CASCADE,
  PRIMARY KEY (person_id, tag_id)) WITHOUT ROWID;
CREATE INDEX idx_pt_tag ON person_tags(tag_id);

CREATE TABLE band_tags (
  band_id INTEGER NOT NULL REFERENCES bands(id) ON DELETE CASCADE,
  tag_id INTEGER NOT NULL REFERENCES tags(id) ON DELETE CASCADE,
  PRIMARY KEY (band_id, tag_id)) WITHOUT ROWID;

CREATE TABLE organization_tags (
  organization_id INTEGER NOT NULL REFERENCES organizations(id) ON DELETE CASCADE,
  tag_id INTEGER NOT NULL REFERENCES tags(id) ON DELETE CASCADE,
  PRIMARY KEY (organization_id, tag_id)) WITHOUT ROWID;

-- ============================================================
-- Begivenheder, serier og fotograferinger
-- ============================================================

CREATE TABLE event_series (
  id                  INTEGER PRIMARY KEY,
  uid                 TEXT NOT NULL UNIQUE,
  name                TEXT NOT NULL,
  sort_name           TEXT NOT NULL,
  description_public  TEXT,
  notes_internal      TEXT,
  visibility          TEXT NOT NULL DEFAULT 'privat' CHECK (visibility IN ('privat','begraenset','synlig')),
  created_at          TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now')),
  updated_at          TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now')),
  deleted_at          TEXT
);

CREATE TABLE events (
  id                  INTEGER PRIMARY KEY,
  uid                 TEXT NOT NULL UNIQUE,
  series_id           INTEGER REFERENCES event_series(id) ON DELETE SET NULL,
  name                TEXT NOT NULL,        -- eneste obligatoriske felt
  sort_name           TEXT NOT NULL,
  event_type_id       INTEGER REFERENCES event_types(id) ON DELETE SET NULL,
  start_year          INTEGER, start_month INTEGER, start_day INTEGER,
  end_year            INTEGER, end_month INTEGER, end_day INTEGER,
  sort_date           TEXT,                 -- 'YYYY-MM-DD', 00 for ukendt; NULL = helt ukendt dato
  location_id         INTEGER REFERENCES locations(id) ON DELETE SET NULL,
  organizer           TEXT,
  description_public  TEXT,
  description_visible INTEGER NOT NULL DEFAULT 0,
  notes_internal      TEXT,
  visibility          TEXT NOT NULL DEFAULT 'privat' CHECK (visibility IN ('privat','begraenset','synlig')),
  created_at          TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now')),
  updated_at          TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now')),
  deleted_at          TEXT
);
CREATE INDEX idx_events_date ON events(sort_date) WHERE deleted_at IS NULL;
CREATE INDEX idx_events_series ON events(series_id);
CREATE INDEX idx_events_location ON events(location_id);
CREATE INDEX idx_events_year ON events(start_year);

-- Deltagelse: 'individuel' = individuelt fotograferet, 'gruppe' = fotograferet som del af band/hold/gruppe,
-- 'relateret' = tilknyttet, men ikke bekræftet fotograferet
CREATE TABLE event_persons (
  event_id      INTEGER NOT NULL REFERENCES events(id) ON DELETE CASCADE,
  person_id     INTEGER NOT NULL REFERENCES persons(id) ON DELETE CASCADE,
  participation TEXT NOT NULL DEFAULT 'individuel' CHECK (participation IN ('individuel','gruppe','relateret')),
  visibility    TEXT NOT NULL DEFAULT 'privat' CHECK (visibility IN ('privat','begraenset','synlig')),
  notes         TEXT,
  PRIMARY KEY (event_id, person_id)
) WITHOUT ROWID;
CREATE INDEX idx_ep_person ON event_persons(person_id);

CREATE TABLE event_bands (
  event_id   INTEGER NOT NULL REFERENCES events(id) ON DELETE CASCADE,
  band_id    INTEGER NOT NULL REFERENCES bands(id) ON DELETE CASCADE,
  visibility TEXT NOT NULL DEFAULT 'privat' CHECK (visibility IN ('privat','begraenset','synlig')),
  PRIMARY KEY (event_id, band_id)
) WITHOUT ROWID;
CREATE INDEX idx_eb_band ON event_bands(band_id);

CREATE TABLE event_organizations (
  event_id        INTEGER NOT NULL REFERENCES events(id) ON DELETE CASCADE,
  organization_id INTEGER NOT NULL REFERENCES organizations(id) ON DELETE CASCADE,
  visibility      TEXT NOT NULL DEFAULT 'privat' CHECK (visibility IN ('privat','begraenset','synlig')),
  PRIMARY KEY (event_id, organization_id)
) WITHOUT ROWID;

CREATE TABLE event_tags (
  event_id INTEGER NOT NULL REFERENCES events(id) ON DELETE CASCADE,
  tag_id   INTEGER NOT NULL REFERENCES tags(id) ON DELETE CASCADE,
  PRIMARY KEY (event_id, tag_id)) WITHOUT ROWID;

-- En fotografering hører altid til en begivenhed (beslutning U3 i 01-uklarheder.md)
CREATE TABLE photoshoots (
  id             INTEGER PRIMARY KEY,
  uid            TEXT NOT NULL UNIQUE,
  event_id       INTEGER NOT NULL REFERENCES events(id) ON DELETE CASCADE,
  name           TEXT NOT NULL,
  shoot_type     TEXT CHECK (shoot_type IN ('portraet','koncert','gruppe','presse','sport','reportage','andet')),
  shoot_year     INTEGER, shoot_month INTEGER, shoot_day INTEGER,
  notes_internal TEXT,
  visibility     TEXT NOT NULL DEFAULT 'privat' CHECK (visibility IN ('privat','begraenset','synlig')),
  created_at     TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now')),
  updated_at     TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now')),
  deleted_at     TEXT
);
CREATE INDEX idx_photoshoots_event ON photoshoots(event_id);

CREATE TABLE photoshoot_persons (
  photoshoot_id INTEGER NOT NULL REFERENCES photoshoots(id) ON DELETE CASCADE,
  person_id     INTEGER NOT NULL REFERENCES persons(id) ON DELETE CASCADE,
  participation TEXT NOT NULL DEFAULT 'individuel' CHECK (participation IN ('individuel','gruppe','relateret')),
  PRIMARY KEY (photoshoot_id, person_id)) WITHOUT ROWID;
CREATE INDEX idx_pp_person ON photoshoot_persons(person_id);

CREATE TABLE photoshoot_bands (
  photoshoot_id INTEGER NOT NULL REFERENCES photoshoots(id) ON DELETE CASCADE,
  band_id       INTEGER NOT NULL REFERENCES bands(id) ON DELETE CASCADE,
  PRIMARY KEY (photoshoot_id, band_id)) WITHOUT ROWID;

CREATE TABLE photoshoot_organizations (
  photoshoot_id   INTEGER NOT NULL REFERENCES photoshoots(id) ON DELETE CASCADE,
  organization_id INTEGER NOT NULL REFERENCES organizations(id) ON DELETE CASCADE,
  PRIMARY KEY (photoshoot_id, organization_id)) WITHOUT ROWID;

-- ============================================================
-- Arkivlinks (lagres én gang, genbruges på mange profiler)
-- ============================================================

CREATE TABLE archive_links (
  id             INTEGER PRIMARY KEY,
  uid            TEXT NOT NULL UNIQUE,
  title          TEXT NOT NULL,
  url            TEXT NOT NULL,
  url_norm       TEXT NOT NULL UNIQUE,
  provider_id    INTEGER REFERENCES archive_providers(id) ON DELETE SET NULL,
  link_type      TEXT NOT NULL DEFAULT 'album'
                 CHECK (link_type IN ('album','mappe','begivenhed','billede','galleri','andet')),
  link_year      INTEGER, link_month INTEGER, link_day INTEGER,
  event_id       INTEGER REFERENCES events(id) ON DELETE SET NULL,
  location_id    INTEGER REFERENCES locations(id) ON DELETE SET NULL,
  notes_internal TEXT,
  visibility     TEXT NOT NULL DEFAULT 'privat' CHECK (visibility IN ('privat','begraenset','synlig')),
  check_status   TEXT CHECK (check_status IN ('ok','fejl','ukendt')),
  checked_at     TEXT,
  created_at     TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now')),
  updated_at     TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now')),
  deleted_at     TEXT
);
CREATE INDEX idx_al_event ON archive_links(event_id);

CREATE TABLE archive_link_persons (
  archive_link_id INTEGER NOT NULL REFERENCES archive_links(id) ON DELETE CASCADE,
  person_id       INTEGER NOT NULL REFERENCES persons(id) ON DELETE CASCADE,
  sort_order      INTEGER NOT NULL DEFAULT 0,
  PRIMARY KEY (archive_link_id, person_id)) WITHOUT ROWID;
CREATE INDEX idx_alp_person ON archive_link_persons(person_id, sort_order);

CREATE TABLE archive_link_bands (
  archive_link_id INTEGER NOT NULL REFERENCES archive_links(id) ON DELETE CASCADE,
  band_id         INTEGER NOT NULL REFERENCES bands(id) ON DELETE CASCADE,
  sort_order      INTEGER NOT NULL DEFAULT 0,
  PRIMARY KEY (archive_link_id, band_id)) WITHOUT ROWID;
CREATE INDEX idx_alb_band ON archive_link_bands(band_id, sort_order);

CREATE TABLE archive_link_organizations (
  archive_link_id INTEGER NOT NULL REFERENCES archive_links(id) ON DELETE CASCADE,
  organization_id INTEGER NOT NULL REFERENCES organizations(id) ON DELETE CASCADE,
  sort_order      INTEGER NOT NULL DEFAULT 0,
  PRIMARY KEY (archive_link_id, organization_id)) WITHOUT ROWID;

CREATE TABLE archive_link_events (
  archive_link_id INTEGER NOT NULL REFERENCES archive_links(id) ON DELETE CASCADE,
  event_id        INTEGER NOT NULL REFERENCES events(id) ON DELETE CASCADE,
  sort_order      INTEGER NOT NULL DEFAULT 0,
  PRIMARY KEY (archive_link_id, event_id)) WITHOUT ROWID;
CREATE INDEX idx_ale_event ON archive_link_events(event_id);

CREATE TABLE archive_link_photoshoots (
  archive_link_id INTEGER NOT NULL REFERENCES archive_links(id) ON DELETE CASCADE,
  photoshoot_id   INTEGER NOT NULL REFERENCES photoshoots(id) ON DELETE CASCADE,
  sort_order      INTEGER NOT NULL DEFAULT 0,
  PRIMARY KEY (archive_link_id, photoshoot_id)) WITHOUT ROWID;

-- ============================================================
-- Billedmarkeringer + femsbilledgrænsen
-- ============================================================

CREATE TABLE image_persons (
  image_id   INTEGER NOT NULL REFERENCES image_references(id) ON DELETE CASCADE,
  person_id  INTEGER NOT NULL REFERENCES persons(id) ON DELETE CASCADE,
  sort_order INTEGER NOT NULL DEFAULT 0,
  PRIMARY KEY (image_id, person_id)) WITHOUT ROWID;
CREATE INDEX idx_ip_person ON image_persons(person_id);

CREATE TABLE image_bands (
  image_id   INTEGER NOT NULL REFERENCES image_references(id) ON DELETE CASCADE,
  band_id    INTEGER NOT NULL REFERENCES bands(id) ON DELETE CASCADE,
  sort_order INTEGER NOT NULL DEFAULT 0,
  PRIMARY KEY (image_id, band_id)) WITHOUT ROWID;
CREATE INDEX idx_ib_band ON image_bands(band_id);

-- Grænsen: højst 5 aktive billeder pr. person (eller band) pr. begivenhed.
-- Billeder uden begivenhed udgør deres egen gruppe ("uden begivenhed") med samme grænse.
-- Tælles via image_references.event_id, så flere fotograferinger under samme begivenhed ikke omgår grænsen.

CREATE TRIGGER trg_image_persons_limit_ins
BEFORE INSERT ON image_persons
FOR EACH ROW
WHEN (SELECT COUNT(*) FROM image_persons ip
        JOIN image_references i ON i.id = ip.image_id
       WHERE ip.person_id = NEW.person_id
         AND i.deleted_at IS NULL
         AND i.event_id IS (SELECT event_id FROM image_references WHERE id = NEW.image_id)) >= 5
BEGIN
  SELECT RAISE(ABORT, 'BILLEDGRAENSE: personen har allerede 5 billeder fra denne begivenhed');
END;

CREATE TRIGGER trg_image_persons_limit_upd
BEFORE UPDATE OF person_id, image_id ON image_persons
FOR EACH ROW
WHEN (SELECT COUNT(*) FROM image_persons ip
        JOIN image_references i ON i.id = ip.image_id
       WHERE ip.person_id = NEW.person_id
         AND NOT (ip.image_id = OLD.image_id AND ip.person_id = OLD.person_id)
         AND i.deleted_at IS NULL
         AND i.event_id IS (SELECT event_id FROM image_references WHERE id = NEW.image_id)) >= 5
BEGIN
  SELECT RAISE(ABORT, 'BILLEDGRAENSE: personen har allerede 5 billeder fra denne begivenhed');
END;

CREATE TRIGGER trg_image_bands_limit_ins
BEFORE INSERT ON image_bands
FOR EACH ROW
WHEN (SELECT COUNT(*) FROM image_bands ib
        JOIN image_references i ON i.id = ib.image_id
       WHERE ib.band_id = NEW.band_id
         AND i.deleted_at IS NULL
         AND i.event_id IS (SELECT event_id FROM image_references WHERE id = NEW.image_id)) >= 5
BEGIN
  SELECT RAISE(ABORT, 'BILLEDGRAENSE: bandet har allerede 5 billeder fra denne begivenhed');
END;

CREATE TRIGGER trg_image_bands_limit_upd
BEFORE UPDATE OF band_id, image_id ON image_bands
FOR EACH ROW
WHEN (SELECT COUNT(*) FROM image_bands ib
        JOIN image_references i ON i.id = ib.image_id
       WHERE ib.band_id = NEW.band_id
         AND NOT (ib.image_id = OLD.image_id AND ib.band_id = OLD.band_id)
         AND i.deleted_at IS NULL
         AND i.event_id IS (SELECT event_id FROM image_references WHERE id = NEW.image_id)) >= 5
BEGIN
  SELECT RAISE(ABORT, 'BILLEDGRAENSE: bandet har allerede 5 billeder fra denne begivenhed');
END;

-- Flytning af et billede til en anden begivenhed, eller gendannelse fra papirkurven, må heller ikke bryde grænsen
CREATE TRIGGER trg_images_limit_move
AFTER UPDATE OF event_id, deleted_at ON image_references
FOR EACH ROW
WHEN NEW.deleted_at IS NULL AND (
  EXISTS (SELECT 1 FROM image_persons ip WHERE ip.image_id = NEW.id AND
           (SELECT COUNT(*) FROM image_persons ip2 JOIN image_references i2 ON i2.id = ip2.image_id
             WHERE ip2.person_id = ip.person_id AND i2.deleted_at IS NULL AND i2.event_id IS NEW.event_id) > 5)
  OR
  EXISTS (SELECT 1 FROM image_bands ib WHERE ib.image_id = NEW.id AND
           (SELECT COUNT(*) FROM image_bands ib2 JOIN image_references i2 ON i2.id = ib2.image_id
             WHERE ib2.band_id = ib.band_id AND i2.deleted_at IS NULL AND i2.event_id IS NEW.event_id) > 5)
)
BEGIN
  SELECT RAISE(ABORT, 'BILLEDGRAENSE: flytningen ville give mere end 5 billeder for en person eller et band');
END;

-- En fotografering og dens billeder skal pege på samme begivenhed
CREATE TRIGGER trg_images_photoshoot_event_ins
BEFORE INSERT ON image_references
FOR EACH ROW
WHEN NEW.photoshoot_id IS NOT NULL
 AND NEW.event_id IS NOT (SELECT event_id FROM photoshoots WHERE id = NEW.photoshoot_id)
BEGIN
  SELECT RAISE(ABORT, 'UGYLDIG: billedets begivenhed skal være fotograferingens begivenhed');
END;

CREATE TRIGGER trg_images_photoshoot_event_upd
BEFORE UPDATE OF photoshoot_id, event_id ON image_references
FOR EACH ROW
WHEN NEW.photoshoot_id IS NOT NULL
 AND NEW.event_id IS NOT (SELECT event_id FROM photoshoots WHERE id = NEW.photoshoot_id)
BEGIN
  SELECT RAISE(ABORT, 'UGYLDIG: billedets begivenhed skal være fotograferingens begivenhed');
END;

-- ============================================================
-- Søgeindeks (vedligeholdes af applikationen, som normaliserer teksten)
-- ============================================================

CREATE VIRTUAL TABLE search_index USING fts5(
  entity_type UNINDEXED,   -- person | band | organization | event | series | archive_link
  entity_id   UNINDEXED,
  name,                    -- normaliserede navne og varianter (fx "møller moller moeller")
  aliases,                 -- tidligere navne, kunstnernavne, stavemåder
  context,                 -- bands, klubber, partier, kategorier, tags, lokationer, årstal
  tokenize = 'trigram'
);

-- ============================================================
-- System: indstillinger, statistikcache, import, audit
-- ============================================================

CREATE TABLE settings (
  key        TEXT PRIMARY KEY,
  value      TEXT NOT NULL,                 -- JSON
  updated_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now'))
);

-- Dashboard- og statistiktal gemmes her for at spare "rækker læst" (se 02-cloudflare-graenser.md)
CREATE TABLE stats_cache (
  key         TEXT PRIMARY KEY,
  value       TEXT NOT NULL,                -- JSON
  computed_at TEXT NOT NULL,
  is_dirty    INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE import_history (
  id            INTEGER PRIMARY KEY,
  uid           TEXT NOT NULL UNIQUE,
  filename      TEXT NOT NULL,
  entity_type   TEXT NOT NULL,
  rows_total    INTEGER NOT NULL DEFAULT 0,
  rows_created  INTEGER NOT NULL DEFAULT 0,
  rows_updated  INTEGER NOT NULL DEFAULT 0,
  rows_skipped  INTEGER NOT NULL DEFAULT 0,
  status        TEXT NOT NULL CHECK (status IN ('forhaandsvisning','i_gang','faerdig','fejlet','annulleret')),
  column_map    TEXT,                       -- JSON
  report        TEXT,                       -- JSON (dubletter, fejl, konflikter)
  created_by    INTEGER REFERENCES users(id) ON DELETE SET NULL,
  created_at    TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now')),
  finished_at   TEXT
);

CREATE TABLE audit_log (
  id          INTEGER PRIMARY KEY,
  user_id     INTEGER REFERENCES users(id) ON DELETE SET NULL,
  action      TEXT NOT NULL,                -- opret | ret | slet | gendan | sammenlaeg | import | login | adgang …
  entity_type TEXT,
  entity_uid  TEXT,
  summary     TEXT NOT NULL,
  diff        TEXT,                         -- JSON
  created_at  TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ','now'))
);
CREATE INDEX idx_audit_created ON audit_log(created_at);
CREATE INDEX idx_audit_entity ON audit_log(entity_type, entity_uid);
