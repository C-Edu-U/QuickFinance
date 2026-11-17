/* ============================================================
   QuickFinance — preferences page
   Three forms, each saved on its own as JSON; the theme swatches
   apply and save at once.
   ============================================================ */
(function () {
  const page = document.getElementById('setPage');
  if (!page) return;

  /* ---------- Tabs ---------- */
  document.querySelectorAll('.tab[data-tab]').forEach(tab => tab.addEventListener('click', () => {
    document.querySelectorAll('.tab[data-tab]').forEach(t => {
      t.classList.toggle('on', t === tab);
      t.setAttribute('aria-selected', t === tab ? 'true' : 'false');
    });
    document.querySelectorAll('[data-panel]').forEach(p => { p.hidden = p.dataset.panel !== tab.dataset.tab; });
    history.replaceState(null, '', '?tab=' + tab.dataset.tab);
  }));

  const save = async (form, path, data) => {
    const res = await submitJson(form, path, data);
    if (res) location.href = res.redirect;
  };

  /* ---------- Danger zone ----------
     One dialog for both actions; the password is asked again. */
  const danger = document.getElementById('dangerForm');
  let dangerPath = '';
  document.querySelectorAll('[data-danger]').forEach(b => b.addEventListener('click', () => {
    dangerPath = b.dataset.danger === 'account' ? '/settings/data/account/delete' : '/settings/data/movements/delete';
    document.getElementById('dangerTitle').textContent = b.dataset.title;
    document.getElementById('dangerText').textContent = b.dataset.text;
    document.getElementById('dangerGo').textContent = b.dataset.button;
    danger.reset();
    clearFieldErrors(danger);
    openModal('dangerModal');
  }));
  danger?.addEventListener('submit', e => {
    e.preventDefault();
    save(danger, dangerPath, { password: danger.elements.namedItem('password').value });
  });

  /* ---------- Profile ---------- */
  const profile = document.getElementById('profileForm');
  profile.addEventListener('submit', e => {
    e.preventDefault();
    const f = profile.elements;
    save(profile, '/settings/profile', { name: f.namedItem('name').value, timezone: f.namedItem('timezone').value });
  });

  /* ---------- Currencies ----------
     Base currency, add any catalog currency, remove one (the server refuses
     the base and currencies an account uses). */
  const baseForm = document.getElementById('baseForm');
  baseForm.addEventListener('submit', e => {
    e.preventDefault();
    save(baseForm, '/settings/currencies/base', { base_currency: baseForm.elements.namedItem('base_currency').value });
  });

  const addForm = document.getElementById('addCurrencyForm');
  addForm.addEventListener('submit', e => {
    e.preventDefault();
    save(addForm, '/settings/currencies/add', {
      code: addForm.elements.namedItem('code').value,
      intraday: addForm.elements.namedItem('intraday').checked,
    });
  });

  // Refresh during the day: saved at once, no reload.
  document.querySelectorAll('[data-intraday]').forEach(box => box.addEventListener('change', async () => {
    try {
      const res = await api('/settings/currencies/intraday', { method: 'POST', data: { code: box.dataset.intraday, on: box.checked } });
      toast(res.message);
    } catch (err) {
      box.checked = !box.checked;
      toast(err.message, 'err');
    }
  }));

  document.querySelectorAll('[data-remove-currency]').forEach(b => b.addEventListener('click', async () => {
    try {
      const res = await api('/settings/currencies/remove', { method: 'POST', data: { code: b.dataset.removeCurrency } });
      location.href = res.redirect;
    } catch (err) {
      toast(err.message, 'err');
    }
  }));

  /* ---------- Appearance ---------- */
  const appearance = document.getElementById('appearanceForm');
  const week = appearance.elements.namedItem('week_start');
  document.querySelectorAll('#weekSeg button').forEach(b => b.addEventListener('click', () => { week.value = b.dataset.week; }));

  appearance.addEventListener('submit', e => {
    e.preventDefault();
    const f = appearance.elements;
    save(appearance, '/settings/appearance', {
      number_format: f.namedItem('number_format').value,
      date_format: f.namedItem('date_format').value,
      week_start: week.value,
    });
  });

  document.querySelectorAll('[data-theme-choice]').forEach(b => b.addEventListener('click', () => {
    document.querySelectorAll('[data-theme-choice]').forEach(o => {
      o.classList.toggle('on', o === b);
      o.setAttribute('aria-checked', o === b ? 'true' : 'false');
    });
    setTheme(b.dataset.themeChoice);
  }));
})();
