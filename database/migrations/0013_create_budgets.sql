-- Monthly budgets: one spending limit per expense category.
--   amount, currency_code  the limit, in the user's base currency when it was
--                          saved (converted again if the base changes)
--   rollover               what is left at the end of a month is added to
--                          the next month's limit
--   starts_on              first day of the first month the budget applies to
-- Deleting the category or the user deletes the budget.

CREATE TABLE IF NOT EXISTS budgets (
  id            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  user_id       INT UNSIGNED  NOT NULL,
  category_id   INT UNSIGNED  NOT NULL,
  amount        DECIMAL(24,8) NOT NULL,
  currency_code VARCHAR(10)   NOT NULL,
  rollover      TINYINT(1)    NOT NULL DEFAULT 0,
  starts_on     DATE          NOT NULL,
  created_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY budgets_user_category_unique (user_id, category_id),
  KEY budgets_category_fk (category_id),
  KEY budgets_currency_fk (currency_code),
  CONSTRAINT budgets_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT budgets_category_fk FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE CASCADE,
  CONSTRAINT budgets_currency_fk FOREIGN KEY (currency_code) REFERENCES currencies (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migrations (version) VALUES ('0013_create_budgets');
