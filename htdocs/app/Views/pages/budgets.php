<?php
/** @var App\Services\Valuation $valuation */
/** @var App\Services\BudgetReport $report */
/** @var App\Services\Period $month */
/** @var string $today */
/** @var list<array<string, mixed>> $categories  active expense categories */

$r = $report;
$base = $valuation->base;
$dec = $valuation->decimals;
$next = $month->next($today);
$left = $month->daysLeft($today);
$json = static fn (mixed $v): string => e(json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
$pct = static fn (?float $v): string => $v === null ? '—' : e(fmt_number(number_format($v, 0, '.', ''), 0)) . ' %';
$money = static fn (?float $v): string => $v === null ? '' : $valuation->number($v);
$percent = $r->percent();
$monthKey = substr($month->from, 0, 7);
$carried = array_sum(array_column($r->rows, 'carried'));

$sub = $month->label();
if ($left !== null) {
    $sub .= ' · ' . ($left === 0 ? t('overview.last_day') : ($left === 1 ? t('overview.left_one') : t('overview.left', ['days' => $left])));
}
$averageLabel = match (true) {
    $r->historyMonths === 0 => t('budgets.average_none'),
    $r->historyMonths === 1 => t('budgets.average_one'),
    default                 => t('budgets.average', ['count' => $r->historyMonths]),
};

// For the editor: what each category spent, and the budgets already set.
$strings = [
    'new'           => t('budgets.new'),
    'edit'          => t('budgets.edit'),
    'room'          => t('budgets.verdict_room'),
    'tight'         => t('budgets.verdict_tight'),
    'replaces'      => t('budgets.replaces'),
    'categoryHint'  => t('budgets.category_hint'),
    'confirmDelete' => t('budgets.confirm_delete'),
];
$history = [];
foreach ($r->history as $id => $h) {
    $history[$id] = ['spent' => round($h['spent'], $dec), 'average' => $h['average'] === null ? null : round($h['average'], $dec)];
}
$existing = [];
foreach ($r->rows as $b) {
    $existing[$b['category_id']] = $money($b['limit']);
}
$groups = [];
foreach ($categories as $c) {
    $groups[$c['group_name'] !== '' ? $c['group_name'] : t('categories.no_group')][] = $c;
}

$status = static fn (array $b): string => ['over' => 'var(--debit)', 'near' => 'var(--flag)'][$b['status']] ?? 'var(--accent)';
// Progress bar, with a tick where an even pace would be today (this month only).
$meter = static fn (array $b): string => '<div class="bmeter"><div class="meter"><span style="width:'
    . number_format(min(100, $b['percent'] ?? 0), 1, '.', '') . '%;background:' . $status($b) . '"></span></div>'
    . ($r->current ? '<i class="bmeter-pace" style="left:' . number_format($r->pace(), 1, '.', '') . '%" aria-hidden="true"></i>' : '')
    . '</div>';
?>
<div id="budgetPage" data-strings="<?= $json($strings) ?>" data-history="<?= $json((object) $history) ?>"
     data-existing="<?= $json((object) $existing) ?>" data-month="<?= e($monthKey) ?>" data-decimals="<?= $dec ?>"
     data-history-months="<?= $r->historyMonths ?>">

<div class="folio">
  <div>
    <h1><?= e(t('nav.budgets')) ?></h1>
    <div class="sub"><?= e($sub) ?></div>
  </div>
  <div class="folio-acts">
    <a class="btn btn-quiet btn-icon" href="<?= e(url('/budgets?month=' . substr($month->previous()->from, 0, 7))) ?>" aria-label="<?= e(t('budgets.previous')) ?>"><i class="bi bi-chevron-left"></i></a>
    <?php if ($next !== null): ?>
      <a class="btn btn-quiet btn-icon" href="<?= e(url('/budgets?month=' . substr($next->from, 0, 7))) ?>" aria-label="<?= e(t('budgets.next')) ?>"><i class="bi bi-chevron-right"></i></a>
    <?php endif; ?>
    <button class="btn btn-primary" type="button" data-budget-new><?= e(t('budgets.new')) ?></button>
  </div>
</div>

<?php if ($r->rows === []): ?>
  <div class="sheet mb-4" id="budgetsEmpty">
    <div class="empty">
      <h4><?= e(t('budgets.empty_title')) ?></h4>
      <p><?= e(t('budgets.empty_body')) ?></p>
    </div>
  </div>
<?php else: ?>

<!-- Statement band: what is left leads; budgeted, spent and the projection follow -->
<div class="statement settle mb-4">
  <div class="lead">
    <div class="read-lbl"><?= e(t('budgets.available')) ?></div>
    <div class="t-total fig <?= $r->available - $r->spent < -0.005 ? 'debit' : '' ?>" id="availFig"><?= $valuation->figure($r->available - $r->spent) ?> <span class="ccy-code"><?= e($base) ?></span></div>
    <div class="read-note">
      <?php if ($r->current): ?>
        <?= strtr(e(t('budgets.pace_note')), [':spent' => '<span class="fig">' . $pct($percent) . '</span>', ':pace' => '<span class="fig">' . $pct($r->pace()) . '</span>']) ?>
      <?php else: ?>
        <?= str_replace(':spent', '<span class="fig">' . $pct($percent) . '</span>', e(t('budgets.closed_note'))) ?>
      <?php endif; ?>
    </div>
  </div>
  <div class="reads">
    <div class="read">
      <div class="read-lbl"><?= e(t('budgets.budgeted')) ?></div>
      <div class="read-val fig" id="plannedFig"><?= $valuation->figure($r->available) ?></div>
      <div class="read-note">
        <?php if ($carried >= 0.005): ?>
          <?= str_replace(':amount', '<span class="fig">' . $valuation->figure($carried) . '</span>', e(t('budgets.carried_note'))) ?>
        <?php else: ?>
          <?= e(count($r->rows) === 1 ? t('budgets.count_one') : t('budgets.count', ['count' => count($r->rows)])) ?>
        <?php endif; ?>
      </div>
    </div>
    <div class="read">
      <div class="read-lbl"><?= e(t('budgets.spent')) ?></div>
      <div class="read-val fig" id="spentFig"><?= $valuation->figure($r->spent) ?></div>
      <div class="read-note"><?= str_replace(':pct', '<span class="fig">' . $pct($percent) . '</span>', e(t('budgets.of_total'))) ?></div>
    </div>
    <div class="read">
      <div class="read-lbl"><?= e(t($r->current ? 'budgets.projection' : 'budgets.final')) ?></div>
      <?php $gap = $r->projected - $r->available; ?>
      <div class="read-val fig <?= $gap > 0.005 ? 'debit' : 'credit' ?>" id="projFig"><?= $valuation->figure($r->projected) ?></div>
      <div class="read-note" id="projNote">
        <?php if ($gap > 0.005): ?>
          <?= str_replace(':amount', '<span class="fig debit">+' . $valuation->figure($gap) . '</span>', e(t('budgets.over_plan'))) ?>
        <?php else: ?>
          <?= str_replace(':amount', '<span class="fig credit">' . $valuation->figure(-$gap) . '</span>', e(t('budgets.under_plan'))) ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php if ($r->incomplete): ?>
  <p class="t-fine ink-3 mb-4"><?= e(t('budgets.incomplete')) ?></p>
<?php endif; ?>

<!-- One row per budget -->
<div class="sheet mb-4">
  <div class="sheet-hd">
    <div>
      <h2 class="sheet-title"><?= e(t('budgets.by_category')) ?></h2>
      <div class="note">
        <?= e($r->current
            ? t('budgets.day_note', ['day' => $r->day, 'days' => $r->days, 'pace' => fmt_number(number_format($r->pace(), 0, '.', ''), 0)])
            : t('budgets.closed')) ?>
      </div>
    </div>
  </div>
  <div class="ledger-wrap">
    <table class="ledger" id="budgetTable">
      <thead>
        <tr>
          <th style="width:1%"></th>
          <th><?= e(t('budgets.col_category')) ?></th>
          <th class="num"><?= e(t('budgets.col_spent')) ?></th>
          <th class="num d-none d-sm-table-cell"><?= e(t('budgets.col_limit')) ?></th>
          <th class="num"><?= e(t('budgets.col_left')) ?></th>
          <th style="width:130px" class="d-none d-sm-table-cell"><?= e(t('budgets.col_progress')) ?></th>
          <th class="num d-none d-md-table-cell"><?= e(t($r->current ? 'budgets.col_projection' : 'budgets.col_average')) ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($r->rows as $b):
            $over = $b['status'] === 'over'; ?>
          <tr data-budget="<?= $json(['id' => $b['id'], 'category_id' => $b['category_id'], 'name' => $b['name'], 'amount' => $money($b['limit']), 'rollover' => $b['rollover']]) ?>"
              tabindex="0" style="cursor:pointer" aria-label="<?= e(t('common.edit') . ' ' . $b['name']) ?>">
            <td style="padding-right:0"><span class="mark <?= $over ? 'mark-flag' : '' ?>" style="height:18px"></span></td>
            <td>
              <span class="d-inline-flex align-items-center gap-2">
                <span class="swatch" style="background:<?= e($b['color']) ?>" aria-hidden="true"></span>
                <span class="w-500"><?= e($b['name']) ?></span>
              </span>
              <div class="t-fine ink-3">
                <?= e($b['group_name'] !== '' ? $b['group_name'] : t('categories.no_group')) ?>
                <?php if ($b['rollover']): ?> · <?= e(t('budgets.rolls_over')) ?><?php endif; ?>
                <?php if ($b['archived']): ?> · <?= e(t('common.archived')) ?><?php endif; ?>
              </div>
              <div class="d-sm-none mt-2" aria-hidden="true"><?= $meter($b) ?></div>
            </td>
            <td class="num fig w-600 <?= $over ? 'debit' : '' ?>"><?= $valuation->figure($b['spent']) ?></td>
            <td class="num fig ink-2 d-none d-sm-table-cell">
              <?= $valuation->figure($b['available']) ?>
              <?php if ($b['carried'] >= 0.005): ?>
                <div class="t-fine ink-3"><?= str_replace(':amount', $valuation->figure($b['carried']), e(t('budgets.carried'))) ?></div>
              <?php endif; ?>
            </td>
            <td class="num fig <?= $over ? 'debit' : '' ?>"><?= $valuation->figure($b['left']) ?></td>
            <td class="d-none d-sm-table-cell">
              <?= $meter($b) ?>
              <div class="t-fine ink-3 fig mt-1"><?= $pct($b['percent']) ?></div>
            </td>
            <td class="num fig d-none d-md-table-cell <?= $r->current && $b['projected_over'] ? 'debit' : 'ink-2' ?>">
              <?= $r->current ? $valuation->figure($b['projected']) : $valuation->figure($b['average']) ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr>
          <td></td>
          <td class="colhead"><?= e(t('budgets.total')) ?></td>
          <td class="num fig"><?= $valuation->figure($r->spent) ?></td>
          <td class="num fig d-none d-sm-table-cell"><?= $valuation->figure($r->available) ?></td>
          <td class="num fig <?= $r->available - $r->spent < -0.005 ? 'debit' : '' ?>"><?= $valuation->figure($r->available - $r->spent) ?></td>
          <td class="d-none d-sm-table-cell"><div class="t-fine ink-3 fig"><?= $pct($percent) ?></div></td>
          <td class="num fig d-none d-md-table-cell <?= $r->current && $r->projected > $r->available + 0.005 ? 'debit' : '' ?>"><?= $r->current ? $valuation->figure($r->projected) : '' ?></td>
        </tr>
      </tfoot>
    </table>
  </div>
</div>
<?php endif; ?>

<!-- Spending this month in categories without a limit -->
<?php if ($r->unbudgeted !== [] || $r->rows !== []): ?>
<div class="sheet" id="unbudgetedCard">
  <div class="sheet-hd">
    <div>
      <h2 class="sheet-title"><?= e(t('budgets.without')) ?></h2>
      <div class="note"><?= e(t('budgets.without_note')) ?></div>
    </div>
  </div>
  <div class="ledger-wrap">
    <table class="ledger">
      <thead>
        <tr>
          <th style="width:1%"></th>
          <th><?= e(t('budgets.col_category')) ?></th>
          <th class="num"><?= e(t('budgets.col_month')) ?></th>
          <th class="num d-none d-sm-table-cell"><?= e($averageLabel) ?></th>
          <th class="num" style="width:150px"></th>
        </tr>
      </thead>
      <tbody id="unbudgetedRows">
        <?php foreach ($r->unbudgeted as $u):
            $suggest = (float) ceil(max($u['average'] ?? 0.0, $u['spent'])); ?>
          <tr>
            <td style="padding-right:0"><span class="swatch" style="background:<?= e($u['color']) ?>" aria-hidden="true"></span></td>
            <td>
              <div class="w-500"><?= e($u['name']) ?></div>
              <div class="t-fine ink-3"><?= e($u['group_name'] !== '' ? $u['group_name'] : t('categories.no_group')) ?></div>
            </td>
            <td class="num fig w-600"><?= $valuation->figure($u['spent']) ?></td>
            <td class="num fig ink-3 d-none d-sm-table-cell"><?= $valuation->figure($u['average']) ?></td>
            <td class="num">
              <?php if (!$u['archived']): ?>
                <button class="btn btn-outline btn-sm" type="button" data-budget-set="<?= (int) $u['category_id'] ?>"
                        data-suggest="<?= e($valuation->number($suggest)) ?>"><?= e(t('budgets.set_limit')) ?></button>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if ($r->unbudgeted === []): ?>
          <tr><td colspan="5"><div class="empty"><h4><?= e(t('budgets.all_set_title')) ?></h4><p><?= e(t('budgets.all_set_body')) ?></p></div></td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

</div>

<!-- Budget editor -->
<div class="veil" id="budgetModal" role="dialog" aria-modal="true" aria-labelledby="budgetModalTitle">
  <form class="dlg" id="budgetForm" novalidate onclick="event.stopPropagation()">
    <div class="dlg-hd">
      <div>
        <h2 id="budgetModalTitle" class="sheet-title"><?= e(t('budgets.new')) ?></h2>
        <div class="sub"><?= e(t('budgets.editor_sub')) ?></div>
      </div>
      <button class="btn btn-quiet btn-icon" type="button" onclick="closeModal('budgetModal')" aria-label="<?= e(t('common.close')) ?>"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="dlg-bd">
      <div class="field" id="bgCatField">
        <label class="lbl" for="bgCat"><?= e(t('budgets.category')) ?> <span class="req">*</span></label>
        <select class="sel" id="bgCat" name="category_id">
          <option value=""><?= e(t('budgets.choose_category')) ?></option>
          <?php foreach ($groups as $group => $items): ?>
            <optgroup label="<?= e($group) ?>">
              <?php foreach ($items as $c): ?>
                <option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option>
              <?php endforeach; ?>
            </optgroup>
          <?php endforeach; ?>
        </select>
        <span class="hint" id="bgCatHint"><?= e(t('budgets.category_hint')) ?></span>
      </div>
      <div class="field" id="bgCatFixed" hidden>
        <span class="lbl"><?= e(t('budgets.category')) ?></span>
        <div class="t-body w-500" id="bgCatName"></div>
      </div>

      <div class="field">
        <label class="lbl" for="bgAmount"><?= e(t('budgets.limit')) ?> <span class="req">*</span></label>
        <div class="joint">
          <input class="inp inp-num" id="bgAmount" name="amount" inputmode="decimal" autocomplete="off" placeholder="<?= e(fmt_number('0', $dec)) ?>">
          <span class="unit"><?= e($base) ?></span>
        </div>
        <span class="hint"><?= e(t('budgets.limit_hint')) ?></span>
      </div>

      <!-- How the limit compares with what the category really spends -->
      <div class="bg-read">
        <div class="colhead" style="margin-bottom:var(--s-3)"><?= e(t('budgets.history')) ?></div>
        <table class="ledger" style="margin:0">
          <tbody>
            <tr>
              <td class="t-fine ink-3" style="padding-left:0"><?= e(t('budgets.spent_month', ['month' => $month->label()])) ?></td>
              <td class="num fig" style="padding-right:0" id="bgSpent">—</td>
            </tr>
            <tr>
              <td class="t-fine ink-3" style="padding-left:0"><?= e($averageLabel) ?></td>
              <td class="num fig" style="padding-right:0" id="bgAvg">—</td>
            </tr>
            <tr>
              <td class="t-fine ink-3" style="padding-left:0"><?= e(t('budgets.with_limit')) ?></td>
              <td class="num fig w-600" style="padding-right:0" id="bgVerdict">—</td>
            </tr>
          </tbody>
        </table>
      </div>

      <label class="d-flex align-items-center gap-3" style="cursor:pointer">
        <span class="switch"><input type="checkbox" name="rollover"><span class="tr"></span></span>
        <span class="t-body"><?= e(t('budgets.rollover')) ?></span>
      </label>
    </div>
    <div class="dlg-ft">
      <button class="btn btn-danger-quiet start" type="button" id="budgetDelete" hidden><?= e(t('common.delete')) ?></button>
      <button class="btn btn-quiet" type="button" onclick="closeModal('budgetModal')"><?= e(t('common.cancel')) ?></button>
      <button class="btn btn-primary" type="submit"><?= e(t('common.save')) ?></button>
    </div>
  </form>
</div>
