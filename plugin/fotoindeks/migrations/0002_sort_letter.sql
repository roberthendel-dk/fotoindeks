-- Fotoindeks – migration 0002: bogstav til A–Å-navigationen, så lister kan filtreres og sidevises i databasen.
ALTER TABLE {p}persons ADD COLUMN sort_letter VARCHAR(2) NOT NULL DEFAULT '#';
CREATE INDEX k_letter ON {p}persons (sort_letter, sort_name);
