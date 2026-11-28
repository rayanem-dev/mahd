-- 001 : priorité 1 (statuts de présence, liste d'attente, année scolaire, types de paiement, salaires, cartes personnel)
ALTER TABLE children MODIFY status ENUM('active','waiting','left') NOT NULL DEFAULT 'active';
ALTER TABLE children ADD COLUMN school_year CHAR(7) NULL AFTER section;
ALTER TABLE children ADD COLUMN registration_fee DECIMAL(10,2) NOT NULL DEFAULT 0;
ALTER TABLE children ADD COLUMN transport_fee DECIMAL(10,2) NOT NULL DEFAULT 0;
ALTER TABLE children ADD COLUMN medical_notes VARCHAR(255) NULL;
ALTER TABLE children ADD COLUMN leave_reason VARCHAR(255) NULL;
UPDATE children SET school_year = CASE WHEN MONTH(enroll_date) >= 8 THEN CONCAT(YEAR(enroll_date), '-', RIGHT(YEAR(enroll_date) + 1, 2)) ELSE CONCAT(YEAR(enroll_date) - 1, '-', RIGHT(YEAR(enroll_date), 2)) END WHERE school_year IS NULL;
ALTER TABLE attendance ADD COLUMN status ENUM('present','sick','excused') NOT NULL DEFAULT 'present';
ALTER TABLE payments ADD COLUMN kind ENUM('monthly','registration','transport') NOT NULL DEFAULT 'monthly';
ALTER TABLE staff ADD COLUMN code VARCHAR(20) NULL;
UPDATE staff SET code = UPPER(SUBSTRING(MD5(CONCAT(id, RAND())), 1, 10)) WHERE code IS NULL;
ALTER TABLE staff ADD UNIQUE KEY uq_staff_code (code);
CREATE TABLE authorized_pickups (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  creche_id INT UNSIGNED NOT NULL,
  child_id INT UNSIGNED NOT NULL,
  full_name VARCHAR(150) NOT NULL,
  relation VARCHAR(40) NULL,
  phone VARCHAR(30) NULL,
  FOREIGN KEY (creche_id) REFERENCES creches(id) ON DELETE CASCADE,
  FOREIGN KEY (child_id) REFERENCES children(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE staff_attendance (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  creche_id INT UNSIGNED NOT NULL,
  staff_id INT UNSIGNED NOT NULL,
  day DATE NOT NULL,
  check_in TIME NULL,
  check_out TIME NULL,
  UNIQUE KEY uq_staff_day (staff_id, day),
  FOREIGN KEY (creche_id) REFERENCES creches(id) ON DELETE CASCADE,
  FOREIGN KEY (staff_id) REFERENCES staff(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE staff_payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  creche_id INT UNSIGNED NOT NULL,
  staff_id INT UNSIGNED NOT NULL,
  period CHAR(7) NOT NULL,
  amount DECIMAL(10,2) NOT NULL,
  paid_at DATE NOT NULL,
  method VARCHAR(30) NOT NULL DEFAULT 'cash',
  note VARCHAR(255) NULL,
  KEY idx_sp (creche_id, period),
  FOREIGN KEY (creche_id) REFERENCES creches(id) ON DELETE CASCADE,
  FOREIGN KEY (staff_id) REFERENCES staff(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE payment_promises (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  creche_id INT UNSIGNED NOT NULL,
  child_id INT UNSIGNED NOT NULL,
  kind ENUM('monthly','registration','transport') NOT NULL DEFAULT 'monthly',
  period CHAR(7) NOT NULL,
  promised_date DATE NOT NULL,
  UNIQUE KEY uq_promise (child_id, kind, period),
  FOREIGN KEY (creche_id) REFERENCES creches(id) ON DELETE CASCADE,
  FOREIGN KEY (child_id) REFERENCES children(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
