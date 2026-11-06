<?php
/** @var string|null $active  id of the current module */
/** @var array{name: string, initials: string, subtitle: string}|null $user */

$nav = require APP_PATH . '/navigation.php';
$who = $user ?? ['name' => t('shell.guest'), 'initials' => 'QF', 'subtitle' => t('shell.not_signed_in')];
?>
<aside class="sidebar">
  <div class="sb-mast">
    <span class="sb-mark" aria-hidden="true"></span>
    <span class="sb-name"><?= e(t('app.name')) ?></span>
    <button class="sb-fold d-none d-lg-grid" type="button" onclick="toggleRail()"
            aria-label="<?= e(t('shell.collapse_menu')) ?>">
      <i class="bi bi-chevron-double-left"></i>
    </button>
    <button class="sb-fold d-lg-none" type="button" onclick="closeNav()"
            aria-label="<?= e(t('shell.close_menu')) ?>" style="margin-left:auto">
      <i class="bi bi-x-lg"></i>
    </button>
  </div>

  <nav class="sb-nav">
    <?php foreach ($nav as $item): ?>
      <?php if (isset($item['section'])): ?>
        <div class="sb-sec"><?= e(t($item['section'])) ?></div>
      <?php else: $label = t('nav.' . $item['id']); ?>
        <a class="nav-i<?= ($active ?? null) === $item['id'] ? ' on' : '' ?>" href="<?= e(url($item['path'])) ?>"
           data-label="<?= e($label) ?>"<?= ($active ?? null) === $item['id'] ? ' aria-current="page"' : '' ?>>
          <i class="bi <?= e($item['icon']) ?> ic"></i>
          <span class="lb"><?= e($label) ?></span>
        </a>
      <?php endif; ?>
    <?php endforeach; ?>
  </nav>

  <div class="sb-foot">
    <div class="drop">
      <button class="sb-who" type="button" data-drop aria-label="<?= e(t('shell.account_menu')) ?>">
        <span class="cipher"><?= e($who['initials']) ?></span>
        <span class="who-tx">
          <span class="who-nm"><?= e($who['name']) ?></span>
          <span class="who-sub"><?= e($who['subtitle']) ?></span>
        </span>
        <i class="bi bi-chevron-expand t-fine"></i>
      </button>
      <div class="drop-menu up left" style="min-width:212px">
        <div class="drop-lbl"><?= e(t('shell.base_currency')) ?></div>
        <button class="drop-i" type="button">USD <i class="bi bi-check2 tick"></i></button>
        <div class="drop-sep"></div>
        <a class="drop-i" href="<?= e(url('/settings')) ?>"><?= e(t('shell.preferences')) ?></a>
        <button class="drop-i" type="button" onclick="toggleTheme()"><?= e(t('shell.toggle_theme')) ?></button>
      </div>
    </div>
  </div>
</aside>
<div class="sb-veil" onclick="closeNav()"></div>
