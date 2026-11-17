<?php
/** @var int $all  movements in total */
/** @var int $total  movements matching the filters */
/** @var int $page */
/** @var int $pages */
/** @var list<array<string, mixed>> $rows */
/** @var array<string, list<array<string, mixed>>> $days  occurred_on => rows */
/** @var array<string, string> $labels  occurred_on => day label */
/** @var App\Services\TransactionFilters $filters */
/** @var list<array<string, mixed>> $accounts */
/** @var list<array<string, mixed>> $categories */
/** @var list<array<string, mixed>> $currencies */

use App\Services\MovementInput;
use App\Services\TransactionFilters;

$f = $filters;
$accountName = array_column($accounts, 'name', 'id');
$categoryName = array_column($categories, 'name', 'id');

// Active filter chips: label + the URL without that filter.
$chips = [];
if ($f->q !== '') {
    $chips[] = ['“' . $f->q . '”', $f->urlWithout('q')];
}
if ($f->type !== '') {
    $chips[] = [t('transactions.filter_types.' . $f->type), $f->urlWithout('type')];
}
foreach ($f->categories as $id) {
    $chips[] = [$categoryName[$id] ?? '#' . $id, $f->urlWithout('category', $id)];
}
foreach ($f->accounts as $id) {
    $chips[] = [$accountName[$id] ?? '#' . $id, $f->urlWithout('account', $id)];
}
foreach ($f->currencies as $code) {
    $chips[] = [$code, $f->urlWithout('currency', $code)];
}
if ($f->tag !== '') {
    $chips[] = ['#' . $f->tag, $f->urlWithout('tag')];
}
if ($f->import > 0) {
    $chips[] = [t('import.chip', ['id' => $f->import]), $f->urlWithout('import')];
}
if ($f->period !== '') {
    $label = $f->period === 'custom'
        ? trim(($f->from !== '' ? fmt_date($f->from) : '…') . ' – ' . ($f->to !== '' ? fmt_date($f->to) : '…'))
        : t('transactions.periods.' . $f->period);
    $chips[] = [$label, $f->urlWithout('period')];
}

$countLabel = static fn (array $selected, string $label): string => $label . ($selected !== [] ? ' · ' . count($selected) : '');
?>
<div id="txPage">

<div class="folio">
  <div>
    <h1><?= e(t('nav.transactions')) ?></h1>
    <div class="sub">
      <?php if ($f->isActive()): ?>
        <?= e(t('transactions.matching', ['count' => fmt_number($total, 0), 'all' => fmt_number($all, 0)])) ?>
      <?php else: ?>
        <?= e($all === 1 ? t('transactions.sub_one') : t('transactions.sub', ['count' => fmt_number($all, 0)])) ?>
      <?php endif; ?>
    </div>
  </div>
  <div class="folio-acts">
    <a class="btn btn-outline" href="<?= e(url('/import')) ?>" title="<?= e(t('import.button_hint')) ?>"><?= e(t('import.button')) ?></a>
    <?php if ($total > 0): ?>
      <a class="btn btn-outline" href="<?= e(url('/export/movements.csv') . ($filters->toQuery() ? '?' . http_build_query($filters->toQuery()) : '')) ?>"
         download title="<?= e(t('export.button_hint')) ?>"><?= e(t('export.button')) ?></a>
    <?php endif; ?>
    <button class="btn btn-primary" type="button" onclick="openMovement()"><?= e(t('shell.record')) ?></button>
  </div>
</div>

<?php if ($all === 0): ?>
  <div class="sheet">
    <div class="empty">
      <h4><?= e(t('transactions.empty_title')) ?></h4>
      <p><?= e(t('transactions.empty_body')) ?></p>
      <button class="btn btn-primary mt-4" type="button" onclick="openMovement()"><?= e(t('shell.record')) ?></button>
    </div>
  </div>
<?php else: ?>

<form class="filters" id="txFilters" method="get" action="<?= e(url('/transactions')) ?>" role="search">
  <div class="seek" style="max-width:280px;flex:1 1 200px">
    <i class="bi bi-search"></i>
    <input type="search" name="q" value="<?= e($f->q) ?>" placeholder="<?= e(t('transactions.search')) ?>"
           autocomplete="off" aria-label="<?= e(t('transactions.search_label')) ?>" maxlength="100">
  </div>

  <?php // Before the type buttons: a clicked button comes later in the form, so its value wins. ?>
  <?php if ($f->type !== ''): ?><input type="hidden" name="type" value="<?= e($f->type) ?>"><?php endif; ?>
  <div class="div d-none d-md-block"></div>

  <div class="seg" role="radiogroup" aria-label="<?= e(t('movements.dialog.amount')) ?>">
    <?php foreach (['' => '', 'expense' => 'expense', 'income' => 'income', 'moves' => 'moves'] as $value): ?>
      <button type="submit" name="type" value="<?= e($value) ?>" class="<?= $f->type === $value ? 'on' : '' ?>"
              role="radio" aria-checked="<?= $f->type === $value ? 'true' : 'false' ?>"><?= e(t('transactions.filter_types.' . $value)) ?></button>
    <?php endforeach; ?>
  </div>

  <!-- Category -->
  <div class="drop">
    <button class="chip<?= $f->categories !== [] ? ' on' : '' ?>" type="button" data-drop>
      <?= e($countLabel($f->categories, t('transactions.category'))) ?> <i class="bi bi-chevron-down t-micro"></i>
    </button>
    <div class="drop-menu left" data-keep-open style="min-width:240px;max-height:360px;overflow-y:auto">
      <?php foreach (['expense', 'income'] as $kind): ?>
        <div class="drop-lbl"><?= e(t('transactions.' . $kind . '_kind')) ?></div>
        <?php foreach ($categories as $c): if ($c['kind'] !== $kind) continue; ?>
          <label class="drop-i">
            <input class="chk" type="checkbox" name="category[]" value="<?= (int) $c['id'] ?>"<?= in_array((int) $c['id'], $f->categories, true) ? ' checked' : '' ?>>
            <span class="swatch" style="background:<?= e($c['color']) ?>"></span>
            <span><?= e($c['name']) ?><?= $c['archived_at'] !== null ? ' <span class="t-fine ink-3">· ' . e(t('transactions.archived')) . '</span>' : '' ?></span>
          </label>
        <?php endforeach; ?>
      <?php endforeach; ?>
      <div class="drop-sep"></div>
      <button class="btn btn-primary btn-sm w-100" type="submit"><?= e(t('transactions.apply')) ?></button>
    </div>
  </div>

  <!-- Account -->
  <div class="drop">
    <button class="chip<?= $f->accounts !== [] ? ' on' : '' ?>" type="button" data-drop>
      <?= e($countLabel($f->accounts, t('transactions.account'))) ?> <i class="bi bi-chevron-down t-micro"></i>
    </button>
    <div class="drop-menu left" data-keep-open style="min-width:240px;max-height:360px;overflow-y:auto">
      <?php foreach ($accounts as $a): ?>
        <label class="drop-i">
          <input class="chk" type="checkbox" name="account[]" value="<?= (int) $a['id'] ?>"<?= in_array((int) $a['id'], $f->accounts, true) ? ' checked' : '' ?>>
          <span><?= e($a['name']) ?> <span class="t-fine ink-3">· <?= e($a['currency_code']) ?><?= $a['archived_at'] !== null ? ' · ' . e(t('transactions.archived')) : '' ?></span></span>
        </label>
      <?php endforeach; ?>
      <div class="drop-sep"></div>
      <button class="btn btn-primary btn-sm w-100" type="submit"><?= e(t('transactions.apply')) ?></button>
    </div>
  </div>

  <!-- Currency -->
  <div class="drop">
    <button class="chip<?= $f->currencies !== [] ? ' on' : '' ?>" type="button" data-drop>
      <?= e($countLabel($f->currencies, t('transactions.currency'))) ?> <i class="bi bi-chevron-down t-micro"></i>
    </button>
    <div class="drop-menu left" data-keep-open style="min-width:180px;max-height:360px;overflow-y:auto">
      <?php foreach ($currencies as $c): ?>
        <label class="drop-i">
          <input class="chk" type="checkbox" name="currency[]" value="<?= e($c['code']) ?>"<?= in_array($c['code'], $f->currencies, true) ? ' checked' : '' ?>>
          <span><?= e($c['code']) ?> <span class="t-fine ink-3"><?= e($c['name']) ?></span></span>
        </label>
      <?php endforeach; ?>
      <div class="drop-sep"></div>
      <button class="btn btn-primary btn-sm w-100" type="submit"><?= e(t('transactions.apply')) ?></button>
    </div>
  </div>

  <!-- Period -->
  <div class="drop">
    <button class="chip<?= $f->period !== '' ? ' on' : '' ?>" type="button" data-drop>
      <?= e($f->period !== '' ? t('transactions.periods.' . $f->period) : t('transactions.period')) ?> <i class="bi bi-chevron-down t-micro"></i>
    </button>
    <div class="drop-menu left" data-keep-open style="min-width:230px">
      <div class="drop-lbl"><?= e(t('transactions.period')) ?></div>
      <?php foreach (array_merge([''], TransactionFilters::PERIODS) as $p): ?>
        <label class="drop-i">
          <input type="radio" name="period" value="<?= e($p) ?>"<?= $f->period === $p ? ' checked' : '' ?> data-period>
          <span><?= e($p === '' ? t('transactions.any_time') : t('transactions.periods.' . $p)) ?></span>
        </label>
      <?php endforeach; ?>
      <div class="g g-2 g-tight px-2 pt-2" id="customRange"<?= $f->period === 'custom' ? '' : ' hidden' ?>>
        <div><label class="lbl" for="fFrom"><?= e(t('transactions.from')) ?></label><input class="inp" id="fFrom" type="date" name="from" value="<?= e($f->from) ?>"></div>
        <div><label class="lbl" for="fTo"><?= e(t('transactions.to')) ?></label><input class="inp" id="fTo" type="date" name="to" value="<?= e($f->to) ?>"></div>
      </div>
      <div class="drop-sep"></div>
      <button class="btn btn-primary btn-sm w-100" type="submit"><?= e(t('transactions.apply')) ?></button>
    </div>
  </div>

  <?php if ($f->tag !== ''): ?><input type="hidden" name="tag" value="<?= e($f->tag) ?>"><?php endif; ?>
  <?php if ($f->group === 'none'): ?><input type="hidden" name="group" value="none"><?php endif; ?>

  <div class="div d-none d-lg-block"></div>

  <!-- Saved views -->
  <?php $currentQuery = $f->canonical(); ?>
  <div class="drop" id="viewsMenu">
    <button class="chip" type="button" data-drop><?= e(t('views.menu')) ?><?= $views !== [] ? ' · ' . count($views) : '' ?> <i class="bi bi-chevron-down t-micro"></i></button>
    <div class="drop-menu left" style="min-width:240px">
      <div class="drop-lbl"><?= e(t('views.saved_label')) ?></div>
      <?php if ($views === []): ?>
        <div class="drop-i t-fine ink-3" style="cursor:default"><?= e(t('views.none')) ?></div>
      <?php endif; ?>
      <?php foreach ($views as $v): $isCurrent = $v['query'] === $currentQuery; ?>
        <div class="d-flex align-items-center">
          <a class="drop-i" href="<?= e(url('/transactions') . '?' . $v['query'] . ($f->group === 'none' ? '&group=none' : '')) ?>"<?= $isCurrent ? ' aria-current="true"' : '' ?>>
            <?= e($v['name']) ?><?php if ($isCurrent): ?> <i class="bi bi-check2 tick"></i><?php endif; ?>
          </a>
          <button class="btn btn-quiet btn-icon btn-sm" type="button" data-view-delete="<?= (int) $v['id'] ?>"
                  data-confirm="<?= e(t('views.confirm_delete', ['name' => $v['name']])) ?>"
                  aria-label="<?= e(t('views.delete', ['name' => $v['name']])) ?>"><i class="bi bi-x"></i></button>
        </div>
      <?php endforeach; ?>
      <div class="drop-sep"></div>
      <?php if ($f->isActive()): ?>
        <button class="drop-i" type="button" id="viewSave"><?= e(t('views.save')) ?></button>
      <?php else: ?>
        <div class="drop-i t-fine ink-3" style="cursor:default"><?= e(t('views.save_hint')) ?></div>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($f->isActive()): ?>
    <a class="chip ms-auto" href="<?= e(url('/transactions') . ($f->group === 'none' ? '?group=none' : '')) ?>"><?= e(t('transactions.clear')) ?></a>
  <?php endif; ?>
</form>

<?php if ($chips !== []): ?>
  <div class="d-flex gap-2 flex-wrap mb-3" aria-label="<?= e(t('transactions.clear')) ?>">
    <?php foreach ($chips as [$label, $href]): ?>
      <a class="chip on" href="<?= e($href) ?>" aria-label="<?= e(t('transactions.remove', ['name' => $label])) ?>">
        <?= e($label) ?> <i class="bi bi-x x" aria-hidden="true"></i>
      </a>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php
// Period footing in the base currency: what came in, went out, and was kept.
[$rangeFrom, $rangeTo] = $f->range(App\Support\Format::today());
$periodNote = $rangeFrom !== null || $rangeTo !== null
    ? t('transactions.band.range', ['from' => $rangeFrom !== null ? fmt_date($rangeFrom) : '…', 'to' => $rangeTo !== null ? fmt_date($rangeTo) : '…'])
    : t('transactions.band.all_time');
$net = $totals->net();
?>
<div class="statement mb-4">
  <div class="lead">
    <div class="read-lbl"><?= e(t('transactions.band.retained')) ?></div>
    <div class="t-total fig <?= $net < 0 ? 'debit' : '' ?>"><?= $valuation->figure($net) ?> <span class="ccy-code"><?= e($valuation->base) ?></span></div>
    <div class="read-note">
      <?= e($periodNote . ' · ' . t('transactions.band.note', ['code' => $valuation->base])) ?>
      <?php if (!$totals->complete): ?> · <span class="flag"><?= e(t('accounts.missing_rates', ['codes' => implode(', ', $valuation->missing())])) ?></span><?php endif; ?>
    </div>
  </div>
  <div class="reads">
    <div class="read">
      <div class="read-lbl"><?= e(t('transactions.band.in')) ?></div>
      <div class="read-val credit fig"><?= $valuation->figure($totals->in) ?></div>
    </div>
    <div class="read">
      <div class="read-lbl"><?= e(t('transactions.band.out')) ?></div>
      <div class="read-val debit fig"><?= $valuation->figure($totals->out) ?></div>
    </div>
    <div class="read">
      <div class="read-lbl"><?= e(t('transactions.band.moved')) ?></div>
      <div class="read-val ink-2 fig"><?= $valuation->figure($totals->moved) ?></div>
      <div class="read-note"><?= e(t('transactions.band.moved_note')) ?></div>
    </div>
  </div>
</div>

<div class="sheet">
  <div class="sheet-hd">
    <span class="t-fine ink-3"><?= e(t('transactions.page', ['page' => $page, 'pages' => $pages])) ?></span>
    <div class="d-flex align-items-center gap-2">
      <span class="t-fine ink-3 d-none d-md-inline"><?= e(t('transactions.group')) ?></span>
      <div class="seg">
        <a class="<?= $f->group === 'day' ? 'on' : '' ?>" href="<?= e($f->url(['group' => null, 'page' => $page > 1 ? $page : null])) ?>"><?= e(t('transactions.group_day')) ?></a>
        <a class="<?= $f->group === 'none' ? 'on' : '' ?>" href="<?= e($f->url(['group' => 'none', 'page' => $page > 1 ? $page : null])) ?>"><?= e(t('transactions.group_none')) ?></a>
      </div>
    </div>
  </div>

  <?php if ($rows === []): ?>
    <div class="empty">
      <h4><?= e(t('transactions.no_match_title')) ?></h4>
      <p><?= e(t('transactions.no_match_body')) ?></p>
      <a class="btn btn-outline btn-sm mt-3" href="<?= e(url('/transactions')) ?>"><?= e(t('transactions.clear')) ?></a>
    </div>
  <?php else: ?>
    <div class="ledger-wrap">
      <table class="ledger">
        <thead>
          <tr>
            <th style="width:1%;padding-right:0">
              <input class="chk" type="checkbox" id="selAll" aria-label="<?= e(t('bulk.select_all')) ?>">
            </th>
            <th style="width:1%"></th>
            <th><?= e(t('transactions.col_movement')) ?></th>
            <th class="d-none d-lg-table-cell"><?= e(t('transactions.col_category')) ?></th>
            <th class="d-none d-md-table-cell"><?= e(t('transactions.col_account')) ?></th>
            <th class="num"><?= e(t('transactions.col_amount')) ?></th>
            <th style="width:48px"></th>
          </tr>
        </thead>
        <tbody>
          <?php
          $groups = $f->group === 'day' ? $days : ['' => $rows];
          foreach ($groups as $day => $dayRows): ?>
            <?php if ($day !== ''): ?>
              <tr class="band">
                <td colspan="5"><span class="d"><?= e($labels[$day]) ?></span></td>
                <td colspan="2" class="num t-fine">
                  <?php $dayNet = $totals->byDay[$day] ?? null; ?>
                  <?php if ($dayNet !== null && abs($dayNet) >= 0.005): ?>
                    <span class="fig <?= $dayNet >= 0 ? 'credit' : 'debit' ?>" title="<?= e(t('transactions.band.day_net', ['code' => $valuation->base])) ?>"><?= $dayNet >= 0 ? '+' : '' ?><?= $valuation->figure($dayNet) ?></span>
                    <span class="ink-3"> · </span>
                  <?php endif; ?>
                  <span class="ink-3"><?= e(count($dayRows) === 1 ? t('transactions.day_one') : t('transactions.day_count', ['count' => count($dayRows)])) ?></span>
                </td>
              </tr>
            <?php endif; ?>
            <?php foreach ($dayRows as $r):
                $paired = in_array($r['type'], MovementInput::PAIRED, true);
                $typeLabel = t('movements.types.' . $r['type']);
                $title = $r['description'] !== '' ? $r['description']
                    : ($paired ? $r['currency_code'] . ' → ' . $r['to_currency_code'] : (string) $r['category_name']);
                $meta = array_filter([
                    $f->group === 'none' ? fmt_date((string) $r['occurred_on']) : null,
                    $r['merchant'] !== '' ? $r['merchant'] : null,
                    $r['adjustment'] !== null ? t('movements.adjustments.' . $r['adjustment']) : null,
                    (int) $r['exclude_from_stats'] === 1 ? t('transactions.excluded') : null,
                ]);
                $tags = $r['tags'] !== null ? explode(',', (string) $r['tags']) : [];
                $tone = $r['type'] === 'income' ? 'credit' : ($r['type'] === 'expense' ? 'debit' : '');
                $amount = ltrim((string) $r['amount'], '-');
            ?>
              <tr class="tx-row" data-id="<?= (int) $r['id'] ?>" tabindex="0" style="cursor:pointer"
                  aria-label="<?= e(t('transactions.open', ['name' => $title])) ?>">
                <td style="padding-right:0">
                  <input class="chk" type="checkbox" data-select value="<?= (int) $r['id'] ?>" aria-label="<?= e(t('bulk.select_row', ['name' => $title])) ?>">
                </td>
                <td style="padding-right:0">
                  <?php if ($paired): ?>
                    <span class="mark mark-accent" style="height:16px" aria-hidden="true"></span>
                  <?php else: ?>
                    <span class="swatch" style="background:<?= e((string) $r['category_color']) ?>" aria-hidden="true"></span>
                  <?php endif; ?>
                </td>
                <td>
                  <div class="w-500"><?= e($title) ?></div>
                  <?php if ($meta !== [] || $tags !== []): ?>
                    <div class="t-fine ink-3">
                      <?= e(implode(' · ', $meta)) ?>
                      <?php foreach ($tags as $tag): ?>
                        <a class="ms-1 ink-3 tag-link" href="<?= e($f->url(['tag' => $tag, 'page' => null])) ?>"
                           title="<?= e(t('transactions.filter_by_tag', ['tag' => $tag])) ?>">#<?= e($tag) ?></a>
                      <?php endforeach; ?>
                    </div>
                  <?php endif; ?>
                </td>
                <td class="d-none d-lg-table-cell ink-2"><?= e($paired ? $typeLabel : (string) $r['category_name']) ?></td>
                <td class="d-none d-md-table-cell t-fine ink-2">
                  <?= e($r['account_name']) ?><?php if ($paired): ?> → <?= e((string) $r['to_account_name']) ?><?php endif; ?>
                </td>
                <td class="num">
                  <span class="fig w-600 <?= $tone ?>"><?= $r['type'] === 'income' ? '+' : ($r['type'] === 'expense' ? '−' : '') ?><?= fmt_figure($amount, (int) $r['decimals']) ?></span>
                  <span class="ccy-code ms-1"><?= e($r['currency_code']) ?></span>
                  <?php if ($paired): ?>
                    <div class="t-fine ink-3 fig">→ <?= e(fmt_number((string) $r['to_amount'], (int) $r['to_decimals'])) ?> <?= e((string) $r['to_currency_code']) ?></div>
                  <?php endif; ?>
                  <?php if ($r['fee_amount'] !== null): ?>
                    <div class="t-fine ink-3 fig"><?= e(t('transactions.fee', ['amount' => fmt_number(ltrim((string) $r['fee_amount'], '-'), (int) $r['decimals']) . ' ' . $r['currency_code']])) ?></div>
                  <?php endif; ?>
                </td>
                <td>
                  <div class="row-act"><i class="bi bi-pencil ink-3" aria-hidden="true"></i></div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <?php if ($pages > 1): ?>
    <div class="sheet-ft d-flex align-items-center justify-content-between">
      <span class="t-fine ink-3"><?= e(t('transactions.page', ['page' => $page, 'pages' => $pages])) ?></span>
      <div class="d-flex gap-2">
        <?php if ($page > 1): ?>
          <a class="btn btn-outline btn-sm" href="<?= e($f->url(['page' => $page - 1 > 1 ? $page - 1 : null])) ?>"><?= e(t('transactions.newer')) ?></a>
        <?php endif; ?>
        <?php if ($page < $pages): ?>
          <a class="btn btn-outline btn-sm" href="<?= e($f->url(['page' => $page + 1])) ?>"><?= e(t('transactions.older')) ?></a>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>
</div>

<?php endif; ?>
</div>

<!-- Detail panel: filled from /transactions/{id}/detail -->
<div class="drawer" id="txDrawer" role="dialog" aria-modal="true" aria-labelledby="txDrawerTitle"
     data-confirm="<?= e(t('movements.dialog.confirm_delete')) ?>" data-loading="<?= e(t('transactions.detail.loading')) ?>"
     data-gone="<?= e(t('transactions.detail.gone')) ?>">
  <div class="drawer-hd">
    <h2 class="sheet-title" id="txDrawerTitle" tabindex="-1"><?= e(t('transactions.detail.title')) ?></h2>
    <button class="btn btn-quiet btn-icon" type="button" onclick="closeDrawer('txDrawer')" aria-label="<?= e(t('common.close')) ?>"><i class="bi bi-x-lg"></i></button>
  </div>
  <div class="drawer-bd" id="txDrawerBody"></div>
  <div class="drawer-ft">
    <button class="btn btn-outline btn-block" type="button" id="txDrawerEdit"><?= e(t('common.edit')) ?></button>
    <button class="btn btn-danger-quiet" type="button" id="txDrawerDelete"><?= e(t('common.delete')) ?></button>
  </div>
</div>

<!-- Bulk actions: shown while movements are selected -->
<div class="bulkbar" id="bulkBar" role="region" aria-label="<?= e(t('bulk.selected')) ?>" hidden
     data-confirm="<?= e(t('bulk.confirm_delete')) ?>">
  <span class="fig w-600 ms-1" id="bulkCount">0</span>
  <span class="t-fine ink-2 me-2"><?= e(t('bulk.selected')) ?></span>
  <button class="btn btn-outline btn-sm" type="button" data-bulk="category"><?= e(t('bulk.category')) ?></button>
  <button class="btn btn-outline btn-sm" type="button" data-bulk="tag"><?= e(t('bulk.tag')) ?></button>
  <div class="drop">
    <button class="btn btn-outline btn-sm" type="button" data-drop><?= e(t('bulk.more')) ?> <i class="bi bi-chevron-up t-micro"></i></button>
    <div class="drop-menu up">
      <button class="drop-i" type="button" data-bulk="untag"><?= e(t('bulk.untag')) ?></button>
      <button class="drop-i" type="button" data-bulk="exclude"><?= e(t('bulk.exclude')) ?></button>
      <button class="drop-i" type="button" data-bulk="include"><?= e(t('bulk.include')) ?></button>
    </div>
  </div>
  <button class="btn btn-danger-quiet btn-sm" type="button" data-bulk="delete"><?= e(t('bulk.delete')) ?></button>
  <button class="btn btn-quiet btn-icon btn-sm" type="button" id="bulkClear" aria-label="<?= e(t('bulk.clear')) ?>"><i class="bi bi-x-lg"></i></button>
</div>

<div class="veil" id="bulkModal" role="dialog" aria-modal="true" aria-labelledby="bulkTitle">
  <form class="dlg dlg-sm" id="bulkForm" novalidate onclick="event.stopPropagation()">
    <div class="dlg-hd">
      <h2 class="sheet-title" id="bulkTitle"></h2>
      <button class="btn btn-quiet btn-icon" type="button" onclick="closeModal('bulkModal')" aria-label="<?= e(t('common.close')) ?>"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="dlg-bd">
      <div class="field" data-for="category">
        <label class="lbl" for="bulkCategory"><?= e(t('transactions.category')) ?></label>
        <select class="sel" id="bulkCategory" name="category_id">
          <?php foreach (['expense', 'income'] as $kind): ?>
            <optgroup label="<?= e(t('transactions.' . $kind . '_kind')) ?>">
              <?php foreach ($categories as $c): if ($c['kind'] !== $kind || $c['archived_at'] !== null) continue; ?>
                <option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option>
              <?php endforeach; ?>
            </optgroup>
          <?php endforeach; ?>
        </select>
        <span class="hint"><?= e(t('bulk.category_hint')) ?></span>
      </div>
      <div class="field" data-for="tag">
        <label class="lbl" for="bulkTag"><?= e(t('bulk.tag_label')) ?></label>
        <input class="inp" id="bulkTag" name="tag" type="text" maxlength="40" autocomplete="off" list="bulkTags">
        <datalist id="bulkTags"><?php foreach ($tagNames as $tag): ?><option value="<?= e($tag) ?>"><?php endforeach; ?></datalist>
      </div>
    </div>
    <div class="dlg-ft">
      <button class="btn btn-quiet" type="button" onclick="closeModal('bulkModal')"><?= e(t('common.cancel')) ?></button>
      <button class="btn btn-primary" type="submit"><?= e(t('bulk.apply')) ?></button>
    </div>
  </form>
</div>

<!-- Name a saved view -->
<div class="veil" id="viewModal" role="dialog" aria-modal="true" aria-labelledby="viewTitle">
  <form class="dlg dlg-sm" id="viewForm" novalidate onclick="event.stopPropagation()">
    <div class="dlg-hd">
      <h2 class="sheet-title" id="viewTitle"><?= e(t('views.title')) ?></h2>
      <button class="btn btn-quiet btn-icon" type="button" onclick="closeModal('viewModal')" aria-label="<?= e(t('common.close')) ?>"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="dlg-bd">
      <div class="field" style="margin:0">
        <label class="lbl" for="viewName"><?= e(t('views.name')) ?></label>
        <input class="inp" id="viewName" name="name" type="text" maxlength="60" autocomplete="off" placeholder="<?= e(t('views.name_hint')) ?>" required>
      </div>
    </div>
    <div class="dlg-ft">
      <button class="btn btn-quiet" type="button" onclick="closeModal('viewModal')"><?= e(t('common.cancel')) ?></button>
      <button class="btn btn-primary" type="submit"><?= e(t('common.save')) ?></button>
    </div>
  </form>
</div>
