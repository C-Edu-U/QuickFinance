<?php
/** @var string|null $title */
/** @var list<string>|null $styles  extra stylesheets under assets/ */
/** @var array{theme?: string}|null $user  signed-in user (shared by the auth middleware) */

// A signed-in user's saved theme wins; guests (login page) use this device's choice.
$serverTheme = isset($user['theme']) && in_array($user['theme'], ['system', 'light', 'dark'], true) ? $user['theme'] : null;
?>
<!DOCTYPE html>
<html lang="<?= e(t('meta.html_lang')) ?>" data-theme="light">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#faf9f6">
<link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
<title><?= e(isset($title) ? $title . ' — ' . t('app.name') : t('app.name')) ?></title>
<script>
/* Theme before first paint, so dark mode never flashes light. */
(function () {
  var server = <?= json_encode($serverTheme) ?>;
  var saved = null;
  try { saved = localStorage.getItem('qf-theme'); } catch (e) {}
  var sys = window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
  var theme = server === 'light' || server === 'dark' ? server : server === 'system' ? sys : (saved || sys);
  document.documentElement.setAttribute('data-theme', theme);
  // The browser's own bars take the paper colour of the theme.
  var bar = document.querySelector('meta[name="theme-color"]');
  if (bar) bar.content = theme === 'dark' ? '#14161a' : '#faf9f6';
  // Keep this device in step, so the login page matches after sign-out.
  try {
    if (server === 'system') localStorage.removeItem('qf-theme');
    else if (server) localStorage.setItem('qf-theme', server);
  } catch (e) {}
})();
</script>
<?php // Bootstrap and its icons are served from here: no third party sees page views, and the app works offline. ?>
<link href="<?= e(asset('vendor/bootstrap/bootstrap.min.css')) ?>" rel="stylesheet">
<link href="<?= e(asset('vendor/bootstrap-icons/bootstrap-icons.min.css')) ?>" rel="stylesheet">
<link href="<?= e(asset('css/app.css')) ?>" rel="stylesheet">
<link href="<?= e(asset('css/shell.css')) ?>" rel="stylesheet">
<?php foreach ($styles ?? [] as $sheet): ?>
<link href="<?= e(asset($sheet)) ?>" rel="stylesheet">
<?php endforeach; ?>
</head>
