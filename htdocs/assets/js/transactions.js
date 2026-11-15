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

  /* ---------- Rows ---------- */
  page.querySelectorAll('tr.tx-row').forEach(row => {
    const open = () => window.openMovement(Number(row.dataset.id));
    row.addEventListener('click', e => {
      if (e.target.closest('a, button, input, label')) return;   // tag links, checkboxes
      open();
    });
    row.addEventListener('keydown', e => {
      if (e.target !== row) return;
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); open(); }
    });
  });
})();
