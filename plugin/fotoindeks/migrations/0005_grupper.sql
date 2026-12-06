-- Adgangsgrupper ("Kollegaer", "Redaktion" …): ser det offentlige plus det, der er delt med gruppen.
CREATE TABLE {p}access_groups (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, uid CHAR(26) NOT NULL,
  name VARCHAR(190) NOT NULL, description TEXT NULL,
  password_hash VARCHAR(255) NULL,                   -- gruppens fælles kode (hash); NULL = ingen kode
  password_version INT UNSIGNED NOT NULL DEFAULT 0,  -- tælles op ved ny kode, så gamle sessioner lukkes
  email_domains TEXT NULL,                           -- fx "sn.dk, jp.dk": login-link til mails med disse domæner
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id), UNIQUE KEY uq_uid (uid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Hvad der er delt med en gruppe. Låser kun "Kun godkendte" op – aldrig "Ikke-offentlig".
CREATE TABLE {p}access_grants (
  group_id BIGINT UNSIGNED NOT NULL,
  target_type VARCHAR(20) NOT NULL,                  -- person, band, organization, event, archive_link
  target_id BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (group_id, target_type, target_id), KEY k_target (target_type, target_id),
  CONSTRAINT fk_grant_group FOREIGN KEY (group_id) REFERENCES {p}access_groups(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Engangslinks til login med en mailadresse fra et godkendt domæne.
CREATE TABLE {p}email_logins (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  token_hash CHAR(64) NOT NULL, email VARCHAR(190) NOT NULL,
  group_id BIGINT UNSIGNED NOT NULL,
  expires_at DATETIME NOT NULL, used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_token (token_hash), KEY k_expires (expires_at),
  CONSTRAINT fk_elogin_group FOREIGN KEY (group_id) REFERENCES {p}access_groups(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE {p}preview_invitations ADD COLUMN group_id BIGINT UNSIGNED NULL;
ALTER TABLE {p}preview_sessions ADD COLUMN group_id BIGINT UNSIGNED NULL;
ALTER TABLE {p}preview_sessions MODIFY kind VARCHAR(20) NOT NULL;
