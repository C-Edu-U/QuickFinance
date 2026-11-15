-- Credit cards and credit lines as accounts of their own: the balance is what
-- is owed (negative), purchases make it more negative, and paying the card is
-- a transfer from a bank account.

ALTER TABLE accounts
  MODIFY COLUMN kind ENUM('bank','cash','exchange','wallet','credit') NOT NULL DEFAULT 'bank';

INSERT IGNORE INTO schema_migrations (version) VALUES ('0011_add_credit_account_kind');
