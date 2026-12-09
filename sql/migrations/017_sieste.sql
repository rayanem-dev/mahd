-- Sieste et petit mot du jour, visibles par le parent : nap NULL = pas encore renseigné ; day_note vide = RAS.
ALTER TABLE attendance ADD COLUMN nap TINYINT(1) NULL;
ALTER TABLE attendance ADD COLUMN day_note VARCHAR(255) NULL;
