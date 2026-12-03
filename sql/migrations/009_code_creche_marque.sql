-- 009 : code de crèche (connexion + lien personnalisé) et identité visuelle (logo, couleur) choisie par la direction.
ALTER TABLE creches ADD COLUMN slug VARCHAR(40) NULL, ADD COLUMN logo CHAR(32) NULL, ADD COLUMN brand_color CHAR(7) NULL;
UPDATE creches SET slug=CONCAT('creche', id) WHERE slug IS NULL;
ALTER TABLE creches ADD UNIQUE KEY uq_creche_slug (slug);
