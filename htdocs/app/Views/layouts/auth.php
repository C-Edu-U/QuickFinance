<?php

use App\Core\View;

/** Sign-in frame: brand, theme toggle, one centred column. @var string $content */
$shared = get_defined_vars() + ['styles' => ['css/landing.css']];
?>
<?= View::partial('head', $shared) ?>
<body>
<div class="auth">
  <div class="auth-top">
    <span class="lp-brand">
      <span class="sb-mark" aria-hidden="true"></span>
      <span class="sb-name"><?= e(t('app.name')) ?></span>
    </span>
    <button class="btn btn-quiet btn-icon" type="button" onclick="toggleTheme()" aria-label="<?= e(t('shell.toggle_theme')) ?>">
      <i data-theme-icon class="bi bi-moon"></i>
    </button>
  </div>

  <main class="auth-box">
<?= $content ?>
  </main>

  <?php if (!empty($note)): ?>
    <div class="auth-note"><?= e($note) ?></div>
  <?php endif; ?>
</div>

<?= View::partial('scripts', $shared) ?>
</body>
</html>
