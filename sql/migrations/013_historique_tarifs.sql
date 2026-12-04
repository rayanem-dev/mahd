-- 013 : historique des mensualités (le tableau de bord compare chaque mois à SON objectif, pas aux tarifs d'aujourd'hui).
CREATE TABLE IF NOT EXISTS fee_history (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  creche_id INT UNSIGNED NOT NULL,
  child_id INT UNSIGNED NOT NULL,
  from_period CHAR(7) NOT NULL,
  amount DECIMAL(10,2) NOT NULL,
  changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_child_period (child_id, from_period),
  KEY idx_creche (creche_id, from_period),
  FOREIGN KEY (creche_id) REFERENCES creches(id) ON DELETE CASCADE,
  FOREIGN KEY (child_id) REFERENCES children(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Point de départ : la mensualité actuelle vaut depuis le mois d'inscription.
INSERT IGNORE INTO fee_history (creche_id, child_id, from_period, amount)
  SELECT creche_id, id, DATE_FORMAT(enroll_date, '%Y-%m'), monthly_fee FROM children WHERE monthly_fee > 0;
