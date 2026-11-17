<?php
/** @var array<string, mixed>|null $draft */
/** @var list<array<string, mixed>> $history */

use App\Services\ImportFile;

$statusTag = ['running' => 'tag-flag', 'done' => 'tag-credit', 'undone' => ''];
?>
<div id="importPage" style="max-width:940px">

<div class="folio">
  <div>
    <a class="t-fine ink-3" href="<?= e(url('/settings?tab=data')) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> <?= e(t('import.back')) ?></a>
    <h1><?= e(t('import.title')) ?></h1>
    <div class="sub"><?= e(t('import.sub')) ?></div>
  </div>
</div>

<?php if ($draft !== null): ?>
  <div class="callout d-flex align-items-center gap-3 flex-wrap" id="draftNote">
    <span style="flex:1"><?= e(t('import.draft', ['name' => $draft['filename'], 'rows' => fmt_number((string) $draft['row_count'], 0)])) ?></span>
    <a class="btn btn-outline btn-sm" href="<?= e(url('/import/' . $draft['id'])) ?>"><?= e(t('import.continue')) ?></a>
  </div>
<?php endif; ?>

<form class="sheet mb-4" id="uploadForm" novalidate>
  <div class="sheet-hd">
    <div>
      <h2 class="sheet-title"><?= e(t('import.upload_title')) ?></h2>
      <div class="note"><?= e(t('import.upload_note', ['mb' => ImportFile::MAX_BYTES / 1024 / 1024, 'rows' => fmt_number((string) ImportFile::MAX_ROWS, 0)])) ?></div>
    </div>
  </div>
  <div class="sheet-bd">
    <div class="field" style="margin-bottom:0">
      <label class="lbl" for="importFile"><?= e(t('import.file')) ?></label>
      <div class="d-flex gap-2 flex-wrap align-items-start">
        <input class="inp" id="importFile" name="file" type="file" accept=".csv,.tsv,.txt,text/csv,text/plain" style="max-width:420px" required aria-describedby="importHint">
        <button class="btn btn-primary" type="submit" data-busy="<?= e(t('import.reading')) ?>"><?= e(t('import.upload')) ?></button>
      </div>
      <span class="hint" id="importHint" style="max-width:68ch"><?= e(t('import.upload_hint')) ?></span>
    </div>
  </div>
  <div class="sheet-ft">
    <div class="set" style="padding:0;border:0">
      <div class="txt">
        <div class="t"><?= e(t('import.template.heading')) ?></div>
        <div class="d" style="max-width:68ch"><?= e(t('import.template.hint')) ?></div>
      </div>
      <div class="ctl"><a class="btn btn-outline btn-sm" href="<?= e(url('/import/template.xlsx')) ?>" download><i class="bi bi-file-earmark-spreadsheet" aria-hidden="true"></i> <?= e(t('import.template.download')) ?></a></div>
    </div>
  </div>
</form>

<div class="sheet">
  <div class="sheet-hd"><h2 class="sheet-title"><?= e(t('import.history')) ?></h2></div>
  <?php if ($history === []): ?>
    <div class="sheet-bd"><p class="ink-3 m-0"><?= e(t('import.history_empty')) ?></p></div>
  <?php else: ?>
    <div class="ledger-wrap">
      <table class="ledger">
        <thead>
          <tr>
            <th><?= e(t('import.col_file')) ?></th>
            <th class="d-none d-sm-table-cell"><?= e(t('import.col_when')) ?></th>
            <th><?= e(t('import.col_result')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($history as $h): ?>
            <tr>
              <td>
                <a class="w-500" href="<?= e(url('/import/' . $h['id'])) ?>"><?= e($h['filename']) ?></a>
                <span class="tag <?= $statusTag[$h['status']] ?? '' ?> ms-2"><?= e(t('import.statuses.' . $h['status'])) ?></span>
              </td>
              <td class="d-none d-sm-table-cell ink-2"><?= e(fmt_datetime((string) $h['created_at'])) ?></td>
              <td class="ink-2 t-fine"><?= e(t('import.result', ['imported' => $h['imported'], 'skipped' => $h['skipped'], 'failed' => $h['failed']])) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

</div>
