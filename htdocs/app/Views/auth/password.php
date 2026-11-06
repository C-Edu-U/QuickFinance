<?php

use App\Services\PasswordPolicy;

/** @var bool $forced  true while the account still has a temporary password */
/** @var array<string, string> $errors */

$err = static fn (string $field): string => isset($errors[$field])
    ? '<span class="hint hint-error" id="' . e($field) . '-error">' . e($errors[$field]) . '</span>'
    : '';
$invalid = static fn (string $field): string => isset($errors[$field])
    ? ' aria-invalid="true" aria-describedby="' . e($field) . '-error"'
    : '';
?>
<h1><?= e(t($forced ? 'auth.password.heading_forced' : 'auth.password.heading')) ?></h1>
<p class="sub"><?= e(t($forced ? 'auth.password.sub_forced' : 'auth.password.sub')) ?></p>

<form method="post" action="<?= e(url('/account/password')) ?>" novalidate>
  <?= csrf_field() ?>

  <div class="field">
    <label class="lbl" for="current_password"><?= e(t($forced ? 'auth.password.current_forced' : 'auth.password.current')) ?></label>
    <div class="pw">
      <input class="inp" id="current_password" name="current_password" type="password"
             required autocomplete="current-password" autofocus<?= $invalid('current_password') ?>>
      <button class="pw-eye" type="button" onclick="togglePw(this)" aria-label="<?= e(t('js.show_password')) ?>">
        <i class="bi bi-eye"></i>
      </button>
    </div>
    <?= $err('current_password') ?>
  </div>

  <div class="field">
    <label class="lbl" for="password"><?= e(t('auth.password.new')) ?></label>
    <div class="pw">
      <input class="inp" id="password" name="password" type="password"
             required autocomplete="new-password" minlength="<?= PasswordPolicy::MIN_LENGTH ?>"<?= $invalid('password') ?>>
      <button class="pw-eye" type="button" onclick="togglePw(this)" aria-label="<?= e(t('js.show_password')) ?>">
        <i class="bi bi-eye"></i>
      </button>
    </div>
    <?= $err('password') ?: '<span class="hint">' . e(t('auth.password.new_hint', ['min' => PasswordPolicy::MIN_LENGTH])) . '</span>' ?>
  </div>

  <div class="field mb-4">
    <label class="lbl" for="password_confirmation"><?= e(t('auth.password.confirm')) ?></label>
    <input class="inp" id="password_confirmation" name="password_confirmation" type="password"
           required autocomplete="new-password"<?= $invalid('password_confirmation') ?>>
    <?= $err('password_confirmation') ?>
  </div>

  <button class="btn btn-primary btn-lg btn-block" type="submit"><?= e(t('auth.password.submit')) ?></button>
</form>

<div class="auth-foot">
  <?php if ($forced): ?>
    <form method="post" action="<?= e(url('/logout')) ?>" class="d-inline">
      <?= csrf_field() ?>
      <button class="btn btn-quiet btn-sm" type="submit"><?= e(t('shell.sign_out')) ?></button>
    </form>
  <?php else: ?>
    <a href="<?= e(url('/dashboard')) ?>"><?= e(t('auth.password.back')) ?></a>
  <?php endif; ?>
</div>
