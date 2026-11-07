-- The ledger. An operation is one thing the user did (a purchase, a salary,
-- a conversion); its entries are the account lines it moved. Every entry is
-- in its account's own currency, signed: money out is negative.
--   expense, income                    1 entry
--   transfer, conversion, trade        2 entries (out of the source, into the
--                                      destination) + 1 optional fee entry
-- An account's balance is its opening balance plus the sum of its entries,
-- so paired movements always balance by construction.
-- Foreign keys use CASCADE / SET NULL only so deleting a user cleans up in
-- any order; the app itself refuses to delete accounts, categories or cards
-- that movements still use.

CREATE TABLE IF NOT EXISTS operations (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id            INT UNSIGNED NOT NULL,
  type               ENUM('expense','income','transfer','conversion','trade') NOT NULL,
  occurred_on        DATE         NOT NULL,
  description        VARCHAR(140) NOT NULL DEFAULT '',
  merchant           VARCHAR(80)  NOT NULL DEFAULT '',
  note               TEXT         NULL,
  adjustment         ENUM('fee','cashback','interest','charge','refund','rounding') NULL,
  card_id            INT UNSIGNED NULL,
  exclude_from_stats TINYINT(1)   NOT NULL DEFAULT 0,
  created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY operations_user_date_idx (user_id, occurred_on, id),
  KEY operations_card_fk (card_id),
  CONSTRAINT operations_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT operations_card_fk FOREIGN KEY (card_id) REFERENCES cards (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS entries (
  id            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  user_id       INT UNSIGNED  NOT NULL,
  operation_id  INT UNSIGNED  NOT NULL,
  account_id    INT UNSIGNED  NOT NULL,
  currency_code VARCHAR(10)   NOT NULL,
  amount        DECIMAL(24,8) NOT NULL,
  category_id   INT UNSIGNED  NULL,
  role          ENUM('main','counter','fee') NOT NULL DEFAULT 'main',
  PRIMARY KEY (id),
  KEY entries_operation_fk (operation_id),
  KEY entries_user_account_idx (user_id, account_id),
  KEY entries_user_category_idx (user_id, category_id),
  KEY entries_account_fk (account_id),
  KEY entries_category_fk (category_id),
  KEY entries_currency_fk (currency_code),
  CONSTRAINT entries_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT entries_operation_fk FOREIGN KEY (operation_id) REFERENCES operations (id) ON DELETE CASCADE,
  CONSTRAINT entries_account_fk FOREIGN KEY (account_id) REFERENCES accounts (id) ON DELETE CASCADE,
  CONSTRAINT entries_category_fk FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE SET NULL,
  CONSTRAINT entries_currency_fk FOREIGN KEY (currency_code) REFERENCES currencies (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Free-form labels for one-off slices (a trip, a project), per user.
CREATE TABLE IF NOT EXISTS tags (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED NOT NULL,
  name       VARCHAR(40)  NOT NULL,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY tags_user_name_unique (user_id, name),
  CONSTRAINT tags_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS operation_tags (
  operation_id INT UNSIGNED NOT NULL,
  tag_id       INT UNSIGNED NOT NULL,
  PRIMARY KEY (operation_id, tag_id),
  KEY operation_tags_tag_fk (tag_id),
  CONSTRAINT operation_tags_operation_fk FOREIGN KEY (operation_id) REFERENCES operations (id) ON DELETE CASCADE,
  CONSTRAINT operation_tags_tag_fk FOREIGN KEY (tag_id) REFERENCES tags (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migrations (version) VALUES ('0006_create_ledger');
