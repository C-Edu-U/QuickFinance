-- Tracks which migrations have run. Every migration file ends by recording
-- itself here, so files imported by hand in phpMyAdmin (production) and
-- files run by database/migrate.php (Docker) leave the same trace.

CREATE TABLE IF NOT EXISTS schema_migrations (
  version    VARCHAR(191) NOT NULL,
  applied_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migrations (version) VALUES ('0001_create_schema_migrations');
