/* ============================================================
   QuickFinance — CSV import
   Upload a file; on its page, apply the column mapping and the
   names, then import in batches until the server says it is done.
   ============================================================ */
(function () {
  /* ---------- Upload ---------- */
  const upload = document.getElementById('uploadForm');
  if (upload) {
    upload.addEventListener('submit', async e => {
      e.preventDefault();
      const input = upload.elements.namedItem('file');
      const button = upload.querySelector('[type="submit"]');
      clearFieldErrors(upload);
      if (!input.files || !input.files.length) {
        showFieldErrors(upload, { file: t('import_choose_file') });
        return;
      }
      const data = new FormData();
      data.append('file', input.files[0]);
      const label = button.textContent;
      button.disabled = true;
      button.textContent = button.dataset.busy || label;
      try {
        const res = await api('/import', { method: 'POST', data });
        location.assign(res.redirect);
      } catch (err) {
        if (err.status === 422) showFieldErrors(upload, err.errors);
        else toast(err.message, 'err');
        button.disabled = false;
        button.textContent = label;
      }
    });
  }

  const page = document.getElementById('importFile');
  if (!page) return;
  const id = page.dataset.id;
  const S = JSON.parse(page.dataset.strings || '{}');

  /** Goes to the server's answer; the same page is reloaded, keeping the anchor. */
  const follow = target => {
    const u = new URL(target, location.href);
    if (u.pathname + u.search === location.pathname + location.search) {
      history.replaceState(null, '', u.hash || location.pathname + location.search);
      location.reload();
    } else {
      location.assign(u.href);
    }
  };

  const send = async (form, data) => {
    const res = await submitJson(form, `/import/${id}/settings`, data);
    if (res) follow(res.redirect);
  };

  /* ---------- 1. Columns and formats ---------- */
  const columns = document.getElementById('columnsForm');
  columns?.addEventListener('submit', e => {
    e.preventDefault();
    const f = columns.elements;
    send(columns, {
      step: 'columns',
      columns: [...columns.querySelectorAll('[data-column]')].map(s => s.value),
      header: f.namedItem('header').checked,
      date_format: f.namedItem('date_format').value,
      decimal: f.namedItem('decimal').value,
      sign: f.namedItem('sign').value,
      account: f.namedItem('account').value,
    });
  });

  /* ---------- 2. Names ---------- */
  const names = document.getElementById('names');
  names?.addEventListener('submit', e => {
    e.preventDefault();
    const accounts = {};
    const categories = {};
    names.querySelectorAll('[data-account-key]').forEach(s => { accounts[s.dataset.accountKey] = s.value; });
    names.querySelectorAll('[data-category-key]').forEach(s => { categories[s.dataset.categoryKey] = s.value; });
    send(names, { step: 'names', accounts, categories });
  });

  /* ---------- 3. Review ---------- */
  document.querySelectorAll('[data-duplicates]').forEach(b => b.addEventListener('click', async () => {
    try {
      const res = await api(`/import/${id}/settings`, { method: 'POST', data: { step: 'names', duplicates: b.dataset.duplicates } });
      follow(res.redirect);
    } catch (err) {
      toast(err.message, 'err');
    }
  }));

  document.querySelector('[data-discard]')?.addEventListener('click', async () => {
    if (!(await confirmDialog(S.confirmCancel, { confirm: S.discard, danger: true }))) return;
    postAction(`/import/${id}/delete`);
  });

  document.querySelector('[data-undo]')?.addEventListener('click', async () => {
    if (!(await confirmDialog(S.confirmUndo, { confirm: S.undo, danger: true }))) return;
    postAction(`/import/${id}/undo`);
  });

  const start = document.querySelector('[data-start]');
  start?.addEventListener('click', async () => {
    start.disabled = true;
    try {
      await api(`/import/${id}/start`, { method: 'POST', data: {} });
      location.reload();
    } catch (err) {
      toast(err.message, 'err');
      start.disabled = false;
    }
  });

  /* ---------- Running: batches until done ----------
     Each call imports for a few seconds and answers where it stands. */
  if (page.dataset.status === 'running') {
    const meter = page.querySelector('[role="progressbar"]');
    const text = document.getElementById('progressText');
    const show = s => {
      if (meter) {
        meter.setAttribute('aria-valuemax', s.total);
        meter.setAttribute('aria-valuenow', s.done);
        meter.firstElementChild.style.width = (s.total ? (s.done / s.total) * 100 : 0) + '%';
      }
      if (text) text.textContent = fillText(S.progress, { done: s.done, total: s.total });
    };
    let failures = 0;
    const step = async () => {
      try {
        const s = await api(`/import/${id}/run`, { method: 'POST', data: {} });
        failures = 0;
        show(s);
        if (s.status === 'running') setTimeout(step, 50);
        else location.reload();
      } catch (err) {
        // A dropped connection or a busy host: wait and carry on where it stopped.
        if (err.status === 401 || ++failures > 5) { toast(err.message, 'err'); return; }
        setTimeout(step, 2000 * failures);
      }
    };
    step();
  }
})();
