# QuickFinance — Build plan

Solo project, organised in sprints. Each sprint ends with something deployed
to InfinityFree that works.

## Decisions

| Topic | Decision |
|---|---|
| Name | QuickFinance (was "Fluxo" in the prototype) |
| Stack | Plain PHP 8.3, PDO, MySQL/MariaDB. No framework, no Composer; views stay Blade-shaped for a possible Laravel move |
| Front end | Prototype CSS/JS reused. PHP renders pages and the shell; JS adds behaviour; saves go to JSON endpoints via `api()` |
| Local dev | Docker: PHP + Apache, MariaDB, phpMyAdmin |
| Hosting | InfinityFree free plan; deploy = FTP upload of `htdocs/`, migrations via phpMyAdmin |
| Repository | https://github.com/C-Edu-U/QuickFinance |
| Users | Multi-user, one private ledger per user. **No signup**: the master user (admin) creates accounts with `bin/users.php` (locally) or its SQL output (phpMyAdmin) |
| Email | **None.** InfinityFree does not support it: no invitations, verification or reset emails. The admin resets passwords with `bin/users.php` |
| First login | Users get a temporary password and must change it; their default categories and currencies are created then |
| Base currency | Per user, **USD by default** |
| Default categories | The 53 categories from the owner's phone app, **named in English** (renamed from the Portuguese/Spanish originals in Sprint 4) |
| Language | **English only** for now; every string in `app/lang/en.php` so languages can be added later |
| Release | **One production release**, after every sprint is finished on `develop`. Until then everything runs in Docker |

## Branching workflow

```
main        ●───────────────────────────────●  v0.1.0      approved releases only; what runs on InfinityFree
             \                             /
develop       ●───────────────────────────●                approved sprints
               \                         /
sprint/0        ●───●───────●───────●───●                  one sprint's modules, tested together
                 \ /   \   / \     / \ /
feature/0-…       ●     ●─●   ●───●   ●                    one branch per module
```

| Branch | Created from | Merges into | When |
|---|---|---|---|
| `feature/N-module` | `sprint/N` | `sprint/N` | The module works locally |
| `sprint/N` | `develop` | `develop` | Every module of the sprint is merged, the whole sprint is tested together, **and you approve it** |
| `develop` | `main` | `main` | A release is ready; tag it (`v0.1.0`, `v0.2.0`…) |
| `hotfix/description` | `main` | `main` and `develop` | Urgent fix to production |

- Merges use `--no-ff`, so each module and sprint stays visible as one unit in history.
- Commit or merge directly on `main` or `develop`: never.
- Only `main` is deployed to production, once all sprints are done. Sprints are
  tested in Docker.

## Data model (core)

- **`operations`**: one row per thing the user did: type (expense, income,
  transfer, conversion, trade), date, description, adjustment role, tags, note.
- **`entries`**: the account lines of an operation: account, currency, signed
  `DECIMAL(24,8)` amount, category, rate on that date.
  - Expense or income: 1 entry. Transfer, conversion or trade: 2 entries, plus 1 for a fee.
  - Account balance = `SUM(entries.amount)`, so paired movements balance by design.
- Every user-data table has `user_id`; repositories cannot query without it.
- Shared across users: `currencies`, `exchange_rates` (currency + date).

## InfinityFree constraints

| Limit | Response |
|---|---|
| No cron | Rates fetched on demand and stored per day; recurring movements created on login |
| No email | No email features at all; accounts and password resets go through the admin |
| No SSH / Composer | SQL migrations via phpMyAdmin; no dependencies to install |
| DB not on `localhost`, no remote access | Credentials in `app/config.php` (git-ignored) |
| ~10 MB uploads, CPU and daily-visit limits | Batch CSV imports, index early, light statistics queries |

## Sprints

| # | Sprint | Contents | Done when |
|---|---|---|---|
| **0** | **Foundations** | Repo, Docker, structure, router, views, shell as PHP partials, CSRF, sessions, errors, i18n, migrations, `/health` diagnostics, rename to QuickFinance, docs | Shell and `/health` work in Docker |
| 1 | Auth & users | Users with admin role, CLI user management (+ SQL for phpMyAdmin), login/logout, remember me, forced password change, rate-limited login, per-user seed of categories and currencies on first login | Two users each see only their own data |
| 2 | Setup data | Currencies per user (base USD), accounts and cards, categories, profile/theme/currency settings | Accounts, Categories, Preferences on real data |
| 3a | Ledger: write | Operations + entries, 5 types, adjustments, fees, tags, movement modal ("Save and add another"), edit, delete | Balances correct after every movement type |
| 3b | Ledger: list | Server-side search, filters, pagination, day grouping, detail drawer, bulk actions, saved views | Transactions page complete |
| 4 | Rates & currencies | Daily rates (open.er-api.com, CoinGecko), manual override, historical conversion; Currencies page | Totals use the rate of each movement's date |
| 5 | Dashboard | Net worth, money in/out, cash flow, balances by currency, budgets, recent movements, period selector | Overview live |
| 6 | Budgets | Per-category monthly budgets, progress, month-end projection | Budgets live |
| 7 | Reconciliation | Recorded vs actual balance per account and currency; adjustment movement; history | A real balance closes the gap |
| 8 | Statistics | 8 charts as JSON endpoints, "exclude adjustments", comparison table, query tuning | Statistics live and quick on the host |
| 9 | Import & export | Google Sheet CSV import (mapping, preview, batches), CSV export, account export and deletion | A real month imports cleanly |
| 10 | Hardening & launch | Cross-user access tests, backups, logging, first InfinityFree deploy and `/health` check there, final docs | `develop` released to `main` and live |

**Later:** recurring movements, in-app notices, offline entry queue, two-factor
login, admin panel, volatile-crypto pricing, more languages.

## Sprint 0 status

| Module branch | Contents | State |
|---|---|---|
| `feature/0-dev-environment` | `.gitignore`, `.gitattributes`, Docker stack (PHP 8.3 + Apache, MariaDB 10.6, phpMyAdmin, Mailpit) | Merged into `sprint/0` |
| `feature/0-prototype-rename` | Prototype moved to `prototype/`, Fluxo → QuickFinance, `PRODUCT.md` updated for multi-user and English | Merged into `sprint/0` |
| `feature/0-core-framework` | Front controller, router, request/response, views, config, PDO, sessions, CSRF, errors + logs, i18n, locale-aware `app.js`, migrations | Merged into `sprint/0` |
| `feature/0-app-shell` | Sidebar and topbar as PHP partials, navigation registry, placeholder page per module | Merged into `sprint/0` |
| `feature/0-health-diagnostics` | `/health`: PHP, extensions, database, outbound HTTPS, SMTP | Merged into `sprint/0` |
| `feature/0-docs` | README, this plan, branching workflow | Merged into `sprint/0` |

- [x] Whole sprint tested together in Docker
- [x] Approved and merged into `develop`
- Moved to Sprint 10: `/health` on InfinityFree, matching Docker PHP/DB versions to it

## Sprint 1 status

| Module branch | Contents | State |
|---|---|---|
| `feature/1-plan-update` | Decisions recorded: no email, admin-created users, single release, original category names | Merged into `sprint/1` |
| `feature/1-schema` | Migrations: currencies (12 seeded), users, remember-me tokens, login attempts, user currencies, categories | Merged into `sprint/1` |
| `feature/1-user-provisioning` | `bin/users.php` (create, reset password, list, activate/deactivate, `--sql`), first-login seeding | Merged into `sprint/1` |
| `feature/1-authentication` | Login page, logout, remember me, forced password change, login throttling, route guard, user in the shell | Merged into `sprint/1` |
| `feature/1-auth-tests` | Automated HTTP tests for login, throttling, guard, password change and user isolation | Merged into `sprint/1` |

- [x] Whole sprint tested together on a fresh database (23 tests)
- [x] Approved and merged into `develop`

## Sprint 2 status

Scope notes: balances are opening balances in each account's own currency
until movements exist (Sprint 3); nothing is converted to USD until rates
exist (Sprint 4). Category budgets wait for Sprint 6; the prototype's Notices
and Data tabs wait for their sprints. Each module ships with its own tests.

| Module branch | Contents | State |
|---|---|---|
| `feature/2-schema` | Migration: user display preferences (theme, number and date format, week start), accounts, cards | Merged into `sprint/2` |
| `feature/2-formatting` | Server-side number and date formatting per user, exact decimal handling (no floats), the user's number format in the browser | Merged into `sprint/2` |
| `feature/2-categories` | Categories page: expense/income tabs, search, group filter; editor with icon, colour and group; archive, restore, delete | Merged into `sprint/2` |
| `feature/2-accounts-cards` | Accounts page with per-currency totals; account editor (kind, currency, opening balance); cards tied to accounts | Merged into `sprint/2` |
| `feature/2-preferences` | Preferences: profile (name, time zone), base and active currencies, appearance (theme saved per user, number and date format, week start) | Merged into `sprint/2` |

- [x] Whole sprint tested together on a fresh database (58 tests + 54 page-script checks)
- [x] Approved and merged into `develop`

## Sprint 3a status

Scope notes: a movement's amount is always in its account's currency (a card
purchase in a foreign currency is recorded as charged; keeping the original
foreign amount is a later option). Fees on paired movements are charged to
the source account. Market rates and spreads wait for Sprint 4; recurring
movements stay in the backlog. Search, filters, the detail drawer, bulk
actions and saved views are Sprint 3b.

| Module branch | Contents | State |
|---|---|---|
| `feature/3a-ledger-schema` | Migration: operations, entries, tags | Merged into `sprint/3a` |
| `feature/3a-ledger-core` | Ledger service: the five types, fees, adjustment roles, tags, edit and delete in one transaction; balances from entries; in-use checks | Merged into `sprint/3a` |
| `feature/3a-movement-dialog` | Movement dialog on every page (Record button, `N`), "Save and add another", edit, delete | Merged into `sprint/3a` |
| `feature/3a-transactions-list` | Transactions page: movements by day, paginated, opening the dialog to edit | Merged into `sprint/3a` |
| `feature/3a-dev-admin` | Local start-up: migrations and a preset admin from `.env` on every `docker compose up`; clearer error when creating an existing user | Merged into `sprint/3a` |
| `feature/3a-dev-admin-sync` | The `.env` password always works for the preset admin (synced on start, lockout cleared); CLI errors printed where every terminal shows them | Merged into `sprint/3a` |

## Sprint 3b status

Built on `sprint/3a` (awaiting approval); both go to `develop` together once
approved. Scope notes: the prototype's period totals band (money in, out, net
in the base currency) needs exchange rates and moves to Sprint 4.

| Module branch | Contents | State |
|---|---|---|
| `feature/3b-filters` | Server-side search, type, category, account, currency, tag and period filters in the URL; chips; grouping by day or continuous; pagination keeps the filters | Merged into `sprint/3b` |
| `feature/3b-detail-drawer` | Detail panel for a movement: every field, then edit or delete | Merged into `sprint/3b` |
| `feature/3b-bulk-actions` | Select movements on the page; set category (matching kind only), add or remove a tag, include or exclude from statistics, delete | Merged into `sprint/3b` |
| `feature/3b-saved-views` | Name the current filters (stored as a clean, rebuilt query) and reopen them from the Views menu; delete views | Merged into `sprint/3b` |

- [x] Sprints 3a and 3b tested together on a fresh database (109 tests + page-script checks)
- [x] Approved and merged into `develop`

## Sprint 4 status

Scope notes: exchange rates are shared by all users and fetched on demand
(no cron on the host), stored per currency and day; a user can override a
rate for a date. Converted figures are derived for display, never stored.

| Module branch | Contents | State |
|---|---|---|
| `feature/4-browser-checks` | Page-script checks kept in the git-ignored `tests/browser/`, with a runner | Merged into `sprint/4` |
| `feature/4-demo-data` | `bin/demo.php`: a demo account with sample activity, created on start, `--reset` to rebuild | Merged into `sprint/4` |
| `feature/4-rates` | Rates table (currency-api, fiat + stablecoins + crypto, with history; two mirrors), fetch on demand with retry throttling, `bin/rates.php`, per-user overrides, in-memory conversion table | Merged into `sprint/4` |
| `feature/4-base-totals` | Accounts: net worth, groups and a column in the base currency (latest rate). Transactions: period band (in, out, kept, between accounts) and day nets at each day's rate. Detail: base equivalent, market rate and spread | Merged into `sprint/4` |
| `feature/4-currencies-page` | Currencies page per month: consolidated value, exchange-rate effect, converted volume and fees; holdings per currency with share; rates against the base with 30-day change; your own rates; recent conversions with spread and cost. Demo conversions use market rates | Merged into `sprint/4` |
| `feature/4-currency-catalog` | 174 currencies (ISO fiat incl. BOB, main stablecoins and cryptos) in the catalog; Preferences: add any, remove one (not the base or one in use), set the base; rates stored for every catalog currency | Merged into `sprint/4` |
| `feature/4-english-categories` | Default categories in English, for new users and (migration) for existing ones; fees filed under "Fees" | Merged into `sprint/4` |
| `feature/4-credit-accounts` | Account kind "Credit card": debt as a negative balance, purchases grow it, paying it is a transfer; its own group in net worth | Merged into `sprint/4` |
| `feature/4-demo-bolivia` | Demo rebuilt as a Bolivian digital nomad, last month and this month: BCP, Banco Ganadero, Ganadero Visa and Presto credit cards (BOB), Wise and Takenos (USD), Meru (USDC), Nubank (BRL), Binance (USDT) | Merged into `sprint/4` |
| `feature/4-rate-freshness` | Latest rates fetched on the first page of the day, retried every 3 hours while the source is behind; per-currency "Refresh during the day" (chosen when adding or later) refreshes those every 3 hours; pages fill a few missing past days of the user's movements (production history); days the source lacks are never retried | Merged into `sprint/4` |

## Sprint 5 status

Scope notes: the Overview reads one period (week, month, quarter or year;
weeks start on the user's chosen day), in the base currency, each movement at
its own day's rate. Charts are drawn on the server (SVG and bars), so they need
no chart library and follow the theme. Budgets show an empty card until
Sprint 6 builds them.

| Module branch | Contents | State |
|---|---|---|
| `feature/5-overview` | Overview page: period selector with previous/next, net worth at the end of the period and its change, money in, out and kept with savings rate, balance by currency, the latest movements of the period (a row opens it), budgets card | Merged into `sprint/5` |
| `feature/5-overview-charts` | Cash flow for the last six periods of the chosen length (in and out bars, kept line, accessible data table) and "Where it went": spending per category with fees, largest seven plus the rest, each linking to its movements | Merged into `sprint/5` |

- [x] Whole sprint tested together on a fresh database (139 tests + 10 page-script checks)
- [x] Approved and merged into `develop`

## Sprint 6 status

Scope notes: budgets are monthly, one limit per expense category, entered in
the base currency (limits are converted if the base changes). Spending is the
same as the Overview's "Where it went": expenses and fees, each at its own
day's rate, movements left out of statistics skipped. The month-end projection
is what was spent so far plus what the category usually spends in the rest of
the month (average of up to six earlier months), or the current daily pace
when it has no history, so a rent paid on the 1st is not projected twice.
Warnings at 85 % and over the limit are shown on the page; in-app notices stay
in the backlog.

| Module branch | Contents | State |
|---|---|---|
| `feature/6-budgets-schema` | Migration: budgets (category, limit and its currency, rollover, first month); limits converted when the base currency changes; a currency a limit uses stays on the list | Merged into `sprint/6` |
| `feature/6-budgets-page` | Budgets page: month navigation, left to spend, budgeted, spent and month-end projection; per category spent, limit (with what rolled over), left, progress against an even pace, projection; spending without a budget with its average and "Set a limit"; editor comparing the limit with this month and the average | Merged into `sprint/6` |
| `feature/6-overview-budgets` | Overview budgets card for the month the period ends in, closest to the limit first; demo budgets | Merged into `sprint/6` |

- [x] Whole sprint tested together on a fresh database (145 tests + 11 page-script checks)
- [x] Approved and merged into `develop`

## Sprint 7 status

Scope notes: reconciliation is per account (each account has one currency, so
it covers every currency); the Currencies page and the Overview mark a
currency when one of its accounts does not match. A check records the real
balance at the end of a day next to the ledger's balance for that day. The
difference is recomputed from the ledger each time, so recording the missing
movement with its real date closes it, just as a balance adjustment does. A
balance adjustment is dated on the day checked, has no category and is left
out of statistics. Only the latest check of an account can be adjusted;
deleting a check keeps any adjustment it made.

| Module branch | Contents | State |
|---|---|---|
| `feature/7-reconciliation-schema` | Migration: balance checks (account, day, real balance, the ledger's balance then, the adjustment that closed it); exact recorded balance at the end of a day; balance adjustments need no category | Merged into `sprint/7` |
| `feature/7-reconcile-page` | Reconcile page: open differences in the base currency, matching and never-checked accounts; accounts by currency against their last check, movements since; check dialog with the ledger's balance and the difference as you type; balance adjustment; history of checks | Merged into `sprint/7` |
| `feature/7-reconciliation-markers` | "Not reconciled" on currencies (Overview, Currencies) and "Differs by" or "Matches as of" on accounts; demo balance checks | Merged into `sprint/7` |

- [x] Whole sprint tested together on a fresh database (151 tests + 12 page-script checks)
- [x] Approved and merged into `develop`

## Sprint 8 status

Scope notes: the plan said "8 charts as JSON endpoints"; instead one page
request computes every chart from a few shared queries and draws them on the
server as SVG (as the Overview does since Sprint 5). Eight separate requests
would repeat the same reads, which matters more on InfinityFree's CPU limits
than lazy loading; the charts need no library and follow the theme. Each
chart also carries its numbers as a table for screen readers.

Filters live in the URL: range (30 days, 3 months, 6 months, 1 year, all, or
custom dates), currency (all, in the base currency, or one currency in its own
units) and "leave out adjustments" (on by default; the fees reading always
counts every fee). The comparison table puts the range's last month against
the month before and the average of up to six earlier months.

Query tuning, measured with a test user of 6,000 movements over three years:
every Statistics, Overview, Budgets and Reconcile query uses the existing
(user, date) and (operation) indexes, 20 ms or less in SQL. Two covering
indexes were tried and left out: they did not help and slowed the largest
query. The one real problem was the Transactions list, where the optimizer
started from accounts and sorted every movement to show fifty (about 70 ms,
growing with the ledger); the list now reads movements newest first and stops
at the page size (about 2 ms), and a test keeps that plan.

| Module branch | Contents | State |
|---|---|---|
| `feature/8-statistics-data` | Ranges and filters from the URL; money in and out per bucket, spending by category, currency, day and weekday, net worth and the exchange-rate effect, month comparison per category, from a few queries | Merged into `sprint/8` |
| `feature/8-statistics-page` | Statistics page: filters; kept, spending per month and day, fees against conversions; eight charts (net worth, money in and out, categories, spending by currency, daily pace, weekdays, budgets, exchange-rate effect); comparison by category with sparklines; server-drawn charts with data tables | Merged into `sprint/8` |
| `feature/8-query-tuning` | Measured with 6,000 movements; Transactions list reads newest first without sorting the whole ledger; plan guarded by a test | Merged into `sprint/8` |

- [x] Whole sprint tested together on a fresh database (156 tests + 13 page-script checks)
- [x] Approved and merged into `develop`

## Audit 1 (after Sprint 8)

A pause to audit the system and fix what it found, on its own branch
(`sprint/audit-1`, built on `sprint/8`). Findings, measurements and what was
left for later are in [AUDIT.md](AUDIT.md).

| Module branch | Contents | State |
|---|---|---|
| `feature/audit-security-assets` | Content security policy and other headers on every response; Bootstrap and icons served from the app; favicon; cached, compressed assets; plain 404 for missing static files; a month of logs; unused prototype scripts removed | Merged into `sprint/audit-1` |
| `feature/audit-fewer-queries` | Repeated reads removed (currency list, account list, period totals); pages keep to a query budget | Merged into `sprint/audit-1` |
| `feature/audit-search` | The topbar search works: pages, accounts, categories and movements, with the keyboard | Merged into `sprint/audit-1` |
| `feature/audit-notices` | The bell lists budgets over or near their limit, accounts that do not match, old or missing rates | Merged into `sprint/audit-1` |
| `feature/audit-dialogs` | Dialogs hold and return focus; the app's own confirmation; announced toasts; skip link; an ended session leads to sign in | Merged into `sprint/audit-1` |

- [x] Tested together on a fresh database (167 tests + 16 page-script checks)
- [x] Approved and merged into `develop`

## Sprint 9 status

Scope notes: one importer reads any CSV a spreadsheet writes (commas,
semicolons or tabs; UTF-8 or older Excel encoding; decimal point or comma;
day-first or month-first dates, with a warning when both fit), and the app's
own export, whose columns it recognises. Headers are matched in English,
Spanish and Portuguese. The file is read once on upload and kept until it is
imported; the user maps columns, then names (accounts by name, categories
matched, created or left out), then reviews every row with its status. Rows
already in the ledger (same day, account, amount and description) are left
out unless asked. Rows are imported in batches of a few seconds, since the
host limits each request, each through the Ledger; every imported movement
remembers its import, so the whole file can be undone and its movements
listed. Export: movements as CSV (all, or the Transactions filters), with
text that looks like a formula kept as text, and everything as one JSON file.
Deleting every movement or the account asks for the password again.

| Module branch | Contents | State |
|---|---|---|
| `feature/9-export` | Movements as CSV that the importer reads back (the Transactions page exports its filters); everything as JSON without secrets; Data tab in Preferences | Merged into `sprint/9` |
| `feature/9-import` | Migration: imports, and the import of each movement. Upload, column mapping with detected formats, names, review with duplicates and reasons, import in batches with progress, undo, result with rows not imported; Transactions filter by import | Merged into `sprint/9` |
| `feature/9-import-template` | Excel template on the import page: the expected columns, required ones marked and highlighted, drop-downs with the user's own accounts and categories, a sheet explaining each column; saved as CSV it imports without mapping. Written without a zip extension (not guaranteed on the host) | Merged into `sprint/9` |
| `feature/9-data-deletion` | Danger zone: delete every movement (balance checks and imports too) or the account, after the password; wrong passwords count towards the sign-in lockout; the last administrator stays | Merged into `sprint/9` |

- [x] Whole sprint tested together on a fresh database (183 tests + 18 page-script checks)
- [x] Approved and merged into `develop`

## Sprint 10 status

Scope notes: the deploy itself happens on the owner's InfinityFree account, so
this sprint prepares everything for it and is checked locally: the build that
is uploaded, the SQL that creates the database, and the health page that
confirms the host. A real `install.sql` was loaded into an empty database and
the whole suite run against it. A backup was restored into another database
and compared table by table.

| Module branch | Contents | State |
|---|---|---|
| `feature/10-access-audit` | Every route from the router checked signed out, with a wrong CSRF token, and by another user aiming at each kind of record; the owner's data hashed before and after | Merged into `sprint/10` |
| `feature/10-backups` | Whole-database backup as gzipped SQL, streamed; administrators download it from Preferences, `bin/backup.php` locally; public rates optional | Merged into `sprint/10` |
| `feature/10-logging` | Security and data events as JSON lines, 30 days, no passwords or amounts; latest on the health page for administrators | Merged into `sprint/10` |
| `feature/10-release` | `bin/release.php` (upload folder, zip, `install.sql`, migrations, manifest); HTTPS redirect to the configured address; health checks for release settings, uploads, packet size and pending migrations; `docs/DEPLOY.md` | Merged into `sprint/10` |

- [ ] First deploy on InfinityFree, `/health` all OK there
- [ ] `develop` released to `main` and tagged `v0.1.0`
