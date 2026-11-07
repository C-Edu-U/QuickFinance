-- Per-user data. Every table here carries user_id and is deleted with its user.

-- Currencies each user works with, in their preferred order.
CREATE TABLE IF NOT EXISTS user_currencies (
  user_id       INT UNSIGNED NOT NULL,
  currency_code VARCHAR(10)  NOT NULL,
  position      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, currency_code),
  KEY user_currencies_currency_fk (currency_code),
  CONSTRAINT user_currencies_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT user_currencies_currency_fk FOREIGN KEY (currency_code) REFERENCES currencies (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Expense and income categories. Archived instead of deleted once in use.
CREATE TABLE IF NOT EXISTS categories (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED NOT NULL,
  kind        ENUM('expense','income') NOT NULL,
  name        VARCHAR(60)  NOT NULL,
  icon        VARCHAR(40)  NOT NULL DEFAULT 'bi-tag-fill',
  color       CHAR(7)      NOT NULL DEFAULT '#94a3b8',
  group_name  VARCHAR(40)  NOT NULL DEFAULT '',
  position    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  archived_at DATETIME     NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY categories_user_kind_name_unique (user_id, kind, name),
  KEY categories_user_kind_position_idx (user_id, kind, position),
  CONSTRAINT categories_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migrations (version) VALUES ('0004_create_user_currencies_and_categories');
