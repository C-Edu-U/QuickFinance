# QuickFinance — design decisions from the prototype

Before any PHP was written, the product was designed as a static prototype, which lives in
[`prototype/`](../prototype). It uses HTML, CSS, Bootstrap 5 and Chart.js, with no build step
and no local dependencies. Open `prototype/index.html` in a browser, or serve the folder:

```bash
cd prototype && python -m http.server 8000
# http://localhost:8000
```

The prototype runs on mock data and nothing it does is saved. The real app kept its visual
language and most of the decisions below. Where the app went another way, a note says so.

---

## Pages

| File | What it is |
|---|---|
| `index.html` | Public landing page: hero, features and a call to action |
| `login.html` / `register.html` | Authentication: a visual split and a form |
| `dashboard.html` | The page after signing in: figures, cash flow, balances by currency, budgets, recent movements |
| `transactions.html` | Full list with search, combinable filters, grouping by day, multi-select and a detail panel |
| `categories.html` | The 53 categories and an editor with icon, colour, group and budget |
| `currencies.html` | Balances by currency, reconciliation, exposure, rates and recent conversions |
| `statistics.html` | Eight charts with a date filter, and a comparison table |
| `accounts.html` | Accounts (bank, cash, exchange, wallet) and cards |
| `budgets.html` | Budgets with progress and a month-end projection |
| `settings.html` | Profile, currencies, appearance, notices and data import |

**Shortcuts:** `Ctrl/Cmd + K` focuses the global search · `N` opens the new-movement dialog · `Esc` closes.

Light and dark themes, remembered in `localStorage`. Everything is responsive down to about 360 px.

---

## Structure

```
assets/css/app.css       Design system: tokens, buttons, forms, tables, badges
assets/css/shell.css     Sidebar, topbar, dialogs, drawers, the app grid
assets/css/landing.css   Public landing page and sign-in screens
assets/js/data.js        Demo data (categories, currencies, accounts, movements)
assets/js/app.js         Shared runtime: theme, formatting, dialogs, toasts, shell
assets/js/txmodal.js     New-movement dialog (all five types)
assets/js/charts.js      Chart.js configuration that follows the theme
```

The plan was to replace only `data.js` with real data and carry the rest of the presentation
layer across almost unchanged. The app did reuse the CSS. Pages became server-rendered PHP
views, and charts are drawn on the server as SVG, so Chart.js was dropped.

---

## Design decisions

### 1. Recording fees, cashback, interest and other small amounts

**They are not a movement type of their own. They are an ordinary expense or income with an
adjustment role.** A separate type would take them out of cash flow, yet they do change your
real money.

In the dialog, under *More details*, an **adjustment** picker offers six roles:

| Adjustment | Direction | Use |
|---|---|---|
| Fee | Expense | Charged by a bank, exchange or platform |
| Cashback | Income | Money back on an earlier purchase |
| Interest earned | Income | Yield on savings or staking |
| Interest paid | Expense | Card or loan interest |
| Refund | Income | A full or partial refund |
| Balance adjustment | Either | Matches the real balance to the recorded one |

Why it matters: marked as adjustments, they **count in the balance but stay out of spending
averages and trends**. Without that, $4.80 of cashback shows up as "income" and skews your
savings rate, and a $1.85 fee gets mixed into what you really spend on food. On
`statistics.html`, the *Exclude adjustments* switch controls this.

Rejected alternative: a fee field on every transaction. It works for conversions, where the
fee is part of the operation (and the dialog has one there). It does not work for stray fees
such as an ATM charge, which belong to no purchase.

### 2. Currency conversions and crypto buys and sells

They are modelled as **paired movements between two accounts**, not as an expense plus an
income. Changing 500 USDT into 1,955,000 COP did not make you poorer or richer: it moved value
between two of your own wallets.

Each paired operation stores:

- the source and destination accounts, each with its currency
- the amount that leaves and the amount that arrives
- **the rate applied**, and the market rate that day
- the resulting spread: what the exchange really charged you, shown on `currencies.html`
- the fee, in its own currency, recorded as an expense under *Fees*

The three paired types (*Transfer*, *Conversion*, *Crypto*) share one form because the
mechanics are the same. Only the explanation changes, and how the result is accounted for:

- **Transfer**: same currency, no result.
- **Conversion**: different currencies. The difference from the market goes to *exchange gain or loss*.
- **Crypto**: adjusts the position's average cost. When selling, the difference goes to *crypto gain or loss*.

For stablecoins the average cost is trivial (about 1 USD). For volatile coins the structure
already allows live pricing: `rate` only needs to come from a price feed.

*In the app:* paired movements, rates per day and the spread are built as described. Average
cost and gain or loss on crypto were left for later.

### 3. Balances by currency and reconciliation

`currencies.html` shows, for each currency, the **expected balance** (what your records say)
next to the **real balance** (what you actually have). A difference is marked in amber.

This answers the question "how much should I have in each currency?". If you record
everything, the two match. If not, the difference tells you how much is still unrecorded.
It is the equivalent of balancing the till, and it is what phone apps do not do.

You also see the **exchange-rate effect**: how much you gained or lost this month without moving
a cent, just because the currencies you hold moved. For someone paid in USDT who spends in COP,
that number is not noise.

*In the app:* reconciliation became per account (each account has one currency), on its own
page, with a balance adjustment to close a gap.

### 4. Charts

Each chart answers one concrete question. Charts that only decorate were left out.

| Chart | Question it answers |
|---|---|
| Net worth line | Am I going up? |
| Income and spending bars with a net savings line | How much do I keep each month? |
| Donut by category | Where does the money go? |
| **Stacked bars by currency over time** | Which currency am I burning fastest? *(specific to this use)* |
| Daily bars with a 7-day moving average | Am I on pace, or did this week run away? |
| Radar by weekday | Do weekends cost double? |
| Budget against spent bars | Am I keeping to the plan? |
| **Exchange-effect bars** | How much did currencies move my money without me doing anything? *(specific to this use)* |

The comparison table underneath closes the loop: this month against last month and the six-month
average, with a sparkline and a share of the total. It is the view closest to what a spreadsheet
does, but worked out for you.

### 5. Other decisions

- **Amount and currency are the main field.** It is what always changes; everything else has a
  sensible default. Optional fields (merchant, card, tags, note) are folded under
  *More details*, so quick entry stays at three taps.
- **Tags instead of more categories.** For one-off cuts (a trip, a project), tags keep the category
  list from growing out of control. Between 15 and 25 active categories is where reports stay
  readable.
- **Save and add another.** When entering a whole month at once, it saves closing and reopening the dialog.
- **Saved views.** Frequent filter combinations ("Nomad spending", "All in crypto") are one click
  away on `transactions.html`.
- **Reconciliation by account as well as by currency**, because 5,160,000 COP split between a bank and
  cash is not the same as holding it in one place.

---

## Notes for the implementation

These were written for the build and all of them were followed:

- **Always** store the amount in its original currency *and* the rate for that date. Never store
  only the converted value: if the reporting currency changes or a rate is corrected, the original
  is needed. Converted totals are derived, never the source of truth.
- Use integers (cents, satoshis) or `DECIMAL` for amounts, never `FLOAT`.
- A paired movement is two entries sharing one operation id. Each account's balance is then a
  single sum, and conversions balance by construction.
- A table of historical rates keyed by `(currency, date)`. Old conversions are valued against it,
  not against today's rate.
