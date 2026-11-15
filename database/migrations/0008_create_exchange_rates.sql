-- Exchange rates. per_usd = how many units of the currency one US dollar
-- buys on that day (USD itself is always 1). Converting an amount from A
-- to B on a date: amount / per_usd(A) * per_usd(B).
--
-- exchange_rates is shared by every user (market data, fetched on demand:
-- the host has no cron). user_rates lets one user override a rate for a
-- day without affecting anyone else. rate_fetches remembers attempts so a
-- failing source is not hammered on every page load.

CREATE TABLE IF NOT EXISTS exchange_rates (
  currency_code VARCHAR(10)   NOT NULL,
  rate_date     DATE          NOT NULL,
  per_usd       DECIMAL(38,18) NOT NULL,
  source        VARCHAR(20)   NOT NULL DEFAULT 'api',
  fetched_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (currency_code, rate_date),
  KEY exchange_rates_date_idx (rate_date),
  CONSTRAINT exchange_rates_currency_fk FOREIGN KEY (currency_code) REFERENCES currencies (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_rates (
  user_id       INT UNSIGNED   NOT NULL,
  currency_code VARCHAR(10)    NOT NULL,
  rate_date     DATE           NOT NULL,
  per_usd       DECIMAL(38,18) NOT NULL,
  created_at    DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, currency_code, rate_date),
  KEY user_rates_currency_fk (currency_code),
  CONSTRAINT user_rates_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT user_rates_currency_fk FOREIGN KEY (currency_code) REFERENCES currencies (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rate_fetches (
  rate_date    DATE       NOT NULL,
  attempted_at DATETIME   NOT NULL,
  succeeded    TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (rate_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migrations (version) VALUES ('0008_create_exchange_rates');
