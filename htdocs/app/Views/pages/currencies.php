<?php
/** @var App\Services\Valuation $valuation */
/** @var App\Services\CurrencyReport $report */
/** @var list<array<string, mixed>> $rates */
/** @var list<array<string, mixed>> $overrides */
/** @var string $month  Y-m */
/** @var string $prevMonth */
/** @var string|null $nextMonth */
/** @var string $today */

$base = $valuation->base;
$monthLabel = t('dates.month_year', [
    'month' => App\Core\Lang::group('dates.months')[(int) substr($month, 5, 2) - 1] ?? $month,
    'year'  => substr($month, 0, 4),
]);
$rateDec = static fn (?float $v): int => $v === null ? 2 : ($v >= 100 ? 2 : ($v >= 1 ? 4 : 8));
$plain = static fn (?float $v): string => $v === null ? '—' : fmt_number(number_format($v, $rateDec($v), '.', ''), $rateDec($v));
$codes = array_column($rates, 'code');
?>
<div id="ccyPage" data-confirm-remove="<?= e(t('currencies.remove')) ?>">

<div class="folio">
  <div>
    <h1><?= e(t('nav.currencies')) ?></h1>
    <div class="sub">
      <?= e($valuation->ratesDate() !== null ? t('currencies.sub', ['month' => $monthLabel, 'date' => fmt_date($valuation->ratesDate())]) : t('currencies.sub_no_rates', ['month' => $monthLabel])) ?>
    </div>
  </div>
  <div class="folio-acts">
    <a class="btn btn-quiet btn-icon" href="<?= e(url('/currencies?month=' . $prevMonth)) ?>" aria-label="<?= e(t('currencies.previous')) ?>"><i class="bi bi-chevron-left"></i></a>
    <?php if ($nextMonth !== null): ?>
      <a class="btn btn-quiet btn-icon" href="<?= e(url('/currencies?month=' . $nextMonth)) ?>" aria-label="<?= e(t('currencies.next')) ?>"><i class="bi bi-chevron-right"></i></a>
    <?php endif; ?>
    <button class="btn btn-outline" type="button" id="ratesRefresh"><?= e(t('currencies.refresh')) ?></button>
    <button class="btn btn-primary" type="button" onclick="openMovement(null, { type: 'conversion' })"><?= e(t('currencies.record')) ?></button>
  </div>
</div>

<div class="statement mb-4">
  <div class="lead">
    <div class="read-lbl"><?= e(t('currencies.total')) ?></div>
    <div class="t-total fig"><?= $valuation->figure($report->total) ?> <span class="ccy-code"><?= e($base) ?></span></div>
    <div class="read-note"><?= e(t('currencies.total_note', ['count' => count($report->currencies), 'code' => $base])) ?></div>
  </div>
  <div class="reads">
    <div class="read">
      <div class="read-lbl"><?= e(t('currencies.fx')) ?></div>
      <?php if ($report->fxEffect === null): ?>
        <div class="read-val ink-3">—</div>
        <div class="read-note"><?= e(t('currencies.fx_unknown')) ?></div>
      <?php else: ?>
        <div class="read-val fig <?= $report->fxEffect >= 0 ? 'credit' : 'debit' ?>"><?= $report->fxEffect >= 0 ? '+' : '' ?><?= $valuation->figure($report->fxEffect) ?></div>
        <div class="read-note"><?= e(t('currencies.fx_note')) ?></div>
      <?php endif; ?>
    </div>
    <div class="read">
      <div class="read-lbl"><?= e(t('currencies.converted')) ?></div>
      <div class="read-val fig"><?= $valuation->figure($report->converted) ?></div>
      <div class="read-note"><?= e(t('currencies.converted_note', ['count' => $report->conversions, 'fees' => $valuation->number($report->fees)])) ?></div>
    </div>
  </div>
</div>

<div class="sheet mb-4">
  <div class="sheet-hd">
    <div>
      <h2 class="sheet-title"><?= e(t('currencies.by_currency')) ?></h2>
      <div class="note"><?= e(t('currencies.by_currency_note')) ?></div>
    </div>
  </div>
  <?php if ($report->currencies === []): ?>
    <div class="sheet-bd t-fine ink-3"><?= e(t('currencies.empty')) ?></div>
  <?php else: ?>
    <div class="ledger-wrap">
      <table class="ledger">
        <thead>
          <tr>
            <th><?= e(t('currencies.col_currency')) ?></th>
            <th class="num d-none d-md-table-cell"><?= e(t('currencies.col_in')) ?></th>
            <th class="num d-none d-md-table-cell"><?= e(t('currencies.col_out')) ?></th>
            <th class="num"><?= e(t('currencies.col_balance')) ?></th>
            <th class="num d-none d-sm-table-cell"><?= e(t('currencies.col_value', ['code' => $base])) ?></th>
            <th class="d-none d-lg-table-cell" style="width:160px"><?= e(t('currencies.col_share')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($report->currencies as $c):
              $share = $report->total > 0 && $c['value'] !== null ? max(0.0, $c['value'] / $report->total * 100) : null; ?>
            <tr>
              <td>
                <span class="w-500"><?= e($c['code']) ?></span>
                <span class="t-fine ink-3 ms-2 d-none d-sm-inline"><?= e($c['name']) ?></span>
                <?= App\Core\View::partial('reconcile-tag', ['count' => $reconcile->openByCurrency[$c['code']] ?? 0]) ?>
              </td>
              <td class="num fig credit d-none d-md-table-cell"><?= $c['in'] !== '0' && !App\Support\Decimal::isZero($c['in']) ? '+' . fmt_figure($c['in'], $c['decimals']) : '<span class="ink-3">—</span>' ?></td>
              <td class="num fig debit d-none d-md-table-cell"><?= !App\Support\Decimal::isZero($c['out']) ? '−' . fmt_figure($c['out'], $c['decimals']) : '<span class="ink-3">—</span>' ?></td>
              <td class="num fig w-600"><?= fmt_figure($c['balance'], $c['decimals']) ?></td>
              <td class="num fig ink-2 d-none d-sm-table-cell"><?= $valuation->figure($c['value']) ?></td>
              <td class="d-none d-lg-table-cell">
                <?php if ($share !== null): ?>
                  <div class="d-flex align-items-center gap-2">
                    <div class="meter" style="flex:1"><span style="width:<?= number_format(min(100, $share), 1, '.', '') ?>%;background:var(--accent)"></span></div>
                    <span class="fig t-fine ink-2" style="min-width:3.5em;text-align:right"><?= e(fmt_number(number_format($share, 1, '.', ''), 1)) ?> %</span>
                  </div>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<div class="row g-4">
  <div class="col-lg-7">
    <div class="sheet h-100">
      <div class="sheet-hd">
        <div>
          <h2 class="sheet-title"><?= e(t('currencies.rates')) ?></h2>
          <div class="note"><?= e(t('currencies.rates_note', ['code' => $base])) ?></div>
        </div>
      </div>
      <div class="ledger-wrap">
        <table class="ledger">
          <thead>
            <tr>
              <th><?= e(t('currencies.col_currency')) ?></th>
              <th class="num"><?= e(t('currencies.col_unit')) ?></th>
              <th class="num d-none d-sm-table-cell"><?= e(t('currencies.col_inverse', ['code' => $base])) ?></th>
              <th class="num"><?= e(t('currencies.col_change')) ?></th>
              <th style="width:48px"></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rates as $r): ?>
              <tr>
                <td>
                  <span class="w-500"><?= e($r['code']) ?></span>
                  <?php if ($r['override']): ?><span class="tag tag-accent ms-1"><?= e(t('currencies.yours')) ?></span><?php endif; ?>
                </td>
                <td class="num fig"><?= e($plain($r['unit'])) ?> <span class="ccy-code"><?= e($base) ?></span></td>
                <td class="num fig ink-2 d-none d-sm-table-cell"><?= e($plain($r['inverse'])) ?> <span class="ccy-code"><?= e($r['code']) ?></span></td>
                <td class="num fig <?= $r['change'] === null ? 'ink-3' : ($r['change'] >= 0 ? 'credit' : 'debit') ?>">
                  <?= $r['change'] === null ? '—' : e(fmt_number(number_format($r['change'], 2, '.', ''), 2, true)) . ' %' ?>
                </td>
                <td>
                  <div class="row-act">
                    <button class="btn btn-quiet btn-icon btn-sm" type="button" data-set-rate="<?= e($r['code']) ?>"
                            data-per-usd="<?= e($r['per_usd'] !== null ? App\Services\RateSource::decimal($r['per_usd']) : '') ?>"
                            aria-label="<?= e(t('currencies.set_rate_for', ['code' => $r['code']])) ?>"><i class="bi bi-pencil"></i></button>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php if ($overrides !== []): ?>
        <div class="sheet-ft">
          <div class="t-fine ink-2 w-500 mb-1"><?= e(t('currencies.overrides')) ?></div>
          <div class="t-fine ink-3 mb-2"><?= e(t('currencies.overrides_note')) ?></div>
          <?php foreach ($overrides as $o): ?>
            <div class="d-flex align-items-center gap-2 t-fine">
              <span class="w-500"><?= e($o['currency_code']) ?></span>
              <span class="ink-3"><?= e(fmt_date((string) $o['rate_date'])) ?></span>
              <span class="fig ink-2">1 USD = <?= e(App\Services\RateSource::decimal((float) $o['per_usd'])) ?> <?= e($o['currency_code']) ?></span>
              <button class="btn btn-quiet btn-sm ms-auto" type="button" data-remove-rate data-code="<?= e($o['currency_code']) ?>" data-date="<?= e((string) $o['rate_date']) ?>"><?= e(t('currencies.remove')) ?></button>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="sheet h-100">
      <div class="sheet-hd">
        <div>
          <h2 class="sheet-title"><?= e(t('currencies.recent')) ?></h2>
          <div class="note"><?= e(t('currencies.recent_note')) ?></div>
        </div>
      </div>
      <?php if ($report->recent === []): ?>
        <div class="sheet-bd t-fine ink-3"><?= e(t('currencies.recent_empty')) ?></div>
      <?php else: ?>
        <div class="ledger-wrap">
          <table class="ledger">
            <tbody>
              <?php foreach ($report->recent as $c): ?>
                <tr>
                  <td>
                    <div class="w-500 fig"><?= e($c['currency_code']) ?> → <?= e($c['to_currency_code']) ?></div>
                    <div class="t-fine ink-3"><?= e(fmt_date((string) $c['occurred_on'])) ?><?= $c['description'] !== '' ? ' · ' . e($c['description']) : '' ?></div>
                  </td>
                  <td class="num">
                    <div class="fig t-fine">1 <?= e($c['currency_code']) ?> = <?= e($plain($c['applied'])) ?> <?= e($c['to_currency_code']) ?></div>
                    <?php if ($c['spread'] !== null): ?>
                      <div class="fig t-fine <?= $c['spread'] >= -0.5 ? 'credit' : 'debit' ?>">
                        <?= e(fmt_number(number_format($c['spread'], 2, '.', ''), 2, true)) ?> %
                        <?php if ($c['cost'] !== null && $c['cost'] > 0.005): ?>
                          <span class="ink-3">· <?= e(t('currencies.cost', ['amount' => $valuation->number($c['cost']) . ' ' . $base])) ?></span>
                        <?php endif; ?>
                      </div>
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
</div>

</div>

<!-- Set your own rate -->
<div class="veil" id="rateModal" role="dialog" aria-modal="true" aria-labelledby="rateTitle">
  <form class="dlg dlg-sm" id="rateForm" novalidate onclick="event.stopPropagation()">
    <div class="dlg-hd">
      <h2 class="sheet-title" id="rateTitle"><?= e(t('currencies.dialog.title')) ?></h2>
      <button class="btn btn-quiet btn-icon" type="button" onclick="closeModal('rateModal')" aria-label="<?= e(t('common.close')) ?>"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="dlg-bd">
      <div class="g g-2 g-tight">
        <div class="field">
          <label class="lbl" for="rateCode"><?= e(t('currencies.dialog.currency')) ?></label>
          <select class="sel" id="rateCode" name="currency_code">
            <?php foreach ($codes as $code): if ($code === 'USD') continue; ?><option value="<?= e($code) ?>"><?= e($code) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label class="lbl" for="rateDate"><?= e(t('currencies.dialog.date')) ?></label>
          <input class="inp" id="rateDate" name="rate_date" type="date" max="<?= e($today) ?>" value="<?= e($today) ?>">
        </div>
      </div>
      <div class="field" style="margin:0">
        <label class="lbl" for="ratePerUsd"><?= e(t('currencies.dialog.per_usd')) ?></label>
        <input class="inp inp-num" id="ratePerUsd" name="per_usd" type="text" inputmode="decimal" autocomplete="off">
        <span class="hint"><?= e(t('currencies.dialog.hint')) ?></span>
      </div>
    </div>
    <div class="dlg-ft">
      <button class="btn btn-quiet" type="button" onclick="closeModal('rateModal')"><?= e(t('common.cancel')) ?></button>
      <button class="btn btn-primary" type="submit"><?= e(t('common.save')) ?></button>
    </div>
  </form>
</div>
