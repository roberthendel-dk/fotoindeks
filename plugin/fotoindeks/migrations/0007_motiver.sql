-- 1.6.0: Motiver (genrefotos, steder, natur, stemning …) og billeder markeret med motiver.
CREATE TABLE {p}motifs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, uid CHAR(26) NOT NULL, slug VARCHAR(190) NOT NULL,
  name VARCHAR(255) NOT NULL COLLATE utf8mb4_da_0900_ai_ci,
  sort_name VARCHAR(255) NOT NULL COLLATE utf8mb4_da_0900_ai_ci,
  sort_letter CHAR(1) NOT NULL DEFAULT '#',
  motif_type VARCHAR(20) NOT NULL DEFAULT 'genre',
  place VARCHAR(190) NULL,
  description_public TEXT NULL, description_visible TINYINT(1) NOT NULL DEFAULT 0, notes_internal TEXT NULL,
  primary_image_id BIGINT UNSIGNED NULL,
  visibility ENUM('ikke_offentlig','godkendte','offentlig') NOT NULL DEFAULT 'godkendte',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id), UNIQUE KEY uq_uid (uid), UNIQUE KEY uq_slug (slug), KEY k_sort (sort_name), KEY k_type (motif_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {p}motif_aliases (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, motif_id BIGINT UNSIGNED NOT NULL, alias VARCHAR(255) NOT NULL COLLATE utf8mb4_da_0900_ai_ci,
  PRIMARY KEY (id), KEY k_motif (motif_id),
  CONSTRAINT fk_mal_motif FOREIGN KEY (motif_id) REFERENCES {p}motifs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {p}motif_tags (
  motif_id BIGINT UNSIGNED NOT NULL, tag_id BIGINT UNSIGNED NOT NULL, PRIMARY KEY (motif_id, tag_id), KEY k_tag (tag_id),
  CONSTRAINT fk_mt_motif FOREIGN KEY (motif_id) REFERENCES {p}motifs(id) ON DELETE CASCADE,
  CONSTRAINT fk_mt_tag FOREIGN KEY (tag_id) REFERENCES {p}tags(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {p}image_motifs (
  image_id BIGINT UNSIGNED NOT NULL, motif_id BIGINT UNSIGNED NOT NULL, sort_order INT NOT NULL DEFAULT 0,
  PRIMARY KEY (image_id, motif_id), KEY k_motif (motif_id, sort_order),
  CONSTRAINT fk_im_image FOREIGN KEY (image_id) REFERENCES {p}images(id) ON DELETE CASCADE,
  CONSTRAINT fk_im_motif FOREIGN KEY (motif_id) REFERENCES {p}motifs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE {p}search_index MODIFY entity_type ENUM('person','band','organization','event','series','archive_link','motif') NOT NULL;
ALTER TABLE {p}archive_link_targets MODIFY target_type ENUM('person','band','organization','event','photoshoot','motif') NOT NULL;
