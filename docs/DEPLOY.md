# QuickFinance: deploying to InfinityFree

This covers the first install, upgrades, backups and what to do when something goes wrong.
The host has no shell, no cron and no email. Everything happens in the control panel
(file manager, phpMyAdmin) and in the app itself.

Commands below run on your computer, in the project folder, with Docker running.

## First install

### 1. Build the release

```bash
docker compose exec app php /var/www/bin/release.php
```

This writes `build/`:

| File | What it is for |
|---|---|
| `quickfinance-0.1.0.zip` | the site's files, to extract into the host's `htdocs/` |
| `htdocs/` | the same files unzipped, for FTP |
| `install.sql` | every migration in order, for an empty database |
| `migrations/` | each migration on its own, for later upgrades |
| `MANIFEST.txt` | every file with its SHA-256 |

The build never contains `app/config.php` or logs.

### 2. Create the database

In the InfinityFree control panel, open **MySQL Databases** and create one (for example
`quickfinance`). Note four values from that page:

- **host**: `sqlNNN.infinityfree.com`, not `localhost`
- **database**: `if0_NNNNNNNN_quickfinance`
- **username**: `if0_NNNNNNNN`
- **password**: the account's MySQL password, shown in the control panel

### 3. Load the schema

Open **phpMyAdmin** for that database, then go to **Import**. Choose `build/install.sql` and run it.
The `schema_migrations` table should end up listing 15 versions.

### 4. Create your administrator

On your computer:

```bash
docker compose exec app php /var/www/bin/users.php create --email=you@example.com --name="Your Name" --admin --sql
```

This changes nothing locally. It prints SQL and a **temporary password**. Paste the SQL into
phpMyAdmin › **SQL** and run it, and keep the password: you will change it at first sign-in.

### 5. Write the configuration

Copy `htdocs/app/config.example.php` to a new file named `config.php`. Then edit it:

- `'env'`: `'production'`
- `'url'`: your address with `https://`, for example `https://money.example.com`
- `'force_https'`: `false` for now. It is turned on in step 8.
- `'health_token'`: a long random string. One way to make one:
  `docker compose exec app php -r "echo bin2hex(random_bytes(24)), PHP_EOL;"`
- `'db'`: the four values from step 2. Write them in place of the `$env(...)` defaults.

Debug follows `env`, so it is off in production.

### 6. Upload

In the control panel, open **File Manager** › `htdocs/`:

1. Delete the host's sample files (`index2.html` and similar).
2. Upload `quickfinance-0.1.0.zip` and **extract** it there. `htdocs/` should then contain
   `index.php`, `.htaccess`, `app/`, `assets/` and `storage/`. If it unzipped into a subfolder,
   move the contents up one level.
3. Upload your `config.php` into `htdocs/app/`.

FTP works too: upload the *contents* of `build/htdocs/` into `htdocs/`.

### 7. Check

Open `https://your-address/health?token=YOUR_TOKEN`. Every row should be **OK** or **Info**:

- **Release**: `app/config.php` present, debug off, the token at least 24 characters.
- **Database**: connected, `utf8mb4`, migrations "none pending". `max_allowed_packet` should be
  16 MB or more; below that, very large CSV imports can fail.
- **Outbound HTTPS**: at least one rates mirror answers. Without it there are no exchange rates.

Copy the plain-text summary at the bottom and keep it. It records what the host runs.

Then sign in with your email and the temporary password, and choose your own password.

### 8. HTTPS

In the control panel, open **SSL certificates** and request the free certificate for your
domain. It may take a while to be issued. Once `https://` loads without a warning, set
`'force_https' => true` in `config.php` and upload it again. From then on, plain-HTTP visits
are sent to `https://`, and browsers remember to use it.

### 9. Other users

There is no sign-up. For each person, run step 4 without `--admin`, paste the SQL, and give
them their temporary password yourself.

## Upgrades

1. **Back up first:** Preferences › Data › Backup › Download.
2. **Build:** `docker compose exec app php /var/www/bin/release.php`.
3. **Upload** the new zip and extract it over the old files. Do not delete `app/config.php`;
   the build does not contain one, so yours stays.
4. **Migrate:** open `/health?token=…`. The **Migrations** row names any pending versions.
   Import each one from `build/migrations/` in phpMyAdmin, oldest first, until it says
   "none pending".

Each migration records itself in `schema_migrations`. Never import one that is already listed.

## Backups

The host makes no copies you can rely on, so keep your own:

- **Preferences › Data › Backup**: the whole database as gzipped SQL, every user included.
  Only administrators see it. "With exchange rates" is larger. Without them, the app fetches
  the public rates again, and your own rates are always included.
- Download one at least monthly and before every upgrade. Keep it off the host. It holds
  everyone's data and password hashes, so store it like a password.
- Locally, `docker compose exec app php /var/www/bin/backup.php` writes one to `backups/`.

**Restore:** create an empty database, then use phpMyAdmin › **Import** with the `.sql.gz` file.
phpMyAdmin reads gzip directly. Point `config.php` at that database.

Each user can also download their own data: Preferences › Data › Export.

## Logs

- `storage/logs/app-YYYY-MM-DD.log`: errors, with the full trace. When a page shows
  "Something went wrong", look here in the File Manager.
- `storage/logs/events-YYYY-MM-DD.log`: security events, one JSON line each: sign-ins, failed
  sign-ins, lockouts, password changes, rejected forms, deletions, imports, exports and backups.
  An administrator signed in sees the latest at the bottom of `/health`.

Both folders are closed to the web. Files older than 30 days are deleted automatically.

## When something goes wrong

| What you see | Look at |
|---|---|
| "Something went wrong" | `storage/logs/app-…log` |
| Error establishing the database connection | the `db` values in `config.php` (the host is not `localhost`) |
| The page is unstyled | `assets/` was not uploaded, or was uploaded into a subfolder |
| 403 on every page | `.htaccess` is missing from `htdocs/` (file managers hide dotfiles) |
| Totals show "—" | no exchange rates yet: check **Outbound HTTPS** on `/health` |
| A large import stops partway | reload its page: it carries on where it stopped |
| Locked out after wrong passwords | wait 15 minutes, or run `users.php reset-password --email=… --sql` |

**Rolling back** means uploading the previous release's zip. If a migration had run, also restore
the backup you made before the upgrade.
