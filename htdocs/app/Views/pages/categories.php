<?php
/** @var string $kind  tab shown first: expense|income */
/** @var array<string, array{active: list<array<string, mixed>>, archived: list<array<string, mixed>>}> $lists */
/** @var list<string> $groups */
/** @var array{colors: list<string>, icons: list<string>} $pickers */

$json = static fn (mixed $v): string => e(json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
$strings = [
    'new'            => t('categories.new'),
    'edit'           => t('categories.edit'),
    'noGroup'        => t('categories.no_group'),
    'confirmDelete'  => t('categories.confirm_delete'),
    'confirmArchive' => t('categories.confirm_archive'),
    'count'          => t('categories.count'),
];
?>
<div id="catPage" data-strings="<?= $json($strings) ?>" data-pickers="<?= $json($pickers) ?>">

<div class="folio">
  <div>
    <h1><?= e(t('nav.categories')) ?></h1>
    <div class="sub"><?= e(t('categories.sub', ['expense' => count($lists['expense']['active']), 'income' => count($lists['income']['active'])])) ?></div>
  </div>
  <div class="folio-acts">
    <button class="btn btn-primary" type="button" data-cat-new><?= e(t('categories.new')) ?></button>
  </div>
</div>

<div class="tabs mb-4" role="tablist">
  <?php foreach (['expense', 'income'] as $k): ?>
    <button class="tab<?= $k === $kind ? ' on' : '' ?>" type="button" role="tab" data-tab="<?= $k ?>"
            aria-selected="<?= $k === $kind ? 'true' : 'false' ?>" aria-controls="panel-<?= $k ?>">
      <?= e(t('categories.tab_' . $k)) ?> <span class="n"><?= count($lists[$k]['active']) ?></span>
    </button>
  <?php endforeach; ?>
  <div class="ms-auto d-flex align-items-center" style="padding-bottom:var(--s-2)">
    <div class="seek" style="max-width:240px">
      <i class="bi bi-search"></i>
      <input type="search" id="catSearch" placeholder="<?= e(t('categories.search')) ?>"
             autocomplete="off" aria-label="<?= e(t('categories.search')) ?>">
    </div>
  </div>
</div>

<?php foreach (['expense', 'income'] as $k): $rows = $lists[$k]['active']; ?>
  <section id="panel-<?= $k ?>" role="tabpanel" data-panel="<?= $k ?>"<?= $k === $kind ? '' : ' hidden' ?>>
    <?php
    $groupCounts = [];
    foreach ($rows as $c) {
        $g = $c['group_name'] !== '' ? $c['group_name'] : t('categories.no_group');
        $groupCounts[$g] = ($groupCounts[$g] ?? 0) + 1;
    }
    ksort($groupCounts, SORT_NATURAL | SORT_FLAG_CASE);
    ?>
    <div class="d-flex gap-2 flex-wrap mb-4">
      <button class="chip on" type="button" data-group=""><?= e(t('common.all')) ?> <span class="fig ink-3"><?= count($rows) ?></span></button>
      <?php foreach ($groupCounts as $g => $n): ?>
        <button class="chip" type="button" data-group="<?= e($g) ?>"><?= e($g) ?> <span class="fig ink-3"><?= $n ?></span></button>
      <?php endforeach; ?>
    </div>

    <div class="sheet">
      <div class="sheet-hd">
        <div>
          <h2 class="sheet-title"><?= e(t('categories.list')) ?></h2>
          <div class="note" data-count data-total="<?= count($rows) ?>"><?= e(t('categories.count', ['shown' => count($rows), 'total' => count($rows)])) ?></div>
        </div>
      </div>
      <div class="ledger-wrap">
        <table class="ledger">
          <thead>
            <tr>
              <th style="width:1%"></th>
              <th><?= e(t('categories.col_category')) ?></th>
              <th class="d-none d-sm-table-cell"><?= e(t('categories.col_group')) ?></th>
              <th style="width:60px"></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $c): ?>
              <tr style="cursor:pointer" data-row data-name="<?= e($c['name']) ?>"
                  data-group="<?= e($c['group_name'] !== '' ? $c['group_name'] : t('categories.no_group')) ?>"
                  data-category="<?= $json(['id' => (int) $c['id'], 'kind' => $c['kind'], 'name' => $c['name'], 'group_name' => $c['group_name'], 'icon' => $c['icon'], 'color' => $c['color']]) ?>">
                <td style="padding-right:0"><span class="swatch" style="background:<?= e($c['color']) ?>"></span></td>
                <td>
                  <i class="bi <?= e($c['icon']) ?> ink-3 me-2" aria-hidden="true"></i>
                  <span class="w-500"><?= e($c['name']) ?></span>
                </td>
                <td class="d-none d-sm-table-cell ink-2"><?= e($c['group_name'] !== '' ? $c['group_name'] : '—') ?></td>
                <td>
                  <div class="row-act">
                    <button class="btn btn-quiet btn-icon btn-sm" type="button" data-edit aria-label="<?= e(t('common.edit') . ' ' . $c['name']) ?>">
                      <i class="bi bi-pencil"></i>
                    </button>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
            <tr data-empty hidden>
              <td colspan="4"><div class="empty"><h4><?= e(t('common.no_match')) ?></h4><p><?= e(t('common.no_match_hint')) ?></p></div></td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <?php if ($lists[$k]['archived'] !== []): ?>
      <details class="sheet mt-4">
        <summary class="sheet-hd" style="cursor:pointer">
          <div>
            <h2 class="sheet-title"><?= e(t('common.archived')) ?> <span class="fig ink-3"><?= count($lists[$k]['archived']) ?></span></h2>
            <div class="note"><?= e(t('categories.archived_note')) ?></div>
          </div>
        </summary>
        <div class="ledger-wrap">
          <table class="ledger">
            <tbody>
              <?php foreach ($lists[$k]['archived'] as $c): ?>
                <tr>
                  <td style="width:1%;padding-right:0"><span class="swatch" style="background:<?= e($c['color']) ?>"></span></td>
                  <td><i class="bi <?= e($c['icon']) ?> ink-3 me-2" aria-hidden="true"></i><span class="ink-2"><?= e($c['name']) ?></span></td>
                  <td class="num" style="white-space:nowrap">
                    <button class="btn btn-quiet btn-sm" type="button" data-action="restore" data-id="<?= (int) $c['id'] ?>"><?= e(t('common.restore')) ?></button>
                    <button class="btn btn-danger-quiet btn-sm" type="button" data-action="delete" data-id="<?= (int) $c['id'] ?>" data-name="<?= e($c['name']) ?>"><?= e(t('common.delete')) ?></button>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </details>
    <?php endif; ?>
  </section>
<?php endforeach; ?>

<p class="t-fine ink-3 mt-4" style="max-width:68ch;padding-left:var(--s-3);border-left:1px solid var(--rule);line-height:1.6">
  <?= e(t('categories.advice')) ?>
</p>

</div>

<!-- Editor -->
<div class="veil" id="catModal" role="dialog" aria-modal="true" aria-labelledby="catModalTitle">
  <form class="dlg" id="catForm" novalidate onclick="event.stopPropagation()">
    <div class="dlg-hd">
      <div>
        <h2 id="catModalTitle" class="sheet-title"><?= e(t('categories.new')) ?></h2>
        <div class="sub"><?= e(t('categories.editor_sub')) ?></div>
      </div>
      <button class="btn btn-quiet btn-icon" type="button" onclick="closeModal('catModal')" aria-label="<?= e(t('common.close')) ?>">
        <i class="bi bi-x-lg"></i>
      </button>
    </div>

    <div class="dlg-bd">
      <input type="hidden" name="id">

      <div class="callout" style="margin-bottom:var(--s-5)">
        <div class="colhead mb-2"><?= e(t('categories.preview')) ?></div>
        <div class="d-flex align-items-center gap-3">
          <span class="swatch" id="prevSwatch"></span>
          <i class="bi" id="prevIcon" style="color:var(--ink-2)" aria-hidden="true"></i>
          <span class="w-500" id="prevName"></span>
          <span class="t-fine ink-3 ms-auto" id="prevGroup"></span>
        </div>
      </div>

      <div class="field" data-field="kind" id="kindField">
        <span class="lbl"><?= e(t('categories.kind')) ?> <span class="req">*</span></span>
        <div class="seg seg-block" id="catKind">
          <button type="button" data-kind="expense"><?= e(t('categories.tab_expense')) ?></button>
          <button type="button" data-kind="income"><?= e(t('categories.tab_income')) ?></button>
        </div>
        <input type="hidden" name="kind">
      </div>

      <div class="field">
        <label class="lbl" for="catName"><?= e(t('categories.name')) ?> <span class="req">*</span></label>
        <input class="inp" id="catName" name="name" type="text" maxlength="40" autocomplete="off" required>
      </div>

      <div class="field">
        <label class="lbl" for="catGroup"><?= e(t('categories.group')) ?> <span class="opt"><?= e(t('common.optional')) ?></span></label>
        <input class="inp" id="catGroup" name="group_name" type="text" maxlength="40" autocomplete="off" list="catGroups">
        <datalist id="catGroups">
          <?php foreach ($groups as $g): ?><option value="<?= e($g) ?>"><?php endforeach; ?>
        </datalist>
        <span class="hint"><?= e(t('categories.group_hint')) ?></span>
      </div>

      <div class="field" data-field="color">
        <span class="lbl"><?= e(t('categories.color')) ?></span>
        <div class="cpick" id="colorPick" role="radiogroup" aria-label="<?= e(t('categories.color')) ?>"></div>
        <input type="hidden" name="color">
      </div>

      <div class="field" data-field="icon">
        <span class="lbl"><?= e(t('categories.icon')) ?></span>
        <div class="with-icon mb-2">
          <i class="bi bi-search"></i>
          <input class="inp" id="iconSearch" type="search" placeholder="<?= e(t('categories.icon_search')) ?>"
                 autocomplete="off" aria-label="<?= e(t('categories.icon_search')) ?>">
        </div>
        <div class="ipick" id="iconPick" role="radiogroup" aria-label="<?= e(t('categories.icon')) ?>"></div>
        <input type="hidden" name="icon">
      </div>
    </div>

    <div class="dlg-ft">
      <button class="btn btn-danger-quiet start" type="button" id="catArchive" hidden><?= e(t('common.archive')) ?></button>
      <button class="btn btn-quiet" type="button" onclick="closeModal('catModal')"><?= e(t('common.cancel')) ?></button>
      <button class="btn btn-primary" type="submit"><?= e(t('common.save')) ?></button>
    </div>
  </form>
</div>
