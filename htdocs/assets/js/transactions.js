/* ============================================================
   QuickFinance — transactions page
   Filters are a plain GET form (state lives in the URL); this adds
   search-as-you-type, the custom date range toggle, and opening a
   movement from its row.
   ============================================================ */
(function () {
  const page = document.getElementById('txPage');
  if (!page) return;

  /* ---------- Filters ---------- */
  const form = document.getElementById('txFilters');
  if (form) {
    const search = form.elements.namedItem('q');
    let timer = null;
    let last = search.value;
    search.addEventListener('input', () => {
      clearTimeout(timer);
      timer = setTimeout(() => {
        if (search.value.trim() !== last.trim()) { last = search.value; form.requestSubmit(); }
      }, 500);
    });
    // Clearing with the field's own × submits at once.
    search.addEventListener('search', () => { if (search.value === '' && last !== '') form.requestSubmit(); });

    const range = document.getElementById('customRange');
    form.querySelectorAll('[data-period]').forEach(radio => radio.addEventListener('change', () => {
      range.hidden = radio.value !== 'custom' || !radio.checked;
    }));

    // Empty fields make noisy URLs (q=&from=); drop them before submitting.
    form.addEventListener('formdata', e => {
      for (const [key, value] of [...e.formData.entries()]) {
        if (value === '') e.formData.delete(key);
      }
    });
  }

  /* ---------- Saved views ---------- */
  const viewForm = document.getElementById('viewForm');
  document.getElementById('viewSave')?.addEventListener('click', () => {
    clearFieldErrors(viewForm);
    viewForm.elements.namedItem('name').value = '';
    openModal('viewModal');
  });
  viewForm?.addEventListener('submit', async e => {
    e.preventDefault();
    // The server rebuilds the query from these filters; this is only the source.
    const res = await submitJson(viewForm, '/views', { name: viewForm.elements.namedItem('name').value, query: location.search });
    if (res) location.href = res.redirect;
  });
  page.querySelectorAll('[data-view-delete]').forEach(b => b.addEventListener('click', async () => {
    if (!(await confirmDialog(b.dataset.confirm, { confirm: t('delete'), danger: true }))) return;
    try {
      const res = await api(`/views/${b.dataset.viewDelete}/delete`, { method: 'POST', data: {} });
      reloadWithToast(res.message);
    } catch (err) {
      toast(err.message, 'err');
    }
  }));

  /* ---------- Detail panel ---------- */
  const drawer = document.getElementById('txDrawer');
  const body = document.getElementById('txDrawerBody');
  let current = null;

  async function showDetail(id) {
    current = id;
    body.textContent = drawer.dataset.loading;
    openDrawer('txDrawer');
    try {
      const base = ((window.QF && window.QF.baseUrl) || '/').replace(/\/$/, '');
      const res = await fetch(`${base}/transactions/${id}/detail`, {
        headers: { 'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
      });
      if (current !== id) return;   // a newer request took over
      if (!res.ok) { body.textContent = drawer.dataset.gone; return; }
      body.innerHTML = await res.text();   // server-rendered and escaped
      document.getElementById('txDrawerTitle').focus?.();
    } catch (err) {
      body.textContent = t('request_failed');
    }
  }

  document.getElementById('txDrawerEdit').addEventListener('click', () => {
    closeDrawer('txDrawer');
    window.openMovement(current);
  });
  document.getElementById('txDrawerDelete').addEventListener('click', async () => {
    if (!(await confirmDialog(drawer.dataset.confirm, { confirm: t('delete'), danger: true }))) return;
    try {
      const res = await api(`/movements/${current}/delete`, { method: 'POST', data: {} });
      reloadWithToast(res.message);
    } catch (err) {
      toast(err.message, 'err');
    }
  });

  /* ---------- Selection and bulk actions ---------- */
  const bar = document.getElementById('bulkBar');
  const boxes = [...page.querySelectorAll('input[data-select]')];
  const selAll = document.getElementById('selAll');
  const selected = () => boxes.filter(b => b.checked).map(b => Number(b.value));

  function syncSelection() {
    const n = selected().length;
    if (!bar) return;
    bar.hidden = n === 0;
    document.getElementById('bulkCount').textContent = n;
    if (selAll) {
      selAll.checked = n > 0 && n === boxes.length;
      selAll.indeterminate = n > 0 && n < boxes.length;
    }
  }
  boxes.forEach(b => b.addEventListener('change', syncSelection));
  selAll?.addEventListener('change', () => { boxes.forEach(b => { b.checked = selAll.checked; }); syncSelection(); });
  document.getElementById('bulkClear')?.addEventListener('click', () => { boxes.forEach(b => { b.checked = false; }); syncSelection(); });

  async function runBulk(action, extra = {}) {
    try {
      const res = await api('/movements/bulk', { method: 'POST', data: { action, ids: selected(), ...extra } });
      reloadWithToast(res.message);
    } catch (err) {
      toast(err.message, 'err');
    }
  }

  const bulkForm = document.getElementById('bulkForm');
  let pending = null;   // 'category' | 'tag' | 'untag' while the small dialog is open
  function askFor(action, title) {
    pending = action;
    document.getElementById('bulkTitle').textContent = title;
    bulkForm.querySelectorAll('[data-for]').forEach(f => { f.hidden = f.dataset.for !== (action === 'category' ? 'category' : 'tag'); });
    bulkForm.elements.namedItem('tag').value = '';
    openModal('bulkModal');
    bulkForm.elements.namedItem(action === 'category' ? 'category_id' : 'tag').focus();
  }
  bulkForm?.addEventListener('submit', e => {
    e.preventDefault();
    const data = pending === 'category'
      ? { category_id: bulkForm.elements.namedItem('category_id').value }
      : { tag: bulkForm.elements.namedItem('tag').value };
    closeModal('bulkModal');
    runBulk(pending, data);
  });

  bar?.querySelectorAll('[data-bulk]').forEach(btn => btn.addEventListener('click', () => {
    const action = btn.dataset.bulk;
    if (action === 'category' || action === 'tag' || action === 'untag') {
      askFor(action, btn.textContent.trim());
    } else if (action === 'delete') {
      confirmDialog(fillText(bar.dataset.confirm, { count: selected().length }), { confirm: t('delete'), danger: true }).then(yes => { if (yes) runBulk('delete'); });
    } else {
      runBulk(action);
    }
  }));

  /* ---------- Rows ---------- */
  page.querySelectorAll('tr.tx-row').forEach(row => {
    const open = () => showDetail(Number(row.dataset.id));
    row.addEventListener('click', e => {
      // Tag links, checkboxes and the checkbox's own cell do their own thing.
      if (e.target.closest('a, button, input, label') || e.target.closest('td')?.querySelector('input[data-select]')) return;
      open();
    });
    row.addEventListener('keydown', e => {
      if (e.target !== row) return;
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); open(); }
    });
  });
})();
