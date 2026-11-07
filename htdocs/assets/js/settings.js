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

  /* ---------- Profile ---------- */
  const profile = document.getElementById('profileForm');
  profile.addEventListener('submit', e => {
    e.preventDefault();
    const f = profile.elements;
    save(profile, '/settings/profile', { name: f.namedItem('name').value, timezone: f.namedItem('timezone').value });
  });

  /* ---------- Currencies ----------
     The base currency is always on, and so is any currency an account
     uses: those switches are locked. */
  const currencies = document.getElementById('currencyForm');
  const base = document.getElementById('sBase');
  const boxes = [...currencies.querySelectorAll('input[name="currencies[]"]')];

  base.addEventListener('change', () => {
    boxes.forEach(box => {
      const isBase = box.value === base.value;
      if (isBase) box.checked = true;
      box.disabled = isBase || box.hasAttribute('data-locked');
      box.closest('tr').querySelector('[data-base-tag]').hidden = !isBase;
    });
  });

  currencies.addEventListener('submit', e => {
    e.preventDefault();
    // Disabled switches are not submitted by a form, so collect them by hand.
    save(currencies, '/settings/currencies', {
      base_currency: base.value,
      currencies: boxes.filter(b => b.checked).map(b => b.value),
    });
  });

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
