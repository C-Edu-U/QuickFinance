<?php
/** @var string $title */
/** @var list<array{group: string, label: string, value: string, status: string}> $checks */

$groups = [];
foreach ($checks as $check) {
    $groups[$check['group']][] = $check;
}
$tagClass = ['ok' => 'tag-credit', 'fail' => 'tag-debit', 'warn' => 'tag-flag', 'info' => ''];

$summary = t('app.name') . ' — ' . $title . ' — ' . gmdate('Y-m-d H:i') . " UTC\n";
foreach ($groups as $group => $rows) {
    $summary .= "\n[{$group}]\n";
    foreach ($rows as $row) {
        $summary .= sprintf("%-6s %-34s %s\n", strtoupper($row['status']), $row['label'], $row['value']);
    }
}
?>
<div class="folio">
  <div>
    <h1><?= e($title) ?></h1>
    <div class="sub"><?= e(t('health.subtitle')) ?></div>
  </div>
</div>

<?php foreach ($groups as $group => $rows): ?>
  <div class="sheet mt-4">
    <div class="sheet-hd"><h2 class="sheet-title"><?= e($group) ?></h2></div>
    <div class="ledger-wrap">
      <table class="ledger">
        <thead>
          <tr>
            <th><?= e(t('health.check')) ?></th>
            <th><?= e(t('health.result')) ?></th>
            <th class="num"><?= e(t('health.status')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
            <tr>
              <td class="w-500"><?= e($row['label']) ?></td>
              <td class="fig diag-value"><?= e($row['value']) ?></td>
              <td class="num">
                <span class="tag <?= $tagClass[$row['status']] ?? '' ?>"><?= e(t('health.statuses.' . $row['status'])) ?></span>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endforeach; ?>

<div class="sheet mt-4">
  <div class="sheet-hd"><h2 class="sheet-title"><?= e(t('health.copy')) ?></h2></div>
  <div class="sheet-bd"><pre class="diag-pre"><?= e($summary) ?></pre></div>
</div>
