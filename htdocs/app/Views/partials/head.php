<?php
/** @var string|null $title */
/** @var list<string>|null $styles  extra stylesheets under assets/ */
?>
<!DOCTYPE html>
<html lang="<?= e(t('meta.html_lang')) ?>" data-theme="light">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<title><?= e(isset($title) ? $title . ' — ' . t('app.name') : t('app.name')) ?></title>
<script>
/* Theme before first paint, so dark mode never flashes light. */
(function () {
  var saved = null;
  try { saved = localStorage.getItem('qf-theme'); } catch (e) {}
  var sys = window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
  document.documentElement.setAttribute('data-theme', saved || sys);
})();
</script>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="<?= e(asset('css/app.css')) ?>" rel="stylesheet">
<link href="<?= e(asset('css/shell.css')) ?>" rel="stylesheet">
<?php foreach ($styles ?? [] as $sheet): ?>
<link href="<?= e(asset($sheet)) ?>" rel="stylesheet">
<?php endforeach; ?>
</head>
