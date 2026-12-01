<?php
/** @var string $tab */
/** @var array<string, mixed> $profile  the users row */
/** @var list<array<string, mixed>> $mine  the user's currencies */
/** @var list<array<string, mixed>> $others  catalog currencies not added yet */
/** @var list<string> $inUse  currency codes used by accounts */
/** @var list<string> $timezones */
/** @var string $today */
/** @var array<string, mixed>|null $lastImport */

use App\Support\Format;

$base = (string) $profile['base_currency'];
$numberExample = static fn (array $s): string => '1' . $s[0] . '234' . $s[1] . '56';
$dateExample = static fn (string $f): string => DateTimeImmutable::createFromFormat('!Y-m-d', $today)->format($f);
?>
<div id="setPage" style="max-width:940px">

<div class="folio">
  <div>
    <h1><?= e(t('nav.settings')) ?></h1>
    <div class="sub"><?= e(t('settings.sub')) ?></div>
  </div>
</div>

<div class="tabs mb-4" role="tablist">
  <?php foreach (App\Controllers\SettingsController::TABS as $k): ?>
    <button class="tab<?= $k === $tab ? ' on' : '' ?>" type="button" role="tab" data-tab="<?= $k ?>"
            aria-selected="<?= $k === $tab ? 'true' : 'false' ?>" aria-controls="tab-<?= $k ?>"><?= e(t('settings.tabs.' . $k)) ?></button>
  <?php endforeach; ?>
</div>

<!-- Profile -->
<section id="tab-profile" role="tabpanel" data-panel="profile"<?= $tab === 'profile' ? '' : ' hidden' ?>>
  <form class="sheet mb-4" id="profileForm" novalidate>
    <div class="sheet-hd"><h2 class="sheet-title"><?= e(t('settings.profile')) ?></h2></div>
    <div class="sheet-bd">
      <div class="d-flex align-items-center gap-4" style="padding-bottom:var(--s-5);margin-bottom:var(--s-5);border-bottom:1px solid var(--rule)">
        <span class="cipher" style="width:44px;height:44px;font-size:var(--t-body)"><?= e($user['initials']) ?></span>
        <div style="flex:1">
          <div class="t-lead w-500"><?= e($profile['name']) ?></div>
          <div class="t-fine ink-3"><?= e($profile['email']) ?> · <?= e(t($profile['role'] === 'admin' ? 'settings.role_admin' : 'settings.role_user')) ?></div>
        </div>
      </div>

      <div class="g g-2 g-tight">
        <div class="field">
          <label class="lbl" for="sName"><?= e(t('settings.name')) ?></label>
          <input class="inp" id="sName" name="name" value="<?= e($profile['name']) ?>" maxlength="100" autocomplete="name" required>
        </div>
        <div class="field">
          <label class="lbl" for="sEmail"><?= e(t('settings.email')) ?></label>
          <input class="inp" id="sEmail" type="email" value="<?= e($profile['email']) ?>" readonly aria-describedby="sEmailHint">
          <span class="hint" id="sEmailHint"><?= e(t('settings.email_hint')) ?></span>
        </div>
      </div>
      <div class="field" style="max-width:420px">
        <label class="lbl" for="sTz"><?= e(t('settings.timezone')) ?></label>
        <select class="sel" id="sTz" name="timezone">
          <?php foreach ($timezones as $tz): ?>
            <option value="<?= e($tz) ?>"<?= $tz === $profile['timezone'] ? ' selected' : '' ?>><?= e(str_replace('_', ' ', $tz)) ?></option>
          <?php endforeach; ?>
        </select>
        <span class="hint"><?= e(t('settings.timezone_hint')) ?></span>
      </div>
    </div>
    <div class="sheet-ft d-flex justify-content-end">
      <button class="btn btn-primary" type="submit"><?= e(t('common.save')) ?></button>
    </div>
  </form>

  <div class="sheet">
    <div class="sheet-hd"><h2 class="sheet-title"><?= e(t('settings.security')) ?></h2></div>
    <div class="sheet-bd">
      <div class="set">
        <div class="txt">
          <div class="t"><?= e(t('settings.password')) ?></div>
          <div class="d"><?= e($profile['password_changed_at'] !== null
              ? t('settings.password_changed', ['date' => fmt_datetime((string) $profile['password_changed_at'])])
              : t('settings.password_temp')) ?></div>
        </div>
        <div class="ctl"><a class="btn btn-outline btn-sm" href="<?= e(url('/account/password')) ?>"><?= e(t('settings.change')) ?></a></div>
      </div>
    </div>
  </div>
</section>

<!-- Currencies -->
<section id="tab-currencies" role="tabpanel" data-panel="currencies"<?= $tab === 'currencies' ? '' : ' hidden' ?>>
  <form class="sheet mb-4" id="baseForm" novalidate>
    <div class="sheet-hd">
      <div>
        <h2 class="sheet-title"><?= e(t('settings.base')) ?></h2>
        <div class="note"><?= e(t('settings.base_note')) ?></div>
      </div>
    </div>
    <div class="sheet-bd">
      <div class="field" style="margin-bottom:0">
        <label class="lbl" for="sBase"><?= e(t('settings.base')) ?></label>
        <div class="d-flex gap-2 flex-wrap">
          <select class="sel" id="sBase" name="base_currency" style="max-width:330px">
            <?php foreach ($mine as $c): ?>
              <option value="<?= e($c['code']) ?>"<?= $c['code'] === $base ? ' selected' : '' ?>><?= e($c['code'] . ' — ' . $c['name']) ?></option>
            <?php endforeach; ?>
          </select>
          <button class="btn btn-primary" type="submit"><?= e(t('common.save')) ?></button>
        </div>
        <span class="hint" style="max-width:62ch"><?= e(t('settings.base_hint')) ?></span>
      </div>
    </div>
  </form>

  <div class="sheet">
    <div class="sheet-hd">
      <div>
        <h2 class="sheet-title"><?= e(t('settings.active')) ?> <span class="fig ink-3"><?= count($mine) ?></span></h2>
        <div class="note"><?= e(t('settings.active_note')) ?></div>
      </div>
    </div>
    <div class="ledger-wrap">
      <table class="ledger">
        <thead>
          <tr>
            <th><?= e(t('settings.col_currency')) ?></th>
            <th class="d-none d-sm-table-cell"><?= e(t('settings.col_type')) ?></th>
            <th class="d-none d-md-table-cell" title="<?= e(t('settings.intraday_hint', ['hours' => \App\Services\RateService::REFRESH_HOURS])) ?>"><?= e(t('settings.intraday')) ?></th>
            <th class="num" style="width:110px"></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($mine as $c): $used = in_array($c['code'], $inUse, true); $isBase = $c['code'] === $base; ?>
            <tr>
              <td>
                <span class="w-500"><?= e($c['code']) ?></span>
                <span class="t-fine ink-3 ms-2"><?= e($c['name']) ?></span>
                <?php if ($isBase): ?><span class="tag tag-accent ms-2"><?= e(t('settings.is_base')) ?></span><?php endif; ?>
              </td>
              <td class="d-none d-sm-table-cell ink-2"><?= e(t('settings.types.' . $c['type'])) ?></td>
              <td class="d-none d-md-table-cell">
                <?php if ($c['code'] !== 'USD'): ?>
                  <label class="switch"><input type="checkbox" data-intraday="<?= e($c['code']) ?>"<?= (int) ($c['intraday'] ?? 0) === 1 ? ' checked' : '' ?> aria-label="<?= e(t('settings.intraday_label', ['code' => $c['code']])) ?>"><span class="tr"></span></label>
                <?php endif; ?>
              </td>
              <td class="num">
                <?php if ($isBase): ?>
                  <span class="t-fine ink-3"><?= e(t('settings.cannot_remove_base')) ?></span>
                <?php elseif ($used): ?>
                  <span class="t-fine ink-3"><?= e(t('settings.used')) ?></span>
                <?php else: ?>
                  <button class="btn btn-quiet btn-sm" type="button" data-remove-currency="<?= e($c['code']) ?>"
                          aria-label="<?= e(t('settings.remove_label', ['code' => $c['code']])) ?>"><?= e(t('settings.remove')) ?></button>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <form class="sheet-ft" id="addCurrencyForm" novalidate>
      <div class="field" style="margin:0">
        <label class="lbl" for="addCurrency"><?= e(t('settings.add')) ?></label>
        <div class="d-flex gap-2" style="max-width:420px">
          <input class="inp" id="addCurrency" name="code" list="currencyCatalog" autocomplete="off" placeholder="<?= e(t('settings.add_placeholder')) ?>">
          <button class="btn btn-outline" type="submit"><?= e(t('settings.add_button')) ?></button>
        </div>
        <datalist id="currencyCatalog">
          <?php foreach ($others as $c): ?><option value="<?= e($c['code'] . ' — ' . $c['name']) ?>"><?php endforeach; ?>
        </datalist>
        <span class="hint"><?= e(t('settings.add_hint', ['count' => count($others) + count($mine)])) ?></span>
        <label class="d-flex align-items-center gap-2 mt-2" style="cursor:pointer">
          <input class="chk" type="checkbox" name="intraday" value="1">
          <span class="t-fine ink-2"><?= e(t('settings.intraday_add')) ?> · <?= e(t('settings.intraday_hint', ['hours' => \App\Services\RateService::REFRESH_HOURS])) ?></span>
        </label>
      </div>
    </form>
  </div>
</section>

<!-- Appearance -->
<section id="tab-appearance" role="tabpanel" data-panel="appearance"<?= $tab === 'appearance' ? '' : ' hidden' ?>>
  <form class="sheet" id="appearanceForm" novalidate>
    <div class="sheet-hd"><h2 class="sheet-title"><?= e(t('settings.appearance')) ?></h2></div>
    <div class="sheet-bd">
      <div class="field">
        <span class="lbl"><?= e(t('settings.theme')) ?></span>
        <div class="d-flex gap-2 flex-wrap" role="radiogroup" aria-label="<?= e(t('settings.theme')) ?>">
          <?php
          $previews = ['light' => 'background:#faf9f6', 'dark' => 'background:#14161a', 'system' => 'background:linear-gradient(105deg,#faf9f6 50%,#14161a 50%)'];
          foreach ($previews as $k => $style): ?>
            <button class="swatch-theme<?= $profile['theme'] === $k ? ' on' : '' ?>" type="button" data-theme-choice="<?= $k ?>"
                    role="radio" aria-checked="<?= $profile['theme'] === $k ? 'true' : 'false' ?>">
              <span class="pv" style="<?= $style ?>"></span>
              <span><?= e(t('settings.themes.' . $k)) ?></span>
            </button>
          <?php endforeach; ?>
        </div>
        <span class="hint"><?= e(t('settings.theme_hint')) ?></span>
      </div>

      <div class="set">
        <div class="txt">
          <div class="t"><label for="sNumber"><?= e(t('settings.number_format')) ?></label></div>
          <div class="d"><?= e(t('settings.number_hint')) ?></div>
        </div>
        <div class="ctl field" style="margin:0">
          <select class="sel" id="sNumber" name="number_format" style="width:auto">
            <?php foreach (Format::NUMBER_STYLES as $k => $s): ?>
              <option value="<?= $k ?>"<?= $profile['number_format'] === $k ? ' selected' : '' ?>><?= e($numberExample($s)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="set">
        <div class="txt"><div class="t"><label for="sDate"><?= e(t('settings.date_format')) ?></label></div></div>
        <div class="ctl field" style="margin:0">
          <select class="sel" id="sDate" name="date_format" style="width:auto">
            <?php foreach (Format::DATE_STYLES as $k => $f): ?>
              <option value="<?= $k ?>"<?= $profile['date_format'] === $k ? ' selected' : '' ?>><?= e($dateExample($f)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="set">
        <div class="txt"><div class="t"><?= e(t('settings.week_start')) ?></div></div>
        <div class="ctl field" style="margin:0" data-field="week_start">
          <div class="seg" id="weekSeg">
            <button type="button" data-week="1"<?= (int) $profile['week_start'] === 1 ? ' class="on"' : '' ?>><?= e(t('settings.monday')) ?></button>
            <button type="button" data-week="0"<?= (int) $profile['week_start'] === 0 ? ' class="on"' : '' ?>><?= e(t('settings.sunday')) ?></button>
          </div>
          <input type="hidden" name="week_start" value="<?= (int) $profile['week_start'] ?>">
        </div>
      </div>
    </div>
    <div class="sheet-ft d-flex justify-content-end">
      <button class="btn btn-primary" type="submit"><?= e(t('common.save')) ?></button>
    </div>
  </form>
</section>

<!-- Data -->
<section id="tab-data" role="tabpanel" data-panel="data"<?= $tab === 'data' ? '' : ' hidden' ?>>
  <div class="sheet mb-4" id="importSheet">
    <div class="sheet-hd">
      <div>
        <h2 class="sheet-title"><?= e(t('import.title')) ?></h2>
        <div class="note"><?= e(t('import.sub')) ?></div>
      </div>
    </div>
    <div class="sheet-bd">
      <div class="set">
        <div class="txt">
          <div class="t"><?= e(t('import.upload_title')) ?></div>
          <div class="d"><?= e($lastImport !== null
              ? t('import.statuses.' . $lastImport['status']) . ': ' . $lastImport['filename'] . ' · ' . fmt_datetime((string) $lastImport['created_at'])
              : t('import.history_empty')) ?></div>
        </div>
        <div class="ctl"><a class="btn btn-outline btn-sm" href="<?= e(url('/import')) ?>"><i class="bi bi-upload" aria-hidden="true"></i> <?= e(t('import.button')) ?></a></div>
      </div>
    </div>
  </div>

  <div class="sheet mb-4" id="exportSheet">
    <div class="sheet-hd">
      <div>
        <h2 class="sheet-title"><?= e(t('export.title')) ?></h2>
        <div class="note"><?= e(t('export.note')) ?></div>
      </div>
    </div>
    <div class="sheet-bd">
      <div class="set">
        <div class="txt">
          <div class="t"><?= e(t('export.movements')) ?></div>
          <div class="d"><?= e(t('export.movements_hint')) ?></div>
        </div>
        <div class="ctl"><a class="btn btn-outline btn-sm" href="<?= e(url('/export/movements.csv')) ?>" download><i class="bi bi-download" aria-hidden="true"></i> <?= e(t('export.download')) ?></a></div>
      </div>
      <div class="set">
        <div class="txt">
          <div class="t"><?= e(t('export.everything')) ?></div>
          <div class="d"><?= e(t('export.everything_hint')) ?></div>
        </div>
        <div class="ctl"><a class="btn btn-outline btn-sm" href="<?= e(url('/export/account.json')) ?>" download><i class="bi bi-download" aria-hidden="true"></i> <?= e(t('export.download')) ?></a></div>
      </div>
    </div>
  </div>

  <?php if (($profile['role'] ?? '') === 'admin'): ?>
    <div class="sheet mb-4" id="backupSheet">
      <div class="sheet-hd">
        <div>
          <h2 class="sheet-title"><?= e(t('backup.title')) ?></h2>
          <div class="note"><?= e(t('backup.note')) ?></div>
        </div>
      </div>
      <div class="sheet-bd">
        <div class="set">
          <div class="txt">
            <div class="t"><?= e(t('backup.sql')) ?></div>
            <div class="d"><?= e(t('backup.sql_hint')) ?></div>
          </div>
          <div class="ctl"><a class="btn btn-outline btn-sm" href="<?= e(url('/admin/backup')) ?>" download><i class="bi bi-database-down" aria-hidden="true"></i> <?= e(t('backup.download')) ?></a></div>
        </div>
        <div class="set">
          <div class="txt">
            <div class="t"><?= e(t('backup.rates')) ?></div>
            <div class="d"><?= e(t('backup.rates_hint')) ?></div>
          </div>
          <div class="ctl"><a class="btn btn-quiet btn-sm" href="<?= e(url('/admin/backup?rates=1')) ?>" download><?= e(t('backup.download')) ?></a></div>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <div class="sheet" style="border-color:var(--debit)">
    <div class="sheet-hd" style="border-bottom-color:var(--debit)">
      <div>
        <h2 class="sheet-title debit"><?= e(t('data.danger')) ?></h2>
        <div class="note"><?= e(t('data.danger_note')) ?></div>
      </div>
    </div>
    <div class="sheet-bd">
      <div class="set">
        <div class="txt">
          <div class="t"><?= e(t('data.movements')) ?></div>
          <div class="d"><?= e(t('data.movements_hint')) ?></div>
        </div>
        <div class="ctl"><button class="btn btn-danger-quiet btn-sm" type="button" data-danger="movements"
             data-title="<?= e(t('data.movements')) ?>" data-text="<?= e(t('data.movements_confirm')) ?>" data-button="<?= e(t('data.movements_button')) ?>"><?= e(t('data.movements_button')) ?></button></div>
      </div>
      <div class="set">
        <div class="txt">
          <div class="t"><?= e(t('data.account')) ?></div>
          <div class="d"><?= e(t('data.account_hint')) ?></div>
        </div>
        <div class="ctl"><button class="btn btn-danger btn-sm" type="button" data-danger="account"
             data-title="<?= e(t('data.account')) ?>" data-text="<?= e(t('data.account_confirm')) ?>" data-button="<?= e(t('data.account_button')) ?>"><?= e(t('data.account_button')) ?></button></div>
      </div>
    </div>
  </div>

  <div class="veil" id="dangerModal" role="dialog" aria-modal="true" aria-labelledby="dangerTitle" aria-describedby="dangerText">
    <form class="dlg dlg-sm" id="dangerForm" novalidate onclick="event.stopPropagation()">
      <div class="dlg-hd">
        <h2 class="sheet-title debit" id="dangerTitle"></h2>
        <button class="btn btn-quiet btn-icon" type="button" onclick="closeModal('dangerModal')" aria-label="<?= e(t('common.close')) ?>"><i class="bi bi-x-lg"></i></button>
      </div>
      <div class="dlg-bd">
        <p class="confirm-tx mb-4" id="dangerText"></p>
        <div class="field" style="margin-bottom:0">
          <label class="lbl" for="dangerPassword"><?= e(t('data.password')) ?></label>
          <input class="inp" id="dangerPassword" name="password" type="password" autocomplete="current-password" required data-autofocus aria-describedby="dangerHint">
          <span class="hint" id="dangerHint"><?= e(t('data.password_hint')) ?></span>
        </div>
      </div>
      <div class="dlg-ft">
        <button class="btn btn-quiet" type="button" onclick="closeModal('dangerModal')"><?= e(t('common.cancel')) ?></button>
        <button class="btn btn-danger" type="submit" id="dangerGo"></button>
      </div>
    </form>
  </div>
</section>

</div>
