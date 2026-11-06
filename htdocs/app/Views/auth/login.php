<?php
/** @var string|null $error */
/** @var string|null $notice */
/** @var string $oldEmail */
?>
<h1><?= e(t('auth.login.heading')) ?></h1>
<p class="sub"><?= e(t('auth.login.subheading')) ?></p>

<?php if (!empty($error)): ?>
  <div class="callout callout-debit" role="alert"><?= e($error) ?></div>
<?php elseif (!empty($notice)): ?>
  <div class="callout" role="status"><?= e($notice) ?></div>
<?php endif; ?>

<form method="post" action="<?= e(url('/login')) ?>" novalidate>
  <?= csrf_field() ?>

  <div class="field">
    <label class="lbl" for="email"><?= e(t('auth.login.email')) ?></label>
    <input class="inp" id="email" name="email" type="email" value="<?= e($oldEmail) ?>"
           required autocomplete="username" autocapitalize="off" spellcheck="false"
           <?= $oldEmail === '' ? 'autofocus' : '' ?>>
  </div>

  <div class="field">
    <label class="lbl" for="password"><?= e(t('auth.login.password')) ?></label>
    <div class="pw">
      <input class="inp" id="password" name="password" type="password"
             required autocomplete="current-password" <?= $oldEmail !== '' ? 'autofocus' : '' ?>>
      <button class="pw-eye" type="button" onclick="togglePw(this)" aria-label="<?= e(t('js.show_password')) ?>">
        <i class="bi bi-eye"></i>
      </button>
    </div>
  </div>

  <label class="d-flex align-items-center gap-2 mb-4" style="cursor:pointer">
    <input class="chk" type="checkbox" name="remember" value="1">
    <span class="t-body ink-2"><?= e(t('auth.login.remember')) ?></span>
  </label>

  <button class="btn btn-primary btn-lg btn-block" type="submit"><?= e(t('auth.login.submit')) ?></button>
</form>

<div class="auth-foot"><?= e(t('auth.login.forgot')) ?></div>
