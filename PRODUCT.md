# Product

## Platform

web

## Stack

Plain PHP 8.3 (no framework, no Composer) with MySQL/MariaDB, server-rendered
views, and the prototype's CSS and vanilla JS on top. Bootstrap 5 is used only
for its grid and a handful of utilities; charts are drawn on the server as SVG,
so there is no chart library. No build step. Hosted on InfinityFree's free plan (no SSH, no cron); developed locally in
Docker. The static prototype is kept in `prototype/` as the visual reference.
A move to Laravel later remains possible, so views stay Blade-shaped (layouts,
partials, a content slot) and markup and CSS stay framework-agnostic.

## Users

Several users, each with their own private ledger. There is **no signup**: the
owner (the master user, with an admin role) creates every account, and the app
sends no email of any kind. There is no public funnel to serve and no stranger
who must be persuaded. Users never see each other's data; there are no shared
ledgers or teams.

The primary user, and the model for the others, is the owner: a digital nomad
who earns in several currencies and spends in several more. Each user's base
(reporting) currency defaults to USD and can be changed.

Their situation: moving between countries, holding balances simultaneously in
Colombian pesos, US dollars, euros, Brazilian reais, stablecoins and BTC. Income
frequently arrives in one currency and is spent in another.

## Product Purpose

Replace a Google Sheet that can no longer answer the question the user actually
has: *how much do I really have, in each currency, right now?*

Four jobs, all confirmed as primary — the product cannot optimize for one at the
expense of the others:

1. **Log a transaction fast.** Often on the move, shortly after spending.
2. **Check currency balances.** Native per-currency balances, not a blended total.
3. **Review where money went.** Periodic sessions over categories and trends.
4. **Reconcile against reality.** Compare recorded balances against actual bank
   and wallet balances, and close the gaps.

Success is the user trusting the number on screen enough to stop maintaining the
spreadsheet in parallel.

## Positioning

Neither the incumbent spreadsheet nor the phone app the user currently runs
keeps a true multi-currency ledger. Both collapse everything into one reporting
currency and lose the original. This product keeps the amount in its own
currency *and* the rate on the date of the transaction, treats conversions and
crypto trades as paired movements between accounts rather than income/expense,
and can therefore state a per-currency balance and reconcile it against reality.

## Operating Context

- Used on desktop web only for now; no native app planned. Responsive matters
  because the user does open it on a phone browser, but web is the target.
- Entry often happens minutes after a purchase, sometimes on unreliable
  connections while travelling.
- Review sessions happen less often and at a desk.
- The user already keeps this data in a Google Sheet, so import is a real path,
  not a hypothetical one.
- English interface for now. Every user-facing string goes through the
  translation layer (`htdocs/app/lang/`), so other languages can be added
  without touching views. The prototype in `prototype/` is still in Spanish.

## Capabilities and Constraints

Confirmed, present in the prototype:

- Five movement types: expense, income, transfer, conversion, crypto trade.
  The last three are paired movements between two accounts.
- 53 default categories based on the user's current phone app, named in English
  (40 expense, 13 income), plus user-created categories with custom icon,
  colour, group and monthly budget.
- Adjustment roles — fee, cashback, interest earned, interest paid, refund,
  balance adjustment — which post to balances but are excluded from spending
  averages and trend lines.
- Accounts spanning bank, cash, exchange and crypto wallet; optional card
  attached to a movement.
- Per-currency balances with expected-versus-actual reconciliation.
- Budgets per category with month-end projection.
- Date-filtered statistics.

Constraints:

- Currently 12 currencies: fiat, stablecoins, BTC and ETH. Dynamic valuation for
  volatile assets is explicitly deferred — stablecoins first.
- The prototype's data is mock data in `prototype/assets/js/data.js`. The live
  app reads everything from MySQL; mock data is never loaded there.
- Amounts are never stored as floats (DECIMAL columns, handled as strings in
  PHP), and the original currency amount plus its date's rate are both kept.
- Every row of user data belongs to exactly one user, and every query is
  scoped to the signed-in user.

## Brand Commitments

Product name: **QuickFinance**. No other binding identity constraints — no existing
logo, brand guidelines, colour or typeface the user has committed to. The
current visual treatment is prototype output, not an established identity, and
is explicitly available to be replaced.

## Evidence on Hand

- Two screenshots of the user's current phone app, which are the authoritative
  source for the 53 category names. Already transcribed into
  `prototype/assets/js/data.js`.
- The existing Google Sheet (not supplied to this repository).
- All figures currently in the prototype are invented demo data. No real
  balances, no real transactions, no benchmarks. Nothing here may be presented
  as real financial data, and no testimonials, customer counts, pricing or
  security claims exist to cite.

## Product Principles

1. **The original currency is the truth.** Converted totals are derived views.
   Never let a display convenience become the stored fact.
2. **Moving money between your own accounts is not income or expense.**
   Conversions and trades change composition, not wealth.
3. **Small adjustments must not distort the picture.** Fees, cashback and
   interest belong in the balance but not in the spending average.
4. **The number must be legible before it is beautiful.** This is a tool the
   owner reads quickly and trusts; decoration that competes with a figure is a
   defect.
5. **Built for known readers who already understand the domain.** No
   persuasion, no marketing chrome, no onboarding for strangers. Density and
   precision beat friendliness. A new user gets sensible defaults (categories,
   currencies), not a tour.

## Accessibility & Inclusion

No specific standard was established by the user. Baseline expectations apply:
legible contrast for financial figures, keyboard reachability for the fast-entry
path, and respect for `prefers-reduced-motion`. Because the interface is
number-dense, contrast and tabular alignment carry more weight here than in a
typical marketing surface.
