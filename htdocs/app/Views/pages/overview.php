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

// Short axis figures: 950, 3.9k, 1.2M (locale decimal mark).
$compact = static function (float $v): string {
    $a = abs($v);
    [$div, $unit] = $a >= 1e6 ? [1e6, 'M'] : ($a >= 1e3 ? [1e3, 'k'] : [1, '']);
    $dec = $div > 1 && $a / $div < 10 ? 1 : 0;
    return fmt_number(number_format($v / $div, $dec, '.', ''), $dec) . $unit;
};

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
                <?= App\Core\View::partial('reconcile-tag', ['count' => $o->reconcile->openByCurrency[$c['code']] ?? 0]) ?>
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
          <tr class="d-none d-sm-table-row">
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
    <!-- Cash flow: in and out per period; the line is what was kept -->
    <div class="sheet mb-4" id="cashflowCard">
      <div class="sheet-hd">
        <div>
          <h2 class="sheet-title"><?= e(t('overview.cashflow')) ?></h2>
          <div class="note"><?= e(t('overview.cashflow_note', ['count' => count($o->cashflow), 'kind' => t('overview.kinds_plural.' . $period->kind), 'code' => $base])) ?></div>
        </div>
      </div>
      <div class="sheet-bd">
        <?php
        $flow = $o->cashflow;
        $top = max(1.0, ...array_map(static fn ($f) => max($f['in'], $f['out'], $f['net']), $flow));
        $low = min(0.0, ...array_map(static fn ($f) => $f['net'], $flow));
        // A round top for the scale (1, 1.5, 2, 2.5, 3, 4, 5, 6 or 8 times a power of ten), halved for the middle line.
        $mag = 10 ** floor(log10($top));
        foreach ([1, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10] as $step) {
            if ($step * $mag >= $top) {
                $top = $step * $mag;
                break;
            }
        }
        $W = 600;
        $H = 160;
        $y = static fn (float $v): float => round($H * ($top - $v) / ($top - $low), 2);
        $gw = $W / count($flow);
        $bw = $gw * 0.28;
        // The lowest kept value gets a tick only when it sits clearly below zero (labels would overlap).
        $ticks = ($y($low) - $y(0)) / $H > 0.12 ? [$top, $top / 2, 0.0, $low] : [$top, $top / 2, 0.0];
        $points = [];
        ?>
        <div class="cf" aria-hidden="true">
          <div class="cf-plot">
            <?php foreach ($ticks as $g): ?>
              <span class="cf-tick fig" style="top:<?= number_format($y($g) / $H * 100, 2, '.', '') ?>%"><?= e($compact($g)) ?></span>
            <?php endforeach; ?>
            <svg viewBox="0 0 <?= $W ?> <?= $H ?>" preserveAspectRatio="none" focusable="false">
              <?php foreach ([$top, $top / 2] as $g): ?>
                <line class="cf-grid" x1="0" x2="<?= $W ?>" y1="<?= $y($g) ?>" y2="<?= $y($g) ?>" vector-effect="non-scaling-stroke"/>
              <?php endforeach; ?>
              <?php foreach ($flow as $i => $f):
                  $x = $i * $gw + $gw * 0.18;
                  $points[] = round($i * $gw + $gw / 2, 2) . ',' . $y($f['net']); ?>
                <g>
                  <title><?= e($f['period']->label() . ' · ' . t('overview.money_in') . ' ' . $valuation->number($f['in']) . ' · ' . t('overview.money_out') . ' ' . $valuation->number($f['out']) . ' · ' . t('overview.kept') . ' ' . $valuation->number($f['net'])) ?></title>
                  <rect class="cf-hit" x="<?= round($i * $gw, 2) ?>" y="0" width="<?= round($gw, 2) ?>" height="<?= $H ?>"/>
                  <rect class="cf-in" x="<?= round($x, 2) ?>" y="<?= $y($f['in']) ?>" width="<?= round($bw, 2) ?>" height="<?= max(0, $y(0) - $y($f['in'])) ?>"/>
                  <rect class="cf-out" x="<?= round($x + $bw + $gw * 0.04, 2) ?>" y="<?= $y($f['out']) ?>" width="<?= round($bw, 2) ?>" height="<?= max(0, $y(0) - $y($f['out'])) ?>"/>
                </g>
              <?php endforeach; ?>
              <line class="cf-zero" x1="0" x2="<?= $W ?>" y1="<?= $y(0) ?>" y2="<?= $y(0) ?>" vector-effect="non-scaling-stroke"/>
              <polyline class="cf-net" points="<?= implode(' ', $points) ?>" vector-effect="non-scaling-stroke"/>
            </svg>
          </div>
          <div class="cf-axis">
            <?php foreach ($flow as $f): ?>
              <span class="<?= $f['period']->from === $period->from ? 'on' : '' ?>"><?= e($f['period']->shortLabel()) ?></span>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="cf-legend t-fine ink-2" aria-hidden="true">
          <span><i class="cf-key cf-key-in"></i><?= e(t('overview.money_in')) ?></span>
          <span><i class="cf-key cf-key-out"></i><?= e(t('overview.money_out')) ?></span>
          <span><i class="cf-key cf-key-net"></i><?= e(t('overview.kept')) ?></span>
        </div>
        <table class="visually-hidden" id="cashflowData">
          <caption><?= e(t('overview.cashflow')) ?></caption>
          <thead><tr><th><?= e(t('overview.period')) ?></th><th><?= e(t('overview.money_in')) ?></th><th><?= e(t('overview.money_out')) ?></th><th><?= e(t('overview.kept')) ?></th></tr></thead>
          <tbody>
            <?php foreach ($flow as $f): ?>
              <tr><th><?= e($f['period']->label()) ?></th><td><?= e($valuation->number($f['in'])) ?></td><td><?= e($valuation->number($f['out'])) ?></td><td><?= e($valuation->number($f['net'])) ?></td></tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Budgets of the month the period ends in, the closest to their limit first -->
    <?php
    $bud = $o->budgets;
    $budRows = $bud->rows;
    usort($budRows, static fn (array $a, array $b) => ($b['percent'] ?? -1) <=> ($a['percent'] ?? -1));
    $overCount = count(array_filter($budRows, static fn (array $b) => $b['status'] === 'over'));
    $budMonth = ['month' => $bud->month->label(), 'count' => count($budRows), 'over' => $overCount];
    ?>
    <div class="sheet" id="budgetsCard">
      <div class="sheet-hd">
        <div>
          <h2 class="sheet-title"><?= e(t('overview.budgets')) ?></h2>
          <?php if ($budRows !== []): ?>
            <div class="note"><?= e(t($overCount > 0 ? 'overview.budgets_over' : (count($budRows) === 1 ? 'overview.budgets_note_one' : 'overview.budgets_note'), $budMonth)) ?></div>
          <?php endif; ?>
        </div>
        <a class="btn btn-quiet btn-sm" href="<?= e(url('/budgets?month=' . substr($bud->month->from, 0, 7))) ?>"><?= e(t('overview.to_budgets')) ?></a>
      </div>
      <?php if ($budRows === []): ?>
        <div class="sheet-bd t-fine ink-3"><?= e(t('overview.budgets_empty')) ?></div>
      <?php else: ?>
        <div class="sheet-bd" id="budgetRows">
          <?php foreach (array_slice($budRows, 0, 6) as $i => $b):
              $color = ['over' => 'var(--debit)', 'near' => 'var(--flag)'][$b['status']] ?? 'var(--accent)'; ?>
            <div class="bud-row" data-budget="<?= (int) $b['category_id'] ?>">
              <div class="d-flex align-items-baseline justify-content-between gap-3 mb-2">
                <span class="d-flex align-items-center gap-2" style="min-width:0">
                  <span class="swatch swatch-sm" style="background:<?= e($b['color']) ?>" aria-hidden="true"></span>
                  <span class="t-body" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= e($b['name']) ?></span>
                </span>
                <span class="fig t-fine" style="white-space:nowrap">
                  <span class="w-600 <?= $b['status'] === 'over' ? 'debit' : '' ?>"><?= $valuation->figure($b['spent']) ?></span>
                  <span class="ink-3"> / <?= e($b['available'] === null ? '—' : fmt_number(number_format($b['available'], 0, '.', ''), 0)) ?></span>
                </span>
              </div>
              <div class="meter"><span style="width:<?= number_format(min(100, $b['percent'] ?? 0), 1, '.', '') ?>%;background:<?= $color ?>"></span></div>
            </div>
          <?php endforeach; ?>
          <?php if (count($budRows) > 6): ?>
            <div class="t-fine ink-3 pt-3"><?= e(t('overview.budgets_more', ['count' => count($budRows) - 6])) ?></div>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Where it went: spending per category, fees included -->
<div class="sheet mt-4" id="categoriesCard">
  <div class="sheet-hd">
    <div>
      <h2 class="sheet-title"><?= e(t('overview.where')) ?></h2>
      <div class="note"><?= e(t('overview.where_note', ['code' => $base])) ?></div>
    </div>
    <a class="btn btn-quiet btn-sm" href="<?= e($o->filters()->url(['type' => 'expense'])) ?>"><?= e(t('overview.to_ledger')) ?></a>
  </div>
  <?php if ($o->categories === []): ?>
    <div class="sheet-bd t-fine ink-3"><?= e(t('overview.no_spending')) ?></div>
  <?php else:
      $largest = $o->categories[0]['value'];
      $spentAll = array_sum(array_column($o->categories, 'value')) + $o->otherCategories;
      $rows = $o->categories;
      if ($o->otherCategories >= 0.005) {
          $rows[] = ['id' => null, 'name' => t('overview.other_categories'), 'color' => 'var(--ink-3)', 'value' => $o->otherCategories, 'other' => true];
      } ?>
    <div class="sheet-bd">
      <ul class="spend" id="categoryRows">
        <?php foreach ($rows as $c):
            $share = $spentAll > 0 ? $c['value'] / $spentAll * 100 : 0.0; ?>
          <li>
            <span class="spend-name">
              <span class="swatch swatch-sm" style="background:<?= e($c['color']) ?>" aria-hidden="true"></span>
              <?php if ($c['id'] !== null): ?>
                <a href="<?= e($o->filters()->url(['category' => [$c['id']]])) ?>"><?= e($c['name']) ?></a>
              <?php else: ?>
                <span><?= e($c['name']) ?></span>
              <?php endif; ?>
            </span>
            <span class="meter spend-bar" aria-hidden="true"><span style="width:<?= number_format(min(100, $c['value'] / $largest * 100), 1, '.', '') ?>%;background:<?= empty($c['other']) ? 'var(--accent)' : 'var(--ink-3)' ?>"></span></span>
            <span class="spend-val fig"><?= $valuation->figure($c['value']) ?></span>
            <span class="spend-share fig t-fine ink-3"><?= $pct($share) ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>
</div>

</div>
