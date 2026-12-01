# Changelog

## 0.1.0 — 2026-11-30

The first public release: the whole ledger, built in eleven sprints. The detail of each one is
in [docs/PLAN.md](docs/PLAN.md).

### Ledger
- Expenses, income, transfers, currency conversions and crypto trades. Paired movements are
  two entries of one operation, so balances add up exactly.
- Fees on paired movements; fee, cashback, interest, refund and balance-adjustment roles that
  count in balances but stay out of spending statistics.
- Accounts (bank, cash, exchange, wallet, credit card) and cards, each account in its own currency.
- 53 default categories with groups, icons and colours; tags, notes and merchants.
- Transactions page: search, filters in the URL, grouping by day, detail panel, bulk actions,
  saved views, period totals in the base currency.

### Currencies
- 174 currencies (fiat, stablecoins, crypto); a base currency per user.
- Daily rates with history, fetched on demand without cron, from two mirrors; your own rates on top.
- Every movement valued at its own day's rate; exchange-rate effect and conversion cost per month.

### Reading the money
- Overview with net worth, money in and out, savings rate, balances by currency, cash-flow
  chart, spending by category and budgets.
- Monthly budgets per category with rollover and a month-end projection.
- Reconciliation per account against real balances, with one-step balance adjustments.
- Statistics: eight server-drawn charts with data tables and a comparison by category.
- Notices on the bell; search across pages, accounts, categories and movements (Ctrl+K).

### Data
- CSV import with column matching (English, Spanish, Portuguese headers), name matching,
  per-row review, duplicate detection, batch import and undo; an Excel template.
- CSV export of movements and a full JSON export; deleting every movement or the account.
- Whole-database backups for the administrator, from the browser or the command line.

### Security and operations
- Invite-only accounts created by the administrator; forced password change; sign-in
  throttling; remember-me tokens.
- CSRF on every form, a content security policy and other security headers, self-hosted
  assets, a log of security events, an access test across every route.
- `/health` diagnostics for the host; a release build with a single install SQL file;
  a deploy guide for shared hosting.
