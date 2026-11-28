-- 002 : priorité 2 (capacité, ratio, menu, vaccins, documents, file d'envoi des messages)
ALTER TABLE staff ADD COLUMN is_educator TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE children ADD COLUMN transport_info VARCHAR(255) NULL;
ALTER TABLE children ADD COLUMN activities VARCHAR(255) NULL;
ALTER TABLE messages ADD COLUMN status ENUM('sent','pending') NOT NULL DEFAULT 'sent';
ALTER TABLE messages ADD COLUMN sent_at DATETIME NULL;
ALTER TABLE messages ADD COLUMN dedupe VARCHAR(80) NULL;
UPDATE messages SET sent_at = created_at;
ALTER TABLE messages ADD UNIQUE KEY uq_msg_dedupe (creche_id, dedupe);
CREATE TABLE section_capacity (
  creche_id INT UNSIGNED NOT NULL,
  name VARCHAR(60) NOT NULL,
  capacity INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (creche_id, name),
  FOREIGN KEY (creche_id) REFERENCES creches(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE menus (
  creche_id INT UNSIGNED NOT NULL,
  day DATE NOT NULL,
  lunch VARCHAR(255) NULL,
  snack VARCHAR(255) NULL,
  notes VARCHAR(255) NULL,
  PRIMARY KEY (creche_id, day),
  FOREIGN KEY (creche_id) REFERENCES creches(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE vaccinations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  creche_id INT UNSIGNED NOT NULL,
  child_id INT UNSIGNED NOT NULL,
  name VARCHAR(100) NOT NULL,
  due_on DATE NULL,
  done_on DATE NULL,
  notes VARCHAR(255) NULL,
  KEY idx_vac_due (creche_id, done_on, due_on),
  FOREIGN KEY (creche_id) REFERENCES creches(id) ON DELETE CASCADE,
  FOREIGN KEY (child_id) REFERENCES children(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE child_documents (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  creche_id INT UNSIGNED NOT NULL,
  child_id INT UNSIGNED NOT NULL,
  doc_type VARCHAR(40) NOT NULL DEFAULT 'other',
  original_name VARCHAR(200) NOT NULL,
  stored_name VARCHAR(80) NOT NULL,
  mime VARCHAR(60) NOT NULL,
  size INT UNSIGNED NOT NULL,
  uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (creche_id) REFERENCES creches(id) ON DELETE CASCADE,
  FOREIGN KEY (child_id) REFERENCES children(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
