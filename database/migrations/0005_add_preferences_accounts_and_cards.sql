-- Display preferences per user, then accounts and cards.

ALTER TABLE users
  ADD COLUMN theme         ENUM('system','light','dark') NOT NULL DEFAULT 'system' AFTER timezone,
  ADD COLUMN number_format ENUM('en','eu','fr')          NOT NULL DEFAULT 'en'     AFTER theme,
  ADD COLUMN date_format   ENUM('dmy','mdy','ymd')       NOT NULL DEFAULT 'dmy'    AFTER number_format,
  ADD COLUMN week_start    TINYINT UNSIGNED              NOT NULL DEFAULT 1        AFTER date_format;

-- Where money lives. Each account holds exactly one currency.
-- Balance = opening_balance + the account's entries (entries arrive in Sprint 3).
CREATE TABLE IF NOT EXISTS accounts (
  id                   INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  user_id              INT UNSIGNED  NOT NULL,
  name                 VARCHAR(60)   NOT NULL,
  kind                 ENUM('bank','cash','exchange','wallet') NOT NULL DEFAULT 'bank',
  currency_code        VARCHAR(10)   NOT NULL,
  opening_balance      DECIMAL(24,8) NOT NULL DEFAULT 0,
  opening_date         DATE          NOT NULL,
  last4                CHAR(4)       NULL,
  include_in_net_worth TINYINT(1)    NOT NULL DEFAULT 1,
  position             SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  archived_at          DATETIME      NULL,
  created_at           DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at           DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY accounts_user_name_unique (user_id, name),
  KEY accounts_user_archived_idx (user_id, archived_at),
  KEY accounts_currency_fk (currency_code),
  CONSTRAINT accounts_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT accounts_currency_fk FOREIGN KEY (currency_code) REFERENCES currencies (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cards, each tied to the account it draws from (and so to its currency).
-- The app refuses to delete an account that still has cards.
CREATE TABLE IF NOT EXISTS cards (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED NOT NULL,
  account_id  INT UNSIGNED NOT NULL,
  name        VARCHAR(60)  NOT NULL,
  kind        ENUM('debit','credit','prepaid') NOT NULL DEFAULT 'debit',
  last4       CHAR(4)      NULL,
  archived_at DATETIME     NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY cards_user_name_unique (user_id, name),
  KEY cards_account_fk (account_id),
  CONSTRAINT cards_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT cards_account_fk FOREIGN KEY (account_id) REFERENCES accounts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migrations (version) VALUES ('0005_add_preferences_accounts_and_cards');
