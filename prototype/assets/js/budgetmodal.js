/* ============================================================
   QuickFinance — budget entry
   Sets or edits a monthly limit on one expense category.
   ============================================================ */

const BGM = { editing: null };

function bgmCatOptions(selected) {
  const groups = {};
  CATS_EXPENSE.forEach(c => { (groups[c.group] ||= []).push(c); });
  return Object.entries(groups).map(([g, items]) => `
    <optgroup label="${g}">
      ${items.map(c =>
        `<option value="${c.id}"${c.id === selected ? ' selected' : ''}>${c.name}</option>`).join('')}
    </optgroup>`).join('');
}

function renderBudgetModal() {
  return `
<div class="veil" id="bgtModal" role="dialog" aria-modal="true" aria-labelledby="bgmTitle">
  <div class="dlg" onclick="event.stopPropagation()">

    <div class="dlg-hd">
      <div>
        <h2 id="bgmTitle" class="sheet-title">New budget</h2>
        <div class="sub">A monthly limit on an expense category</div>
      </div>
      <button class="btn btn-quiet btn-icon" onclick="closeModal('bgtModal')" aria-label="Close">
        <i class="bi bi-x-lg"></i>
      </button>
    </div>

    <div class="dlg-bd">

      <div class="field">
        <label class="lbl" for="bgmCat">Category <span class="req">*</span></label>
        <select class="sel" id="bgmCat" onchange="bgmPreview()">
          <option value="">Choose a category</option>
          ${bgmCatOptions()}
        </select>
        <span class="hint" id="bgmCatHint">
          Only expense categories can have a budget.
        </span>
      </div>

      <div class="field">
        <label class="lbl" for="bgmLimit">Monthly limit <span class="req">*</span></label>
        <div class="joint">
          <input class="inp inp-amount" id="bgmLimit" type="text" inputmode="decimal"
                 placeholder="0.00" autocomplete="off" oninput="bgmPreview()">
          <span class="unit">USD</span>
        </div>
        <span class="hint">In your reporting currency. Spending in other currencies is converted.</span>
      </div>

      <div class="field">
        <label class="lbl" for="bgmPeriod">Period</label>
        <div class="seg seg-block" id="bgmPeriod">
          <button type="button" class="on">Monthly</button>
          <button type="button">Weekly</button>
          <button type="button">Yearly</button>
        </div>
      </div>

      <!-- Live read of how this limit compares to actual history -->
      <div id="bgmRead" style="border:1px solid var(--rule);border-radius:var(--r-2);
           background:var(--paper-2);padding:var(--s-3) var(--s-4);margin-bottom:var(--s-4)">
        <div class="colhead" style="margin-bottom:var(--s-3)">Against your history</div>
        <table class="ledger" style="margin:0">
          <tbody>
            <tr>
              <td class="t-fine ink-3" style="padding-left:0">Spent this month</td>
              <td class="num fig" style="padding-right:0" id="bgmSpent">—</td>
            </tr>
            <tr>
              <td class="t-fine ink-3" style="padding-left:0">6-month average</td>
              <td class="num fig" style="padding-right:0" id="bgmAvg">—</td>
            </tr>
            <tr>
              <td class="t-fine ink-3" style="padding-left:0">With this limit</td>
              <td class="num fig w-600" style="padding-right:0" id="bgmVerdict">—</td>
            </tr>
          </tbody>
        </table>
      </div>

      <label class="d-flex align-items-center gap-3 mb-3" style="cursor:pointer">
        <span class="switch"><input type="checkbox" id="bgmWarn" checked><span class="tr"></span></span>
        <span class="t-body">Tell me at 85 % and when it is exceeded</span>
      </label>

      <label class="d-flex align-items-center gap-3" style="cursor:pointer">
        <span class="switch"><input type="checkbox" id="bgmRoll"><span class="tr"></span></span>
        <span class="t-body">Carry what is left into next month</span>
      </label>
    </div>

    <div class="dlg-ft">
      <button class="btn btn-danger-quiet start" id="bgmDelete" hidden
              onclick="bgmDelete()">Delete</button>
      <button class="btn btn-quiet" onclick="closeModal('bgtModal')">Cancel</button>
      <button class="btn btn-primary" onclick="bgmSave()">Save</button>
    </div>
  </div>
</div>`;
}

/* Demo history so the comparison panel has something true to say. */
const BGM_HISTORY = {
  e33: { spent: 38.38, avg: 92.40 }, e30: { spent: 59.04, avg: 84.60 },
  e34: { spent: 240.00, avg: 120.00 }, e22: { spent: 49.00, avg: 64.30 },
  e07: { spent: 1.85, avg: 8.20 },
};

function bgmPreview() {
  const id = document.getElementById('bgmCat').value;
  const limit = parseNum(document.getElementById('bgmLimit').value);
  const existing = BUDGETS.find(b => b.cat === id);
  const hist = BGM_HISTORY[id] || (existing ? { spent: existing.spent, avg: existing.spent } : null);

  const spentEl = document.getElementById('bgmSpent');
  const avgEl = document.getElementById('bgmAvg');
  const verdictEl = document.getElementById('bgmVerdict');

  if (!hist) {
    spentEl.textContent = '—';
    avgEl.textContent = '—';
    verdictEl.textContent = '—';
    verdictEl.className = 'num fig w-600';
    return;
  }

  spentEl.textContent = fmt(hist.spent, 2);
  avgEl.textContent = fmt(hist.avg, 2);

  if (!limit) {
    verdictEl.textContent = '—';
    verdictEl.className = 'num fig w-600';
    return;
  }

  const diff = limit - hist.avg;
  const tight = diff < 0;
  verdictEl.textContent = tight
    ? `${fmt(Math.abs(diff), 2)} below your average`
    : `${fmt(diff, 2)} of headroom`;
  verdictEl.className = 'num fig w-600 ' + (tight ? 'flag' : 'credit');

  // Warn about an existing budget on the same category.
  const hint = document.getElementById('bgmCatHint');
  if (existing && BGM.editing !== id) {
    hint.innerHTML = `It already has a budget of <span class="fig">${fmt(existing.limit, 0)}</span>. Save lo reemplaza.`;
  } else {
    hint.textContent = 'Only expense categories can have a budget.';
  }
}

function openBudgetEditor(catId, suggested) {
  const existing = catId ? BUDGETS.find(b => b.cat === catId) : null;
  BGM.editing = existing ? catId : null;

  document.getElementById('bgmTitle').textContent =
    existing ? 'Edit budget' : 'New budget';
  document.getElementById('bgmCat').value = catId || '';
  document.getElementById('bgmLimit').value =
    existing ? fmt(existing.limit, 2) : (suggested ? fmt(suggested, 2) : '');
  document.getElementById('bgmDelete').hidden = !existing;

  bgmPreview();
  openModal('bgtModal');
}

function bgmSave() {
  const id = document.getElementById('bgmCat').value;
  const limit = parseNum(document.getElementById('bgmLimit').value);

  if (!id) { toast('Choose a category', 'err'); return; }
  if (!limit) { toast('Enter a limit above zero', 'err'); return; }

  const cat = catById(id);
  const existing = BUDGETS.find(b => b.cat === id);

  if (existing) {
    existing.limit = limit;
  } else {
    BUDGETS.push({ cat: id, limit, spent: BGM_HISTORY[id]?.spent || 0 });
  }

  toast(`Budget for ${cat.name}: ${fmt(limit, 2)} a month`);
  closeModal('bgtModal');
  if (typeof refreshBudgets === 'function') refreshBudgets();
}

function bgmDelete() {
  const id = document.getElementById('bgmCat').value;
  const i = BUDGETS.findIndex(b => b.cat === id);
  if (i >= 0) {
    const name = catById(id).name;
    BUDGETS.splice(i, 1);
    toast(`Budget for ${name} deleted`, 'err');
  }
  closeModal('bgtModal');
  if (typeof refreshBudgets === 'function') refreshBudgets();
}

function mountBudgetModal() {
  document.body.insertAdjacentHTML('beforeend', renderBudgetModal());
}
