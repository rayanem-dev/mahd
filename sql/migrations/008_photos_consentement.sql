-- Galerie photos avec consentement des parents (2026-12-05). Chaque photo est rattachée à un ou plusieurs enfants AYANT un consentement.
-- photo_level : 0 = aucune photo ; 1 = album privé des parents seulement ; 2 = en plus, publication possible sur les médias de la crèche.
ALTER TABLE children ADD COLUMN photo_level TINYINT NOT NULL DEFAULT 0;
CREATE TABLE IF NOT EXISTS photo_consents (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  creche_id INT UNSIGNED NOT NULL,
  child_id INT UNSIGNED NOT NULL,
  level TINYINT NOT NULL,
  given_by VARCHAR(150) NOT NULL,
  recorded_by INT UNSIGNED NULL,
  recorded_by_name VARCHAR(120) NOT NULL DEFAULT '',
  text_version VARCHAR(20) NOT NULL,
  signed_paper TINYINT(1) NOT NULL DEFAULT 0,
  note VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (creche_id, child_id),
  FOREIGN KEY (child_id) REFERENCES children(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS photos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  creche_id INT UNSIGNED NOT NULL,
  file CHAR(32) NOT NULL,
  caption VARCHAR(200) NULL,
  taken_on DATE NOT NULL,
  size INT UNSIGNED NOT NULL DEFAULT 0,
  uploaded_by INT UNSIGNED NULL,
  uploaded_by_name VARCHAR(120) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (creche_id, taken_on),
  FOREIGN KEY (creche_id) REFERENCES creches(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS photo_children (
  photo_id INT UNSIGNED NOT NULL,
  child_id INT UNSIGNED NOT NULL,
  creche_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (photo_id, child_id),
  KEY (creche_id, child_id),
  FOREIGN KEY (photo_id) REFERENCES photos(id) ON DELETE CASCADE,
  FOREIGN KEY (child_id) REFERENCES children(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
