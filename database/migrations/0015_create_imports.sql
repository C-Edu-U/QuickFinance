-- CSV imports. A file is read once, on upload, and kept here while the user
-- maps its columns and reviews it; it is imported in small batches (the host
-- limits the time of each request) and the cells are dropped once it is done.
--   data       the file's cells as JSON (a list of rows, each a list of cells)
--   settings   the mapping: which column is what, formats, names → ids (JSON)
--   queue      row numbers to import, fixed when the import starts (JSON)
--   next_row   position in the queue: batches claim their rows by moving it
--   report     rows that could not be imported, with the reason (JSON)
-- Every movement it creates remembers the import, so it can be undone; the
-- movements stay if the import's record is deleted.

CREATE TABLE IF NOT EXISTS imports (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED NOT NULL,
  filename    VARCHAR(255) NOT NULL,
  status      ENUM('draft','running','done','undone') NOT NULL DEFAULT 'draft',
  row_count   INT UNSIGNED NOT NULL DEFAULT 0,
  data        LONGTEXT     NULL,
  settings    TEXT         NULL,
  queue       MEDIUMTEXT   NULL,
  next_row    INT UNSIGNED NOT NULL DEFAULT 0,
  imported    INT UNSIGNED NOT NULL DEFAULT 0,
  skipped     INT UNSIGNED NOT NULL DEFAULT 0,
  failed      INT UNSIGNED NOT NULL DEFAULT 0,
  report      MEDIUMTEXT   NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  finished_at DATETIME     NULL,
  undone_at   DATETIME     NULL,
  PRIMARY KEY (id),
  KEY imports_user_idx (user_id, id),
  CONSTRAINT imports_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE operations
  ADD COLUMN import_id INT UNSIGNED NULL AFTER exclude_from_stats,
  ADD KEY operations_import_idx (import_id),
  ADD CONSTRAINT operations_import_fk FOREIGN KEY (import_id) REFERENCES imports (id) ON DELETE SET NULL;

INSERT IGNORE INTO schema_migrations (version) VALUES ('0015_create_imports');
