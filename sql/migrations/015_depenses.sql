-- 015 : dépenses de la crèche (loyer, fournitures…), pièces jointes, dépenses récurrentes. La paie du personnel reste dans staff_payments (regroupée à l'écran).
CREATE TABLE IF NOT EXISTS expense_categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  creche_id INT UNSIGNED NOT NULL,
  name VARCHAR(80) NOT NULL,
  sort INT NOT NULL DEFAULT 0,
  UNIQUE KEY uq_cat (creche_id, name),
  FOREIGN KEY (creche_id) REFERENCES creches(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS expense_recurring (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  creche_id INT UNSIGNED NOT NULL,
  category_id INT UNSIGNED NULL,
  amount DECIMAL(12,2) NOT NULL,
  supplier VARCHAR(150) NULL,
  note VARCHAR(255) NULL,
  method VARCHAR(30) NOT NULL DEFAULT 'cash',
  day_of_month TINYINT UNSIGNED NOT NULL DEFAULT 1,
  start_month CHAR(7) NOT NULL,
  last_period CHAR(7) NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  FOREIGN KEY (creche_id) REFERENCES creches(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS expenses (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  creche_id INT UNSIGNED NOT NULL,
  category_id INT UNSIGNED NULL,
  spent_on DATE NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  supplier VARCHAR(150) NULL,
  note VARCHAR(255) NULL,
  method VARCHAR(30) NOT NULL DEFAULT 'cash',
  attachment CHAR(32) NULL,
  attach_ext CHAR(4) NULL,
  recurring_id INT UNSIGNED NULL,
  rec_period CHAR(7) NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_spent (creche_id, spent_on),
  UNIQUE KEY uq_rec (recurring_id, rec_period),
  FOREIGN KEY (creche_id) REFERENCES creches(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
