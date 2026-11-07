<?php
/** @var int $total */
/** @var int $page */
/** @var int $pages */
/** @var array<string, list<array<string, mixed>>> $days  occurred_on => list rows */
/** @var array<string, string> $labels  occurred_on => day label */

use App\Services\MovementInput;
?>
<div id="txPage">

<div class="folio">
  <div>
    <h1><?= e(t('nav.transactions')) ?></h1>
    <div class="sub"><?= e($total === 1 ? t('transactions.sub_one') : t('transactions.sub', ['count' => fmt_number($total, 0)])) ?></div>
  </div>
  <div class="folio-acts">
    <button class="btn btn-primary" type="button" onclick="openMovement()"><?= e(t('shell.record')) ?></button>
  </div>
</div>

<?php if ($total === 0): ?>
  <div class="sheet">
    <div class="empty">
      <h4><?= e(t('transactions.empty_title')) ?></h4>
      <p><?= e(t('transactions.empty_body')) ?></p>
      <button class="btn btn-primary mt-4" type="button" onclick="openMovement()"><?= e(t('shell.record')) ?></button>
    </div>
  </div>
<?php else: ?>
  <div class="sheet">
    <div class="ledger-wrap">
      <table class="ledger">
        <thead>
          <tr>
            <th style="width:1%"></th>
            <th><?= e(t('transactions.col_movement')) ?></th>
            <th class="d-none d-lg-table-cell"><?= e(t('transactions.col_category')) ?></th>
            <th class="d-none d-md-table-cell"><?= e(t('transactions.col_account')) ?></th>
            <th class="num"><?= e(t('transactions.col_amount')) ?></th>
            <th style="width:48px"></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($days as $day => $rows): ?>
            <tr class="band">
              <td colspan="4"><span class="d"><?= e($labels[$day]) ?></span></td>
              <td colspan="2" class="num t-fine ink-3"><?= e(count($rows) === 1 ? t('transactions.day_one') : t('transactions.day_count', ['count' => count($rows)])) ?></td>
            </tr>
            <?php foreach ($rows as $r):
                $paired = in_array($r['type'], MovementInput::PAIRED, true);
                $typeLabel = t('movements.types.' . $r['type']);
                $title = $r['description'] !== '' ? $r['description']
                    : ($paired ? $r['currency_code'] . ' → ' . $r['to_currency_code'] : (string) $r['category_name']);
                $meta = array_filter([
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
                      <?php foreach ($tags as $tag): ?><span class="ms-1">#<?= e($tag) ?></span><?php endforeach; ?>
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
    <?php if ($pages > 1): ?>
      <div class="sheet-ft d-flex align-items-center justify-content-between">
        <span class="t-fine ink-3"><?= e(t('transactions.page', ['page' => $page, 'pages' => $pages])) ?></span>
        <div class="d-flex gap-2">
          <?php if ($page > 1): ?>
            <a class="btn btn-outline btn-sm" href="<?= e(url('/transactions?page=' . ($page - 1))) ?>"><?= e(t('transactions.newer')) ?></a>
          <?php endif; ?>
          <?php if ($page < $pages): ?>
            <a class="btn btn-outline btn-sm" href="<?= e(url('/transactions?page=' . ($page + 1))) ?>"><?= e(t('transactions.older')) ?></a>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>
<?php endif; ?>

</div>
