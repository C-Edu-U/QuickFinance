/* ============================================================
   QuickFinance — movement dialog
   One form, five types. Expense and income use one account and a
   category; transfer, conversion and crypto use two accounts and two
   amounts. Options are fetched the first time the dialog opens.
   Amounts go to the server as exact strings (normalizeAmount).
   ============================================================ */
(function () {
  const veil = document.getElementById('txModal');
  if (!veil) return;

  const form = document.getElementById('txmForm');
  const F = n => form.elements.namedItem(n);
  const $ = id => document.getElementById(id);
  const S = JSON.parse(veil.dataset.strings);
  const ROLES = JSON.parse(veil.dataset.adjustments);
  const PAIRED = JSON.parse(veil.dataset.paired);
  const LAST = 'qf-last-movement';

  let options = null;     // { today, accounts, categories, cards, tags }
  let editing = null;     // the movement being edited, or null
  let refs = { accounts: [], category: null, card: null };   // archived things an edited movement still uses
  let savedSinceOpen = false;

  const isPaired = () => PAIRED.includes(F('type').value);

  /* ---------- Option lists ---------- */
  function allAccounts() {
    const list = [...options.accounts];
    refs.accounts.forEach(a => { if (!list.some(x => x.id === a.id)) list.push(a); });
    return list;
  }
  const accountById = id => allAccounts().find(a => a.id === Number(id));

  function fillAccounts(select, selected) {
    select.replaceChildren(...allAccounts().map(a => new Option(`${a.name} · ${a.currency_code}`, a.id)));
    if (selected && accountById(selected)) select.value = String(selected);
  }

  function fillCategories(kind, selected) {
    const list = [...options.categories[kind]];
    if (refs.category && refs.category.kind === kind && !list.some(c => c.id === refs.category.id)) list.push(refs.category);
    const select = F('category_id');
    const groups = {};
    list.forEach(c => { (groups[c.group || ''] ||= []).push(c); });
    const nodes = [new Option(S.chooseCategory, '')];
    Object.keys(groups).sort((a, b) => a.localeCompare(b)).forEach(g => {
      const og = document.createElement('optgroup');
      og.label = g || '—';
      groups[g].forEach(c => og.appendChild(new Option(c.name, c.id)));
      nodes.push(og);
    });
    select.replaceChildren(...nodes);
    select.value = selected && list.some(c => c.id === Number(selected)) ? String(selected) : '';
  }

  function fillCards(selected) {
    const accountId = Number(F('account_id').value);
    const cards = options.cards.filter(k => k.account_id === accountId);
    if (refs.card && refs.card.account_id === accountId && !cards.some(k => k.id === refs.card.id)) cards.push(refs.card);
    F('card_id').replaceChildren(new Option(S.noCard, ''), ...cards.map(k => new Option(k.last4 ? `${k.name} ···${k.last4}` : k.name, k.id)));
    F('card_id').value = selected && cards.some(k => k.id === Number(selected)) ? String(selected) : '';
  }

  function renderRoles(type) {
    const box = $('txmRoles');
    if (F('adjustment').value && !ROLES.some(r => r.id === F('adjustment').value && (r.direction === null || r.direction === type))) {
      F('adjustment').value = '';
    }
    box.replaceChildren(...ROLES.filter(r => r.direction === null || r.direction === type).map(r => {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'chip' + (F('adjustment').value === r.id ? ' on' : '');
      b.textContent = r.label;
      b.title = r.hint;
      b.setAttribute('aria-pressed', F('adjustment').value === r.id ? 'true' : 'false');
      b.addEventListener('click', () => {
        F('adjustment').value = F('adjustment').value === r.id ? '' : r.id;
        renderRoles(F('type').value);
      });
      return b;
    }));
  }

  /* ---------- Type and units ---------- */
  function setType(type) {
    F('type').value = type;
    document.querySelectorAll('#txmTypes button').forEach(b => {
      b.classList.toggle('on', b.dataset.type === type);
      b.setAttribute('aria-checked', b.dataset.type === type ? 'true' : 'false');
    });
    const paired = PAIRED.includes(type);
    $('txmSingle').hidden = paired;
    $('txmPaired').hidden = !paired;
    form.querySelectorAll('[data-single]').forEach(el => { el.hidden = paired; });
    $('txmPairNote').hidden = !paired;
    if (paired) $('txmPairNote').textContent = S.notes[type];

    const transfer = type === 'transfer';
    $('txmToAmountWrap').hidden = transfer;
    $('txmSameAmount').hidden = !transfer;
    $('txmRateRow').hidden = transfer;

    if (!paired) {
      fillCategories(type, F('category_id').value);
      renderRoles(type);
    }
    const label = S.types[type];
    $('txmTitle').textContent = fillText(editing ? S.titleEdit : S.titleNew, { type: label.toLowerCase() });
    syncUnits();
  }

  function unit(el, account) {
    el.textContent = account ? account.currency_code : '';
    return account ? account.decimals : 2;
  }

  function syncUnits() {
    const single = accountById(F('account_id').value);
    F('amount').placeholder = fmt(0, unit($('txmUnit'), single));
    const from = accountById(F('from_account_id').value);
    const to = accountById(F('to_account_id').value);
    const fromDec = unit($('txmFromUnit'), from);
    F('out_amount').placeholder = fmt(0, fromDec);
    F('to_amount').placeholder = fmt(0, unit($('txmToUnit'), to));
    unit($('txmFeeUnit'), from);
    F('fee').placeholder = fmt(0, fromDec);
    syncRate();
  }

  /** Display only, so floats are fine here: the stored amounts stay exact. */
  function syncRate() {
    const from = accountById(F('from_account_id').value);
    const to = accountById(F('to_account_id').value);
    const out = Number(normalizeAmount(F('out_amount').value));
    const inn = Number(normalizeAmount(F('to_amount').value));
    if (!from || !to || !(out > 0) || !(inn > 0)) { $('txmRate').textContent = '—'; return; }
    const rate = inn / out;
    const dec = rate >= 100 ? 0 : rate >= 1 ? 4 : 8;
    $('txmRate').textContent = `1 ${from.currency_code} = ${fmt(rate, dec)} ${to.currency_code}`;
  }

  document.querySelectorAll('#txmTypes button').forEach(b => b.addEventListener('click', () => setType(b.dataset.type)));
  F('account_id').addEventListener('change', () => { fillCards(F('card_id').value); syncUnits(); });
  ['from_account_id', 'to_account_id'].forEach(n => F(n).addEventListener('change', syncUnits));
  ['out_amount', 'to_amount'].forEach(n => F(n).addEventListener('input', syncRate));

  /* ---------- Open ---------- */
  function lastUsed() {
    try { return JSON.parse(store.get(LAST) || '{}'); } catch (e) { return {}; }
  }

  function clearAmounts() {
    ['amount', 'out_amount', 'to_amount', 'fee', 'description', 'merchant', 'note', 'tags'].forEach(n => { F(n).value = ''; });
    F('adjustment').value = '';
  }

  /** open() for a new movement, open(id) to edit; preset.type picks the type of a new one. */
  async function open(id, preset = {}) {
    try {
      if (!options) options = await api('/movements/options');
      editing = id ? await api(`/movements/${id}`) : null;
    } catch (err) {
      toast(err.message, 'err');
      return;
    }
    refs = editing ? editing.refs : { accounts: [], category: null, card: null };
    savedSinceOpen = false;
    clearFieldErrors(form);

    const none = allAccounts().length === 0;
    $('txmNoAccounts').hidden = !none;
    $('txmBody').hidden = none;
    form.querySelector('[type="submit"]').hidden = none;
    $('txmAgain').hidden = none || !!editing;
    $('txmDelete').hidden = !editing;
    $('txmSub').textContent = editing ? S.subEdit : S.subNew;
    $('txmTagList').replaceChildren(...options.tags.map(t => new Option(t)));

    if (none) {
      $('txmTitle').textContent = fillText(S.titleNew, { type: S.types.expense.toLowerCase() });
      openModal('txModal');
      return;
    }

    clearAmounts();
    const accounts = allAccounts();
    if (editing) {
      const m = editing;
      fillAccounts(F('account_id'), m.account_id || accounts[0].id);
      fillAccounts(F('from_account_id'), m.from_account_id || accounts[0].id);
      fillAccounts(F('to_account_id'), m.to_account_id || (accounts[1] || accounts[0]).id);
      F('category_id').value = '';
      setType(m.type);
      fillCategories(m.type === 'income' ? 'income' : 'expense', m.category_id);
      fillCards(m.card_id);
      F(PAIRED.includes(m.type) ? 'out_amount' : 'amount').value = m.amount;
      F('to_amount').value = m.to_amount;
      F('fee').value = m.fee;
      F('occurred_on').value = m.occurred_on;
      F('description').value = m.description;
      F('merchant').value = m.merchant;
      F('note').value = m.note;
      F('tags').value = m.tags.join(', ');
      F('adjustment').value = m.adjustment;
      F('exclude_from_stats').checked = m.exclude_from_stats;
      $('txmMore').open = !!(m.merchant || m.note || m.tags.length || m.adjustment || m.card_id || m.exclude_from_stats);
      if (!PAIRED.includes(m.type)) renderRoles(m.type);
      syncUnits();
    } else {
      const last = lastUsed();
      fillAccounts(F('account_id'), last.account_id || accounts[0].id);
      fillAccounts(F('from_account_id'), last.from_account_id || accounts[0].id);
      const otherThanFrom = accounts.find(a => a.id !== Number(F('from_account_id').value)) || accounts[0];
      fillAccounts(F('to_account_id'), last.to_account_id && last.to_account_id !== last.from_account_id ? last.to_account_id : otherThanFrom.id);
      F('category_id').value = '';
      setType(S.types[preset.type] ? preset.type : S.types[last.type] ? last.type : 'expense');
      fillCards('');
      F('occurred_on').value = options.today;
      F('exclude_from_stats').checked = false;
      $('txmMore').open = false;
    }
    openModal('txModal');
    F(isPaired() ? 'out_amount' : 'amount').focus();
  }
  window.openMovement = open;

  /* ---------- Save ---------- */
  function payload() {
    const amount = name => { const v = normalizeAmount(F(name).value); return v === null ? F(name).value : v; };
    const data = {
      type: F('type').value,
      occurred_on: F('occurred_on').value,
      description: F('description').value,
      tags: F('tags').value,
      exclude_from_stats: F('exclude_from_stats').checked,
    };
    if (isPaired()) {
      data.from_account_id = F('from_account_id').value;
      data.to_account_id = F('to_account_id').value;
      data.amount = amount('out_amount');
      data.to_amount = data.type === 'transfer' ? data.amount : amount('to_amount');
      data.fee = amount('fee');
    } else {
      Object.assign(data, {
        account_id: F('account_id').value,
        category_id: F('category_id').value,
        amount: amount('amount'),
        merchant: F('merchant').value,
        card_id: F('card_id').value,
        adjustment: F('adjustment').value,
        note: F('note').value,
      });
    }
    return data;
  }

  async function save(again) {
    const data = payload();
    const buttons = form.querySelectorAll('.dlg-ft button');
    buttons.forEach(b => { b.disabled = true; });
    clearFieldErrors(form);
    try {
      const res = await api(editing ? `/movements/${editing.id}` : '/movements', { method: 'POST', data });
      store.set(LAST, JSON.stringify({
        type: data.type,
        account_id: Number(data.account_id) || lastUsed().account_id,
        from_account_id: Number(data.from_account_id) || lastUsed().from_account_id,
        to_account_id: Number(data.to_account_id) || lastUsed().to_account_id,
      }));
      if (again) {
        savedSinceOpen = true;
        toast(res.message);
        clearAmounts();
        renderRoles(F('type').value);
        F(isPaired() ? 'out_amount' : 'amount').focus();
      } else {
        reloadWithToast(res.message);
      }
    } catch (err) {
      if (err.status === 422) {
        // The server names the paired "out" amount `amount`, like the single one.
        const errors = { ...err.errors };
        if (isPaired() && errors.amount) { errors.out_amount = errors.amount; delete errors.amount; }
        showFieldErrors(form, errors);
        if (Object.keys(errors).some(k => ['merchant', 'card_id', 'adjustment', 'tags', 'note'].includes(k))) $('txmMore').open = true;
      } else {
        toast(err.message, 'err');
      }
    } finally {
      buttons.forEach(b => { b.disabled = false; });
    }
  }

  form.addEventListener('submit', e => { e.preventDefault(); save(false); });
  $('txmAgain').addEventListener('click', () => save(true));

  $('txmDelete').addEventListener('click', async () => {
    if (!editing || !(await confirmDialog(S.confirmDelete, { confirm: t('delete'), danger: true }))) return;
    try {
      const res = await api(`/movements/${editing.id}/delete`, { method: 'POST', data: {} });
      reloadWithToast(res.message);
    } catch (err) {
      toast(err.message, 'err');
    }
  });

  // After "Save and add another", closing the dialog (button, Esc, backdrop)
  // reloads the page so its lists and balances show the new movements.
  new MutationObserver(() => {
    if (!veil.classList.contains('on') && savedSinceOpen) {
      savedSinceOpen = false;
      location.reload();
    }
  }).observe(veil, { attributes: true, attributeFilter: ['class'] });
})();
