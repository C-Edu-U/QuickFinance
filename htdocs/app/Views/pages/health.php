<?php
/** @var string $title */
/** @var list<array{group: string, label: string, value: string, status: string}> $checks */
/** @var list<array<string, mixed>>|null $events  recent security events (administrators only) */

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

<?php if ($events !== null): ?>
  <div class="sheet mt-4" id="events">
    <div class="sheet-hd">
      <div>
        <h2 class="sheet-title"><?= e(t('health.events')) ?></h2>
        <div class="note"><?= e(t('health.events_note')) ?></div>
      </div>
    </div>
    <?php if ($events === []): ?>
      <div class="sheet-bd"><p class="ink-3 m-0"><?= e(t('health.events_none')) ?></p></div>
    <?php else: ?>
      <div class="ledger-wrap">
        <table class="ledger">
          <thead><tr><th><?= e(t('health.event_time')) ?></th><th><?= e(t('health.event')) ?></th><th><?= e(t('health.event_detail')) ?></th></tr></thead>
          <tbody>
            <?php foreach ($events as $ev):
                $detail = array_diff_key($ev, ['time' => 1, 'event' => 1]);
                $flag = in_array($ev['event'] ?? '', ['auth.failed', 'auth.locked', 'csrf.rejected', 'data.password_wrong', 'auth.password_wrong'], true); ?>
              <tr>
                <td class="fig ink-2" style="white-space:nowrap"><?= e(str_replace(['T', 'Z'], [' ', ''], (string) ($ev['time'] ?? ''))) ?></td>
                <td><span class="tag <?= $flag ? 'tag-flag' : '' ?>"><?= e((string) ($ev['event'] ?? '')) ?></span></td>
                <td class="t-fine ink-2 diag-value"><?= e(implode(' · ', array_map(static fn ($k, $v) => $k . ' ' . (is_bool($v) ? ($v ? 'yes' : 'no') : (string) $v), array_keys($detail), $detail))) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
<?php endif; ?>

<div class="sheet mt-4">
  <div class="sheet-hd"><h2 class="sheet-title"><?= e(t('health.copy')) ?></h2></div>
  <div class="sheet-bd"><pre class="diag-pre"><?= e($summary) ?></pre></div>
</div>
