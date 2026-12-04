-- 014 : personnes = fiche personnel + accès, droits par case à cocher, fonctions personnalisables.
ALTER TABLE users ADD COLUMN perms VARCHAR(255) NULL, ADD COLUMN staff_id INT UNSIGNED NULL, ADD COLUMN function_id INT UNSIGNED NULL, ADD COLUMN contact_email VARCHAR(150) NULL;
ALTER TABLE users ADD UNIQUE KEY uq_user_staff (staff_id);
CREATE TABLE IF NOT EXISTS staff_functions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  creche_id INT UNSIGNED NOT NULL,
  name VARCHAR(80) NOT NULL,
  perms VARCHAR(255) NOT NULL DEFAULT '',
  educator TINYINT(1) NOT NULL DEFAULT 0,
  sort INT NOT NULL DEFAULT 0,
  UNIQUE KEY uq_fn (creche_id, name),
  FOREIGN KEY (creche_id) REFERENCES creches(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Relie les comptes « employé » existants à une fiche du même nom (même crèche), quand elle est sans compte.
UPDATE users u JOIN staff s ON s.creche_id = u.creche_id AND LOWER(TRIM(s.full_name)) = LOWER(TRIM(u.name))
  SET u.staff_id = s.id WHERE u.role = 'staff' AND u.staff_id IS NULL
  AND (SELECT COUNT(*) FROM staff s2 WHERE s2.creche_id = u.creche_id AND LOWER(TRIM(s2.full_name)) = LOWER(TRIM(u.name))) = 1
  AND NOT EXISTS (SELECT 1 FROM (SELECT staff_id FROM users WHERE staff_id IS NOT NULL) x WHERE x.staff_id = s.id);
UPDATE users SET contact_email = email WHERE contact_email IS NULL AND email LIKE '%@%';
