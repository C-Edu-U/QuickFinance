<?php
/** @var array<string, mixed> $r  OperationRepository::row */
/** @var array<string, mixed>|null $card */
/** @var App\Services\TransactionFilters $filters  empty; builds tag links */

use App\Services\MovementInput;

$paired = in_array($r['type'], MovementInput::PAIRED, true);
$amount = ltrim((string) $r['amount'], '-');
$tone = $r['type'] === 'income' ? 'credit' : ($r['type'] === 'expense' ? 'debit' : '');
$sign = $r['type'] === 'income' ? '+' : ($r['type'] === 'expense' ? '−' : '');
$title = $r['description'] !== '' ? $r['description']
    : ($paired ? $r['currency_code'] . ' → ' . $r['to_currency_code'] : (string) $r['category_name']);
$tags = $r['tags'] !== null ? explode(',', (string) $r['tags']) : [];

$rows = [[t('transactions.detail.type'), e(t('movements.types.' . $r['type']))]];
$rows[] = [t('transactions.detail.date'), e(fmt_date((string) $r['occurred_on']))];
if ($paired) {
    $rows[] = [t('transactions.detail.out'), e($r['account_name']) . ' <span class="fig ink-2">−' . fmt_figure($amount, (int) $r['decimals']) . ' ' . e($r['currency_code']) . '</span>'];
    $rows[] = [t('transactions.detail.in'), e((string) $r['to_account_name']) . ' <span class="fig ink-2">+' . fmt_figure((string) $r['to_amount'], (int) $r['to_decimals']) . ' ' . e((string) $r['to_currency_code']) . '</span>'];
    if ($r['type'] !== 'transfer') {
        // Display only: the stored amounts on both sides stay exact.
        $rate = (float) $r['to_amount'] / max((float) $amount, 1e-12);
        $rateDec = $rate >= 100 ? 0 : ($rate >= 1 ? 4 : 8);
        $rows[] = [t('transactions.detail.rate'), '<span class="fig">1 ' . e($r['currency_code']) . ' = ' . e(fmt_number(number_format($rate, $rateDec, '.', ''), $rateDec)) . ' ' . e((string) $r['to_currency_code']) . '</span>'];
        if ($market !== null && $market > 0) {
            // What the market paid that day, and how far the applied rate was from it.
            $spread = ($rate - $market) / $market * 100;
            $rows[] = [t('transactions.detail.market'), '<span class="fig ink-2">1 ' . e($r['currency_code']) . ' = ' . e(fmt_number(number_format($market, $rateDec, '.', ''), $rateDec)) . ' ' . e((string) $r['to_currency_code']) . '</span>'];
            $rows[] = [t('transactions.detail.spread'), '<span class="fig ' . ($spread >= -0.5 ? 'credit' : 'debit') . '">' . e(fmt_number(number_format($spread, 2, '.', ''), 2, true)) . ' %</span>'];
        }
    }
    if ($r['fee_amount'] !== null) {
        $rows[] = [t('transactions.detail.fee'), '<span class="fig debit">' . fmt_figure(ltrim((string) $r['fee_amount'], '-'), (int) $r['decimals']) . ' ' . e($r['currency_code']) . '</span>'];
    }
} else {
    $rows[] = [t('transactions.detail.category'), '<span class="swatch me-1" style="background:' . e((string) $r['category_color']) . '"></span>' . e((string) $r['category_name'])];
    $rows[] = [t('transactions.detail.account'), e($r['account_name'])];
    if ($card !== null) {
        $rows[] = [t('transactions.detail.card'), e($card['name'] . (!empty($card['last4']) ? ' ···' . $card['last4'] : ''))];
    }
    if ($r['merchant'] !== '') {
        $rows[] = [t('transactions.detail.merchant'), e($r['merchant'])];
    }
    if ($r['adjustment'] !== null) {
        $rows[] = [t('transactions.detail.role'), e(t('movements.adjustments.' . $r['adjustment']))];
    }
}
if ($tags !== []) {
    $links = array_map(static fn (string $tag): string => '<a href="' . e($filters->url(['tag' => $tag])) . '">#' . e($tag) . '</a>', $tags);
    $rows[] = [t('transactions.detail.tags'), implode(' ', $links)];
}
$rows[] = [t('transactions.detail.statistics'), e(t((int) $r['exclude_from_stats'] === 1 ? 'transactions.detail.excluded' : 'transactions.detail.included'))];
?>
<div style="padding-bottom:var(--s-5);border-bottom:1px solid var(--rule-heavy);margin-bottom:var(--s-4)">
  <div class="t-fine ink-3 mb-1"><?= e($paired ? t('movements.types.' . $r['type']) : (string) $r['category_name']) ?></div>
  <div class="t-lead w-500 mb-3" id="txDetailTitle"><?= e($title) ?></div>
  <div class="t-total fig <?= $tone ?>"><?= $sign ?><?= fmt_figure($amount, (int) $r['decimals']) ?></div>
  <div class="t-fine ink-3 mt-1">
    <span class="ccy-code"><?= e($r['currency_code']) ?></span>
    <?php if ($inBase !== null): ?>
      <span class="ms-2 fig">≈ <?= $valuation->figure($inBase) ?> <?= e($valuation->base) ?></span>
    <?php endif; ?>
  </div>
  <?php if ($paired): ?>
    <div class="fig t-fine mt-3" style="padding:var(--s-2) var(--s-3);background:var(--paper-2);border:1px solid var(--rule-hair);border-radius:var(--r-2)">
      <?= e(fmt_number($amount, (int) $r['decimals'])) ?> <?= e($r['currency_code']) ?> →
      <span class="w-600"><?= e(fmt_number((string) $r['to_amount'], (int) $r['to_decimals'])) ?> <?= e((string) $r['to_currency_code']) ?></span>
    </div>
  <?php endif; ?>
</div>

<table class="ledger">
  <tbody>
    <?php foreach ($rows as [$label, $html]): ?>
      <tr>
        <td class="t-fine ink-3" style="padding-left:0"><?= e($label) ?></td>
        <td class="num" style="padding-right:0;white-space:normal"><?= $html ?></td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table>

<?php if (!empty($r['note'])): ?>
  <div class="mt-4 t-fine" style="padding-left:var(--s-3);border-left:1px solid var(--rule);white-space:pre-wrap"><div class="ink-3 mb-1"><?= e(t('transactions.detail.note')) ?></div><?= e((string) $r['note']) ?></div>
<?php endif; ?>

<p class="t-fine ink-3 mt-4">
  <?= e(t('transactions.detail.recorded', ['date' => fmt_datetime((string) $r['created_at'])])) ?><?php if ($r['updated_at'] !== $r['created_at']): ?> · <?= e(t('transactions.detail.edited', ['date' => fmt_datetime((string) $r['updated_at'])])) ?><?php endif; ?>
</p>
