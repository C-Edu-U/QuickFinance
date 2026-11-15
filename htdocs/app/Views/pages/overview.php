<?php
/** @var App\Services\Valuation $valuation */
/** @var App\Services\Overview $overview */
/** @var App\Services\Period $period */
/** @var string $today */

use App\Services\MovementInput;
use App\Support\Decimal;

$o = $overview;
$base = $valuation->base;
$next = $period->next($today);
$left = $period->daysLeft($today);
$change = $o->change();
$percent = $o->changePercent();
$rate = $o->savingsRate();
$holdings = $o->holdings;
$signed = static fn (float $v): string => ($v >= 0 ? '+' : '') . $valuation->figure($v);
$pct = static fn (float $v, bool $sign = false): string => ($sign && $v >= 0 ? '+' : '')
    . e(fmt_number(number_format($v, 1, '.', ''), 1)) . ' %';

$count = $o->counts['all'] === 1 ? t('transactions.sub_one') : t('transactions.sub', ['count' => $o->counts['all']]);
$sub = t('overview.sub', ['from' => fmt_date($period->from), 'to' => fmt_date($period->to), 'count' => $count]);
if ($left !== null) {
    $sub .= ' · ' . ($left === 0 ? t('overview.last_day') : ($left === 1 ? t('overview.left_one') : t('overview.left', ['days' => $left])));
}
?>
<div id="overviewPage">

<div class="folio">
  <div>
    <h1><?= e($period->label()) ?></h1>
    <div class="sub"><?= e($sub) ?></div>
  </div>
  <div class="folio-acts">
    <div class="seg" role="group" aria-label="<?= e(t('overview.kinds_label')) ?>">
      <?php foreach (App\Services\Period::KINDS as $kind): ?>
        <a class="<?= $kind === $period->kind ? 'on' : '' ?>" href="<?= e(url('/dashboard' . $period->as($kind, $today)->query())) ?>"
           <?= $kind === $period->kind ? 'aria-current="true"' : '' ?>><?= e(t('overview.kinds.' . $kind)) ?></a>
      <?php endforeach; ?>
    </div>
    <a class="btn btn-quiet btn-icon" href="<?= e(url('/dashboard' . $period->previous()->query())) ?>" aria-label="<?= e(t('overview.previous')) ?>"><i class="bi bi-chevron-left"></i></a>
    <?php if ($next !== null): ?>
      <a class="btn btn-quiet btn-icon" href="<?= e(url('/dashboard' . $next->query())) ?>" aria-label="<?= e(t('overview.next')) ?>"><i class="bi bi-chevron-right"></i></a>
    <?php endif; ?>
  </div>
</div>

<!-- Statement band: one figure leads, three readings follow -->
<div class="statement settle mb-4">
  <div class="lead">
    <div class="read-lbl"><?= e(t('overview.net_worth')) ?></div>
    <div class="t-total fig" id="netWorth"><?= $valuation->figure($o->netWorth) ?> <span class="ccy-code"><?= e($base) ?></span></div>
    <div class="read-note">
      <?php if ($change !== null && abs($change) >= 0.005): ?>
        <?php $what = '<span class="fig ' . ($change >= 0 ? 'credit' : 'debit') . '">' . $signed($change) . '</span>'
            . ($percent !== null ? ' · <span class="fig">' . $pct($percent, true) . '</span>' : ''); ?>
        <?= str_replace(':change', $what, e(t('overview.change', ['date' => fmt_date($period->previous()->to)]))) ?>
      <?php else: ?>
        <?= e(t('overview.no_change', ['date' => fmt_date(min($period->to, $today))])) ?>
      <?php endif; ?>
    </div>
  </div>
  <div class="reads">
    <div class="read">
      <div class="read-lbl"><?= e(t('overview.money_in')) ?></div>
      <div class="read-val fig credit" id="sumIn"><?= $valuation->figure($o->totals->in) ?></div>
      <div class="read-note"><?= e($o->counts['income'] === 1 ? t('overview.in_note_one') : t('overview.in_note', ['count' => $o->counts['income']])) ?></div>
    </div>
    <div class="read">
      <div class="read-lbl"><?= e(t('overview.money_out')) ?></div>
      <div class="read-val fig debit" id="sumOut"><?= $valuation->figure($o->totals->out) ?></div>
      <div class="read-note"><?= e($o->counts['expense'] === 1 ? t('overview.out_note_one') : t('overview.out_note', ['count' => $o->counts['expense']])) ?></div>
    </div>
    <div class="read">
      <div class="read-lbl"><?= e(t('overview.kept')) ?></div>
      <div class="read-val fig <?= $o->totals->net() < -0.005 ? 'debit' : '' ?>" id="sumNet"><?= $valuation->figure($o->totals->net()) ?></div>
      <div class="read-note">
        <?php if ($rate !== null): ?>
          <?= str_replace(':rate', '<span class="fig">' . $pct($rate) . '</span>', e(t('overview.savings'))) ?>
        <?php else: ?>
          <?= e(t('overview.no_income')) ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php if ($valuation->missing() !== []): ?>
  <p class="t-fine ink-3 mb-4"><?= e(t('overview.incomplete', ['codes' => implode(', ', $valuation->missing())])) ?></p>
<?php endif; ?>

<!-- Balance per currency, in the order of the currency list -->
<div class="sheet mb-4">
  <div class="sheet-hd">
    <div>
      <h2 class="sheet-title"><?= e(t('overview.by_currency')) ?></h2>
      <div class="note"><?= e(t('overview.by_currency_note')) ?></div>
    </div>
    <a class="btn btn-quiet btn-sm" href="<?= e(url('/currencies?month=' . substr(min($period->to, $today), 0, 7))) ?>"><?= e(t('overview.to_currencies')) ?></a>
  </div>
  <?php if ($holdings->currencies === []): ?>
    <div class="sheet-bd t-fine ink-3">
      <?= e(t('overview.no_accounts')) ?> <a href="<?= e(url('/accounts')) ?>"><?= e(t('overview.add_account')) ?></a>
    </div>
  <?php else: ?>
    <div class="ledger-wrap">
      <table class="ledger" id="ccyTable">
        <thead>
          <tr>
            <th><?= e(t('currencies.col_currency')) ?></th>
            <th class="num d-none d-md-table-cell"><?= e(t('currencies.col_in')) ?></th>
            <th class="num d-none d-md-table-cell"><?= e(t('currencies.col_out')) ?></th>
            <th class="num"><?= e(t('currencies.col_balance')) ?></th>
            <th class="num d-none d-sm-table-cell"><?= e(t('currencies.col_value', ['code' => $base])) ?></th>
            <th class="num d-none d-lg-table-cell" style="width:1%"><?= e(t('currencies.col_share')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($holdings->currencies as $c):
              $share = $holdings->total > 0 && $c['value'] !== null ? max(0.0, $c['value'] / $holdings->total * 100) : null; ?>
            <tr data-currency="<?= e($c['code']) ?>">
              <td>
                <span class="w-500"><?= e($c['code']) ?></span>
                <span class="t-fine ink-3 ms-2 d-none d-sm-inline"><?= e($c['name']) ?></span>
                <?php if ($c['type'] !== 'fiat'): ?><span class="ccy-code ms-2"><?= e($c['type']) ?></span><?php endif; ?>
              </td>
              <td class="num fig ink-2 d-none d-md-table-cell"><?= !Decimal::isZero($c['in']) ? fmt_figure($c['in'], $c['decimals']) : '<span class="ink-3">—</span>' ?></td>
              <td class="num fig ink-2 d-none d-md-table-cell"><?= !Decimal::isZero($c['out']) ? fmt_figure($c['out'], $c['decimals']) : '<span class="ink-3">—</span>' ?></td>
              <td class="num fig w-600"><?= fmt_figure($c['balance'], $c['decimals']) ?></td>
              <td class="num fig d-none d-sm-table-cell"><?= $valuation->figure($c['value']) ?></td>
              <td class="num fig t-fine ink-3 d-none d-lg-table-cell"><?= $share !== null ? $pct($share) : '' ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot>
          <tr>
            <td class="colhead"><?= e(t('overview.total')) ?></td>
            <td class="d-none d-md-table-cell"></td>
            <td class="d-none d-md-table-cell"></td>
            <td></td>
            <td class="num fig w-600 d-none d-sm-table-cell"><?= $valuation->figure($holdings->total) ?> <span class="ccy-code"><?= e($base) ?></span></td>
            <td class="num fig t-fine ink-3 d-none d-lg-table-cell">100 %</td>
          </tr>
        </tfoot>
      </table>
    </div>
  <?php endif; ?>
</div>

<div class="row g-4">
  <!-- Latest movements of the period; a row opens it for editing -->
  <div class="col-xl-7">
    <div class="sheet h-100">
      <div class="sheet-hd">
        <div>
          <h2 class="sheet-title"><?= e(t('overview.recent')) ?></h2>
          <div class="note"><?= e(t('overview.recent_note', ['count' => App\Services\Overview::RECENT])) ?></div>
        </div>
        <a class="btn btn-quiet btn-sm" href="<?= e($o->filters()->url()) ?>"><?= e(t('overview.to_ledger')) ?></a>
      </div>
      <?php if ($o->recent === []): ?>
        <div class="sheet-bd t-fine ink-3"><?= e(t('overview.no_movements')) ?></div>
      <?php else: ?>
        <div class="ledger-wrap">
          <table class="ledger">
            <tbody id="recentRows">
              <?php foreach ($o->recent as $r):
                  $paired = in_array($r['type'], MovementInput::PAIRED, true);
                  $title = $r['description'] !== '' ? $r['description']
                      : ($paired ? $r['currency_code'] . ' → ' . $r['to_currency_code'] : (string) $r['category_name']);
                  $meta = array_filter([
                      fmt_date((string) $r['occurred_on']),
                      $paired ? t('movements.types.' . $r['type']) : (string) $r['category_name'],
                      $r['account_name'] . ($paired ? ' → ' . $r['to_account_name'] : ''),
                      $r['adjustment'] !== null ? t('movements.adjustments.' . $r['adjustment']) : null,
                  ]);
                  $tone = $r['type'] === 'income' ? 'credit' : ($r['type'] === 'expense' ? 'debit' : '');
                  $amount = ltrim((string) $r['amount'], '-');
                  $inBase = !$paired && $r['currency_code'] !== $base
                      ? $valuation->toBase($amount, (string) $r['currency_code'], (string) $r['occurred_on']) : null;
              ?>
                <tr class="tx-row" data-open="<?= (int) $r['id'] ?>" tabindex="0" style="cursor:pointer"
                    aria-label="<?= e(t('transactions.open', ['name' => $title])) ?>">
                  <td style="width:1%;padding-right:0">
                    <?php if ($paired): ?>
                      <span class="mark mark-accent" style="height:16px" aria-hidden="true"></span>
                    <?php else: ?>
                      <span class="swatch" style="background:<?= e((string) $r['category_color']) ?>" aria-hidden="true"></span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <div class="w-500"><?= e($title) ?></div>
                    <div class="t-fine ink-3"><?= e(implode(' · ', $meta)) ?></div>
                  </td>
                  <td class="num">
                    <span class="fig w-600 <?= $tone ?>"><?= $r['type'] === 'income' ? '+' : ($r['type'] === 'expense' ? '−' : '') ?><?= fmt_figure($amount, (int) $r['decimals']) ?></span>
                    <span class="ccy-code ms-1"><?= e($r['currency_code']) ?></span>
                    <?php if ($paired): ?>
                      <div class="t-fine ink-3 fig">→ <?= e(fmt_number((string) $r['to_amount'], (int) $r['to_decimals'])) ?> <?= e((string) $r['to_currency_code']) ?></div>
                    <?php elseif ($inBase !== null): ?>
                      <div class="t-fine ink-3 fig"><?= e($valuation->number($inBase)) ?> <?= e($base) ?></div>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="col-xl-5">
    <!-- Budgets: filled once the Budgets module exists -->
    <div class="sheet" id="budgetsCard">
      <div class="sheet-hd">
        <div>
          <h2 class="sheet-title"><?= e(t('overview.budgets')) ?></h2>
        </div>
        <a class="btn btn-quiet btn-sm" href="<?= e(url('/budgets')) ?>"><?= e(t('overview.to_budgets')) ?></a>
      </div>
      <div class="sheet-bd t-fine ink-3"><?= e(t('overview.budgets_empty')) ?></div>
    </div>
  </div>
</div>

</div>
