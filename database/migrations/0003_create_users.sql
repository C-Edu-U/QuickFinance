-- Users, "remember me" tokens and failed-login log.
-- Accounts are created by the admin (bin/users.php); there is no signup.
-- All DATETIME values are UTC: the app sets the session time zone to +00:00.

CREATE TABLE IF NOT EXISTS users (
  id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  email                VARCHAR(191) NOT NULL,
  name                 VARCHAR(100) NOT NULL,
  password_hash        VARCHAR(255) NOT NULL,
  role                 ENUM('admin','user') NOT NULL DEFAULT 'user',
  base_currency        VARCHAR(10)  NOT NULL DEFAULT 'USD',
  locale               VARCHAR(10)  NOT NULL DEFAULT 'en',
  timezone             VARCHAR(64)  NOT NULL DEFAULT 'UTC',
  must_change_password TINYINT(1)   NOT NULL DEFAULT 1,
  is_active            TINYINT(1)   NOT NULL DEFAULT 1,
  provisioned_at       DATETIME     NULL,
  password_changed_at  DATETIME     NULL,
  last_login_at        DATETIME     NULL,
  created_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY users_email_unique (email),
  KEY users_base_currency_fk (base_currency),
  CONSTRAINT users_base_currency_fk FOREIGN KEY (base_currency) REFERENCES currencies (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- "Remember me": the cookie holds selector:validator; only a SHA-256 of the
-- validator is stored, so a leaked table cannot be used to sign in.
CREATE TABLE IF NOT EXISTS remember_tokens (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id        INT UNSIGNED NOT NULL,
  selector       CHAR(24)     NOT NULL,
  validator_hash CHAR(64)     NOT NULL,
  expires_at     DATETIME     NOT NULL,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY remember_tokens_selector_unique (selector),
  KEY remember_tokens_user_fk (user_id),
  CONSTRAINT remember_tokens_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Failed sign-ins, used to slow down password guessing. Rows older than a
-- day are pruned by the app.
CREATE TABLE IF NOT EXISTS login_attempts (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  email        VARCHAR(191) NOT NULL,
  ip           VARCHAR(45)  NOT NULL,
  attempted_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY login_attempts_email_idx (email, attempted_at),
  KEY login_attempts_ip_idx (ip, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migrations (version) VALUES ('0003_create_users');
