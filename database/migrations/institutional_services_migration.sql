CREATE TABLE IF NOT EXISTS service_fiche (
  id_fiche INT UNSIGNED NOT NULL AUTO_INCREMENT,
  service_slug VARCHAR(80) NOT NULL,
  titre VARCHAR(180) NOT NULL,
  detail VARCHAR(180) NOT NULL DEFAULT '',
  complement VARCHAR(500) NOT NULL DEFAULT '',
  nature VARCHAR(80) NOT NULL DEFAULT '',
  statut VARCHAR(40) NOT NULL DEFAULT '',
  created_by VARCHAR(160) NOT NULL DEFAULT '',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_fiche),
  KEY idx_service_fiche_slug (service_slug, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
