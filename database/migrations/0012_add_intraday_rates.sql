-- A user can ask for a currency's rate to be refreshed during the day
-- (every few hours) instead of once a day. rate_fetches.succeeded now also
-- uses 2 = "the source has no rates for that day" (before its history
-- starts), which is never retried.

ALTER TABLE user_currencies
  ADD COLUMN intraday TINYINT(1) NOT NULL DEFAULT 0 AFTER position;

INSERT IGNORE INTO schema_migrations (version) VALUES ('0012_add_intraday_rates');
