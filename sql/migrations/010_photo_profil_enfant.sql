-- 010 : photo de profil de l'enfant (ajoutée par la crèche ou par le parent), carrée 400 px, rangée dans storage/avatars/<crèche>/.
ALTER TABLE children ADD COLUMN avatar CHAR(32) NULL;
