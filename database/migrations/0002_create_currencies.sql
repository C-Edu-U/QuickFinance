-- Currencies are shared reference data: one list for every user.
-- decimals = minor units shown and stored for that currency (COP 0, BTC 8).

CREATE TABLE IF NOT EXISTS currencies (
  code       VARCHAR(10)  NOT NULL,
  name       VARCHAR(60)  NOT NULL,
  symbol     VARCHAR(8)   NOT NULL,
  type       ENUM('fiat','stable','crypto') NOT NULL DEFAULT 'fiat',
  decimals   TINYINT UNSIGNED NOT NULL DEFAULT 2,
  flag       VARCHAR(16)  NOT NULL DEFAULT '',
  position   SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  is_active  TINYINT(1)   NOT NULL DEFAULT 1,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO currencies (code, name, symbol, type, decimals, flag, position) VALUES
  ('USD',  'US Dollar',        '$',  'fiat',   2, '🇺🇸', 1),
  ('EUR',  'Euro',             '€',  'fiat',   2, '🇪🇺', 2),
  ('COP',  'Colombian Peso',   '$',  'fiat',   0, '🇨🇴', 3),
  ('MXN',  'Mexican Peso',     '$',  'fiat',   2, '🇲🇽', 4),
  ('BRL',  'Brazilian Real',   'R$', 'fiat',   2, '🇧🇷', 5),
  ('ARS',  'Argentine Peso',   '$',  'fiat',   2, '🇦🇷', 6),
  ('GBP',  'Pound Sterling',   '£',  'fiat',   2, '🇬🇧', 7),
  ('THB',  'Thai Baht',        '฿',  'fiat',   2, '🇹🇭', 8),
  ('USDT', 'Tether',           '₮',  'stable', 2, '🪙', 9),
  ('USDC', 'USD Coin',         '$',  'stable', 2, '🪙', 10),
  ('BTC',  'Bitcoin',          '₿',  'crypto', 8, '🪙', 11),
  ('ETH',  'Ethereum',         'Ξ',  'crypto', 6, '🪙', 12);

INSERT IGNORE INTO schema_migrations (version) VALUES ('0002_create_currencies');
