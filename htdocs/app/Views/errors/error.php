<?php
/** @var int $code  picks the message */
/** @var int|null $status  HTTP status sent, shown on the page (differs from $code only for 419) */
/** @var Throwable|null $exception  only passed when debug is on */
$known = in_array($code, [404, 405, 419, 500], true) ? $code : 500;
?>
<div class="sheet settle error-sheet">
  <div class="empty">
    <div class="fig t-fine ink-3 mb-2"><?= e((string) ($status ?? $code)) ?></div>
    <h4><?= e(t("errors.{$known}.title")) ?></h4>
    <p><?= e(t("errors.{$known}.message")) ?></p>
    <a class="btn btn-outline mt-4" href="<?= e(url('/')) ?>"><?= e(t('errors.back')) ?></a>
  </div>
</div>

<?php if (!empty($exception)): ?>
  <div class="sheet mt-4">
    <div class="sheet-bd"><pre class="diag-pre"><?= e((string) $exception) ?></pre></div>
  </div>
<?php endif; ?>
