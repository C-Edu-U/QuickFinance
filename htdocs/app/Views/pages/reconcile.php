<?php
/** @var App\Services\Valuation $valuation */
/** @var App\Services\ReconcileReport $report */
/** @var string $today */

use App\Support\Decimal;

$r = $report;
$base = $valuation->base;
$json = static fn (mixed $v): string => e(json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
/** An exact amount with its sign: +12.50 / −3.00 (escaped HTML). */
$signed = static fn (string $v, int $dec): string => (Decimal::isNegative($v) ? '−' : '+') . fmt_figure(Decimal::isNegative($v) ? Decimal::negate($v) : $v, $dec);
$strings = [
    'recorded'      => t('reconcile.dialog.recorded'),
    'confirmAdjust' => t('reconcile.confirm_adjust'),
    'confirmDelete' => t('reconcile.confirm_delete'),
    'matches'       => t('reconcile.dialog.matches'),
];
$accounts = [];
foreach ($r->groups as $g) {
    foreach ($g['accounts'] as $a) {
        $accounts[] = $a;
    }
}
$openCodes = implode(', ', array_keys($r->openByCurrency));
?>
<div id="reconPage" data-strings="<?= $json($strings) ?>" data-today="<?= e($today) ?>">

<div class="folio">
  <div>
    <h1><?= e(t('nav.reconcile')) ?></h1>
    <div class="sub"><?= e(t('reconcile.sub', ['matching' => $r->matching, 'accounts' => $r->accounts])) ?></div>
  </div>
  <div class="folio-acts">
    <?php if ($accounts !== []): ?>
      <button class="btn btn-primary" type="button" data-check><?= e(t('reconcile.check')) ?></button>
    <?php endif; ?>
  </div>
</div>

<?php if ($accounts === []): ?>
  <div class="sheet">
    <div class="empty">
      <h4><?= e(t('reconcile.no_accounts')) ?></h4>
      <p><?= e(t('reconcile.no_accounts_body')) ?> <a href="<?= e(url('/accounts')) ?>"><?= e(t('overview.add_account')) ?></a></p>
    </div>
  </div>
<?php else: ?>

<!-- Statement band: the open differences lead -->
<div class="statement settle mb-4">
  <div class="lead">
    <div class="read-lbl"><?= e(t('reconcile.open')) ?></div>
    <div class="t-total fig <?= $r->open() > 0 ? 'flag' : '' ?>" id="openFig"><?= $valuation->figure($r->openBase) ?> <span class="ccy-code"><?= e($base) ?></span></div>
    <div class="read-note">
      <?= e($r->open() === 0
          ? ($r->matching > 0 ? t('reconcile.all_match') : t('reconcile.none_checked'))
          : ($r->open() === 1 ? t('reconcile.open_one', ['codes' => $openCodes]) : t('reconcile.open_many', ['count' => $r->open(), 'codes' => $openCodes]))) ?>
    </div>
  </div>
  <div class="reads">
    <div class="read">
      <div class="read-lbl"><?= e(t('reconcile.matching')) ?></div>
      <div class="read-val fig" id="matchFig"><?= $r->matching ?> <span class="ink-3 t-fine"><?= e(t('reconcile.of', ['count' => $r->accounts])) ?></span></div>
      <div class="read-note"><?= e(t('reconcile.matching_note')) ?></div>
    </div>
    <div class="read">
      <div class="read-lbl"><?= e(t('reconcile.never')) ?></div>
      <div class="read-val fig"><?= $r->never ?></div>
      <div class="read-note"><?= e(t('reconcile.never_note')) ?></div>
    </div>
    <div class="read">
      <div class="read-lbl"><?= e(t('reconcile.last')) ?></div>
      <div class="read-val"><?= $r->lastCheck !== null ? e(fmt_date($r->lastCheck)) : '<span class="ink-3">—</span>' ?></div>
      <div class="read-note"><?= e(t('reconcile.last_note')) ?></div>
    </div>
  </div>
</div>

<?php if ($valuation->missing() !== []): ?>
  <p class="t-fine ink-3 mb-4"><?= e(t('overview.incomplete', ['codes' => implode(', ', $valuation->missing())])) ?></p>
<?php endif; ?>

<!-- Every active account, by currency, against its last check -->
<div class="sheet mb-4">
  <div class="sheet-hd">
    <div>
      <h2 class="sheet-title"><?= e(t('reconcile.accounts')) ?></h2>
      <div class="note"><?= e(t('reconcile.accounts_note')) ?></div>
    </div>
  </div>
  <div class="ledger-wrap">
    <table class="ledger" id="reconTable">
      <thead>
        <tr>
          <th style="width:1%"></th>
          <th><?= e(t('reconcile.col_account')) ?></th>
          <th class="num d-none d-md-table-cell"><?= e(t('reconcile.col_recorded')) ?></th>
          <th class="d-none d-sm-table-cell"><?= e(t('reconcile.col_last')) ?></th>
          <th class="num d-none d-md-table-cell"><?= e(t('reconcile.col_actual')) ?></th>
          <th class="num"><?= e(t('reconcile.col_difference')) ?></th>
          <th style="width:1%"></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($r->groups as $g): ?>
          <tr class="band">
            <td colspan="7"><span class="d"><?= e($g['code']) ?></span> <span class="t-fine ink-3 ms-2"><?= e($g['name']) ?></span></td>
          </tr>
          <?php foreach ($g['accounts'] as $a):
              $dec = (int) $a['decimals'];
              $check = $a['check'];
              $since = $check !== null ? (int) $check['since'] : 0; ?>
            <tr data-account="<?= (int) $a['id'] ?>" data-status="<?= e($a['status']) ?>">
              <td style="padding-right:0"><span class="mark <?= $a['status'] === 'gap' ? 'mark-flag' : '' ?>" style="height:18px"></span></td>
              <td>
                <div class="w-500"><?= e($a['name']) ?></div>
                <div class="t-fine ink-3">
                  <?= e(t('accounts.kinds.' . $a['kind'])) ?><?php if ($a['last4']): ?> · •• <?= e($a['last4']) ?><?php endif; ?>
                  <span class="d-sm-none"> · <?= $check !== null ? e(fmt_date((string) $check['checked_on'])) : e(t('reconcile.never_short')) ?></span>
                </div>
              </td>
              <td class="num fig d-none d-md-table-cell"><?= fmt_figure((string) $a['balance'], $dec) ?></td>
              <td class="d-none d-sm-table-cell">
                <?php if ($check === null): ?>
                  <span class="ink-3"><?= e(t('reconcile.never_short')) ?></span>
                <?php else: ?>
                  <div><?= e(fmt_date((string) $check['checked_on'])) ?></div>
                  <div class="t-fine ink-3"><?= e($since === 0 ? t('reconcile.since_none') : ($since === 1 ? t('reconcile.since_one') : t('reconcile.since', ['count' => $since]))) ?></div>
                <?php endif; ?>
              </td>
              <td class="num fig ink-2 d-none d-md-table-cell"><?= $check !== null ? fmt_figure((string) $check['actual'], $dec) : '<span class="ink-3">—</span>' ?></td>
              <td class="num fig">
                <?php if ($a['status'] === 'gap'): ?>
                  <span class="flag w-600" data-gap><?= $signed((string) $a['gap'], $dec) ?></span>
                  <?php if ($a['currency_code'] !== $base && $a['gap_base'] !== null): ?>
                    <div class="t-fine ink-3"><?= $valuation->figure(abs($a['gap_base'])) ?> <?= e($base) ?></div>
                  <?php endif; ?>
                <?php elseif ($a['status'] === 'ok'): ?>
                  <span class="credit t-fine"><i class="bi bi-check2" aria-hidden="true"></i> <?= e(t('reconcile.matches_short')) ?></span>
                <?php else: ?>
                  <span class="ink-3">—</span>
                <?php endif; ?>
              </td>
              <td>
                <div class="d-flex gap-2 justify-content-end">
                  <?php if ($a['status'] === 'gap'): ?>
                    <button class="btn btn-outline btn-sm" type="button" data-adjust="<?= (int) $check['id'] ?>"
                            data-amount="<?= e(strip_tags($signed((string) $a['gap'], $dec)) . ' ' . $a['currency_code']) ?>" data-name="<?= e($a['name']) ?>"><?= e(t('reconcile.adjust')) ?></button>
                  <?php endif; ?>
                  <button class="btn btn-quiet btn-sm" type="button" data-check="<?= (int) $a['id'] ?>"><?= e(t('reconcile.check_short')) ?></button>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Every check, newest first -->
<div class="sheet" id="historyCard">
  <div class="sheet-hd">
    <div>
      <h2 class="sheet-title"><?= e(t('reconcile.history')) ?></h2>
      <div class="note"><?= e(t('reconcile.history_note')) ?></div>
    </div>
  </div>
  <?php if ($r->history === []): ?>
    <div class="sheet-bd t-fine ink-3"><?= e(t('reconcile.history_empty')) ?></div>
  <?php else: ?>
    <div class="ledger-wrap">
      <table class="ledger" id="historyTable">
        <thead>
          <tr>
            <th><?= e(t('reconcile.col_date')) ?></th>
            <th><?= e(t('reconcile.col_account')) ?></th>
            <th class="num d-none d-md-table-cell"><?= e(t('reconcile.col_recorded_then')) ?></th>
            <th class="num d-none d-sm-table-cell"><?= e(t('reconcile.col_actual')) ?></th>
            <th class="num"><?= e(t('reconcile.col_difference_then')) ?></th>
            <th class="d-none d-md-table-cell"><?= e(t('reconcile.col_closed')) ?></th>
            <th style="width:1%"></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($r->history as $h):
              $dec = (int) $h['decimals'];
              $diff = Decimal::round((string) $h['difference'], $dec); ?>
            <tr data-check-id="<?= (int) $h['id'] ?>">
              <td><?= e(fmt_date((string) $h['checked_on'])) ?></td>
              <td>
                <div class="w-500"><?= e($h['account_name']) ?></div>
                <div class="t-fine ink-3"><?= e($h['currency_code']) ?></div>
              </td>
              <td class="num fig ink-2 d-none d-md-table-cell"><?= fmt_figure((string) $h['recorded'], $dec) ?></td>
              <td class="num fig d-none d-sm-table-cell"><?= fmt_figure((string) $h['actual'], $dec) ?></td>
              <td class="num fig <?= Decimal::isZero($diff) ? 'ink-3' : 'flag' ?>"><?= Decimal::isZero($diff) ? '—' : $signed($diff, $dec) ?></td>
              <td class="d-none d-md-table-cell">
                <?php if ($h['operation_id'] !== null): ?>
                  <button class="btn btn-quiet btn-sm" type="button" data-open="<?= (int) $h['operation_id'] ?>"><?= e(t('reconcile.adjustment')) ?></button>
                <?php endif; ?>
              </td>
              <td>
                <button class="btn btn-quiet btn-icon btn-sm" type="button" data-delete="<?= (int) $h['id'] ?>"
                        aria-label="<?= e(t('reconcile.delete_check', ['account' => $h['account_name'], 'date' => fmt_date((string) $h['checked_on'])])) ?>"><i class="bi bi-trash3"></i></button>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php endif; ?>

</div>

<?php if ($accounts !== []): ?>
<!-- Balance check -->
<div class="veil" id="reconModal" role="dialog" aria-modal="true" aria-labelledby="reconModalTitle">
  <form class="dlg dlg-sm" id="reconForm" novalidate onclick="event.stopPropagation()">
    <div class="dlg-hd">
      <div>
        <h2 id="reconModalTitle" class="sheet-title"><?= e(t('reconcile.check')) ?></h2>
        <div class="sub"><?= e(t('reconcile.dialog.sub')) ?></div>
      </div>
      <button class="btn btn-quiet btn-icon" type="button" onclick="closeModal('reconModal')" aria-label="<?= e(t('common.close')) ?>"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="dlg-bd">
      <div class="field">
        <label class="lbl" for="rcAccount"><?= e(t('reconcile.col_account')) ?> <span class="req">*</span></label>
        <select class="sel" id="rcAccount" name="account_id">
          <?php foreach ($r->groups as $g): ?>
            <optgroup label="<?= e($g['code']) ?>">
              <?php foreach ($g['accounts'] as $a): ?>
                <option value="<?= (int) $a['id'] ?>" data-code="<?= e($a['currency_code']) ?>" data-decimals="<?= (int) $a['decimals'] ?>"><?= e($a['name']) ?></option>
              <?php endforeach; ?>
            </optgroup>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label class="lbl" for="rcDate"><?= e(t('reconcile.dialog.date')) ?></label>
        <input class="inp" id="rcDate" name="checked_on" type="date" max="<?= e($today) ?>">
        <span class="hint"><?= e(t('reconcile.dialog.date_hint')) ?></span>
      </div>
      <div class="field">
        <label class="lbl" for="rcActual"><?= e(t('reconcile.dialog.actual')) ?> <span class="req">*</span></label>
        <div class="joint">
          <input class="inp inp-num" id="rcActual" name="actual" inputmode="decimal" autocomplete="off">
          <span class="unit" id="rcUnit"></span>
        </div>
      </div>
      <div class="bg-read" style="margin-bottom:0">
        <table class="ledger" style="margin:0">
          <tbody>
            <tr>
              <td class="t-fine ink-3" style="padding-left:0"><?= e(t('reconcile.dialog.recorded_label')) ?></td>
              <td class="num fig" style="padding-right:0" id="rcRecorded">—</td>
            </tr>
            <tr>
              <td class="t-fine ink-3" style="padding-left:0"><?= e(t('reconcile.col_difference')) ?></td>
              <td class="num fig w-600" style="padding-right:0" id="rcDiff">—</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
    <div class="dlg-ft">
      <button class="btn btn-quiet" type="button" onclick="closeModal('reconModal')"><?= e(t('common.cancel')) ?></button>
      <button class="btn btn-primary" type="submit"><?= e(t('reconcile.dialog.save')) ?></button>
    </div>
  </form>
</div>
<?php endif; ?>
