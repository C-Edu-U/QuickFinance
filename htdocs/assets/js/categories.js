/* ============================================================
   QuickFinance — categories page
   The list is rendered by the server; this adds tabs, search,
   group filter and the editor. Saving goes to the server as JSON
   and the page reloads, so the list always shows stored data.
   ============================================================ */
(function () {
  const page = document.getElementById('catPage');
  if (!page) return;

  const S = JSON.parse(page.dataset.strings);
  const PICK = JSON.parse(page.dataset.pickers);
  const form = document.getElementById('catForm');
  // form.name / form.id are the form's own properties, so fields go through elements.
  const F = n => form.elements.namedItem(n);
  const search = document.getElementById('catSearch');
  const fill = (s, map) => Object.entries(map).reduce((out, [k, v]) => out.split(':' + k).join(v), s);

  let kind = document.querySelector('.tab.on')?.dataset.tab || 'expense';
  let editing = null;   // category object, or null for a new one

  /* ---------- Tabs ---------- */
  document.querySelectorAll('.tab[data-tab]').forEach(tab => tab.addEventListener('click', () => {
    kind = tab.dataset.tab;
    document.querySelectorAll('.tab[data-tab]').forEach(t => {
      t.classList.toggle('on', t === tab);
      t.setAttribute('aria-selected', t === tab ? 'true' : 'false');
    });
    document.querySelectorAll('[data-panel]').forEach(p => { p.hidden = p.dataset.panel !== kind; });
    history.replaceState(null, '', '?kind=' + kind);
    filter();
  }));

  /* ---------- Search + group chips ---------- */
  function activePanel() { return document.querySelector(`[data-panel="${kind}"]`); }

  function filter() {
    const panel = activePanel();
    const q = search.value.trim().toLocaleLowerCase();
    const group = panel.querySelector('.chip.on')?.dataset.group || '';
    let shown = 0;
    panel.querySelectorAll('tr[data-row]').forEach(row => {
      const ok = (!q || row.dataset.name.toLocaleLowerCase().includes(q)) && (!group || row.dataset.group === group);
      row.hidden = !ok;
      if (ok) shown++;
    });
    panel.querySelector('tr[data-empty]').hidden = shown > 0;
    const count = panel.querySelector('[data-count]');
    count.textContent = fill(S.count, { shown, total: count.dataset.total });
  }

  search.addEventListener('input', filter);
  document.querySelectorAll('[data-panel] .chip').forEach(chip => chip.addEventListener('click', () => {
    chip.parentElement.querySelectorAll('.chip').forEach(c => c.classList.toggle('on', c === chip));
    filter();
  }));

  /* ---------- Editor ---------- */
  function renderColors() {
    const box = document.getElementById('colorPick');
    box.replaceChildren(...PICK.colors.map(c => {
      const b = document.createElement('button');
      b.type = 'button';
      b.style.background = c;
      b.className = c === F('color').value ? 'on' : '';
      b.setAttribute('role', 'radio');
      b.setAttribute('aria-checked', c === F('color').value ? 'true' : 'false');
      b.setAttribute('aria-label', c);
      b.addEventListener('click', () => { F('color').value = c; renderColors(); preview(); });
      return b;
    }));
  }

  function renderIcons() {
    const q = document.getElementById('iconSearch').value.trim().toLowerCase();
    const icons = PICK.icons.includes(F('icon').value) ? PICK.icons : [F('icon').value, ...PICK.icons];
    const box = document.getElementById('iconPick');
    box.replaceChildren(...icons.filter(i => !q || i.includes(q)).map(icon => {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = icon === F('icon').value ? 'on' : '';
      b.setAttribute('role', 'radio');
      b.setAttribute('aria-checked', icon === F('icon').value ? 'true' : 'false');
      b.setAttribute('aria-label', icon.replace(/^bi-/, '').replace(/-/g, ' '));
      const i = document.createElement('i');
      i.className = 'bi ' + icon;
      b.appendChild(i);
      b.addEventListener('click', () => { F('icon').value = icon; renderIcons(); preview(); });
      return b;
    }));
  }

  function setKind(k) {
    F('kind').value = k;
    document.querySelectorAll('#catKind button').forEach(b => b.classList.toggle('on', b.dataset.kind === k));
  }
  document.querySelectorAll('#catKind button').forEach(b => b.addEventListener('click', () => setKind(b.dataset.kind)));

  function preview() {
    document.getElementById('prevName').textContent = F('name').value.trim() || S.new;
    document.getElementById('prevGroup').textContent = F('group_name').value.trim() || S.noGroup;
    document.getElementById('prevSwatch').style.background = F('color').value;
    document.getElementById('prevIcon').className = 'bi ' + F('icon').value;
  }
  F('name').addEventListener('input', preview);
  F('group_name').addEventListener('input', preview);
  document.getElementById('iconSearch').addEventListener('input', renderIcons);

  function openEditor(category) {
    editing = category;
    clearFieldErrors(form);
    F('id').value = category ? category.id : '';
    F('name').value = category ? category.name : '';
    F('group_name').value = category ? category.group_name : '';
    F('color').value = category ? category.color : PICK.colors[8];
    F('icon').value = category ? category.icon : 'bi-tag-fill';
    document.getElementById('iconSearch').value = '';
    setKind(category ? category.kind : kind);
    // Kind is chosen once, at creation.
    document.getElementById('kindField').hidden = !!category;
    document.getElementById('catArchive').hidden = !category;
    document.getElementById('catModalTitle').textContent = category ? S.edit : S.new;
    renderColors();
    renderIcons();
    preview();
    openModal('catModal');
    F('name').focus();
  }

  document.querySelector('[data-cat-new]').addEventListener('click', () => openEditor(null));
  document.querySelectorAll('tr[data-row]').forEach(row => {
    const category = JSON.parse(row.dataset.category);
    row.addEventListener('click', () => openEditor(category));
  });

  form.addEventListener('submit', async e => {
    e.preventDefault();
    const data = {
      kind: F('kind').value,
      name: F('name').value,
      group_name: F('group_name').value,
      color: F('color').value,
      icon: F('icon').value,
    };
    const res = await submitJson(form, editing ? `/categories/${editing.id}` : '/categories', data);
    if (res) location.href = res.redirect;
  });

  /* ---------- Archive, restore, delete ---------- */
  async function act(path, confirmText) {
    if (confirmText && !confirm(confirmText)) return;
    try {
      const res = await api(path, { method: 'POST', data: {} });
      location.href = res.redirect;
    } catch (err) {
      toast(err.message, 'err');
    }
  }

  document.getElementById('catArchive').addEventListener('click', () =>
    act(`/categories/${editing.id}/archive`, fill(S.confirmArchive, { name: editing.name })));

  document.querySelectorAll('[data-action="restore"]').forEach(b =>
    b.addEventListener('click', () => act(`/categories/${b.dataset.id}/restore`)));

  document.querySelectorAll('[data-action="delete"]').forEach(b =>
    b.addEventListener('click', () => act(`/categories/${b.dataset.id}/delete`, fill(S.confirmDelete, { name: b.dataset.name }))));

  filter();
})();
