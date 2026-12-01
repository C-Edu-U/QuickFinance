/* ============================================================
   QuickFinance — budgets page
   The figures are rendered by the server; this adds the editor.
   While a limit is typed, it is compared with what the category
   spent this month and on average. Saving goes to the server as
   JSON and the page reloads, so it always shows stored data.
   ============================================================ */
(function () {
  const page = document.getElementById('budgetPage');
  if (!page) return;

  const S = JSON.parse(page.dataset.strings);
  const HISTORY = JSON.parse(page.dataset.history);
  const EXISTING = JSON.parse(page.dataset.existing);
  const month = page.dataset.month;
  const dec = Number(page.dataset.decimals);
  const hasHistory = Number(page.dataset.historyMonths) > 0;
  const form = document.getElementById('budgetForm');
  const F = n => form.elements.namedItem(n);
  let editing = null;   // budget being edited, or null for a new one

  const money = v => (v === null || v === undefined ? '—' : fmt(v, dec));

  /** The history panel and the hint, for the category and limit in the form. */
  function preview() {
    const id = editing ? String(editing.category_id) : F('category_id').value;
    const h = HISTORY[id] || { spent: 0, average: hasHistory ? 0 : null };
    const spentEl = document.getElementById('bgSpent');
    const avgEl = document.getElementById('bgAvg');
    const verdict = document.getElementById('bgVerdict');
    spentEl.textContent = id ? money(h.spent) : '—';
    avgEl.textContent = id ? money(h.average) : '—';

    const typed = normalizeAmount(F('amount').value);
    verdict.className = 'num fig w-600';
    if (!id || !typed || h.average === null) {
      verdict.textContent = '—';
    } else {
      const diff = Number(typed) - h.average;
      verdict.textContent = fillText(diff < 0 ? S.tight : S.room, { amount: fmt(Math.abs(diff), dec) });
      verdict.classList.add(diff < 0 ? 'flag' : 'credit');
    }

    const hint = document.getElementById('bgCatHint');
    hint.textContent = !editing && EXISTING[id] ? fillText(S.replaces, { amount: EXISTING[id] }) : S.categoryHint;
  }
  F('category_id').addEventListener('change', preview);
  F('amount').addEventListener('input', preview);

  function openEditor(budget, categoryId, suggested) {
    editing = budget;
    clearFieldErrors(form);
    F('category_id').value = budget ? String(budget.category_id) : (categoryId || '');
    F('amount').value = budget ? budget.amount : (suggested || '');
    F('rollover').checked = budget ? budget.rollover : false;
    document.getElementById('bgCatField').hidden = !!budget;
    document.getElementById('bgCatFixed').hidden = !budget;
    document.getElementById('bgCatName').textContent = budget ? budget.name : '';
    document.getElementById('budgetDelete').hidden = !budget;
    document.getElementById('budgetModalTitle').textContent = budget ? S.edit : S.new;
    preview();
    openModal('budgetModal');
    (budget || categoryId ? F('amount') : F('category_id')).focus();
  }

  document.querySelectorAll('[data-budget-new]').forEach(b => b.addEventListener('click', () => openEditor(null)));
  document.querySelectorAll('[data-budget-set]').forEach(b =>
    b.addEventListener('click', () => openEditor(null, b.dataset.budgetSet, b.dataset.suggest)));
  document.querySelectorAll('tr[data-budget]').forEach(row => {
    const budget = JSON.parse(row.dataset.budget);
    row.addEventListener('click', () => openEditor(budget));
    row.addEventListener('keydown', e => {
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); openEditor(budget); }
    });
  });

  form.addEventListener('submit', async e => {
    e.preventDefault();
    const amount = normalizeAmount(F('amount').value);
    const data = {
      // An unreadable amount is sent as typed, so the server explains the problem.
      amount: amount === null ? F('amount').value : amount,
      rollover: F('rollover').checked,
      month,
    };
    if (!editing) data.category_id = F('category_id').value;
    const res = await submitJson(form, editing ? `/budgets/${editing.id}` : '/budgets', data);
    if (res) location.href = res.redirect;
  });

  document.getElementById('budgetDelete').addEventListener('click', async () => {
    if (!(await confirmDialog(fillText(S.confirmDelete, { name: editing.name }), { confirm: t('delete'), danger: true }))) return;
    try {
      const res = await api(`/budgets/${editing.id}/delete`, { method: 'POST', data: { month } });
      location.href = res.redirect;
    } catch (err) {
      toast(err.message, 'err');
    }
  });
})();
