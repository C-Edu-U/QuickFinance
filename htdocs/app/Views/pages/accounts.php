<?php
/** @var list<array<string, mixed>> $accounts  active, with decimals/currency_type/symbol */
/** @var list<array<string, mixed>> $archived */
/** @var list<array<string, mixed>> $totals  per currency */
/** @var list<array<string, mixed>> $cards */
/** @var list<array<string, mixed>> $oldCards */
/** @var list<array<string, mixed>> $currencies  the user's */
/** @var string $today */

use App\Services\AccountInput;
use App\Services\CardInput;

$json = static fn (mixed $v): string => e(json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
$kindIcon = ['bank' => 'bi-bank2', 'cash' => 'bi-cash-coin', 'exchange' => 'bi-currency-exchange', 'wallet' => 'bi-safe2-fill', 'credit' => 'bi-credit-card-2-front'];
$strings = [
    'newAccount'     => t('accounts.new'),
    'editAccount'    => t('accounts.edit'),
    'newCard'        => t('cards.new'),
    'editCard'       => t('cards.edit'),
    'count'          => t('accounts.count'),
    'confirmArchiveAccount' => t('accounts.confirm_archive'),
    'confirmDeleteAccount'  => t('accounts.confirm_delete'),
    'confirmArchiveCard'    => t('cards.confirm_archive'),
    'confirmDeleteCard'     => t('cards.confirm_delete'),
];
$kindCounts = array_count_values(array_column($accounts, 'kind'));
?>
<div id="acctPage" data-strings="<?= $json($strings) ?>" data-today="<?= e($today) ?>">

<div class="folio">
  <div>
    <h1><?= e(t('nav.accounts')) ?></h1>
    <div class="sub">
      <?= e($accounts === [] ? t('accounts.sub_empty') : t('accounts.sub', ['accounts' => count($accounts), 'currencies' => count($totals)])) ?>
    </div>
  </div>
  <div class="folio-acts">
    <?php if ($accounts !== []): ?>
      <button class="btn btn-outline" type="button" data-card-new><?= e(t('cards.add')) ?></button>
    <?php endif; ?>
    <button class="btn btn-primary" type="button" data-account-new><?= e(t('accounts.new')) ?></button>
  </div>
</div>

<?php if ($accounts === []): ?>
  <div class="sheet mb-4">
    <div class="empty">
      <h4><?= e(t('accounts.empty_title')) ?></h4>
      <p><?= e(t('accounts.empty_body')) ?></p>
      <button class="btn btn-primary mt-4" type="button" data-account-new><?= e(t('accounts.new')) ?></button>
    </div>
  </div>
<?php else: ?>
  <?php $base = $valuation->base; $missing = $valuation->missing(); ?>
  <div class="statement mb-4">
    <div class="lead">
      <div class="read-lbl"><?= e(t('accounts.net_worth')) ?></div>
      <div class="t-total fig"><?= $valuation->figure($netWorth) ?> <span class="ccy-code"><?= e($base) ?></span></div>
      <div class="read-note">
        <?= e($valuation->ratesDate() !== null ? t('accounts.converted_at', ['code' => $base, 'date' => fmt_date($valuation->ratesDate())]) : t('accounts.no_rates')) ?>
        <?php if ($missing !== []): ?> · <span class="flag"><?= e(t('accounts.missing_rates', ['codes' => implode(', ', $missing)])) ?></span><?php endif; ?>
      </div>
    </div>
    <div class="reads">
      <?php foreach (['bank' => 'accounts.group_bank', 'cash' => 'accounts.group_cash', 'crypto' => 'accounts.group_crypto', 'credit' => 'accounts.group_credit'] as $group => $label): if ($group === 'credit' && !isset($kindCounts['credit'])) continue; ?>
        <div class="read">
          <div class="read-lbl"><?= e(t($label)) ?></div>
          <div class="read-val fig"><?= $valuation->figure($groups[$group]) ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="d-flex gap-2 flex-wrap mb-4" id="kindChips">
    <button class="chip on" type="button" data-kind=""><?= e(t('common.all')) ?> <span class="fig ink-3"><?= count($accounts) ?></span></button>
    <?php foreach (AccountInput::KINDS as $k): if (empty($kindCounts[$k])) continue; ?>
      <button class="chip" type="button" data-kind="<?= $k ?>"><?= e(t('accounts.kinds.' . $k)) ?> <span class="fig ink-3"><?= $kindCounts[$k] ?></span></button>
    <?php endforeach; ?>
  </div>

  <div class="sheet mb-4">
    <div class="sheet-hd">
      <div>
        <h2 class="sheet-title"><?= e(t('accounts.balances')) ?></h2>
        <div class="note" id="acctCount" data-total="<?= count($accounts) ?>"><?= e(t('accounts.count', ['shown' => count($accounts), 'total' => count($accounts)])) ?></div>
      </div>
    </div>
    <div class="ledger-wrap">
      <table class="ledger">
        <thead>
          <tr>
            <th><?= e(t('accounts.col_account')) ?></th>
            <th class="d-none d-sm-table-cell"><?= e(t('accounts.col_kind')) ?></th>
            <th><?= e(t('accounts.col_currency')) ?></th>
            <th class="num"><?= e(t('accounts.col_balance')) ?></th>
            <th class="num d-none d-md-table-cell"><?= e(t('accounts.col_in_base', ['code' => $base])) ?></th>
            <th style="width:60px"></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($accounts as $a): $dec = (int) $a['decimals']; ?>
            <tr style="cursor:pointer" data-row data-kind="<?= e($a['kind']) ?>"
                data-account="<?= $json([
                    'id' => (int) $a['id'], 'name' => $a['name'], 'kind' => $a['kind'], 'currency_code' => $a['currency_code'],
                    'opening_balance' => fmt_number((string) $a['opening_balance'], $dec), 'opening_date' => $a['opening_date'],
                    'last4' => $a['last4'] ?? '', 'include_in_net_worth' => (bool) $a['include_in_net_worth'],
                ]) ?>">
              <td>
                <div class="d-flex align-items-center gap-2">
                  <i class="bi <?= $kindIcon[$a['kind']] ?? 'bi-wallet2' ?> ink-3" aria-hidden="true"></i>
                  <div>
                    <div class="w-500"><?= e($a['name']) ?></div>
                    <?php if (!empty($a['last4'])): ?><div class="t-fine ink-3 fig">···<?= e($a['last4']) ?></div><?php endif; ?>
                    <?php $chk = $checks[(int) $a['id']] ?? null; ?>
                    <?php if ($chk !== null && $chk['status'] === 'gap'): ?>
                      <a class="tag tag-flag mt-1" href="<?= e(url('/reconcile')) ?>" onclick="event.stopPropagation()"><?= e(t('reconcile.differs_by', ['amount' => (App\Support\Decimal::isNegative($chk['gap']) ? '−' : '+') . fmt_number(ltrim($chk['gap'], '-'), $dec)])) ?></a>
                    <?php elseif ($chk !== null && $chk['status'] === 'ok'): ?>
                      <div class="t-fine ink-3"><?= e(t('reconcile.checked_on', ['date' => fmt_date((string) $chk['check']['checked_on'])])) ?></div>
                    <?php endif; ?>
                  </div>
                </div>
              </td>
              <td class="d-none d-sm-table-cell ink-2"><?= e(t('accounts.kinds_short.' . $a['kind'])) ?></td>
              <td>
                <span class="w-500"><?= e($a['currency_code']) ?></span>
                <?php if ($a['currency_type'] !== 'fiat'): ?><span class="ccy-code ms-1"><?= e(t('accounts.types.' . $a['currency_type'])) ?></span><?php endif; ?>
              </td>
              <td class="num">
                <span class="fig w-600"><?= fmt_figure((string) $a['balance'], $dec) ?></span>
                <?php if (!(int) $a['include_in_net_worth']): ?><div class="t-fine ink-3"><?= e(t('accounts.excluded')) ?></div><?php endif; ?>
              </td>
              <td class="num fig ink-2 d-none d-md-table-cell"><?= $valuation->figure($inBase[(int) $a['id']] ?? null) ?></td>
              <td>
                <div class="row-act">
                  <button class="btn btn-quiet btn-icon btn-sm" type="button" aria-label="<?= e(t('common.edit') . ' ' . $a['name']) ?>"><i class="bi bi-pencil"></i></button>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot>
          <?php foreach ($totals as $tot): ?>
            <tr>
              <td class="colhead" colspan="3"><?= e(t('accounts.total_in', ['code' => $tot['currency_code']])) ?></td>
              <td class="num fig w-600"><?= fmt_figure((string) $tot['total'], (int) $tot['decimals']) ?></td>
              <td class="num fig ink-2 d-none d-md-table-cell"><?= $valuation->figure($valuation->toBase((string) $tot['total'], (string) $tot['currency_code'])) ?></td>
              <td></td>
            </tr>
          <?php endforeach; ?>
        </tfoot>
      </table>
    </div>
  </div>
<?php endif; ?>

<?php if ($archived !== []): ?>
  <details class="sheet mb-4">
    <summary class="sheet-hd" style="cursor:pointer">
      <div>
        <h2 class="sheet-title"><?= e(t('common.archived')) ?> <span class="fig ink-3"><?= count($archived) ?></span></h2>
        <div class="note"><?= e(t('accounts.archived_note')) ?></div>
      </div>
    </summary>
    <div class="ledger-wrap">
      <table class="ledger">
        <tbody>
          <?php foreach ($archived as $a): ?>
            <tr>
              <td><span class="ink-2"><?= e($a['name']) ?></span> <span class="t-fine ink-3"><?= e($a['currency_code']) ?></span></td>
              <td class="num fig ink-3"><?= fmt_figure((string) $a['balance'], (int) $a['decimals']) ?></td>
              <td class="num" style="white-space:nowrap">
                <button class="btn btn-quiet btn-sm" type="button" data-action="/accounts/<?= (int) $a['id'] ?>/restore"><?= e(t('common.restore')) ?></button>
                <button class="btn btn-danger-quiet btn-sm" type="button" data-action="/accounts/<?= (int) $a['id'] ?>/delete"
                        data-confirm="<?= e(t('accounts.confirm_delete', ['name' => $a['name']])) ?>"><?= e(t('common.delete')) ?></button>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </details>
<?php endif; ?>

<div class="sheet">
  <div class="sheet-hd">
    <div>
      <h2 class="sheet-title"><?= e(t('cards.title')) ?></h2>
      <div class="note"><?= e(t('cards.note')) ?></div>
    </div>
    <?php if ($accounts !== []): ?>
      <button class="btn btn-quiet btn-sm" type="button" data-card-new><?= e(t('cards.add')) ?></button>
    <?php endif; ?>
  </div>
  <?php if ($cards === []): ?>
    <div class="sheet-bd t-fine ink-3"><?= e($accounts === [] ? t('cards.needs_account') : t('cards.empty')) ?></div>
  <?php else: ?>
    <div class="ledger-wrap">
      <table class="ledger">
        <thead>
          <tr>
            <th><?= e(t('cards.col_card')) ?></th>
            <th class="d-none d-sm-table-cell"><?= e(t('cards.col_account')) ?></th>
            <th class="d-none d-md-table-cell"><?= e(t('cards.col_kind')) ?></th>
            <th><?= e(t('accounts.col_currency')) ?></th>
            <th style="width:60px"></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($cards as $k): ?>
            <tr style="cursor:pointer" data-card="<?= $json(['id' => (int) $k['id'], 'name' => $k['name'], 'account_id' => (int) $k['account_id'], 'kind' => $k['kind'], 'last4' => $k['last4'] ?? '']) ?>">
              <td>
                <div class="w-500"><?= e($k['name']) ?></div>
                <?php if (!empty($k['last4'])): ?><div class="t-fine ink-3 fig">···<?= e($k['last4']) ?></div><?php endif; ?>
              </td>
              <td class="d-none d-sm-table-cell ink-2"><?= e($k['account_name']) ?></td>
              <td class="d-none d-md-table-cell"><span class="tag<?= $k['kind'] === 'credit' ? ' tag-flag' : '' ?>"><?= e(t('cards.kinds.' . $k['kind'])) ?></span></td>
              <td class="w-500"><?= e($k['currency_code']) ?></td>
              <td>
                <div class="row-act">
                  <button class="btn btn-quiet btn-icon btn-sm" type="button" aria-label="<?= e(t('common.edit') . ' ' . $k['name']) ?>"><i class="bi bi-pencil"></i></button>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php if ($oldCards !== []): ?>
  <details class="sheet mt-4">
    <summary class="sheet-hd" style="cursor:pointer">
      <h2 class="sheet-title"><?= e(t('common.archived')) ?> · <?= e(t('cards.title')) ?> <span class="fig ink-3"><?= count($oldCards) ?></span></h2>
    </summary>
    <div class="ledger-wrap">
      <table class="ledger">
        <tbody>
          <?php foreach ($oldCards as $k): ?>
            <tr>
              <td><span class="ink-2"><?= e($k['name']) ?></span> <span class="t-fine ink-3"><?= e($k['account_name']) ?></span></td>
              <td class="num" style="white-space:nowrap">
                <button class="btn btn-quiet btn-sm" type="button" data-action="/cards/<?= (int) $k['id'] ?>/restore"><?= e(t('common.restore')) ?></button>
                <button class="btn btn-danger-quiet btn-sm" type="button" data-action="/cards/<?= (int) $k['id'] ?>/delete"
                        data-confirm="<?= e(t('cards.confirm_delete', ['name' => $k['name']])) ?>"><?= e(t('common.delete')) ?></button>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </details>
<?php endif; ?>

</div>

<!-- Account editor -->
<div class="veil" id="acctModal" role="dialog" aria-modal="true" aria-labelledby="acctModalTitle">
  <form class="dlg" id="acctForm" novalidate onclick="event.stopPropagation()">
    <div class="dlg-hd">
      <div>
        <h2 id="acctModalTitle" class="sheet-title"><?= e(t('accounts.new')) ?></h2>
        <div class="sub"><?= e(t('accounts.editor_sub')) ?></div>
      </div>
      <button class="btn btn-quiet btn-icon" type="button" onclick="closeModal('acctModal')" aria-label="<?= e(t('common.close')) ?>"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="dlg-bd">
      <div class="field" data-field="kind">
        <span class="lbl"><?= e(t('accounts.kind')) ?> <span class="req">*</span></span>
        <div class="seg seg-block" id="acctKind">
          <?php foreach (AccountInput::KINDS as $k): ?>
            <button type="button" data-kind="<?= $k ?>"><?= e(t('accounts.kinds_short.' . $k)) ?></button>
          <?php endforeach; ?>
        </div>
        <input type="hidden" name="kind">
      </div>

      <div class="field">
        <label class="lbl" for="acName"><?= e(t('accounts.name')) ?> <span class="req">*</span></label>
        <input class="inp" id="acName" name="name" maxlength="<?= AccountInput::NAME_MAX ?>" autocomplete="off"
               placeholder="<?= e(t('accounts.name_hint')) ?>" required>
      </div>

      <div class="g g-2 g-tight">
        <div class="field">
          <label class="lbl" for="acCcy"><?= e(t('accounts.currency')) ?> <span class="req">*</span></label>
          <select class="sel" id="acCcy" name="currency_code">
            <?php foreach ($currencies as $c): ?>
              <option value="<?= e($c['code']) ?>" data-decimals="<?= (int) $c['decimals'] ?>"><?= e($c['code'] . ' — ' . $c['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label class="lbl" for="acBal"><?= e(t('accounts.opening_balance')) ?></label>
          <div class="joint">
            <input class="inp inp-num" id="acBal" name="opening_balance" inputmode="decimal" autocomplete="off">
            <span class="unit" id="acUnit"></span>
          </div>
        </div>
      </div>

      <div class="g g-2 g-tight">
        <div class="field">
          <label class="lbl" for="acDate"><?= e(t('accounts.opening_date')) ?></label>
          <input class="inp" id="acDate" name="opening_date" type="date">
        </div>
        <div class="field">
          <label class="lbl" for="acLast"><?= e(t('accounts.last4')) ?> <span class="opt"><?= e(t('common.optional')) ?></span></label>
          <input class="inp fig" id="acLast" name="last4" maxlength="4" inputmode="numeric" autocomplete="off" pattern="\d{4}">
        </div>
      </div>
      <span class="hint" style="margin-top:calc(var(--s-3) * -1);margin-bottom:var(--s-4)"><?= e(t('accounts.opening_hint')) ?></span>

      <label class="d-flex align-items-center gap-3" style="cursor:pointer">
        <span class="switch"><input type="checkbox" name="include_in_net_worth"><span class="tr"></span></span>
        <span class="t-body"><?= e(t('accounts.include')) ?></span>
      </label>
    </div>
    <div class="dlg-ft">
      <button class="btn btn-danger-quiet start" type="button" id="acctArchive" hidden><?= e(t('common.archive')) ?></button>
      <button class="btn btn-quiet" type="button" onclick="closeModal('acctModal')"><?= e(t('common.cancel')) ?></button>
      <button class="btn btn-primary" type="submit"><?= e(t('common.save')) ?></button>
    </div>
  </form>
</div>

<!-- Card editor -->
<div class="veil" id="cardModal" role="dialog" aria-modal="true" aria-labelledby="cardModalTitle">
  <form class="dlg dlg-sm" id="cardForm" novalidate onclick="event.stopPropagation()">
    <div class="dlg-hd">
      <div>
        <h2 id="cardModalTitle" class="sheet-title"><?= e(t('cards.new')) ?></h2>
        <div class="sub"><?= e(t('cards.editor_sub')) ?></div>
      </div>
      <button class="btn btn-quiet btn-icon" type="button" onclick="closeModal('cardModal')" aria-label="<?= e(t('common.close')) ?>"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="dlg-bd">
      <div class="field">
        <label class="lbl" for="cdName"><?= e(t('cards.name')) ?> <span class="req">*</span></label>
        <input class="inp" id="cdName" name="name" maxlength="<?= CardInput::NAME_MAX ?>" autocomplete="off"
               placeholder="<?= e(t('cards.name_hint')) ?>" required>
      </div>
      <div class="field">
        <label class="lbl" for="cdAccount"><?= e(t('cards.account')) ?> <span class="req">*</span></label>
        <select class="sel" id="cdAccount" name="account_id">
          <?php foreach ($accounts as $a): ?>
            <option value="<?= (int) $a['id'] ?>"><?= e($a['name'] . ' · ' . $a['currency_code']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field" data-field="kind">
        <span class="lbl"><?= e(t('cards.kind')) ?></span>
        <div class="seg seg-block" id="cardKind">
          <?php foreach (CardInput::KINDS as $k): ?>
            <button type="button" data-kind="<?= $k ?>"><?= e(t('cards.kinds.' . $k)) ?></button>
          <?php endforeach; ?>
        </div>
        <input type="hidden" name="kind">
      </div>
      <div class="field" style="margin-bottom:0">
        <label class="lbl" for="cdLast"><?= e(t('cards.last4')) ?> <span class="opt"><?= e(t('common.optional')) ?></span></label>
        <input class="inp fig" id="cdLast" name="last4" maxlength="4" inputmode="numeric" autocomplete="off" pattern="\d{4}" style="max-width:120px">
      </div>
    </div>
    <div class="dlg-ft">
      <button class="btn btn-danger-quiet start" type="button" id="cardArchive" hidden><?= e(t('common.archive')) ?></button>
      <button class="btn btn-quiet" type="button" onclick="closeModal('cardModal')"><?= e(t('common.cancel')) ?></button>
      <button class="btn btn-primary" type="submit"><?= e(t('common.save')) ?></button>
    </div>
  </form>
</div>
