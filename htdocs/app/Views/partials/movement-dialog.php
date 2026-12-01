<?php

use App\Services\MovementInput;

/*
 * The movement dialog, present on every signed-in page (topbar "Record",
 * keyboard N). Its options are fetched when it first opens; see
 * assets/js/movements.js.
 */
$json = static fn (mixed $v): string => e(json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
$types = [];
foreach (MovementInput::TYPES as $type) {
    $types[$type] = t('movements.types.' . $type);
}
$adjustments = [];
foreach (MovementInput::ADJUSTMENTS as $id => $direction) {
    $adjustments[] = ['id' => $id, 'label' => t('movements.adjustments.' . $id), 'hint' => t('movements.adjustment_hints.' . $id), 'direction' => $direction];
}
$strings = [
    'types'          => $types,
    'titleNew'       => t('movements.dialog.title_new'),
    'titleEdit'      => t('movements.dialog.title_edit'),
    'subNew'         => t('movements.dialog.sub_new'),
    'subEdit'        => t('movements.dialog.sub_edit'),
    'chooseCategory' => t('movements.dialog.choose_category'),
    'noCard'         => t('movements.dialog.no_card'),
    'notes'          => [
        'transfer'   => t('movements.dialog.notes.transfer'),
        'conversion' => t('movements.dialog.notes.conversion'),
        'trade'      => t('movements.dialog.notes.trade'),
    ],
    'confirmDelete'  => t('movements.dialog.confirm_delete'),
];
?>
<div class="veil" id="txModal" role="dialog" aria-modal="true" aria-labelledby="txmTitle"
     data-strings="<?= $json($strings) ?>" data-adjustments="<?= $json($adjustments) ?>"
     data-paired="<?= $json(MovementInput::PAIRED) ?>">
  <form class="dlg dlg-md" id="txmForm" novalidate onclick="event.stopPropagation()">
    <div class="dlg-hd">
      <div>
        <h2 id="txmTitle" class="sheet-title"></h2>
        <div class="sub" id="txmSub"></div>
      </div>
      <button class="btn btn-quiet btn-icon" type="button" onclick="closeModal('txModal')" aria-label="<?= e(t('common.close')) ?>"><i class="bi bi-x-lg"></i></button>
    </div>

    <div class="dlg-bd">
      <div class="empty" id="txmNoAccounts" hidden>
        <p><?= e(t('movements.dialog.no_accounts')) ?></p>
        <a class="btn btn-primary mt-4" href="<?= e(url('/accounts')) ?>"><?= e(t('movements.dialog.add_account')) ?></a>
      </div>

      <div id="txmBody">
        <div class="field" data-field="type">
          <div class="seg seg-block" id="txmTypes" role="radiogroup">
            <?php foreach ($types as $type => $label): ?>
              <button type="button" data-type="<?= $type ?>" role="radio"><?= e($label) ?></button>
            <?php endforeach; ?>
          </div>
          <input type="hidden" name="type">
        </div>

        <!-- Expense / income: one account, one category -->
        <div id="txmSingle">
          <div class="field">
            <label class="lbl" for="txmAmount"><?= e(t('movements.dialog.amount')) ?> <span class="req">*</span></label>
            <div class="joint">
              <input class="inp inp-amount" id="txmAmount" name="amount" type="text" inputmode="decimal" autocomplete="off">
              <span class="unit" id="txmUnit"></span>
            </div>
          </div>

          <div class="g g-2 g-tight">
            <div class="field">
              <label class="lbl" for="txmAccount"><?= e(t('movements.dialog.account')) ?> <span class="req">*</span></label>
              <select class="sel" id="txmAccount" name="account_id"></select>
            </div>
            <div class="field">
              <label class="lbl" for="txmCategory"><?= e(t('movements.dialog.category')) ?> <span class="req">*</span></label>
              <select class="sel" id="txmCategory" name="category_id"></select>
            </div>
          </div>
        </div>

        <!-- Transfer / conversion / trade: two accounts, two amounts -->
        <div id="txmPaired" hidden>
          <div class="pair mb-4">
            <div class="pair-cols">
              <div class="pair-side">
                <div class="colhead mb-3"><?= e(t('movements.dialog.out')) ?></div>
                <div class="field mb-3">
                  <select class="sel" id="txmFrom" name="from_account_id" aria-label="<?= e(t('movements.dialog.out')) ?>"></select>
                </div>
                <div class="field" style="margin:0" data-field="out_amount">
                  <div class="joint">
                    <input class="inp inp-amount" id="txmOutAmount" name="out_amount" type="text" inputmode="decimal" autocomplete="off"
                           aria-label="<?= e(t('movements.dialog.amount') . ' · ' . t('movements.dialog.out')) ?>">
                    <span class="unit" id="txmFromUnit"></span>
                  </div>
                </div>
              </div>
              <div class="pair-side">
                <div class="colhead mb-3"><?= e(t('movements.dialog.in')) ?></div>
                <div class="field mb-3">
                  <select class="sel" id="txmTo" name="to_account_id" aria-label="<?= e(t('movements.dialog.in')) ?>"></select>
                </div>
                <div class="field" style="margin:0" data-field="to_amount">
                  <div class="joint" id="txmToAmountWrap">
                    <input class="inp inp-amount" id="txmToAmount" name="to_amount" type="text" inputmode="decimal" autocomplete="off"
                           aria-label="<?= e(t('movements.dialog.amount') . ' · ' . t('movements.dialog.in')) ?>">
                    <span class="unit" id="txmToUnit"></span>
                  </div>
                  <div class="t-fine ink-3" id="txmSameAmount" hidden><?= e(t('movements.dialog.same_amount')) ?></div>
                </div>
              </div>
            </div>
            <div class="pair-foot" id="txmRateRow">
              <span class="t-fine ink-2"><?= e(t('movements.dialog.rate')) ?></span>
              <span class="fig w-600" id="txmRate">—</span>
            </div>
          </div>

          <div class="field">
            <label class="lbl" for="txmFee"><?= e(t('movements.dialog.fee')) ?> <span class="opt"><?= e(t('common.optional')) ?></span></label>
            <div class="joint" style="max-width:260px">
              <input class="inp inp-num" id="txmFee" name="fee" type="text" inputmode="decimal" autocomplete="off">
              <span class="unit" id="txmFeeUnit"></span>
            </div>
            <span class="hint"><?= e(t('movements.dialog.fee_hint')) ?></span>
          </div>
        </div>

        <div class="g g-2 g-tight">
          <div class="field">
            <label class="lbl" for="txmDate"><?= e(t('movements.dialog.date')) ?> <span class="req">*</span></label>
            <input class="inp" id="txmDate" name="occurred_on" type="date">
          </div>
          <div class="field">
            <label class="lbl" for="txmDesc"><?= e(t('movements.dialog.description')) ?></label>
            <input class="inp" id="txmDesc" name="description" type="text" maxlength="<?= MovementInput::DESCRIPTION_MAX ?>" autocomplete="off">
          </div>
        </div>

        <p class="hint" id="txmPairNote" hidden style="border-left:1px solid var(--rule);padding-left:var(--s-3)"></p>

        <details id="txmMore" class="more">
          <summary><i class="bi bi-chevron-right" aria-hidden="true"></i> <?= e(t('movements.dialog.more')) ?></summary>
          <div style="padding-top:var(--s-4)">
            <div class="g g-2 g-tight" data-single>
              <div class="field">
                <label class="lbl" for="txmMerchant"><?= e(t('movements.dialog.merchant')) ?> <span class="opt"><?= e(t('common.optional')) ?></span></label>
                <input class="inp" id="txmMerchant" name="merchant" type="text" maxlength="<?= MovementInput::MERCHANT_MAX ?>" autocomplete="off">
              </div>
              <div class="field">
                <label class="lbl" for="txmCard"><?= e(t('movements.dialog.card')) ?> <span class="opt"><?= e(t('common.optional')) ?></span></label>
                <select class="sel" id="txmCard" name="card_id"></select>
              </div>
            </div>

            <div class="field" data-single data-field="adjustment">
              <span class="lbl"><?= e(t('movements.dialog.role')) ?> <span class="opt"><?= e(t('common.optional')) ?></span></span>
              <div class="d-flex flex-wrap gap-2" id="txmRoles"></div>
              <input type="hidden" name="adjustment">
              <span class="hint"><?= e(t('movements.dialog.role_hint')) ?></span>
            </div>

            <div class="field">
              <label class="lbl" for="txmTags"><?= e(t('movements.dialog.tags')) ?> <span class="opt"><?= e(t('common.optional')) ?></span></label>
              <input class="inp" id="txmTags" name="tags" type="text" autocomplete="off" list="txmTagList">
              <datalist id="txmTagList"></datalist>
              <span class="hint"><?= e(t('movements.dialog.tags_hint')) ?></span>
            </div>

            <div class="field" data-single>
              <label class="lbl" for="txmNote"><?= e(t('movements.dialog.note')) ?> <span class="opt"><?= e(t('common.optional')) ?></span></label>
              <textarea class="inp" id="txmNote" name="note" rows="2" maxlength="<?= MovementInput::NOTE_MAX ?>"></textarea>
            </div>

            <label class="d-flex align-items-center gap-3" style="cursor:pointer">
              <span class="switch"><input type="checkbox" name="exclude_from_stats"><span class="tr"></span></span>
              <span class="t-body"><?= e(t('movements.dialog.exclude')) ?></span>
            </label>
          </div>
        </details>
      </div>
    </div>

    <div class="dlg-ft">
      <button class="btn btn-danger-quiet start" type="button" id="txmDelete" hidden><?= e(t('common.delete')) ?></button>
      <button class="btn btn-quiet" type="button" onclick="closeModal('txModal')"><?= e(t('common.cancel')) ?></button>
      <button class="btn btn-outline" type="button" id="txmAgain"><?= e(t('movements.dialog.save_again')) ?></button>
      <button class="btn btn-primary" type="submit"><?= e(t('common.save')) ?></button>
    </div>
  </form>
</div>
