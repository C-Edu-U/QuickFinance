<?php
/** @var bool|null $hasTxModal  the "Record" button only shows where the movement modal exists */
?>
<header class="topbar">
  <button class="btn btn-quiet btn-icon d-lg-none" type="button" onclick="toggleNav()" aria-label="<?= e(t('shell.open_menu')) ?>">
    <i class="bi bi-list" style="font-size:17px"></i>
  </button>

  <div class="seek" id="seek">
    <i class="bi bi-search"></i>
    <input id="seek-input" type="search" autocomplete="off" maxlength="100" role="combobox"
           aria-expanded="false" aria-controls="seek-results" aria-autocomplete="list"
           placeholder="<?= e(t('shell.search_hint')) ?>" aria-label="<?= e(t('shell.search')) ?>">
    <kbd>Ctrl K</kbd>
    <div class="seek-pop" id="seek-results" role="listbox" aria-label="<?= e(t('shell.search_results')) ?>" hidden></div>
  </div>

  <div class="d-flex align-items-center gap-1 ms-auto">
    <button class="btn btn-quiet btn-icon" type="button" onclick="toggleTheme()" aria-label="<?= e(t('shell.toggle_theme')) ?>">
      <i data-theme-icon class="bi bi-moon"></i>
    </button>

    <div class="drop">
      <button class="btn btn-quiet btn-icon notice-bell" type="button" data-drop id="noticeBell"
              aria-label="<?= e(t('shell.notices')) ?>" data-label="<?= e(t('shell.notices')) ?>">
        <i class="bi bi-bell"></i>
        <span class="notice-count fig" id="noticeCount" aria-hidden="true" hidden></span>
      </button>
      <div class="drop-menu" id="noticeList" style="min-width:300px;max-width:min(360px, 92vw)">
        <div class="drop-lbl"><?= e(t('shell.notices')) ?></div>
        <div class="drop-i t-fine ink-3" style="cursor:default" data-empty><?= e(t('shell.no_notices')) ?></div>
      </div>
    </div>

    <?php if (!empty($hasTxModal)): ?>
      <button class="btn btn-primary ms-2" type="button" onclick="openMovement()"><?= e(t('shell.record')) ?></button>
    <?php endif; ?>
  </div>
</header>
