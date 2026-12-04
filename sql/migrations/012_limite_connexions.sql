-- 012 : journal des échecs de connexion (délai croissant, sans blocage de compte). Empreintes seulement : ni adresse IP ni identifiant en clair.
CREATE TABLE IF NOT EXISTS login_attempts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  scope VARCHAR(10) NOT NULL,
  ip_hash CHAR(64) NOT NULL,
  ident_hash CHAR(64) NOT NULL,
  at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_pair (scope, ip_hash, ident_hash, at),
  KEY idx_ip (scope, ip_hash, at),
  KEY idx_ident (scope, ident_hash, at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
