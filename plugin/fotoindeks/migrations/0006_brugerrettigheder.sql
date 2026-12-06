-- 1.5.0: Login-link pr. bruger (uden kode). Rollen Fotoindeks-medarbejder oprettes i koden.
ALTER TABLE {p}email_logins ADD COLUMN user_id BIGINT UNSIGNED NULL;
ALTER TABLE {p}email_logins MODIFY group_id BIGINT UNSIGNED NULL;
