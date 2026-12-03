-- Journal d'activité (par crèche, conservation illimitée) et historique des rapports envoyés.
CREATE TABLE activity_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  creche_id INT UNSIGNED NOT NULL,
  at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  user_id INT UNSIGNED NULL,
  user_name VARCHAR(120) NOT NULL DEFAULT '',
  role VARCHAR(20) NOT NULL DEFAULT '',
  support TINYINT(1) NOT NULL DEFAULT 0,
  action VARCHAR(40) NOT NULL,
  entity VARCHAR(20) NOT NULL DEFAULT '',
  entity_id INT UNSIGNED NULL,
  label VARCHAR(200) NOT NULL DEFAULT '',
  detail VARCHAR(600) NOT NULL DEFAULT '',
  KEY idx_at (creche_id, at),
  KEY idx_user (creche_id, user_id, at),
  KEY idx_action (creche_id, action, at),
  FOREIGN KEY (creche_id) REFERENCES creches(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE report_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  creche_id INT UNSIGNED NOT NULL,
  kind VARCHAR(10) NOT NULL,
  day DATE NOT NULL,
  sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  recipients VARCHAR(600) NOT NULL DEFAULT '',
  ok TINYINT(1) NOT NULL DEFAULT 0,
  note VARCHAR(300) NOT NULL DEFAULT '',
  KEY idx_rl (creche_id, kind, day),
  FOREIGN KEY (creche_id) REFERENCES creches(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
