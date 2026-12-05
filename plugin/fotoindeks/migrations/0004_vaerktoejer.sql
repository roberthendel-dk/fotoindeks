-- Fotoindeks – migration 0004: værktøjer (fase 6).
-- Gemte visninger til oversigterne (sortering, gruppering og filtre gemt med navn).
CREATE TABLE {p}saved_views (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, uid CHAR(26) NOT NULL,
  name VARCHAR(190) NOT NULL, view_type VARCHAR(40) NOT NULL,
  query_string TEXT NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_uid (uid), KEY k_type (view_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Sammenlægning: hvilken post en sammenlagt (slettet) post blev lagt ind i.
ALTER TABLE {p}persons ADD COLUMN merged_into BIGINT UNSIGNED NULL;
ALTER TABLE {p}bands ADD COLUMN merged_into BIGINT UNSIGNED NULL;
CREATE INDEX k_created ON {p}images (created_at);
