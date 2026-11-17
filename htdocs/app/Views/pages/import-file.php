<?php
/** @var array<string, mixed> $import */
/** @var array{status: string, total: int, done: int, imported: int, skipped: int, failed: int} $state */
/** @var App\Services\ImportPlan|null $plan */
/** @var array<string, int>|null $counts */
/** @var array{accounts: list<array<string, mixed>>, categories: list<array<string, mixed>>}|null $names */
/** @var list<array<string, mixed>>|null $review */
/** @var list<array<string, mixed>>|null $accounts */
/** @var list<array<string, mixed>>|null $categories */
/** @var list<list<string>>|null $sample */
/** @var int|null $remaining */

use App\Services\ImportMapping;

$id = (int) $import['id'];
$status = (string) $import['status'];
$json = static fn (mixed $v): string => e(json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
$strings = [
    'confirmCancel' => t('import.confirm_cancel'),
    'confirmUndo'   => t('import.confirm_undo', ['count' => $remaining ?? 0]),
    'progress'      => t('import.progress'),
    'discard'       => t('import.cancel'),
    'undo'          => t('import.undo'),
];
$statusTag = ['ready' => 'tag-credit', 'duplicate' => '', 'skip' => '', 'error' => 'tag-debit'];
?>
<div id="importFile" style="max-width:1080px" data-id="<?= $id ?>" data-status="<?= e($status) ?>" data-strings="<?= $json($strings) ?>">

<div class="folio">
  <div>
    <a class="t-fine ink-3" href="<?= e(url('/import')) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> <?= e(t('import.title')) ?></a>
    <h1 style="overflow-wrap:anywhere"><?= e($import['filename']) ?></h1>
    <div class="sub"><?= e(t('import.rows', ['count' => fmt_number((string) $import['row_count'], 0)])) ?> · <?= e(fmt_datetime((string) $import['created_at'])) ?></div>
  </div>
</div>

<?php if ($status === 'draft'):
    $s = $import['settings'];
    $width = count($sample[0]);
    $headerRow = $s['header'] ? $sample[0] : null;
    $values = array_slice($sample, $s['header'] ? 1 : 0, 3);
    $goes = $counts['ready'] + ($s['duplicates'] === 'import' ? $counts['duplicate'] : 0);
    $byKind = ['expense' => [], 'income' => []];
    foreach ($categories as $c) {
        $byKind[$c['kind']][] = $c;
    }
?>

<!-- 1. Columns -->
<form class="sheet mb-4" id="columnsForm" data-step="columns" novalidate>
  <div class="sheet-hd">
    <div>
      <h2 class="sheet-title"><span class="ink-3 fig">1</span> <?= e(t('import.columns_title')) ?></h2>
      <div class="note"><?= e(t('import.columns_note')) ?></div>
    </div>
  </div>
  <div class="ledger-wrap">
    <table class="ledger">
      <thead>
        <tr>
          <th style="width:28%"><?= e(t('import.col_column')) ?></th>
          <th class="d-none d-md-table-cell"><?= e(t('import.col_values')) ?></th>
          <th style="width:240px"><?= e(t('import.col_field')) ?></th>
        </tr>
      </thead>
      <tbody>
        <?php for ($i = 0; $i < $width; $i++):
            $label = $headerRow !== null && $headerRow[$i] !== '' ? $headerRow[$i] : t('import.col_column') . ' ' . ($i + 1); ?>
          <tr>
            <td><label class="w-500" for="col<?= $i ?>" style="overflow-wrap:anywhere"><?= e($label) ?></label></td>
            <td class="d-none d-md-table-cell ink-2 t-fine" style="overflow-wrap:anywhere">
              <?= e(implode(' · ', array_filter(array_map(static fn ($r) => (string) ($r[$i] ?? ''), $values), static fn ($v) => $v !== ''))) ?: '<span class="ink-3">—</span>' ?>
            </td>
            <td>
              <select class="sel" id="col<?= $i ?>" data-column="<?= $i ?>">
                <option value=""><?= e(t('import.fields.none')) ?></option>
                <?php foreach (ImportMapping::FIELDS as $field): ?>
                  <option value="<?= $field ?>"<?= ($s['columns'][$i] ?? '') === $field ? ' selected' : '' ?>><?= e(t('import.fields.' . $field)) ?></option>
                <?php endforeach; ?>
              </select>
            </td>
          </tr>
        <?php endfor; ?>
      </tbody>
    </table>
  </div>
  <div class="sheet-bd" style="border-top:1px solid var(--rule)">
    <label class="d-flex align-items-center gap-2 mb-3" style="cursor:pointer">
      <input class="chk" type="checkbox" name="header" value="1"<?= $s['header'] ? ' checked' : '' ?>>
      <span><?= e(t('import.header')) ?></span>
    </label>
    <div class="g g-2 g-tight">
      <div class="field">
        <label class="lbl" for="impDate"><?= e(t('import.date_format')) ?></label>
        <select class="sel" id="impDate" name="date_format">
          <option value="auto"<?= $s['date_format'] === 'auto' ? ' selected' : '' ?>><?= e(t('import.auto_found', ['value' => t('import.date_formats.' . $plan->dateFormat)])) ?></option>
          <?php foreach (['ymd', 'dmy', 'mdy'] as $f): ?>
            <option value="<?= $f ?>"<?= $s['date_format'] === $f ? ' selected' : '' ?>><?= e(t('import.date_formats.' . $f)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label class="lbl" for="impDecimal"><?= e(t('import.decimal')) ?></label>
        <select class="sel" id="impDecimal" name="decimal">
          <option value="auto"<?= $s['decimal'] === 'auto' ? ' selected' : '' ?>><?= e(t('import.auto_found', ['value' => t('import.decimals.' . ($plan->decimal === ',' ? 'comma' : 'point'))])) ?></option>
          <option value="."<?= $s['decimal'] === '.' ? ' selected' : '' ?>><?= e(t('import.decimals.point')) ?></option>
          <option value=","<?= $s['decimal'] === ',' ? ' selected' : '' ?>><?= e(t('import.decimals.comma')) ?></option>
        </select>
      </div>
      <div class="field">
        <label class="lbl" for="impSign"><?= e(t('import.sign')) ?></label>
        <select class="sel" id="impSign" name="sign"<?= $plan->has('amount') ? '' : ' disabled' ?>>
          <?php foreach (ImportMapping::SIGNS as $k): ?>
            <option value="<?= $k ?>"<?= $s['sign'] === $k ? ' selected' : '' ?>><?= e(t('import.signs.' . $k)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label class="lbl" for="impAccount"><?= e(t('import.account')) ?></label>
        <select class="sel" id="impAccount" name="account" aria-describedby="impAccountHint">
          <option value="0"><?= e(t('import.none')) ?></option>
          <?php foreach ($accounts as $a): ?>
            <option value="<?= (int) $a['id'] ?>"<?= (int) $s['account'] === (int) $a['id'] ? ' selected' : '' ?>><?= e($a['name'] . ' · ' . $a['currency_code']) ?></option>
          <?php endforeach; ?>
        </select>
        <span class="hint" id="impAccountHint"><?= e(t('import.account_hint')) ?></span>
      </div>
    </div>
  </div>
  <div class="sheet-ft d-flex justify-content-end">
    <button class="btn btn-outline" type="submit"><?= e(t('import.apply')) ?></button>
  </div>
</form>

<!-- 2. Names -->
<form class="sheet mb-4" id="names" data-step="names" novalidate>
  <div class="sheet-hd">
    <div>
      <h2 class="sheet-title"><span class="ink-3 fig">2</span> <?= e(t('import.names_title')) ?></h2>
      <div class="note"><?= e(t('import.names_note')) ?></div>
    </div>
  </div>
  <div class="sheet-bd">
    <?php if ($names['accounts'] === [] && $names['categories'] === []): ?>
      <p class="ink-3 m-0"><?= e(t('import.names_none')) ?></p>
    <?php endif; ?>

    <?php if ($names['accounts'] !== []): ?>
      <h3 class="t-lead w-500 mb-3"><?= e(t('import.names_accounts')) ?></h3>
      <?php foreach ($names['accounts'] as $n): ?>
        <div class="set">
          <div class="txt">
            <div class="t" style="overflow-wrap:anywhere"><?= e($n['name']) ?></div>
            <div class="d"><?= e($n['rows'] === 1 ? t('import.row_one') : t('import.rows', ['count' => $n['rows']])) ?></div>
          </div>
          <div class="ctl field" style="margin:0;min-width:220px">
            <select class="sel" data-account-key="<?= e($n['key']) ?>" aria-label="<?= e($n['name']) ?>"<?= $n['value'] === 0 ? ' aria-invalid="true"' : '' ?>>
              <option value="0"><?= e(t('import.choose')) ?></option>
              <?php foreach ($accounts as $a): ?>
                <option value="<?= (int) $a['id'] ?>"<?= $n['value'] === (int) $a['id'] ? ' selected' : '' ?>><?= e($a['name'] . ' · ' . $a['currency_code']) ?></option>
              <?php endforeach; ?>
              <option value="-1"<?= $n['value'] === -1 ? ' selected' : '' ?>><?= e(t('import.leave_out')) ?></option>
            </select>
          </div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>

    <?php if ($names['categories'] !== []): ?>
      <h3 class="t-lead w-500 mb-3<?= $names['accounts'] !== [] ? ' mt-4' : '' ?>"><?= e(t('import.names_categories')) ?></h3>
      <?php foreach ($names['categories'] as $n):
          $display = $n['name'] === '' ? t('import.empty_name') : $n['name']; ?>
        <div class="set">
          <div class="txt">
            <div class="t" style="overflow-wrap:anywhere"><?= e($display) ?> <span class="tag ms-1"><?= e(t('movements.types.' . $n['kind'])) ?></span></div>
            <div class="d"><?= e($n['rows'] === 1 ? t('import.row_one') : t('import.rows', ['count' => $n['rows']])) ?></div>
          </div>
          <div class="ctl field" style="margin:0;min-width:220px">
            <select class="sel" data-category-key="<?= e($n['key']) ?>" aria-label="<?= e($display) ?>"<?= $n['value'] === 0 ? ' aria-invalid="true"' : '' ?>>
              <option value="0"><?= e(t('import.choose')) ?></option>
              <?php if ($n['name'] !== ''): ?>
                <option value="new"<?= $n['value'] === 'new' ? ' selected' : '' ?>><?= e(t('import.create', ['name' => $n['name']])) ?></option>
              <?php endif; ?>
              <?php foreach ($byKind[$n['kind']] as $c): ?>
                <option value="<?= (int) $c['id'] ?>"<?= $n['value'] === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option>
              <?php endforeach; ?>
              <option value="-1"<?= $n['value'] === -1 ? ' selected' : '' ?>><?= e(t('import.leave_out')) ?></option>
            </select>
          </div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
  <?php if ($names['accounts'] !== [] || $names['categories'] !== []): ?>
    <div class="sheet-ft d-flex justify-content-end">
      <button class="btn btn-outline" type="submit"><?= e(t('import.apply')) ?></button>
    </div>
  <?php endif; ?>
</form>

<!-- 3. Review -->
<div class="sheet mb-4" id="review">
  <div class="sheet-hd">
    <div>
      <h2 class="sheet-title"><span class="ink-3 fig">3</span> <?= e(t('import.review_title')) ?></h2>
      <div class="note"><?= e(t('import.review_note')) ?></div>
    </div>
  </div>
  <div class="statement" style="margin:0;border-radius:0;border-left:0;border-right:0">
    <div class="reads" style="grid-template-columns:repeat(4,1fr);flex-basis:100%">
      <?php foreach (['ready' => 'credit', 'duplicate' => '', 'skip' => '', 'error' => 'debit'] as $k => $tone): ?>
        <div class="read">
          <div class="read-lbl"><?= e(t('import.counts.' . $k)) ?></div>
          <div class="read-val fig<?= $counts[$k] > 0 && $tone !== '' ? ' ' . $tone : '' ?>" data-count="<?= $k ?>"><?= fmt_number((string) $counts[$k], 0) ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="sheet-bd">
    <?php if ($plan->dateAmbiguous && $s['date_format'] === 'auto'): ?>
      <div class="callout"><?= e(t('import.ambiguous')) ?></div>
    <?php endif; ?>
    <?php if ($counts['duplicate'] > 0): ?>
      <div class="set" style="padding-top:0">
        <div class="txt">
          <div class="t"><?= e(t('import.duplicates')) ?></div>
          <div class="d"><?= e(t('import.duplicates_hint')) ?></div>
        </div>
        <div class="ctl">
          <div class="seg" id="dupSeg" role="radiogroup" aria-label="<?= e(t('import.duplicates')) ?>">
            <button type="button" role="radio" data-duplicates="skip" aria-checked="<?= $s['duplicates'] === 'skip' ? 'true' : 'false' ?>"<?= $s['duplicates'] === 'skip' ? ' class="on"' : '' ?>><?= e(t('import.duplicates_skip')) ?></button>
            <button type="button" role="radio" data-duplicates="import" aria-checked="<?= $s['duplicates'] === 'import' ? 'true' : 'false' ?>"<?= $s['duplicates'] === 'import' ? ' class="on"' : '' ?>><?= e(t('import.duplicates_import')) ?></button>
          </div>
        </div>
      </div>
    <?php endif; ?>
    <p class="t-fine ink-3 m-0"><?= e(t('import.shown', ['count' => min($counts['ready'], 100)])) ?></p>
  </div>
  <div class="ledger-wrap">
    <table class="ledger" id="reviewTable">
      <thead>
        <tr>
          <th style="width:64px"><?= e(t('import.col_row')) ?></th>
          <th style="width:120px"><?= e(t('import.col_status')) ?></th>
          <th class="d-none d-sm-table-cell" style="width:110px"><?= e(t('import.col_date')) ?></th>
          <th><?= e(t('import.col_movement')) ?></th>
          <th class="num"><?= e(t('import.col_amount')) ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($review as $r): $v = $r['view']; ?>
          <tr data-row-status="<?= e($r['status']) ?>">
            <td class="fig ink-3"><?= App\Services\ImportPlan::line((int) $r['index']) ?></td>
            <td><span class="tag <?= $statusTag[$r['status']] ?>"><?= e(t('import.counts.' . $r['status'])) ?></span></td>
            <td class="d-none d-sm-table-cell ink-2"><?= e(preg_match('/^\d{4}-\d{2}-\d{2}$/', $v['date']) ? fmt_date($v['date']) : $v['date']) ?></td>
            <td style="overflow-wrap:anywhere">
              <div class="w-500"><?= e($v['description'] !== '' ? $v['description'] : ($v['category'] !== '' ? $v['category'] : '—')) ?></div>
              <div class="t-fine ink-3">
                <?= e(implode(' · ', array_filter([
                    $v['type'] !== '' ? t('movements.types.' . $v['type']) : '',
                    $v['account'] . ($v['to_account'] !== '' ? ' → ' . $v['to_account'] : ''),
                    $v['description'] !== '' ? $v['category'] : '',
                ]))) ?>
              </div>
              <?php if ($r['message'] !== ''): ?>
                <div class="t-fine <?= $r['status'] === 'error' ? 'debit' : 'ink-2' ?>"><?= e($r['message']) ?></div>
              <?php endif; ?>
            </td>
            <td class="num fig">
              <?php if ($v['amount'] !== ''): ?>
                <?= fmt_figure($v['amount'], (int) ($v['decimals'] ?? 2)) ?> <span class="ccy-code"><?= e($v['currency']) ?></span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="sheet-ft d-flex align-items-center gap-3 flex-wrap">
    <button class="btn btn-quiet" type="button" data-discard><?= e(t('import.cancel')) ?></button>
    <span class="ms-auto t-fine ink-3"><?= $counts['error'] > 0 && $goes > 0 ? e(t('import.problems_left')) : '' ?></span>
    <button class="btn btn-primary" type="button" data-start<?= $goes === 0 ? ' disabled' : '' ?>>
      <?= e($goes === 0 ? t('import.start_none') : t('import.start', ['count' => fmt_number((string) $goes, 0)])) ?>
    </button>
  </div>
</div>

<?php elseif ($status === 'running'): ?>

<div class="sheet" id="progress">
  <div class="sheet-hd"><h2 class="sheet-title"><?= e(t('import.running')) ?></h2></div>
  <div class="sheet-bd">
    <div class="meter mb-2" role="progressbar" aria-valuemin="0" aria-valuemax="<?= $state['total'] ?>" aria-valuenow="<?= $state['done'] ?>" aria-label="<?= e(t('import.running')) ?>">
      <span style="width:<?= $state['total'] > 0 ? round($state['done'] / $state['total'] * 100, 1) : 0 ?>%;background:var(--accent)"></span>
    </div>
    <div class="d-flex justify-content-between t-fine ink-2">
      <span id="progressText"><?= e(t('import.progress', ['done' => $state['done'], 'total' => $state['total']])) ?></span>
      <span><?= e(t('import.keep_open')) ?></span>
    </div>
  </div>
</div>

<?php else:
    $report = $import['report'] ?? [];
?>

<div class="sheet mb-4" id="result">
  <div class="sheet-hd">
    <div>
      <h2 class="sheet-title"><?= e(t('import.statuses.' . $status)) ?></h2>
      <div class="note">
        <?= e($status === 'undone'
            ? t('import.undone_note', ['date' => fmt_datetime((string) $import['undone_at'])])
            : t('import.done', ['count' => $state['imported'], 'name' => $import['filename']])) ?>
      </div>
    </div>
  </div>
  <div class="statement" style="margin:0;border-radius:0;border-left:0;border-right:0">
    <div class="reads" style="grid-template-columns:repeat(3,1fr);flex-basis:100%">
      <div class="read"><div class="read-lbl"><?= e(t('import.statuses.done')) ?></div><div class="read-val fig"><?= fmt_number((string) $state['imported'], 0) ?></div></div>
      <div class="read"><div class="read-lbl"><?= e(t('import.counts.skip')) ?></div><div class="read-val fig"><?= fmt_number((string) $state['skipped'], 0) ?></div></div>
      <div class="read"><div class="read-lbl"><?= e(t('import.failures')) ?></div><div class="read-val fig<?= $state['failed'] > 0 ? ' debit' : '' ?>"><?= fmt_number((string) $state['failed'], 0) ?></div></div>
    </div>
  </div>
  <?php if ($status === 'done' && $remaining !== $state['imported']): ?>
    <div class="sheet-bd"><p class="t-fine ink-3 m-0"><?= e(t('import.remaining', ['count' => $remaining])) ?></p></div>
  <?php endif; ?>
  <div class="sheet-ft d-flex gap-2 flex-wrap">
    <?php if ($status === 'done' && $remaining > 0): ?>
      <a class="btn btn-outline" href="<?= e(url('/transactions?import=' . $id)) ?>"><?= e(t('import.see')) ?></a>
      <button class="btn btn-danger-quiet" type="button" data-undo><?= e(t('import.undo')) ?></button>
    <?php endif; ?>
    <a class="btn btn-quiet ms-auto" href="<?= e(url('/import')) ?>"><?= e(t('import.another')) ?></a>
  </div>
</div>

<?php if ($report !== []): ?>
  <div class="sheet">
    <div class="sheet-hd"><h2 class="sheet-title"><?= e(t('import.failures')) ?> <span class="fig ink-3"><?= count($report) ?></span></h2></div>
    <div class="ledger-wrap">
      <table class="ledger">
        <thead><tr><th style="width:64px"><?= e(t('import.col_row')) ?></th><th><?= e(t('import.col_status')) ?></th></tr></thead>
        <tbody>
          <?php foreach (array_slice($report, 0, 200) as $f): ?>
            <tr><td class="fig ink-3"><?= (int) $f['line'] ?></td><td class="debit"><?= e($f['message']) ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if (count($report) > 200): ?>
      <div class="sheet-ft t-fine ink-3"><?= e(t('import.more_failures', ['count' => count($report) - 200])) ?></div>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php endif; ?>

</div>
