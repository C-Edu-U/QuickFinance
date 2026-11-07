/* ============================================================
   QuickFinance — accounts and cards page
   The lists are rendered by the server; this adds the kind filter
   and the two editors. Amounts are sent as exact strings
   (normalizeAmount), never as floats.
   ============================================================ */
(function () {
  const page = document.getElementById('acctPage');
  if (!page) return;

  const S = JSON.parse(page.dataset.strings);
  const today = page.dataset.today;

  /* ---------- Kind filter ---------- */
  const chips = document.getElementById('kindChips');
  chips?.querySelectorAll('.chip').forEach(chip => chip.addEventListener('click', () => {
    chips.querySelectorAll('.chip').forEach(c => c.classList.toggle('on', c === chip));
    let shown = 0;
    document.querySelectorAll('tr[data-row]').forEach(row => {
      row.hidden = !!chip.dataset.kind && row.dataset.kind !== chip.dataset.kind;
      if (!row.hidden) shown++;
    });
    const count = document.getElementById('acctCount');
    count.textContent = fillText(S.count, { shown, total: count.dataset.total });
  }));

  /* ---------- Shared editor helpers ---------- */
  function segValue(form, segId, value) {
    form.elements.namedItem('kind').value = value;
    document.querySelectorAll(`#${segId} button`).forEach(b => b.classList.toggle('on', b.dataset.kind === value));
  }
  function wireSeg(form, segId) {
    document.querySelectorAll(`#${segId} button`).forEach(b => b.addEventListener('click', () => segValue(form, segId, b.dataset.kind)));
  }

  /* ---------- Account editor ---------- */
  const acct = document.getElementById('acctForm');
  const A = n => acct.elements.namedItem(n);
  let editingAccount = null;
  wireSeg(acct, 'acctKind');

  function syncUnit() {
    const opt = A('currency_code').selectedOptions[0];
    document.getElementById('acUnit').textContent = opt ? opt.value : '';
    const dec = opt ? Number(opt.dataset.decimals) : 2;
    A('opening_balance').placeholder = fmt(0, dec);
  }
  A('currency_code').addEventListener('change', syncUnit);

  function openAccount(a) {
    editingAccount = a;
    clearFieldErrors(acct);
    segValue(acct, 'acctKind', a ? a.kind : 'bank');
    A('name').value = a ? a.name : '';
    if (a) A('currency_code').value = a.currency_code;
    else A('currency_code').selectedIndex = 0;
    A('opening_balance').value = a ? a.opening_balance : '';
    A('opening_date').value = a ? a.opening_date : today;
    A('last4').value = a ? a.last4 : '';
    A('include_in_net_worth').checked = a ? a.include_in_net_worth : true;
    document.getElementById('acctArchive').hidden = !a;
    document.getElementById('acctModalTitle').textContent = a ? S.editAccount : S.newAccount;
    syncUnit();
    openModal('acctModal');
    A('name').focus();
  }

  document.querySelectorAll('[data-account-new]').forEach(b => b.addEventListener('click', () => openAccount(null)));
  document.querySelectorAll('tr[data-account]').forEach(row => {
    const a = JSON.parse(row.dataset.account);
    row.addEventListener('click', () => openAccount(a));
  });

  acct.addEventListener('submit', async e => {
    e.preventDefault();
    const amount = normalizeAmount(A('opening_balance').value);
    const data = {
      kind: A('kind').value,
      name: A('name').value,
      currency_code: A('currency_code').value,
      // An unreadable amount is sent as typed, so the server explains the problem.
      opening_balance: amount === null ? A('opening_balance').value : amount,
      opening_date: A('opening_date').value,
      last4: A('last4').value,
      include_in_net_worth: A('include_in_net_worth').checked,
    };
    const res = await submitJson(acct, editingAccount ? `/accounts/${editingAccount.id}` : '/accounts', data);
    if (res) location.href = res.redirect;
  });

  document.getElementById('acctArchive').addEventListener('click', () =>
    postAction(`/accounts/${editingAccount.id}/archive`, fillText(S.confirmArchiveAccount, { name: editingAccount.name })));

  /* ---------- Card editor ---------- */
  const card = document.getElementById('cardForm');
  const C = n => card.elements.namedItem(n);
  let editingCard = null;
  wireSeg(card, 'cardKind');

  function openCard(k) {
    editingCard = k;
    clearFieldErrors(card);
    segValue(card, 'cardKind', k ? k.kind : 'debit');
    C('name').value = k ? k.name : '';
    if (k) C('account_id').value = String(k.account_id);
    else C('account_id').selectedIndex = 0;
    C('last4').value = k ? k.last4 : '';
    document.getElementById('cardArchive').hidden = !k;
    document.getElementById('cardModalTitle').textContent = k ? S.editCard : S.newCard;
    openModal('cardModal');
    C('name').focus();
  }

  document.querySelectorAll('[data-card-new]').forEach(b => b.addEventListener('click', () => openCard(null)));
  document.querySelectorAll('tr[data-card]').forEach(row => {
    const k = JSON.parse(row.dataset.card);
    row.addEventListener('click', () => openCard(k));
  });

  card.addEventListener('submit', async e => {
    e.preventDefault();
    const data = { name: C('name').value, account_id: C('account_id').value, kind: C('kind').value, last4: C('last4').value };
    const res = await submitJson(card, editingCard ? `/cards/${editingCard.id}` : '/cards', data);
    if (res) location.href = res.redirect;
  });

  document.getElementById('cardArchive').addEventListener('click', () =>
    postAction(`/cards/${editingCard.id}/archive`, fillText(S.confirmArchiveCard, { name: editingCard.name })));

  /* ---------- Archived rows: restore / delete ---------- */
  document.querySelectorAll('[data-action]').forEach(b =>
    b.addEventListener('click', () => postAction(b.dataset.action, b.dataset.confirm)));
})();
