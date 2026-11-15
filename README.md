# QuickFinance

Multi-currency personal finance ledger. Each amount is kept in its own currency
together with the exchange rate of its date; conversions and crypto trades are
paired movements between accounts, not income or expense. Accounts are created by the admin; one
private ledger per user.

- **Stack:** plain PHP 8.3 + MySQL/MariaDB, server-rendered views, vanilla JS, Chart.js.
- **Hosting:** InfinityFree (free plan). **Local development:** Docker.
- **Plan:** [docs/PLAN.md](docs/PLAN.md) · **Product brief:** [PRODUCT.md](PRODUCT.md) ·
  **Design decisions from the prototype:** [docs/DESIGN-DECISIONS.md](docs/DESIGN-DECISIONS.md)

---

## Local development

Requires Docker Desktop.

```bash
cp .env.example .env        # first time: set QF_ADMIN_EMAIL / QF_ADMIN_PASSWORD
docker compose up -d --build                                  # first time, or after Dockerfile changes
```

Every start of the `app` container applies pending migrations and makes sure
the **preset admin** from `.env` exists, so you can always sign in with
`QF_ADMIN_EMAIL` / `QF_ADMIN_PASSWORD`. `.env` wins: if that account's password
was changed, it is set back to the `.env` one, and any failed-login lockout is
cleared. To change it, edit `.env` and run `docker compose restart app`.
See what happened with `docker compose logs app`.

It also creates a **demo account**: a Bolivian digital nomad over last month and
this month (BCP, Banco Ganadero, two credit cards, Wise, Takenos, Meru, Nubank,
Binance; BOB, USD, USDC, USDT, BRL; a trip, tags, saved views). Sign in with `QF_DEMO_EMAIL` / `QF_DEMO_PASSWORD` from `.env`
(`demo@quickfinance.local` / `quickfinance-demo` by default). Dates are
relative to today; rebuild it any time with
`docker compose exec app php /var/www/bin/demo.php --reset`.

Exchange rates (all currencies, about 200 days of history) are fetched in the
background on start. With no cron on the host, pages keep them current on
their own: the first page of the day fetches the latest rates; currencies
marked "Refresh during the day" (Preferences → Currencies) are refreshed every
3 hours; and each page fills a few missing past days that the user's
movements need, so a long history completes itself in production.
`docker compose exec app php /var/www/bin/rates.php status` shows what is stored.

| URL | What |
|---|---|
| http://localhost:8080 | The app |
| http://localhost:8080/health?token=local | Hosting diagnostics |
| http://localhost:8081 | phpMyAdmin (user `quickfinance` / `secret`) |

Code changes show up on reload; no rebuild needed. `docker compose down` stops
everything; the database survives in the `dbdata` volume (`down -v` wipes it).

To change versions or ports, copy `.env.example` to `.env` and edit it.

> **Git Bash on Windows:** prefix container paths with `MSYS_NO_PATHCONV=1`, or
> Git Bash rewrites `/var/www/…` into a Windows path.

## Users

There is no signup and no email. Your own admin account is the preset one
(see above). Other accounts are managed with `bin/users.php`:

```bash
docker compose exec app php /var/www/bin/users.php create --email=ana@example.com --name="Ana"
docker compose exec app php /var/www/bin/users.php reset-password --email=ana@example.com
docker compose exec app php /var/www/bin/users.php list          # also: deactivate, activate
```

A temporary password is printed once; the user must change it at first login,
when their 53 default categories and currencies are also created.

**Production:** add `--sql` to `create`, `reset-password`, `deactivate` or
`activate`. Nothing is changed locally; paste the printed SQL into
phpMyAdmin → SQL on InfinityFree.

## Layout

```
docker-compose.yml, docker/   local stack (never uploaded)
bin/users.php                 user management (CLI; --sql for production)
database/
  migrations/                 numbered .sql files, run in order
  migrate.php                 CLI runner (Docker)
htdocs/                       ← the only folder uploaded to InfinityFree
  index.php                   front controller: every request starts here
  .htaccess                   routing + blocks app/ and storage/
  assets/                     CSS and JS from the prototype
  app/
    Core/                     Router, Request, Response, View, Database, Session, Csrf, Lang, Config, ErrorHandler
    Controllers/
    Views/                    layouts/, partials/, pages/, errors/
    lang/en.php               every user-facing string
    navigation.php            sidebar + module registry
    routes.php
    config.example.php        copy to config.php for production
  storage/logs/               error logs (not web-accessible)
tests/                        automated tests (tests/run.php)
prototype/                    the original static design, kept as reference
docs/
```

## Tests

```bash
docker compose exec app php /var/www/tests/run.php            # everything
docker compose exec app php /var/www/tests/run.php remember   # names containing "remember"
```

No dependencies: the runner drives the real app over HTTP from inside the
container and uses the local database. Test users live under `@tests.example`
and are removed before and after each test. Run the suite before merging a
sprint into `develop`.

### Browser checks (local only)

`tests/browser/` runs the pages' own JavaScript against real pages from the
local app, in jsdom. It is git-ignored: keep it on your machine. Needs Node.

```bash
sh tests/browser/run.sh             # all checks
sh tests/browser/run.sh movements   # one page
```

## Branches

`main` = approved releases (deployed) · `develop` = approved sprints ·
`sprint/N` = one sprint under test · `feature/N-module` = one module.
Full rules in [docs/PLAN.md](docs/PLAN.md#branching-workflow).

## Conventions

- **Strings:** never hard-code user-facing text. PHP: `t('section.key')`. JS:
  `t('key')` for strings under `js` in `lang/en.php`. New language = new
  `lang/{locale}.php`; missing keys fall back to English.
- **Output:** every variable printed in a view goes through `e()`.
- **Forms:** add `<?= csrf_field() ?>`. `fetch` calls go through `api()` in
  `app.js`, which sends the CSRF header. The router rejects any non-GET request
  without a valid token (HTTP 403, "Session expired" page).
- **Money:** `DECIMAL` columns, handled as strings in PHP. Never `float`.
- **Users:** every user-data query is scoped by `user_id` (from Sprint 1).
- **Migrations:** `NNNN_description.sql`, statements end with `;` at end of
  line, last line records the file in `schema_migrations`. Never edit a
  migration after it has run anywhere; add a new one.

## Deploying to InfinityFree

1. **Config:** copy `htdocs/app/config.example.php` to `htdocs/app/config.php` and
   fill in the MySQL values from the control panel (host `sqlXXX.infinityfree.com`,
   database and user `if0_…`). Set `health_token` to a long random string.
2. **Upload:** with FTP, upload the *contents* of `htdocs/` into the account's
   `htdocs/` folder. Delete InfinityFree's default `index2.html` if present.
3. **Database:** in phpMyAdmin, import each file in `database/migrations/` in
   order, skipping versions already listed in `schema_migrations`.
4. **Check:** open `https://your-site/health?token=…` and compare it with local.
