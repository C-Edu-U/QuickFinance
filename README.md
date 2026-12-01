# QuickFinance

**A multi-currency personal finance ledger for people whose money lives in several currencies at once.**
Self-hosted, private, and cheap to run: it works on free PHP hosting.

[![Tests](https://github.com/C-Edu-U/QuickFinance/actions/workflows/tests.yml/badge.svg)](https://github.com/C-Edu-U/QuickFinance/actions/workflows/tests.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)
![PHP 8.3](https://img.shields.io/badge/PHP-8.3-777bb4.svg)
![MariaDB / MySQL](https://img.shields.io/badge/MariaDB%20%2F%20MySQL-supported-003545.svg)

![Overview: net worth, money in and out, balance by currency](docs/screenshots/overview.png)

## Why it exists

As a digital nomad you get paid in one currency, keep savings in a stablecoin, pay rent in a
second currency and groceries in a third. Most finance apps convert everything into one
currency the moment you type it, and the original amounts are gone. A spreadsheet keeps the
originals, but it can't tell you what you should have in each currency, what the exchange
cost you, or whether last month's numbers still add up.

I built QuickFinance after living exactly that, with the history in a Google Sheet that had
stopped coping. It keeps **every amount in its own currency together with that day's
exchange rate**, so you can read your money in any currency at any time without losing what
really happened.

It is meant to be **self-hosted for next to nothing**. It needs plain PHP and MySQL: no
framework, no Composer, no Node build, no cron jobs, no shell access. It was built and tested
against a **free** shared-hosting plan (InfinityFree). If you have the same problem, you can
run your own copy without a subscription, and your data stays on a server you control.

## What it does

**A ledger that keeps the original currency**
- Expenses, income, transfers, currency conversions and crypto trades. Conversions and trades
  are **paired movements between your accounts**, not fake income and spending.
- Bank accounts, cash, exchanges, wallets and credit cards, each in its own currency, with
  cards linked to accounts.
- Fees, cashback, interest, refunds and balance adjustments are marked as such: they count in
  your balance but stay out of your spending averages.
- Tags, notes, merchants, search, filters, saved views and bulk edits.

**Read it in any currency**
- 174 currencies: ISO fiat (including BOB, COP, BRL, ARS…), stablecoins and major cryptos.
- Daily exchange rates fetched on demand (no cron needed), with history, plus your own rates
  when the bank used another one.
- Totals in your base currency, each movement at **its own day's rate**.
- The exchange-rate effect (what you gained or lost just because rates moved) and the real
  cost of each conversion against the market rate.

**Know where you stand**
- **Overview:** net worth, money in and out, savings rate, balance by currency.
- **Budgets:** per category, with rollover and a month-end projection that knows a rent paid on
  the 1st is not a daily habit.
- **Reconciliation:** enter the real balance from your bank app and see whether the ledger agrees.
  If not, record what was missing or close the gap with one adjustment.
- **Statistics:** eight charts (net worth, cash flow, categories, spending by currency, daily
  pace, weekdays, budgets, exchange effect) and a month-by-month comparison table.
- **Notices** for budgets over or near their limit, accounts that don't match, and old rates.

**Your data, in and out**
- **Import** from any CSV (a Google Sheet, a bank statement, Excel in any regional format). Columns
  are matched from the header in English, Spanish or Portuguese. You match names to your
  accounts and categories, review every row, and **undo** a whole import if needed. Duplicates
  are spotted. An **Excel template** lists the expected columns and offers your own accounts and
  categories in dropdowns.
- **Export** movements as CSV, or everything as JSON. **Delete** all movements or your whole account.
- **Backups** of the whole database for the administrator, downloaded from the browser.

**Built carefully**
- Money is stored as exact decimals, never floating point.
- Multi-user, one private ledger each. Every query is scoped to its user, and a test tries every
  route as another user.
- CSRF protection on every form, a content security policy, sign-in throttling, a log of security
  events, and no third-party requests from the browser.
- Light and dark themes, keyboard-friendly dialogs, works on a phone.
- Over 190 automated tests run against the real app on every push.

## Screenshots

| | |
|---|---|
| ![Transactions](docs/screenshots/transactions.png) | ![Statistics](docs/screenshots/statistics.png) |
| **Transactions**: search, filters, period totals, each amount in its own currency | **Statistics**: server-drawn charts, no chart library |
| ![Currencies](docs/screenshots/currencies.png) | ![Budgets](docs/screenshots/budgets.png) |
| **Currencies**: holdings, rates, exchange effect, the real cost of conversions | **Budgets**: progress against an even pace, month-end projection |
| ![Reconcile, dark theme](docs/screenshots/reconcile.png) | ![Import review](docs/screenshots/import-review.png) |
| **Reconcile** (dark theme): the ledger against your real balances | **Import**: every row checked before anything is saved |
| ![Overview, dark theme](docs/screenshots/overview-dark.png) | ![Accounts](docs/screenshots/accounts.png) |
| **Overview** in the dark theme | **Accounts**: banks, cash, exchanges, wallets and cards |

<p align="center"><img src="docs/screenshots/mobile.png" alt="Overview on a phone" width="300"></p>

> **About the data in these screenshots:** it belongs to the built-in demo account, an invented
> digital nomad living in Bolivia. The names, amounts and merchants are made up to show the app
> with realistic data; none of it is a real person's finances.

## Self-hosting

**What it needs:** PHP 8.1 or newer (8.3 recommended) with `pdo_mysql`, MySQL or MariaDB,
and Apache with `.htaccess` (`mod_rewrite`). That's it. Any shared host that runs WordPress can
run QuickFinance.

**What it costs:** nothing on a free plan such as InfinityFree, which it was designed around
(no SSH, no cron, CPU limits). A cheap paid host or a small VPS works the same way.

**How:** build the release on your computer, import one SQL file in phpMyAdmin, upload one
folder, and open the health page to check the host. The step-by-step guide, with upgrades,
backups and troubleshooting, is in **[docs/DEPLOY.md](docs/DEPLOY.md)**.

There is no public sign-up. The administrator creates each account and gives people a temporary
password, which suits a household or a few friends sharing one install.

## Try it locally

With Docker installed:

```bash
git clone https://github.com/C-Edu-U/QuickFinance.git
cd QuickFinance
cp .env.example .env              # optional: set your own admin email and password here
docker compose up -d --build
```

Open <http://localhost:8080> and sign in with the demo account,
**demo@quickfinance.local** / **quickfinance-demo**. The first start applies the database
migrations, creates the demo data and fetches exchange rates in the background.

Run the tests with `docker compose exec app php /var/www/tests/run.php`.
More in **[docs/DEVELOPMENT.md](docs/DEVELOPMENT.md)**.

## How it is built

- **Plain PHP 8.3**, no framework: a small router, middleware, views and repositories written for
  this project, readable from top to bottom. Views are Blade-shaped, so a move to Laravel stays open.
- **MariaDB / MySQL** through PDO. A movement is an *operation* with one or more *entries*
  (one per account side), so every balance is a single exact sum and conversions balance by
  construction.
- **Server-rendered pages** with vanilla JavaScript on top for dialogs, search and imports.
  Charts are drawn as SVG on the server, each with an accessible data table.
- **No build step and no runtime dependencies.** Bootstrap's CSS and icons are vendored.
- **Docker** for local development; the production upload is just the `htdocs/` folder.

## The prototype

The app started as a static, clickable prototype that set the visual language and the product
decisions. It is kept in [`prototype/`](prototype): open `prototype/index.html` in a browser.
It runs on mock data and saves nothing. The decisions it led to, and where the real app went
another way, are in [docs/DESIGN-DECISIONS.md](docs/DESIGN-DECISIONS.md).

## Project documents

| Document | What is in it |
|---|---|
| [docs/PLAN.md](docs/PLAN.md) | The build plan, sprint by sprint, with what each one delivered |
| [docs/DESIGN-DECISIONS.md](docs/DESIGN-DECISIONS.md) | Product decisions from the prototype |
| [docs/AUDIT.md](docs/AUDIT.md) | A security and performance audit and what it fixed |
| [docs/DEPLOY.md](docs/DEPLOY.md) | Installing, upgrading and backing up on shared hosting |
| [docs/DEVELOPMENT.md](docs/DEVELOPMENT.md) | Local setup, tests, conventions |
| [PRODUCT.md](PRODUCT.md) | Who it is for and the principles behind it |
| [CHANGELOG.md](CHANGELOG.md) | What changed in each release |

## Roadmap

Possible next steps: recurring movements, two-step sign-in, live pricing for volatile crypto
with gains and losses, more interface languages (every string is already in a language file),
and an offline entry queue for patchy connections while travelling.

## Contributing

This is a personal project, built to solve my own problem first. Bug reports and ideas are
welcome as issues. For security problems, see [SECURITY.md](SECURITY.md).

## License

[MIT](LICENSE): use it, change it and host it for yourself or others.
