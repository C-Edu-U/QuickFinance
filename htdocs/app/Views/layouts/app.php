<?php

use App\Core\View;

/** Signed-in app frame: sidebar, topbar, page, movement dialog. @var string $content */
$shared = get_defined_vars();
$shared['hasTxModal'] = true;
// The dialog's script comes first so page scripts can call openMovement().
$shared['scripts'] = array_merge(['js/movements.js'], $shared['scripts'] ?? []);
?>
<?= View::partial('head', $shared) ?>
<body>
<a class="skip" href="#main"><?= e(t('shell.skip')) ?></a>
<script>try { if (localStorage.getItem('qf-rail') === '1') document.body.classList.add('rail'); } catch (e) {}</script>

<?= View::partial('sidebar', $shared) ?>

<div class="main">
  <?= View::partial('topbar', $shared) ?>

  <main class="page" id="main" tabindex="-1">
<?= $content ?>
  </main>
</div>

<?= View::partial('movement-dialog', $shared) ?>
<?= View::partial('scripts', $shared) ?>
</body>
</html>
