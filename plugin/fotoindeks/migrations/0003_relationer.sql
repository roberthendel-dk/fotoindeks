-- Fotoindeks – migration 0003: relationer (fase 3).
-- Bogstav til A–Å på bands og organisationer, og første/seneste fotografering på bands (til sortering).
ALTER TABLE {p}bands ADD COLUMN sort_letter VARCHAR(2) NOT NULL DEFAULT '#';
ALTER TABLE {p}bands ADD COLUMN first_photo_date CHAR(10) NULL;
ALTER TABLE {p}bands ADD COLUMN last_photo_date CHAR(10) NULL;
ALTER TABLE {p}bands ADD COLUMN pub_first_photo_date CHAR(10) NULL;
ALTER TABLE {p}bands ADD COLUMN pub_last_photo_date CHAR(10) NULL;
ALTER TABLE {p}bands ADD COLUMN gk_first_photo_date CHAR(10) NULL;
ALTER TABLE {p}bands ADD COLUMN gk_last_photo_date CHAR(10) NULL;
CREATE INDEX k_letter ON {p}bands (sort_letter, sort_name);
ALTER TABLE {p}organizations ADD COLUMN sort_letter VARCHAR(2) NOT NULL DEFAULT '#';
CREATE INDEX k_letter ON {p}organizations (sort_letter, sort_name);
-- Synlighed på fotograferingers deltagere (alle relationer har synlighed, jf. datamodellen).
ALTER TABLE {p}photoshoot_persons ADD COLUMN visibility ENUM('ikke_offentlig','godkendte','offentlig') NOT NULL DEFAULT 'ikke_offentlig';
ALTER TABLE {p}photoshoot_bands ADD COLUMN visibility ENUM('ikke_offentlig','godkendte','offentlig') NOT NULL DEFAULT 'ikke_offentlig';
ALTER TABLE {p}photoshoot_organizations ADD COLUMN visibility ENUM('ikke_offentlig','godkendte','offentlig') NOT NULL DEFAULT 'ikke_offentlig';
CREATE INDEX k_sort ON {p}event_series (name);
