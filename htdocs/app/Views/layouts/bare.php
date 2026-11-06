<?php

use App\Core\View;

/** Frame without the app shell: error pages, diagnostics. @var string $content */
$shared = get_defined_vars();
?>
<?= View::partial('head', $shared) ?>
<body>
<main class="page page-narrow">
<?= $content ?>
</main>

<?= View::partial('scripts', $shared) ?>
</body>
</html>
