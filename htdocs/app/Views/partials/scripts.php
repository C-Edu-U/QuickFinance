<?php

use App\Core\Lang;
use App\Core\Session;

/** @var list<string>|null $scripts  extra scripts under assets/ */

$qf = [
    'locale'       => Lang::locale(),
    // The user's chosen number format (Preferences); guests get the default.
    'numberLocale' => App\Support\Format::jsLocale(),
    'baseUrl'      => url(''),
    'signedIn'     => isset($user),
    'i18n'         => Lang::group('js'),
];
$flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

// One-time confirmation set before a redirect, e.g. "Password saved."
$toast = Session::pullFlash('toast');
?>
<script>window.QF = <?= json_encode($qf, $flags) ?>;</script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<?php foreach ($scripts ?? [] as $script): ?>
<script src="<?= e(asset($script)) ?>"></script>
<?php endforeach; ?>
<?php if (is_string($toast) && $toast !== ''): ?>
<script>toast(<?= json_encode($toast, $flags) ?>);</script>
<?php endif; ?>
