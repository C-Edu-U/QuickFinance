# QuickFinance — Build plan

Solo project, organised in sprints. Each sprint ends with something deployed
to InfinityFree that works.

## Decisions

| Topic | Decision |
|---|---|
| Name | QuickFinance (was "Fluxo" in the prototype) |
| Stack | Plain PHP 8.3, PDO, MySQL/MariaDB. No framework, no Composer; views stay Blade-shaped for a possible Laravel move |
| Front end | Prototype CSS/JS reused. PHP renders pages and the shell; JS adds behaviour; saves go to JSON endpoints via `api()` |
| Local dev | Docker: PHP + Apache, MariaDB, phpMyAdmin, Mailpit |
| Hosting | InfinityFree free plan; deploy = FTP upload of `htdocs/`, migrations via phpMyAdmin |
| Repository | https://github.com/C-Edu-U/QuickFinance |
| Users | Multi-user, **invite-only** signup, one private ledger per user |
| Base currency | Per user, **USD by default** |
| Language | **English only** for now; every string in `app/lang/en.php` so languages can be added later |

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
- Only `main` is deployed to production. Sprints are tested in Docker, or on an
  optional second free InfinityFree account used as staging.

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
| `mail()` disabled on the free plan | Test SMTP from `/health` on the host; if blocked, password reset uses recovery codes |
| No SSH / Composer | SQL migrations via phpMyAdmin; no dependencies to install |
| DB not on `localhost`, no remote access | Credentials in `app/config.php` (git-ignored) |
| ~10 MB uploads, CPU and daily-visit limits | Batch CSV imports, index early, light statistics queries |

## Sprints

| # | Sprint | Contents | Done when |
|---|---|---|---|
| **0** | **Foundations** | Repo, Docker, structure, router, views, shell as PHP partials, CSRF, sessions, errors, i18n, migrations, `/health` diagnostics, rename to QuickFinance, docs | Live URL serves the shell and `/health` reports the host |
| 1 | Auth & users | Users, invitations, login/logout, remember me, password reset, rate-limited login, per-user seed of categories and currencies | Two invited users each see only their own data |
| 2 | Setup data | Currencies per user (base USD), accounts and cards, categories, profile/theme/currency settings | Accounts, Categories, Preferences on real data |
| 3a | Ledger: write | Operations + entries, 5 types, adjustments, fees, tags, movement modal ("Save and add another"), edit, delete | Balances correct after every movement type |
| 3b | Ledger: list | Server-side search, filters, pagination, day grouping, detail drawer, bulk actions, saved views | Transactions page complete |
| 4 | Rates & currencies | Daily rates (open.er-api.com, CoinGecko), manual override, historical conversion; Currencies page | Totals use the rate of each movement's date |
| 5 | Dashboard | Net worth, money in/out, cash flow, balances by currency, budgets, recent movements, period selector | Overview live |
| 6 | Budgets | Per-category monthly budgets, progress, month-end projection | Budgets live |
| 7 | Reconciliation | Recorded vs actual balance per account and currency; adjustment movement; history | A real balance closes the gap |
| 8 | Statistics | 8 charts as JSON endpoints, "exclude adjustments", comparison table, query tuning | Statistics live and quick on the host |
| 9 | Import & export | Google Sheet CSV import (mapping, preview, batches), CSV export, account export and deletion | A real month imports cleanly |
| 10 | Hardening & launch | Cross-user access tests, backups, logging, remove `prototype/` from deploys, final docs | Ready to invite users |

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
- [ ] Your approval → merge `sprint/0` into `develop`
- [ ] `/health` run on InfinityFree; Docker PHP/DB versions matched to it

## Open questions

- **Default categories (Sprint 1):** the 53 seeded categories are in Portuguese
  and Spanish, copied from the owner's phone app. Translate the defaults to
  English for new users, or keep the originals?
