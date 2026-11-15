-- Named sets of transaction filters ("Nomad spending", "All crypto").
-- query is the canonical filter query string built by TransactionFilters.

CREATE TABLE IF NOT EXISTS saved_views (
  id         INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED  NOT NULL,
  name       VARCHAR(60)   NOT NULL,
  query      VARCHAR(2000) NOT NULL,
  created_at DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY saved_views_user_name_unique (user_id, name),
  CONSTRAINT saved_views_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migrations (version) VALUES ('0007_create_saved_views');
