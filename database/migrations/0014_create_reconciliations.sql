-- Reconciliation: the balance an account really had on a day (from the bank
-- app, the wallet, the cash in hand), next to what the ledger recorded.
--   actual        the balance the user saw, in the account's currency
--   recorded      the ledger's balance for that day when it was checked
--                 (kept as history; the current difference is recomputed)
--   operation_id  the balance adjustment that closed the difference, if any
-- Deleting the account or the user deletes its checks; deleting the
-- adjustment movement only unlinks it.

CREATE TABLE IF NOT EXISTS reconciliations (
  id           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  user_id      INT UNSIGNED  NOT NULL,
  account_id   INT UNSIGNED  NOT NULL,
  checked_on   DATE          NOT NULL,
  actual       DECIMAL(24,8) NOT NULL,
  recorded     DECIMAL(24,8) NOT NULL,
  operation_id INT UNSIGNED  NULL,
  created_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY reconciliations_user_account_idx (user_id, account_id, checked_on, id),
  KEY reconciliations_account_fk (account_id),
  KEY reconciliations_operation_fk (operation_id),
  CONSTRAINT reconciliations_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT reconciliations_account_fk FOREIGN KEY (account_id) REFERENCES accounts (id) ON DELETE CASCADE,
  CONSTRAINT reconciliations_operation_fk FOREIGN KEY (operation_id) REFERENCES operations (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migrations (version) VALUES ('0014_create_reconciliations');
