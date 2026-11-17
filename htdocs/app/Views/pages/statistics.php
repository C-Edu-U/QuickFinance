<?php
/** @var App\Services\Statistics $stats */
/** @var App\Services\StatsFilters $f */
/** @var string $base  the user's base currency */
/** @var list<array<string, mixed>> $currencies */
/** @var string $today */

use App\Services\Statistics;
use App\Services\TransactionFilters;
use App\Support\Chart;

$s = $stats;
$v = $s->valuation;
$code = $v->base;
$pct = static fn (?float $x, bool $sign = false): string => $x === null ? '—'
    : ($sign && $x >= 0 ? '+' : ($x < 0 ? '−' : '')) . e(fmt_number(number_format(abs($x), 1, '.', ''), 1)) . ' %';
/** A change as a coloured note: $goodWhenUp says which direction is good news. */
$trend = static function (?float $change, bool $goodWhenUp) use ($pct): string {
    if ($change === null) {
        return '<span class="ink-3">' . e(t('statistics.no_previous')) . '</span>';
    }
    $good = $change >= 0 ? $goodWhenUp : !$goodWhenUp;
    return '<span class="fig ' . (abs($change) < 0.05 ? 'ink-3' : ($good ? 'credit' : 'debit')) . '">' . $pct($change, true) . '</span> ' . e(t('statistics.vs_previous'));
};

// Axis labels: the year is added where it changes, so long ranges stay readable.
$labels = [];
$years = array_unique(array_map(static fn ($b) => substr($b['from'], 0, 4), $s->buckets));
foreach ($s->buckets as $i => $b) {
    $p = $b['period'];
    $label = $p->shortLabel();
    if ($p->kind !== 'week' && $p->kind !== 'year' && count($years) > 1 && ($i === 0 || substr($b['from'], 5, 2) === '01' || ($p->kind === 'quarter' && substr($p->from, 5, 2) === '01'))) {
        $label .= ' ’' . substr($b['from'], 2, 2);
    }
    $labels[] = $label;
}
$titles = array_map(static fn ($b) => $b['period']->label(), $s->buckets);
$last = count($s->buckets) - 1;

$monthsShort = App\Core\Lang::group('dates.months_short');
$dayMonth = static fn (string $ymd): string => t('overview.day_month', ['day' => (int) substr($ymd, 8, 2), 'month' => (string) ($monthsShort[(int) substr($ymd, 5, 2) - 1] ?? '')]);
$sub = t('statistics.sub', ['from' => fmt_date($f->from), 'to' => fmt_date($f->to), 'days' => $f->days(), 'bucket' => t('statistics.buckets.' . $f->bucket())]);
$empty = abs($s->in) < 0.005 && abs($s->out) < 0.005 && abs($s->fees) < 0.005 && $s->compare === []
    && array_filter($s->worth, static fn ($w) => $w !== null && abs($w) >= 0.005) === [];
$ledgerFilters = TransactionFilters::fromQuery(['period' => 'custom', 'from' => $f->from, 'to' => $f->to]);
?>
<div id="statsPage">

<div class="folio">
  <div>
    <h1><?= e(t('nav.statistics')) ?></h1>
    <div class="sub"><?= e($sub) ?></div>
  </div>
</div>

<!-- Filters: range, currency, adjustments. Everything is in the URL. -->
<form class="filters" id="statsFilters" method="get" action="<?= e(url('/statistics')) ?>">
  <div class="seg" role="group" aria-label="<?= e(t('statistics.range')) ?>">
    <?php foreach (['30d', '3m', '6m', '1y', 'all'] as $r): ?>
      <a class="<?= $f->range === $r ? 'on' : '' ?>" href="<?= e($f->url(['range' => $r])) ?>"<?= $f->range === $r ? ' aria-current="true"' : '' ?>><?= e(t('statistics.ranges_short.' . $r)) ?></a>
    <?php endforeach; ?>
  </div>
  <div class="div d-none d-md-block"></div>
  <div class="d-flex align-items-center gap-2">
    <input type="hidden" name="range" value="custom">
    <input class="inp" type="date" name="from" value="<?= e($f->from) ?>" max="<?= e($today) ?>" style="width:auto" aria-label="<?= e(t('statistics.from')) ?>">
    <span class="ink-3">–</span>
    <input class="inp" type="date" name="to" value="<?= e($f->to) ?>" max="<?= e($today) ?>" style="width:auto" aria-label="<?= e(t('statistics.to')) ?>">
    <?php if ($f->currency !== 'all'): ?><input type="hidden" name="currency" value="<?= e($f->currency) ?>"><?php endif; ?>
    <?php if ($f->adjustments): ?><input type="hidden" name="adjustments" value="1"><?php endif; ?>
    <?php if ($f->compare === 'income'): ?><input type="hidden" name="compare" value="income"><?php endif; ?>
    <button class="btn btn-outline btn-sm" type="submit"><?= e(t('statistics.apply')) ?></button>
  </div>
  <div class="div d-none d-lg-block"></div>
  <div class="drop">
    <button class="chip<?= $f->currency !== 'all' ? ' on' : '' ?>" type="button" data-drop>
      <?= e($f->currency === 'all' ? t('statistics.all_currencies', ['code' => $base]) : t('statistics.only', ['code' => $f->currency])) ?> <i class="bi bi-chevron-down t-micro"></i>
    </button>
    <div class="drop-menu left">
      <div class="drop-lbl"><?= e(t('statistics.show')) ?></div>
      <a class="drop-i" href="<?= e($f->url(['currency' => null])) ?>"><?= e(t('statistics.all_currencies', ['code' => $base])) ?><?php if ($f->currency === 'all'): ?> <i class="bi bi-check2 tick"></i><?php endif; ?></a>
      <div class="drop-sep"></div>
      <?php foreach ($currencies as $c): ?>
        <a class="drop-i" href="<?= e($f->url(['currency' => $c['code']])) ?>"><?= e(t('statistics.only', ['code' => $c['code']])) ?><?php if ($f->currency === $c['code']): ?> <i class="bi bi-check2 tick"></i><?php endif; ?></a>
      <?php endforeach; ?>
    </div>
  </div>
  <label class="d-flex align-items-center gap-2 ms-auto" style="cursor:pointer">
    <span class="switch"><input type="checkbox" id="statsAdjustments" <?= $f->adjustments ? '' : 'checked' ?>
      data-on="<?= e($f->url(['adjustments' => null])) ?>" data-off="<?= e($f->url(['adjustments' => '1'])) ?>"><span class="tr"></span></span>
    <span class="t-fine ink-2"><?= e(t('statistics.exclude_adjustments')) ?></span>
  </label>
</form>

<?php if ($empty): ?>
  <div class="sheet" id="statsEmpty">
    <div class="empty">
      <h4><?= e(t('statistics.empty_title')) ?></h4>
      <p><?= e(t('statistics.empty_body')) ?></p>
    </div>
  </div>
<?php else: ?>

<!-- Headline: what was kept leads -->
<div class="statement settle mb-4">
  <div class="lead">
    <div class="read-lbl"><?= e(t('statistics.saved')) ?></div>
    <div class="t-total fig <?= $s->saved() < -0.005 ? 'debit' : 'credit' ?>" id="savedFig"><?= $v->figure($s->saved()) ?> <span class="ccy-code"><?= e($code) ?></span></div>
    <div class="read-note"><?= $trend(Statistics::change($s->saved(), $s->savedBefore()), true) ?></div>
  </div>
  <div class="reads">
    <div class="read">
      <div class="read-lbl"><?= e(t('statistics.per_month')) ?></div>
      <div class="read-val fig" id="perMonth"><?= $v->figure($s->perMonth()) ?></div>
      <div class="read-note"><?= $trend(Statistics::change($s->perMonth(), $s->perMonth(true)), false) ?></div>
    </div>
    <div class="read">
      <div class="read-lbl"><?= e(t('statistics.per_day')) ?></div>
      <div class="read-val fig" id="perDay"><?= $v->figure($s->perDay()) ?></div>
      <div class="read-note"><?= e(t('statistics.days', ['days' => $f->days()])) ?></div>
    </div>
    <div class="read">
      <div class="read-lbl"><?= e(t('statistics.fees')) ?></div>
      <div class="read-val fig <?= $s->fees >= 0.005 ? 'debit' : '' ?>" id="feesFig"><?= $v->figure($s->fees) ?></div>
      <div class="read-note">
        <?php if ($s->converted >= 0.005): ?>
          <?= str_replace(':pct', '<span class="fig">' . $pct($s->fees / $s->converted * 100) . '</span>', e(t('statistics.of_converted', ['amount' => $v->number($s->converted)]))) ?>
        <?php else: ?>
          <?= e(t('statistics.nothing_converted')) ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php if (!$s->complete): ?>
  <p class="t-fine ink-3 mb-4"><?= e(t('overview.incomplete', ['codes' => implode(', ', $v->missing())])) ?></p>
<?php endif; ?>

<div class="row g-4 mb-4">
  <!-- 1. Net worth -->
  <div class="col-xl-5">
    <div class="sheet h-100" id="worthCard">
      <div class="sheet-hd">
        <div>
          <h2 class="sheet-title"><?= e(t('statistics.worth')) ?></h2>
          <div class="note"><?= e(t('statistics.worth_note', ['code' => $code])) ?></div>
        </div>
      </div>
      <div class="sheet-bd">
        <?= Chart::render($labels, [['class' => 'cf-line', 'values' => $s->worth, 'kind' => 'area']],
            array_map(static fn ($t, $w) => $t . ' · ' . $v->number($w), $titles, $s->worth), ['zero' => false, 'on' => $last]) ?>
        <?= Chart::table(t('statistics.worth'), [t('statistics.period'), t('statistics.worth')],
            array_map(static fn ($t, $w) => [$t, $v->number($w)], $titles, $s->worth), 'worthData') ?>
      </div>
    </div>
  </div>

  <!-- 2. Money in and out -->
  <div class="col-xl-7">
    <div class="sheet h-100" id="flowCard">
      <div class="sheet-hd">
        <div>
          <h2 class="sheet-title"><?= e(t('overview.cashflow')) ?></h2>
          <div class="note"><?= e(t('statistics.flow_note', ['code' => $code])) ?></div>
        </div>
      </div>
      <div class="sheet-bd">
        <?= Chart::render($labels, [
            ['class' => 'cf-in', 'values' => array_column($s->flow, 'in')],
            ['class' => 'cf-out', 'values' => array_column($s->flow, 'out')],
            ['class' => 'cf-net', 'values' => array_column($s->flow, 'net'), 'kind' => 'line'],
        ], array_map(static fn ($t, $b) => $t . ' · ' . t('overview.money_in') . ' ' . $v->number($b['in']) . ' · ' . t('overview.money_out') . ' '
            . $v->number($b['out']) . ' · ' . t('overview.kept') . ' ' . $v->number($b['net']), $titles, $s->flow), ['on' => $last]) ?>
        <div class="cf-legend t-fine ink-2" aria-hidden="true">
          <span><i class="cf-key cf-key-in"></i><?= e(t('overview.money_in')) ?></span>
          <span><i class="cf-key cf-key-out"></i><?= e(t('overview.money_out')) ?></span>
          <span><i class="cf-key cf-key-net"></i><?= e(t('overview.kept')) ?></span>
        </div>
        <?= Chart::table(t('overview.cashflow'), [t('statistics.period'), t('overview.money_in'), t('overview.money_out'), t('overview.kept')],
            array_map(static fn ($t, $b) => [$t, $v->number($b['in']), $v->number($b['out']), $v->number($b['net'])], $titles, $s->flow), 'flowData') ?>
      </div>
    </div>
  </div>
</div>

<div class="row g-4 mb-4">
  <!-- 3. Spending by category -->
  <div class="col-xl-5">
    <div class="sheet h-100" id="categoriesCard">
      <div class="sheet-hd">
        <div>
          <h2 class="sheet-title"><?= e(t('overview.where')) ?></h2>
          <div class="note"><?= e(t('statistics.where_note', ['code' => $code])) ?></div>
        </div>
      </div>
      <?php if ($s->categories === []): ?>
        <div class="sheet-bd t-fine ink-3"><?= e(t('overview.no_spending')) ?></div>
      <?php else:
          $largest = $s->categories[0]['value'];
          $spentAll = array_sum(array_column($s->categories, 'value')) + $s->otherCategories;
          $rows = $s->categories;
          if ($s->otherCategories >= 0.005) {
              $rows[] = ['id' => null, 'name' => t('overview.other_categories'), 'color' => 'var(--ink-3)', 'value' => $s->otherCategories, 'other' => true];
          } ?>
        <div class="sheet-bd">
          <ul class="spend" id="categoryRows">
            <?php foreach ($rows as $c): ?>
              <li>
                <span class="spend-name">
                  <span class="swatch swatch-sm" style="background:<?= e($c['color']) ?>" aria-hidden="true"></span>
                  <?php if ($c['id'] !== null && $f->currency === 'all'): ?>
                    <a href="<?= e($ledgerFilters->url(['category' => [$c['id']]])) ?>"><?= e($c['name']) ?></a>
                  <?php else: ?>
                    <span><?= e($c['name']) ?></span>
                  <?php endif; ?>
                </span>
                <span class="meter spend-bar" aria-hidden="true"><span style="width:<?= number_format(min(100, $c['value'] / $largest * 100), 1, '.', '') ?>%;background:<?= empty($c['other']) ? 'var(--accent)' : 'var(--ink-3)' ?>"></span></span>
                <span class="spend-val fig"><?= $v->figure($c['value']) ?></span>
                <span class="spend-share fig t-fine ink-3"><?= $pct($spentAll > 0 ? $c['value'] / $spentAll * 100 : null) ?></span>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- 4. Spending by currency -->
  <div class="col-xl-7">
    <div class="sheet h-100" id="currencyCard">
      <div class="sheet-hd">
        <div>
          <h2 class="sheet-title"><?= e(t('statistics.by_currency')) ?></h2>
          <div class="note"><?= e(t('statistics.by_currency_note', ['code' => $code])) ?></div>
        </div>
      </div>
      <div class="sheet-bd">
        <?php if ($s->currencies === []): ?>
          <div class="t-fine ink-3"><?= e(t('overview.no_spending')) ?></div>
        <?php else:
            $series = [];
            foreach ($s->currencies as $k => $ccy) {
                $series[] = ['class' => 'cf-s' . ($ccy === 'other' ? 5 : $k), 'values' => $s->byCurrency[$ccy]];
            }
            $name = static fn (string $ccy): string => $ccy === 'other' ? t('statistics.other_currencies') : $ccy; ?>
          <?= Chart::render($labels, $series, array_map(static function ($t, $i) use ($s, $v, $name) {
              $parts = [$t];
              foreach ($s->currencies as $ccy) {
                  $parts[] = $name($ccy) . ' ' . $v->number($s->byCurrency[$ccy][$i]);
              }
              return implode(' · ', $parts);
          }, $titles, array_keys($titles)), ['stacked' => true, 'on' => $last]) ?>
          <div class="cf-legend t-fine ink-2" aria-hidden="true">
            <?php foreach ($s->currencies as $k => $ccy): ?>
              <span><i class="cf-key cf-s<?= $ccy === 'other' ? 5 : $k ?>"></i><?= e($name($ccy)) ?></span>
            <?php endforeach; ?>
          </div>
          <?= Chart::table(t('statistics.by_currency'), [t('statistics.period'), ...array_map($name, $s->currencies)],
              array_map(static fn ($t, $i) => [$t, ...array_map(static fn ($ccy) => $v->number($s->byCurrency[$ccy][$i]), $s->currencies)], $titles, array_keys($titles)), 'currencyData') ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<div class="row g-4 mb-4">
  <!-- 5. Daily pace -->
  <div class="col-xl-8">
    <div class="sheet h-100" id="dailyCard">
      <div class="sheet-hd">
        <div>
          <h2 class="sheet-title"><?= e(t('statistics.daily')) ?></h2>
          <div class="note"><?= e(count($s->daily) < $f->days() ? t('statistics.daily_note_last', ['days' => count($s->daily)]) : t('statistics.daily_note')) ?></div>
        </div>
      </div>
      <div class="sheet-bd">
        <?php
        $step = max(1, (int) ceil(count($s->daily) / 7));
        $dayLabels = [];
        foreach ($s->daily as $i => $d) {
            $dayLabels[] = ($i % $step === 0) ? $dayMonth($d['date']) : '';
        }
        ?>
        <?= Chart::render($dayLabels, [
            ['class' => 'cf-bar', 'values' => array_column($s->daily, 'value')],
            ['class' => 'cf-avg', 'values' => array_column($s->daily, 'average'), 'kind' => 'line'],
        ], array_map(static fn ($d) => fmt_date($d['date']) . ' · ' . $v->number($d['value']) . ' · ' . t('statistics.average_7') . ' ' . $v->number($d['average']), $s->daily)) ?>
        <div class="cf-legend t-fine ink-2" aria-hidden="true">
          <span><i class="cf-key cf-key-bar"></i><?= e(t('statistics.spent_day')) ?></span>
          <span><i class="cf-key cf-key-avg"></i><?= e(t('statistics.average_7')) ?></span>
        </div>
        <?= Chart::table(t('statistics.daily'), [t('statistics.day'), t('statistics.spent_day'), t('statistics.average_7')],
            array_map(static fn ($d) => [fmt_date($d['date']), $v->number($d['value']), $v->number($d['average'])], $s->daily), 'dailyData') ?>
      </div>
    </div>
  </div>

  <!-- 6. By weekday -->
  <div class="col-xl-4">
    <div class="sheet h-100" id="weekdayCard">
      <div class="sheet-hd">
        <div>
          <h2 class="sheet-title"><?= e(t('statistics.weekdays')) ?></h2>
          <div class="note"><?= e(t('statistics.weekdays_note')) ?></div>
        </div>
      </div>
      <div class="sheet-bd">
        <?php $dayNames = App\Core\Lang::group('dates.weekdays_short'); ?>
        <?= Chart::render(array_map(static fn ($w) => (string) ($dayNames[$w['day']] ?? ''), $s->weekdays), [
            ['class' => 'cf-ghost', 'values' => array_column($s->weekdays, 'previous')],
            ['class' => 'cf-bar-on', 'values' => array_column($s->weekdays, 'value')],
        ], array_map(static fn ($w) => (App\Core\Lang::group('dates.weekdays')[$w['day']] ?? '') . ' · ' . $v->number($w['value'])
            . ' · ' . t('statistics.before') . ' ' . $v->number($w['previous']), $s->weekdays)) ?>
        <div class="cf-legend t-fine ink-2" aria-hidden="true">
          <span><i class="cf-key cf-key-on"></i><?= e(t('statistics.this_range')) ?></span>
          <span><i class="cf-key cf-key-ghost"></i><?= e(t('statistics.before')) ?></span>
        </div>
        <?= Chart::table(t('statistics.weekdays'), [t('statistics.weekday'), t('statistics.this_range'), t('statistics.before')],
            array_map(static fn ($w) => [(string) (App\Core\Lang::group('dates.weekdays')[$w['day']] ?? ''), $v->number($w['value']), $v->number($w['previous'])], $s->weekdays), 'weekdayData') ?>
      </div>
    </div>
  </div>
</div>

<div class="row g-4 mb-4">
  <!-- 7. Budgets -->
  <div class="col-xl-7">
    <div class="sheet h-100" id="budgetCard">
      <div class="sheet-hd">
        <div>
          <h2 class="sheet-title"><?= e(t('overview.budgets')) ?></h2>
          <div class="note"><?= e(t('statistics.budgets_note', ['month' => $s->compareMonth->label()])) ?></div>
        </div>
        <a class="btn btn-quiet btn-sm" href="<?= e(url('/budgets?month=' . substr($s->compareMonth->from, 0, 7))) ?>"><?= e(t('overview.to_budgets')) ?></a>
      </div>
      <div class="sheet-bd">
        <?php if ($s->budgets === null): ?>
          <div class="t-fine ink-3"><?= e(t('statistics.budgets_currency', ['code' => $base])) ?></div>
        <?php elseif ($s->budgets->rows === []): ?>
          <div class="t-fine ink-3"><?= e(t('overview.budgets_empty')) ?></div>
        <?php else:
            $budRows = $s->budgets->rows;
            usort($budRows, static fn ($a, $b) => ($b['percent'] ?? -1) <=> ($a['percent'] ?? -1)); ?>
          <div id="budgetBars">
            <?php foreach ($budRows as $b):
                $color = ['over' => 'var(--debit)', 'near' => 'var(--flag)'][$b['status']] ?? 'var(--accent)'; ?>
              <div class="bud-row">
                <div class="d-flex align-items-baseline justify-content-between gap-3 mb-2">
                  <span class="d-flex align-items-center gap-2" style="min-width:0">
                    <span class="swatch swatch-sm" style="background:<?= e($b['color']) ?>" aria-hidden="true"></span>
                    <span class="t-body" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= e($b['name']) ?></span>
                  </span>
                  <span class="fig t-fine" style="white-space:nowrap">
                    <span class="w-600 <?= $b['status'] === 'over' ? 'debit' : '' ?>"><?= $v->figure($b['spent']) ?></span>
                    <span class="ink-3"> / <?= $v->figure($b['available']) ?> · <?= $pct($b['percent']) ?></span>
                  </span>
                </div>
                <div class="meter"><span style="width:<?= number_format(min(100, $b['percent'] ?? 0), 1, '.', '') ?>%;background:<?= $color ?>"></span></div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- 8. Exchange-rate effect -->
  <div class="col-xl-5">
    <div class="sheet h-100" id="fxCard">
      <div class="sheet-hd">
        <div>
          <h2 class="sheet-title"><?= e(t('statistics.fx')) ?></h2>
          <div class="note"><?= e(t('statistics.fx_note', ['code' => $code])) ?></div>
        </div>
      </div>
      <div class="sheet-bd">
        <?php if ($f->currency !== 'all'): ?>
          <div class="t-fine ink-3"><?= e(t('statistics.fx_one_currency')) ?></div>
        <?php else:
            $fxTotal = array_sum(array_filter($s->fx, static fn ($x) => $x !== null)); ?>
          <?= Chart::render($labels, [['class' => 'cf-fx', 'values' => $s->fx, 'signed' => true]],
              array_map(static fn ($t, $x) => $t . ' · ' . ($x === null ? '—' : ($x >= 0 ? '+' : '') . $v->number($x)), $titles, $s->fx), ['on' => $last]) ?>
          <div class="t-fine ink-2 mt-2"><?= str_replace(':amount', '<span class="fig ' . ($fxTotal >= 0 ? 'credit' : 'debit') . '">' . ($fxTotal >= 0 ? '+' : '') . $v->figure($fxTotal) . '</span>', e(t('statistics.fx_total'))) ?></div>
          <?= Chart::table(t('statistics.fx'), [t('statistics.period'), t('statistics.fx')],
              array_map(static fn ($t, $x) => [$t, $v->number($x)], $titles, $s->fx), 'fxData') ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<!-- Comparison: the last month of the range against the one before and the average -->
<?php
$m = $s->compareMonth;
$prevMonth = $m->previous();
$isIncome = $f->compare === 'income';
?>
<div class="sheet" id="compareCard">
  <div class="sheet-hd">
    <div>
      <h2 class="sheet-title"><?= e(t('statistics.compare')) ?></h2>
      <div class="note"><?= e($s->compareMonths > 1
          ? t('statistics.compare_note', ['month' => $m->label(), 'count' => $s->compareMonths])
          : ($s->compareMonths === 1 ? t('statistics.compare_note_one', ['month' => $m->label()])
          : t('statistics.compare_note_new', ['month' => $m->label()]))) ?></div>
    </div>
    <div class="seg" role="group" aria-label="<?= e(t('statistics.compare')) ?>">
      <a class="<?= $isIncome ? '' : 'on' ?>" href="<?= e($f->url(['compare' => null])) ?>"><?= e(t('statistics.spending')) ?></a>
      <a class="<?= $isIncome ? 'on' : '' ?>" href="<?= e($f->url(['compare' => 'income'])) ?>"><?= e(t('statistics.income')) ?></a>
    </div>
  </div>
  <?php if ($s->compare === []): ?>
    <div class="sheet-bd t-fine ink-3"><?= e(t('statistics.compare_empty')) ?></div>
  <?php else:
      $totalNow = array_sum(array_column($s->compare, 'current'));
      $totalPrev = array_sum(array_column($s->compare, 'previous'));
      $totalAvg = $s->compareMonths > 0 ? array_sum(array_map(static fn ($r) => $r['average'] ?? 0.0, $s->compare)) : null; ?>
    <div class="ledger-wrap">
      <table class="ledger" id="compareTable">
        <thead>
          <tr>
            <th style="width:1%"></th>
            <th><?= e(t('budgets.col_category')) ?></th>
            <th class="num"><?= e($m->shortLabel()) ?></th>
            <th class="num d-none d-sm-table-cell"><?= e($prevMonth->shortLabel()) ?></th>
            <th class="num d-none d-md-table-cell"><?= e(t('statistics.average_months', ['count' => $s->compareMonths])) ?></th>
            <th class="num"><?= e(t('statistics.change')) ?></th>
            <th class="d-none d-lg-table-cell" style="width:120px"><?= e(t('statistics.series')) ?></th>
            <th class="num d-none d-sm-table-cell"><?= e(t('statistics.share')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($s->compare as $c):
              $change = $c['average'] !== null ? Statistics::change($c['current'], $c['average']) : null;
              $good = $change !== null && ($isIncome ? $change >= 0 : $change <= 0); ?>
            <tr>
              <td style="padding-right:0"><span class="swatch" style="background:<?= e($c['color']) ?>" aria-hidden="true"></span></td>
              <td class="w-500"><?= e($c['name']) ?></td>
              <td class="num fig w-600"><?= $v->figure($c['current']) ?></td>
              <td class="num fig ink-2 d-none d-sm-table-cell"><?= $v->figure($c['previous']) ?></td>
              <td class="num fig ink-2 d-none d-md-table-cell"><?= $v->figure($c['average']) ?></td>
              <td class="num fig <?= $change === null || abs($change) < 0.05 ? 'ink-3' : ($good ? 'credit' : 'debit') ?>"><?= $pct($change, true) ?></td>
              <td class="d-none d-lg-table-cell"><?= Chart::spark($c['spark']) ?></td>
              <td class="num fig t-fine ink-3 d-none d-sm-table-cell"><?= $pct($c['share']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot>
          <tr>
            <td></td>
            <td class="colhead"><?= e(t('budgets.total')) ?></td>
            <td class="num fig"><?= $v->figure($totalNow) ?></td>
            <td class="num fig d-none d-sm-table-cell"><?= $v->figure($totalPrev) ?></td>
            <td class="num fig d-none d-md-table-cell"><?= $v->figure($totalAvg) ?></td>
            <td class="num fig"><?= $pct($totalAvg !== null ? Statistics::change($totalNow, $totalAvg) : null, true) ?></td>
            <td class="d-none d-lg-table-cell"></td>
            <td class="d-none d-sm-table-cell"></td>
          </tr>
        </tfoot>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php endif; ?>

</div>
