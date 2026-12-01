<?php
/** @var string $title */
/** @var string $module */
/** @var string $sprint */
?>
<div class="folio">
  <div>
    <h1><?= e($title) ?></h1>
    <div class="sub"><?= e(t('modules.planned', ['sprint' => $sprint])) ?></div>
  </div>
</div>

<div class="sheet settle">
  <div class="empty">
    <h4><?= e(t('modules.not_built')) ?></h4>
    <p><?= e(t('modules.' . $module)) ?></p>
  </div>
</div>
