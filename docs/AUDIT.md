# QuickFinance — system audit 1

Done after Sprint 8, before import and export. The audit looked at what every
request costs, what the browser is told and sent, and the controls a user sees
on every page. Findings were measured where they could be; each fix has tests.

## What was found and fixed

### Backend

| Finding | Fix |
|---|---|
| No content security policy; only three headers, and only if Apache had `mod_headers` | Every response (pages, JSON, errors) carries a policy that allows this site only (no foreign scripts, styles, fonts, form targets or `fetch` calls; no framing by other sites; no plugins), a permissions policy, and HSTS over HTTPS. Sent by the app, so it does not depend on the host |
| Bootstrap CSS and its icon font came from a CDN on every page: a third party saw every page view, and the app needed it to render | Both are served from `assets/vendor/` (with their licences). Pages load nothing from other sites; a test checks it |
| No favicon: browsers asked for `/favicon.ico` on every visit and each request started the whole app to answer 404 | A favicon; missing static files (`/assets/…`, `/favicon.ico`, touch icons) get a plain 404 from the web server. `robots.txt` asks search engines to stay away |
| Static files had no cache lifetime and were sent uncompressed | Assets already carry a version in their URL, so they are now cacheable for a year and compressed |
| Two prototype scripts (32 KB, mock data in Spanish) were still shipped | Removed |
| Log files accumulated without limit (the host has no cron) | The first error of a day deletes logs older than 30 days |
| Pages repeated the same reads: the user's currency list up to four times, the account list three or four times, the period totals twice | One read each per request. Overview 31 → 25 queries, Accounts 22 → 16, Currencies 25 → 19, Reconcile 16 → 13. A test keeps each page to a query budget |
| Native controls (date pickers, select lists) ignored the dark theme | They follow the theme; the browser's own bars take the paper colour |

### Frontend

| Finding | Fix |
|---|---|
| The topbar search focused on Ctrl+K and did nothing | It searches pages, accounts, categories and movements; arrows move, Enter opens (a movement opens in its dialog), Escape closes |
| The notices bell was always empty | It lists budgets over or near their limit this month, accounts that do not match their last balance check, and old or missing exchange rates. Loaded after the page has rendered and kept per user for five minutes, so pages are not slower |
| Dialogs did not hold the keyboard: Tab left them, Escape closed everything at once, focus was lost on closing | Tab stays inside the open dialog, Escape closes one layer, closing returns focus to what opened it |
| Destructive actions used the browser's `confirm()` | The app's own confirmation dialog, with the action named on the button |
| Toasts were invisible to screen readers; no way to skip the navigation | Toasts are announced (errors at once); a skip link leads to the content |
| When the session ended, a save failed with a toast and the page stayed | The message explains it and the page goes to sign in |

## Measured, and left as it is

- **Query speed.** With 6,000 movements over three years (Sprint 8), SQL takes
  20 ms or less per page; the Transactions list fix from that sprint stays.
- **Docker is slow on Windows** (about 0.1 s per request, even for a CSS
  file): the file mount, not the app. Not a production concern.

## Left for later, with the reason

| Item | Why not now |
|---|---|
| A strict policy without inline scripts and styles | 43 inline handlers and 146 style attributes would have to move to scripts and classes first. The current policy already blocks everything from other sites |
| Trim Bootstrap to the grid and utilities actually used | 233 KB uncompressed (about 30 KB sent), cached for a year; worth doing with a build step, which the project avoids |
| Exchange-rate history is loaded in full on every page | 6 ms today; it grows with the years. Needs per-page date ranges, and a wrong range would convert at the wrong rate silently, so it deserves its own change with tests |
| Rates are stored daily for all 174 catalog currencies | Simple and correct; only the user's currencies are read. Revisit if the host's database size becomes a limit |
| Count and totals of the whole Transactions history | 45–75 ms at 6,000 movements: they need every row. A stored monthly summary would fix it at the cost of keeping it in sync |
| Reconcile "Adjust" writes the movement and then links it, in two steps | If the second step failed the movement would exist without its link; harmless, and the check would then match |
| Focus handling in the detail drawer | Dialogs were the larger gap; the drawer still closes with Escape |
