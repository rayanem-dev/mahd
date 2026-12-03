-- 007 : portail parents (accès en lecture seule : présence, paiements/reçus, messages). Un compte par parent, invitation par lien à usage unique.
CREATE TABLE IF NOT EXISTS portal_accounts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  creche_id INT UNSIGNED NOT NULL,
  parent_id INT UNSIGNED NOT NULL,
  password_hash VARCHAR(255) NULL,
  invite_hash CHAR(64) NULL,
  invite_expires DATETIME NULL,
  phone_key VARCHAR(12) NULL,
  email_key VARCHAR(150) NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  last_login DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_portal_parent (parent_id),
  KEY idx_portal_invite (invite_hash),
  KEY idx_portal_phone (phone_key),
  KEY idx_portal_email (email_key),
  FOREIGN KEY (creche_id) REFERENCES creches(id) ON DELETE CASCADE,
  FOREIGN KEY (parent_id) REFERENCES parents(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
