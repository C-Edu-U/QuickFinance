/* ============================================================
   QuickFinance — reconcile page
   The figures are rendered by the server; this adds the balance
   check dialog. While the real balance is typed, the dialog shows
   the ledger's balance for that account and day, and the
   difference. Saving reloads the page with stored figures.
   ============================================================ */
(function () {
  const page = document.getElementById('reconPage');
  if (!page) return;

  const S = JSON.parse(page.dataset.strings);
  const today = page.dataset.today;
  const form = document.getElementById('reconForm');
  const F = n => form?.elements.namedItem(n);
  let recorded = null;   // { recorded: '123.45', formatted, decimals, code } for the chosen account and day
  let asked = 0;

  function account() { return F('account_id').selectedOptions[0]; }

  /** Asks the server for the recorded balance of the chosen account and day. */
  async function loadRecorded() {
    const opt = account();
    document.getElementById('rcUnit').textContent = opt ? opt.dataset.code : '';
    F('actual').placeholder = opt ? fmt(0, Number(opt.dataset.decimals)) : '';
    recorded = null;
    showDiff();
    if (!opt || !F('checked_on').value) return;
    const mine = ++asked;
    try {
      const res = await api(`/reconcile/balance?account=${encodeURIComponent(opt.value)}&date=${encodeURIComponent(F('checked_on').value)}`);
      if (mine === asked) { recorded = res; showDiff(); }
    } catch (err) {
      // The date is checked again on save; nothing to show meanwhile.
    }
  }

  /** Recorded balance and the difference with what was typed. */
  function showDiff() {
    const rec = document.getElementById('rcRecorded');
    const diff = document.getElementById('rcDiff');
    rec.textContent = recorded ? `${recorded.formatted} ${recorded.code}` : '—';
    diff.className = 'num fig w-600';
    const typed = normalizeAmount(F('actual').value);
    if (!recorded || !typed) { diff.textContent = '—'; return; }
    const dec = recorded.decimals;
    // Display only: the server computes the stored difference exactly.
    const d = Number((Number(typed) - Number(recorded.recorded)).toFixed(dec));
    if (d === 0) {
      diff.textContent = S.matches;
      diff.classList.add('credit');
    } else {
      diff.textContent = (d > 0 ? '+' : '−') + fmt(Math.abs(d), dec) + ' ' + recorded.code;
      diff.classList.add('flag');
    }
  }

  function openCheck(accountId) {
    clearFieldErrors(form);
    if (accountId) F('account_id').value = String(accountId);
    F('checked_on').value = today;
    F('actual').value = '';
    openModal('reconModal');
    F('actual').focus();
    loadRecorded();
  }

  if (form) {
    F('account_id').addEventListener('change', loadRecorded);
    F('checked_on').addEventListener('change', loadRecorded);
    F('actual').addEventListener('input', showDiff);

    form.addEventListener('submit', async e => {
      e.preventDefault();
      const actual = normalizeAmount(F('actual').value);
      const res = await submitJson(form, '/reconcile', {
        account_id: F('account_id').value,
        checked_on: F('checked_on').value,
        // An unreadable amount is sent as typed, so the server explains the problem.
        actual: actual === null ? F('actual').value : actual,
      });
      if (res) location.href = res.redirect;
    });
  }

  document.querySelectorAll('[data-check]').forEach(b => b.addEventListener('click', () => openCheck(b.dataset.check)));

  document.querySelectorAll('[data-adjust]').forEach(b => b.addEventListener('click', () =>
    postAction(`/reconcile/${b.dataset.adjust}/adjust`, fillText(S.confirmAdjust, { amount: b.dataset.amount, name: b.dataset.name }))));

  document.querySelectorAll('[data-delete]').forEach(b => b.addEventListener('click', () =>
    postAction(`/reconcile/${b.dataset.delete}/delete`, S.confirmDelete)));

  document.querySelectorAll('[data-open]').forEach(b => b.addEventListener('click', () => openMovement(Number(b.dataset.open))));
})();
