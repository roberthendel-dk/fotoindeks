-- Fotoindeks – databaseskema til WordPress-pluginet (fase 1). Kørselsklar version: plugin/fotoindeks/migrations/0001_init.sql
-- Mål: MySQL 8.0/8.4 (Simply.com), InnoDB, utf8mb4.
-- {p} erstattes af $wpdb->prefix . 'fi_'  (fx wp_fi_). Pluginet opretter tabellerne via dbDelta og
-- versionsnummererede migrationer. Ikke kørt mod MySQL endnu – det sker i fase 2 på en lokal WordPress.
--
-- Konventioner:
--   id          BIGINT UNSIGNED AUTO_INCREMENT  (intern nøgle)
--   uid         CHAR(26)  ULID, UNIQUE          (stabil, ikke-gætbar – URL'er, eksport, backup, billedfilnavne)
--   visibility  'ikke_offentlig' (ingen udenfor administrationen) | 'godkendte' (kun godkendte brugere) | 'offentlig' (alle)
--               – standard ikke_offentlig
--   Effektiv synlighed = den mest begrænsende af posten selv og de poster, den forbinder (relationer, billeder).
--   usikre datoer: *_year, *_month, *_day + sort_date CHAR(10) 'YYYY-MM-DD' med 00 for ukendt
--   soft delete: deleted_at (papirkurv)
--   Navnekolonner: COLLATE utf8mb4_da_0900_ai_ci (dansk sortering, accent-ufølsom sammenligning)
--   Brugere og roller: WordPress' egne (wp_users). Indstillinger: wp_options ('fotoindeks_settings').

-- ============================================================
-- Opslag
-- ============================================================

CREATE TABLE {p}categories (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  uid         CHAR(26) NOT NULL,
  parent_id   BIGINT UNSIGNED NULL,
  name        VARCHAR(120) NOT NULL COLLATE utf8mb4_da_0900_ai_ci,
  sort_order  INT NOT NULL DEFAULT 0,
  is_active   TINYINT(1) NOT NULL DEFAULT 1,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at  DATETIME NULL,
  PRIMARY KEY (id), UNIQUE KEY uq_uid (uid), KEY k_parent (parent_id),
  CONSTRAINT fk_cat_parent FOREIGN KEY (parent_id) REFERENCES {p}categories(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {p}organization_types (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, name VARCHAR(80) NOT NULL, sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1, PRIMARY KEY (id), UNIQUE KEY uq_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {p}event_types (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, name VARCHAR(80) NOT NULL, sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1, PRIMARY KEY (id), UNIQUE KEY uq_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {p}archive_providers (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, name VARCHAR(80) NOT NULL, hosts VARCHAR(255) NULL,
  is_default TINYINT(1) NOT NULL DEFAULT 0, is_active TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id), UNIQUE KEY uq_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {p}tags (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, name VARCHAR(80) NOT NULL COLLATE utf8mb4_da_0900_ai_ci,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (id), UNIQUE KEY uq_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {p}locations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, uid CHAR(26) NOT NULL,
  name VARCHAR(160) NOT NULL COLLATE utf8mb4_da_0900_ai_ci, city VARCHAR(120) NULL COLLATE utf8mb4_da_0900_ai_ci,
  country_code CHAR(2) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_uid (uid), UNIQUE KEY uq_place (name, city, country_code), KEY k_city (city)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- Personer, bands, organisationer
-- ============================================================

CREATE TABLE {p}persons (
  id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  uid                 CHAR(26) NOT NULL,
  slug                VARCHAR(190) NOT NULL,             -- til preview-URL /person/{slug}
  first_name          VARCHAR(120) NULL COLLATE utf8mb4_da_0900_ai_ci,
  middle_name         VARCHAR(120) NULL COLLATE utf8mb4_da_0900_ai_ci,
  last_name           VARCHAR(120) NULL COLLATE utf8mb4_da_0900_ai_ci,
  display_name        VARCHAR(255) NOT NULL COLLATE utf8mb4_da_0900_ai_ci,   -- eneste obligatoriske felt
  artist_name         VARCHAR(255) NULL COLLATE utf8mb4_da_0900_ai_ci,
  sort_name           VARCHAR(255) NOT NULL COLLATE utf8mb4_da_0900_ai_ci,
  birth_year SMALLINT NULL, birth_month TINYINT NULL, birth_day TINYINT NULL, death_year SMALLINT NULL,
  profession          VARCHAR(255) NULL,
  description_public  TEXT NULL,
  description_visible TINYINT(1) NOT NULL DEFAULT 0,
  notes_internal      TEXT NULL,
  status_override     ENUM('individuel','gruppe','relateret','ukendt_begivenhed') NULL,
  status_cached       ENUM('individuel','gruppe','relateret','ukendt_begivenhed') NOT NULL DEFAULT 'relateret',
  first_photo_date    CHAR(10) NULL, last_photo_date CHAR(10) NULL,
  event_count         INT UNSIGNED NOT NULL DEFAULT 0,
  image_count         INT UNSIGNED NOT NULL DEFAULT 0,
  -- Samme tal set udefra. Beregnes kun af det, perspektivet må se, så ikke-offentlige begivenheder aldrig skinner igennem.
  pub_event_count     INT UNSIGNED NOT NULL DEFAULT 0, pub_image_count INT UNSIGNED NOT NULL DEFAULT 0,
  pub_first_photo_date CHAR(10) NULL, pub_last_photo_date CHAR(10) NULL, pub_status ENUM('individuel','gruppe','relateret','ukendt_begivenhed') NULL,
  gk_event_count      INT UNSIGNED NOT NULL DEFAULT 0, gk_image_count INT UNSIGNED NOT NULL DEFAULT 0,
  gk_first_photo_date CHAR(10) NULL, gk_last_photo_date CHAR(10) NULL, gk_status ENUM('individuel','gruppe','relateret','ukendt_begivenhed') NULL,
  primary_image_id    BIGINT UNSIGNED NULL,
  image_limit         INT UNSIGNED NULL,                  -- niveau 2 i grænsen; se image_limit_mode
  image_limit_mode    ENUM('arv','tal','ubegraenset') NOT NULL DEFAULT 'arv',
  basic_only          TINYINT(1) NOT NULL DEFAULT 0,   -- vis kun navn, kategori, profession og land
  visibility          ENUM('ikke_offentlig','godkendte','offentlig') NOT NULL DEFAULT 'ikke_offentlig',
  created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at          DATETIME NULL,
  PRIMARY KEY (id), UNIQUE KEY uq_uid (uid), UNIQUE KEY uq_slug (slug),
  KEY k_sort (sort_name), KEY k_last (last_name), KEY k_status (status_cached), KEY k_vis (visibility, deleted_at),
  KEY k_updated (updated_at), KEY k_lastphoto (last_photo_date), KEY k_deleted (deleted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {p}person_aliases (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, person_id BIGINT UNSIGNED NOT NULL,
  alias VARCHAR(255) NOT NULL COLLATE utf8mb4_da_0900_ai_ci,
  alias_type ENUM('tidligere_navn','stavemaade','kunstnernavn','andet') NOT NULL,
  PRIMARY KEY (id), UNIQUE KEY uq_alias (person_id, alias), KEY k_alias (alias),
  CONSTRAINT fk_pa_person FOREIGN KEY (person_id) REFERENCES {p}persons(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {p}person_nationalities (
  person_id BIGINT UNSIGNED NOT NULL, country_code CHAR(2) NOT NULL,
  PRIMARY KEY (person_id, country_code), KEY k_code (country_code),
  CONSTRAINT fk_pn_person FOREIGN KEY (person_id) REFERENCES {p}persons(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {p}person_external_links (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, person_id BIGINT UNSIGNED NOT NULL,
  label VARCHAR(120) NULL, url VARCHAR(2048) NOT NULL, sort_order INT NOT NULL DEFAULT 0,
  visibility ENUM('ikke_offentlig','godkendte','offentlig') NOT NULL DEFAULT 'ikke_offentlig',
  PRIMARY KEY (id), KEY k_person (person_id),
  CONSTRAINT fk_pel_person FOREIGN KEY (person_id) REFERENCES {p}persons(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {p}bands (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, uid CHAR(26) NOT NULL, slug VARCHAR(190) NOT NULL,
  name VARCHAR(255) NOT NULL COLLATE utf8mb4_da_0900_ai_ci,
  sort_name VARCHAR(255) NOT NULL COLLATE utf8mb4_da_0900_ai_ci,
  genre VARCHAR(120) NULL, country_code CHAR(2) NULL, founded_year SMALLINT NULL, dissolved_year SMALLINT NULL,
  description_public TEXT NULL, description_visible TINYINT(1) NOT NULL DEFAULT 0, notes_internal TEXT NULL,
  event_count INT UNSIGNED NOT NULL DEFAULT 0, image_count INT UNSIGNED NOT NULL DEFAULT 0,
  pub_event_count INT UNSIGNED NOT NULL DEFAULT 0, pub_image_count INT UNSIGNED NOT NULL DEFAULT 0,
  gk_event_count INT UNSIGNED NOT NULL DEFAULT 0, gk_image_count INT UNSIGNED NOT NULL DEFAULT 0,
  primary_image_id BIGINT UNSIGNED NULL,
  image_limit INT UNSIGNED NULL, image_limit_mode ENUM('arv','tal','ubegraenset') NOT NULL DEFAULT 'arv',
  basic_only TINYINT(1) NOT NULL DEFAULT 0,
  visibility ENUM('ikke_offentlig','godkendte','offentlig') NOT NULL DEFAULT 'ikke_offentlig',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id), UNIQUE KEY uq_uid (uid), UNIQUE KEY uq_slug (slug), KEY k_sort (sort_name), KEY k_deleted (deleted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {p}band_aliases (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, band_id BIGINT UNSIGNED NOT NULL,
  alias VARCHAR(255) NOT NULL COLLATE utf8mb4_da_0900_ai_ci,
  alias_type ENUM('tidligere_navn','stavemaade','andet') NOT NULL,
  PRIMARY KEY (id), UNIQUE KEY uq_alias (band_id, alias), KEY k_alias (alias),
  CONSTRAINT fk_ba_band FOREIGN KEY (band_id) REFERENCES {p}bands(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Flere perioder i samme band er tilladt (ingen UNIQUE på band+person)
CREATE TABLE {p}band_memberships (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  band_id BIGINT UNSIGNED NOT NULL, person_id BIGINT UNSIGNED NOT NULL,
  role VARCHAR(120) NULL, instrument VARCHAR(120) NULL,
  start_year SMALLINT NULL, start_month TINYINT NULL, start_day TINYINT NULL,
  end_year SMALLINT NULL, end_month TINYINT NULL, end_day TINYINT NULL,
  is_current TINYINT(1) NOT NULL DEFAULT 1, notes TEXT NULL,
  visibility ENUM('ikke_offentlig','godkendte','offentlig') NOT NULL DEFAULT 'ikke_offentlig',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY k_band (band_id), KEY k_person (person_id),
  CONSTRAINT fk_bm_band FOREIGN KEY (band_id) REFERENCES {p}bands(id) ON DELETE CASCADE,
  CONSTRAINT fk_bm_person FOREIGN KEY (person_id) REFERENCES {p}persons(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {p}organizations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, uid CHAR(26) NOT NULL, slug VARCHAR(190) NOT NULL,
  name VARCHAR(255) NOT NULL COLLATE utf8mb4_da_0900_ai_ci,
  sort_name VARCHAR(255) NOT NULL COLLATE utf8mb4_da_0900_ai_ci,
  type_id BIGINT UNSIGNED NULL, country_code CHAR(2) NULL, city VARCHAR(120) NULL,
  description_public TEXT NULL, description_visible TINYINT(1) NOT NULL DEFAULT 0, notes_internal TEXT NULL,
  basic_only TINYINT(1) NOT NULL DEFAULT 0,
  visibility ENUM('ikke_offentlig','godkendte','offentlig') NOT NULL DEFAULT 'ikke_offentlig',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id), UNIQUE KEY uq_uid (uid), UNIQUE KEY uq_slug (slug), KEY k_sort (sort_name), KEY k_type (type_id),
  CONSTRAINT fk_org_type FOREIGN KEY (type_id) REFERENCES {p}organization_types(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {p}organization_aliases (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, organization_id BIGINT UNSIGNED NOT NULL,
  alias VARCHAR(255) NOT NULL COLLATE utf8mb4_da_0900_ai_ci,
  PRIMARY KEY (id), UNIQUE KEY uq_alias (organization_id, alias),
  CONSTRAINT fk_oa_org FOREIGN KEY (organization_id) REFERENCES {p}organizations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {p}organization_memberships (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  organization_id BIGINT UNSIGNED NOT NULL, person_id BIGINT UNSIGNED NOT NULL,
  role VARCHAR(120) NULL, title VARCHAR(120) NULL,
  start_year SMALLINT NULL, start_month TINYINT NULL, start_day TINYINT NULL,
  end_year SMALLINT NULL, end_month TINYINT NULL, end_day TINYINT NULL,
  is_current TINYINT(1) NOT NULL DEFAULT 1, notes TEXT NULL,
  visibility ENUM('ikke_offentlig','godkendte','offentlig') NOT NULL DEFAULT 'ikke_offentlig',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY k_org (organization_id), KEY k_person (person_id),
  CONSTRAINT fk_om_org FOREIGN KEY (organization_id) REFERENCES {p}organizations(id) ON DELETE CASCADE,
  CONSTRAINT fk_om_person FOREIGN KEY (person_id) REFERENCES {p}persons(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Kategorier og tags (mange-til-mange). Mønsteret gentages for band_/organization_categories og band_/organization_/event_tags.
CREATE TABLE {p}person_categories (
  person_id BIGINT UNSIGNED NOT NULL, category_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (person_id, category_id), KEY k_cat (category_id),
  CONSTRAINT fk_pc_person FOREIGN KEY (person_id) REFERENCES {p}persons(id) ON DELETE CASCADE,
  CONSTRAINT fk_pc_cat FOREIGN KEY (category_id) REFERENCES {p}categories(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE {p}band_categories (
  band_id BIGINT UNSIGNED NOT NULL, category_id BIGINT UNSIGNED NOT NULL, PRIMARY KEY (band_id, category_id), KEY k_cat (category_id),
  CONSTRAINT fk_bc_band FOREIGN KEY (band_id) REFERENCES {p}bands(id) ON DELETE CASCADE,
  CONSTRAINT fk_bc_cat FOREIGN KEY (category_id) REFERENCES {p}categories(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE {p}organization_categories (
  organization_id BIGINT UNSIGNED NOT NULL, category_id BIGINT UNSIGNED NOT NULL, PRIMARY KEY (organization_id, category_id), KEY k_cat (category_id),
  CONSTRAINT fk_oc_org FOREIGN KEY (organization_id) REFERENCES {p}organizations(id) ON DELETE CASCADE,
  CONSTRAINT fk_oc_cat FOREIGN KEY (category_id) REFERENCES {p}categories(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE {p}person_tags (
  person_id BIGINT UNSIGNED NOT NULL, tag_id BIGINT UNSIGNED NOT NULL, PRIMARY KEY (person_id, tag_id), KEY k_tag (tag_id),
  CONSTRAINT fk_pt_person FOREIGN KEY (person_id) REFERENCES {p}persons(id) ON DELETE CASCADE,
  CONSTRAINT fk_pt_tag FOREIGN KEY (tag_id) REFERENCES {p}tags(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE {p}band_tags (
  band_id BIGINT UNSIGNED NOT NULL, tag_id BIGINT UNSIGNED NOT NULL, PRIMARY KEY (band_id, tag_id), KEY k_tag (tag_id),
  CONSTRAINT fk_bant_ban FOREIGN KEY (band_id) REFERENCES {p}bands(id) ON DELETE CASCADE,
  CONSTRAINT fk_bant_tag FOREIGN KEY (tag_id) REFERENCES {p}tags(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE {p}organization_tags (
  organization_id BIGINT UNSIGNED NOT NULL, tag_id BIGINT UNSIGNED NOT NULL, PRIMARY KEY (organization_id, tag_id), KEY k_tag (tag_id),
  CONSTRAINT fk_orgt_org FOREIGN KEY (organization_id) REFERENCES {p}organizations(id) ON DELETE CASCADE,
  CONSTRAINT fk_orgt_tag FOREIGN KEY (tag_id) REFERENCES {p}tags(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- Begivenheder, serier, fotograferinger
-- ============================================================

CREATE TABLE {p}event_series (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, uid CHAR(26) NOT NULL, slug VARCHAR(190) NOT NULL,
  name VARCHAR(255) NOT NULL COLLATE utf8mb4_da_0900_ai_ci,
  description_public TEXT NULL, notes_internal TEXT NULL,
  visibility ENUM('ikke_offentlig','godkendte','offentlig') NOT NULL DEFAULT 'ikke_offentlig',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id), UNIQUE KEY uq_uid (uid), UNIQUE KEY uq_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {p}events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, uid CHAR(26) NOT NULL, slug VARCHAR(190) NOT NULL,
  series_id BIGINT UNSIGNED NULL,
  name VARCHAR(255) NOT NULL COLLATE utf8mb4_da_0900_ai_ci,            -- eneste obligatoriske felt
  event_type_id BIGINT UNSIGNED NULL,
  start_year SMALLINT NULL, start_month TINYINT NULL, start_day TINYINT NULL,
  end_year SMALLINT NULL, end_month TINYINT NULL, end_day TINYINT NULL,
  sort_date CHAR(10) NULL,
  location_id BIGINT UNSIGNED NULL, organizer VARCHAR(255) NULL,
  description_public TEXT NULL, description_visible TINYINT(1) NOT NULL DEFAULT 0, notes_internal TEXT NULL,
  image_limit INT UNSIGNED NULL,                                       -- niveau 3 i grænsen
  image_limit_mode ENUM('arv','tal','ubegraenset') NOT NULL DEFAULT 'arv',
  visibility ENUM('ikke_offentlig','godkendte','offentlig') NOT NULL DEFAULT 'ikke_offentlig',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id), UNIQUE KEY uq_uid (uid), UNIQUE KEY uq_slug (slug),
  KEY k_date (sort_date), KEY k_series (series_id), KEY k_location (location_id), KEY k_year (start_year),
  KEY k_type (event_type_id), KEY k_name (name),
  CONSTRAINT fk_ev_series FOREIGN KEY (series_id) REFERENCES {p}event_series(id) ON DELETE SET NULL,
  CONSTRAINT fk_ev_type FOREIGN KEY (event_type_id) REFERENCES {p}event_types(id) ON DELETE SET NULL,
  CONSTRAINT fk_ev_loc FOREIGN KEY (location_id) REFERENCES {p}locations(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Deltagelse pr. begivenhed. image_limit her = niveau 1 i grænsen (person ved begivenheden).
CREATE TABLE {p}event_persons (
  event_id BIGINT UNSIGNED NOT NULL, person_id BIGINT UNSIGNED NOT NULL,
  participation ENUM('individuel','gruppe','relateret') NOT NULL DEFAULT 'individuel',
  image_limit INT UNSIGNED NULL, image_limit_mode ENUM('arv','tal','ubegraenset') NOT NULL DEFAULT 'arv',
  visibility ENUM('ikke_offentlig','godkendte','offentlig') NOT NULL DEFAULT 'ikke_offentlig',
  notes TEXT NULL,
  PRIMARY KEY (event_id, person_id), KEY k_person (person_id),
  CONSTRAINT fk_ep_event FOREIGN KEY (event_id) REFERENCES {p}events(id) ON DELETE CASCADE,
  CONSTRAINT fk_ep_person FOREIGN KEY (person_id) REFERENCES {p}persons(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {p}event_bands (
  event_id BIGINT UNSIGNED NOT NULL, band_id BIGINT UNSIGNED NOT NULL,
  image_limit INT UNSIGNED NULL, image_limit_mode ENUM('arv','tal','ubegraenset') NOT NULL DEFAULT 'arv',
  visibility ENUM('ikke_offentlig','godkendte','offentlig') NOT NULL DEFAULT 'ikke_offentlig',
  PRIMARY KEY (event_id, band_id), KEY k_band (band_id),
  CONSTRAINT fk_eb_event FOREIGN KEY (event_id) REFERENCES {p}events(id) ON DELETE CASCADE,
  CONSTRAINT fk_eb_band FOREIGN KEY (band_id) REFERENCES {p}bands(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {p}event_organizations (
  event_id BIGINT UNSIGNED NOT NULL, organization_id BIGINT UNSIGNED NOT NULL,
  visibility ENUM('ikke_offentlig','godkendte','offentlig') NOT NULL DEFAULT 'ikke_offentlig',
  PRIMARY KEY (event_id, organization_id), KEY k_org (organization_id),
  CONSTRAINT fk_eo_event FOREIGN KEY (event_id) REFERENCES {p}events(id) ON DELETE CASCADE,
  CONSTRAINT fk_eo_org FOREIGN KEY (organization_id) REFERENCES {p}organizations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- En fotografering hører altid til en begivenhed (U3)
CREATE TABLE {p}photoshoots (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, uid CHAR(26) NOT NULL, event_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(255) NOT NULL,
  shoot_type ENUM('portraet','koncert','gruppe','presse','sport','reportage','andet') NULL,
  shoot_year SMALLINT NULL, shoot_month TINYINT NULL, shoot_day TINYINT NULL,
  notes_internal TEXT NULL,
  visibility ENUM('ikke_offentlig','godkendte','offentlig') NOT NULL DEFAULT 'ikke_offentlig',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id), UNIQUE KEY uq_uid (uid), KEY k_event (event_id),
  CONSTRAINT fk_ps_event FOREIGN KEY (event_id) REFERENCES {p}events(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE {p}event_tags (
  event_id BIGINT UNSIGNED NOT NULL, tag_id BIGINT UNSIGNED NOT NULL, PRIMARY KEY (event_id, tag_id), KEY k_tag (tag_id),
  CONSTRAINT fk_evet_eve FOREIGN KEY (event_id) REFERENCES {p}events(id) ON DELETE CASCADE,
  CONSTRAINT fk_evet_tag FOREIGN KEY (tag_id) REFERENCES {p}tags(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE {p}photoshoot_persons (
  photoshoot_id BIGINT UNSIGNED NOT NULL, person_id BIGINT UNSIGNED NOT NULL,
  participation ENUM('individuel','gruppe','relateret') NOT NULL DEFAULT 'individuel',
  PRIMARY KEY (photoshoot_id, person_id), KEY k_person (person_id),
  CONSTRAINT fk_pp_shoot FOREIGN KEY (photoshoot_id) REFERENCES {p}photoshoots(id) ON DELETE CASCADE,
  CONSTRAINT fk_pp_person FOREIGN KEY (person_id) REFERENCES {p}persons(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE {p}photoshoot_bands (
  photoshoot_id BIGINT UNSIGNED NOT NULL, band_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (photoshoot_id, band_id), KEY k_band (band_id),
  CONSTRAINT fk_pb_shoot FOREIGN KEY (photoshoot_id) REFERENCES {p}photoshoots(id) ON DELETE CASCADE,
  CONSTRAINT fk_pb_band FOREIGN KEY (band_id) REFERENCES {p}bands(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE {p}photoshoot_organizations (
  photoshoot_id BIGINT UNSIGNED NOT NULL, organization_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (photoshoot_id, organization_id), KEY k_org (organization_id),
  CONSTRAINT fk_po_shoot FOREIGN KEY (photoshoot_id) REFERENCES {p}photoshoots(id) ON DELETE CASCADE,
  CONSTRAINT fk_po_org FOREIGN KEY (organization_id) REFERENCES {p}organizations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- Arkivlinks (manuelle Jottacloud-links m.m.) – lagres én gang, genbruges
-- ============================================================

CREATE TABLE {p}archive_links (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, uid CHAR(26) NOT NULL,
  title VARCHAR(255) NOT NULL, url VARCHAR(2048) NOT NULL,
  url_hash CHAR(64) NOT NULL,                       -- SHA-256 af normaliseret URL → samme link kun én gang
  provider_id BIGINT UNSIGNED NULL,
  link_type ENUM('album','mappe','begivenhed','billede','galleri','andet') NOT NULL DEFAULT 'album',
  link_year SMALLINT NULL, link_month TINYINT NULL, link_day TINYINT NULL,
  event_id BIGINT UNSIGNED NULL, location_id BIGINT UNSIGNED NULL,
  notes_internal TEXT NULL,
  visibility ENUM('ikke_offentlig','godkendte','offentlig') NOT NULL DEFAULT 'ikke_offentlig',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id), UNIQUE KEY uq_uid (uid), UNIQUE KEY uq_url (url_hash), KEY k_event (event_id),
  CONSTRAINT fk_al_provider FOREIGN KEY (provider_id) REFERENCES {p}archive_providers(id) ON DELETE SET NULL,
  CONSTRAINT fk_al_event FOREIGN KEY (event_id) REFERENCES {p}events(id) ON DELETE SET NULL,
  CONSTRAINT fk_al_loc FOREIGN KEY (location_id) REFERENCES {p}locations(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Polymorf tilknytning i én tabel i stedet for fem (person/band/organisation/begivenhed/fotografering).
-- Integriteten sikres af pluginet; oprydning sker ved permanent sletning af en profil.
CREATE TABLE {p}archive_link_targets (
  archive_link_id BIGINT UNSIGNED NOT NULL,
  target_type ENUM('person','band','organization','event','photoshoot') NOT NULL,
  target_id BIGINT UNSIGNED NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  PRIMARY KEY (archive_link_id, target_type, target_id), KEY k_target (target_type, target_id, sort_order),
  CONSTRAINT fk_alt_link FOREIGN KEY (archive_link_id) REFERENCES {p}archive_links(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- Billeder (uploadet til WordPress) og markeringer
-- ============================================================

CREATE TABLE {p}images (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, uid CHAR(26) NOT NULL,
  attachment_id BIGINT UNSIGNED NOT NULL,            -- wp_posts.ID for vedhæftningen (filen og dens størrelser)
  caption VARCHAR(500) NULL,
  photo_year SMALLINT NULL, photo_month TINYINT NULL, photo_day TINYINT NULL,
  sort_date CHAR(10) NULL,                           -- fotodato, ellers begivenhedens dato ('YYYY-MM-DD', 00 = ukendt)
  location_id BIGINT UNSIGNED NULL,                  -- arves fra begivenheden, kan overstyres
  event_id BIGINT UNSIGNED NULL,                     -- NULL = gruppen "Uden begivenhed"
  photoshoot_id BIGINT UNSIGNED NULL,
  archive_link_id BIGINT UNSIGNED NULL,              -- valgfrit link til originalen i Jottacloud
  notes_internal TEXT NULL,
  visibility ENUM('ikke_offentlig','godkendte','offentlig') NOT NULL DEFAULT 'ikke_offentlig',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id), UNIQUE KEY uq_uid (uid), UNIQUE KEY uq_attachment (attachment_id),
  KEY k_event (event_id, deleted_at), KEY k_date (sort_date), KEY k_location (location_id),
  CONSTRAINT fk_img_loc FOREIGN KEY (location_id) REFERENCES {p}locations(id) ON DELETE SET NULL,
  CONSTRAINT fk_img_event FOREIGN KEY (event_id) REFERENCES {p}events(id) ON DELETE RESTRICT,
  CONSTRAINT fk_img_shoot FOREIGN KEY (photoshoot_id) REFERENCES {p}photoshoots(id) ON DELETE SET NULL,
  CONSTRAINT fk_img_link FOREIGN KEY (archive_link_id) REFERENCES {p}archive_links(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {p}image_persons (
  image_id BIGINT UNSIGNED NOT NULL, person_id BIGINT UNSIGNED NOT NULL, sort_order INT NOT NULL DEFAULT 0,
  PRIMARY KEY (image_id, person_id), KEY k_person (person_id, sort_order),
  CONSTRAINT fk_ip_image FOREIGN KEY (image_id) REFERENCES {p}images(id) ON DELETE CASCADE,
  CONSTRAINT fk_ip_person FOREIGN KEY (person_id) REFERENCES {p}persons(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {p}image_bands (
  image_id BIGINT UNSIGNED NOT NULL, band_id BIGINT UNSIGNED NOT NULL, sort_order INT NOT NULL DEFAULT 0,
  PRIMARY KEY (image_id, band_id), KEY k_band (band_id, sort_order),
  CONSTRAINT fk_ib_image FOREIGN KEY (image_id) REFERENCES {p}images(id) ON DELETE CASCADE,
  CONSTRAINT fk_ib_band FOREIGN KEY (band_id) REFERENCES {p}bands(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {p}image_tags (
  image_id BIGINT UNSIGNED NOT NULL, tag_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (image_id, tag_id), KEY k_tag (tag_id),
  CONSTRAINT fk_it_image FOREIGN KEY (image_id) REFERENCES {p}images(id) ON DELETE CASCADE,
  CONSTRAINT fk_it_tag FOREIGN KEY (tag_id) REFERENCES {p}tags(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Primære referencebilleder (FK tilføjes efter images-tabellen)
ALTER TABLE {p}persons ADD CONSTRAINT fk_person_primary FOREIGN KEY (primary_image_id) REFERENCES {p}images(id) ON DELETE SET NULL;
ALTER TABLE {p}bands   ADD CONSTRAINT fk_band_primary   FOREIGN KEY (primary_image_id) REFERENCES {p}images(id) ON DELETE SET NULL;

-- ============================================================
-- Søgning
-- ============================================================

CREATE TABLE {p}search_index (
  entity_type ENUM('person','band','organization','event','series','archive_link') NOT NULL,
  entity_id BIGINT UNSIGNED NOT NULL,
  name    TEXT NOT NULL,     -- normaliserede navne og varianter ("møller moller moeller")
  aliases TEXT NULL,         -- tidligere navne, kunstnernavne, stavemåder
  context TEXT NULL,         -- bands, klubber, partier, kategorier, tags, steder, årstal
  PRIMARY KEY (entity_type, entity_id),
  FULLTEXT KEY ft_all (name, aliases, context) WITH PARSER ngram
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- Preview-adgang (ud over WordPress-brugere med rollen Preview)
-- ============================================================

CREATE TABLE {p}preview_invitations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, uid CHAR(26) NOT NULL,
  label VARCHAR(190) NOT NULL, email VARCHAR(190) NULL,
  token_hash CHAR(64) NOT NULL,                      -- SHA-256; selve tokenet gemmes aldrig
  max_uses INT UNSIGNED NULL, use_count INT UNSIGNED NOT NULL DEFAULT 0,
  expires_at DATETIME NULL, revoked_at DATETIME NULL, last_used_at DATETIME NULL,
  created_by BIGINT UNSIGNED NULL,                   -- wp_users.ID
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_uid (uid), UNIQUE KEY uq_token (token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {p}preview_sessions (                  -- login for godkendte brugere
  id CHAR(64) NOT NULL,                              -- SHA-256 af cookie-token
  kind ENUM('adgangskode','invitation') NOT NULL,
  invitation_id BIGINT UNSIGNED NULL,
  password_version INT UNSIGNED NULL,                -- ugyldig når den fælles adgangskode skiftes
  expires_at DATETIME NOT NULL, last_seen_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY k_expires (expires_at),
  CONSTRAINT fk_psess_inv FOREIGN KEY (invitation_id) REFERENCES {p}preview_invitations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {p}login_attempts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, key_hash CHAR(64) NOT NULL,
  scope ENUM('wp_login','preview') NOT NULL, success TINYINT(1) NOT NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY k_key (key_hash, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- System
-- ============================================================

CREATE TABLE {p}import_history (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, uid CHAR(26) NOT NULL,
  filename VARCHAR(255) NOT NULL, entity_type VARCHAR(40) NOT NULL,
  rows_total INT UNSIGNED NOT NULL DEFAULT 0, rows_created INT UNSIGNED NOT NULL DEFAULT 0,
  rows_updated INT UNSIGNED NOT NULL DEFAULT 0, rows_skipped INT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('forhaandsvisning','i_gang','faerdig','fejlet','annulleret') NOT NULL,
  column_map JSON NULL, report JSON NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, finished_at DATETIME NULL,
  PRIMARY KEY (id), UNIQUE KEY uq_uid (uid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {p}audit_log (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NULL, action VARCHAR(40) NOT NULL,
  entity_type VARCHAR(40) NULL, entity_uid CHAR(26) NULL,
  summary VARCHAR(500) NOT NULL, diff JSON NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY k_created (created_at), KEY k_entity (entity_type, entity_uid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
