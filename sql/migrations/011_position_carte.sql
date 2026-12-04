-- 011 : position de la crèche sur la carte (lien Google Maps ou coordonnées), choisie par la direction.
ALTER TABLE creches ADD COLUMN map_url VARCHAR(500) NULL;
