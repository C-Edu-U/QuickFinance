<?php

use App\Core\View;

/** Signed-in app frame: sidebar, topbar, page. @var string $content */
$shared = get_defined_vars();
?>
<?= View::partial('head', $shared) ?>
<body>
<script>try { if (localStorage.getItem('qf-rail') === '1') document.body.classList.add('rail'); } catch (e) {}</script>

<?= View::partial('sidebar', $shared) ?>

<div class="main">
  <?= View::partial('topbar', $shared) ?>

  <main class="page">
<?= $content ?>
  </main>
</div>

<?= View::partial('scripts', $shared) ?>
</body>
</html>
