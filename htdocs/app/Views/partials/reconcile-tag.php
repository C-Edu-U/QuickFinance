<?php
/**
 * Marker for a currency whose accounts do not match their last balance
 * check; links to the Reconcile page.
 *
 * @var int $count  accounts in that currency with an open difference
 */
if (($count ?? 0) > 0): ?>
<a class="tag tag-flag ms-2" href="<?= e(url('/reconcile')) ?>"
   title="<?= e($count === 1 ? t('reconcile.tag_title_one') : t('reconcile.tag_title', ['count' => $count])) ?>"><?= e(t('reconcile.tag')) ?></a>
<?php endif;
