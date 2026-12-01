/* ============================================================
   QuickFinance — shared runtime
   The sidebar and topbar are rendered by PHP (app/Views/partials).
   This file adds behaviour: theme, formatting, modals, toasts.
   Strings and locale come from window.QF, printed by the layout.
   ============================================================ */

const CFG = window.QF || { locale: 'en', numberLocale: 'en-US', baseUrl: '/', i18n: {} };
const LOCALE = CFG.numberLocale || 'en-US';

/* ---------- Translation ----------
   t('today') or t('greeting', { name: 'Ana' }) for ':name' placeholders. */
function t(key, replace = {}) {
  let line = key.split('.').reduce((o, k) => (o && o[k] !== undefined ? o[k] : null), CFG.i18n);
  if (typeof line !== 'string') return key;
  for (const [k, v] of Object.entries(replace).sort((a, b) => b[0].length - a[0].length)) line = line.split(':' + k).join(String(v));
  return line;
}

/* ---------- Storage ----------
   Preferences only; private windows can throw, so every access is guarded. */
// Global on purpose: page scripts (movements.js) share it.
var store = {
  get(k) { try { return localStorage.getItem(k); } catch (e) { return null; } },
  set(k, v) { try { localStorage.setItem(k, v); } catch (e) { /* not persisted */ } },
  remove(k) { try { localStorage.removeItem(k); } catch (e) { /* nothing to remove */ } },
};

/* ---------- Theme ----------
   The initial theme is set in <head> before paint; this syncs the icon
   and handles the toggle. */
function syncThemeIcon() {
  const dark = document.documentElement.getAttribute('data-theme') === 'dark';
  document.querySelectorAll('[data-theme-icon]').forEach(el => {
    el.className = dark ? 'bi bi-sun' : 'bi bi-moon';
  });
}

/** choice: 'light' | 'dark' | 'system'. Applied at once; for a signed-in
    user also saved to the account, so it follows them to other devices. */
function setTheme(choice) {
  const dark = choice === 'dark' || (choice === 'system' && matchMedia('(prefers-color-scheme: dark)').matches);
  const applied = dark ? 'dark' : 'light';
  document.documentElement.setAttribute('data-theme', applied);
  document.querySelector('meta[name="theme-color"]')?.setAttribute('content', dark ? '#14161a' : '#faf9f6');
  if (choice === 'system') store.remove('qf-theme');
  else store.set('qf-theme', choice);
  syncThemeIcon();
  window.dispatchEvent(new CustomEvent('qf:theme', { detail: { theme: applied } }));
  if (CFG.signedIn) {
    api('/settings/theme', { method: 'POST', data: { theme: choice } }).catch(err => toast(err.message, 'err'));
  }
}

function toggleTheme() {
  setTheme(document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark');
}

/* ---------- Numbers ----------
   One convention throughout, taken from the active locale
   (en-US: 1,234.56). Compact axis labels use the same separators. */
const nfCache = {};
function numberFormat(minDec, maxDec) {
  const key = minDec + ':' + maxDec;
  return nfCache[key] || (nfCache[key] = new Intl.NumberFormat(LOCALE, {
    minimumFractionDigits: minDec,
    maximumFractionDigits: maxDec,
  }));
}

function fmt(n, dec = 2) {
  return numberFormat(dec, dec).format(Number(n));
}

/** Split integer and decimal so decimals can be de-emphasised
    without shrinking them below legibility. */
function fmtParts(n, dec = 2) {
  const parts = numberFormat(dec, dec).formatToParts(Math.abs(Number(n)));
  const i = parts.findIndex(p => p.type === 'decimal');
  if (dec === 0 || i < 0) return { int: parts.map(p => p.value).join(''), dec: '' };
  return {
    int: parts.slice(0, i).map(p => p.value).join(''),
    dec: parts.slice(i).map(p => p.value).join(''),
  };
}

/** Marked-up figure: decimals in a muted span, sign as a real
    minus glyph rather than a hyphen. */
function figure(n, dec = 2, opts = {}) {
  const p = fmtParts(n, dec);
  const sign = n < 0 ? '−' : opts.signed && n > 0 ? '+' : '';
  const sym = opts.sym || '';
  return `${sign}${sym}${p.int}${p.dec ? `<span class="fig-dec">${p.dec}</span>` : ''}`;
}

/** Read a user-typed amount in the active locale back to a number. */
const SEPARATORS = (() => {
  const parts = new Intl.NumberFormat(LOCALE).formatToParts(12345.6);
  return {
    group: (parts.find(p => p.type === 'group') || {}).value || ',',
    decimal: (parts.find(p => p.type === 'decimal') || {}).value || '.',
  };
})();
const parseNum = v => {
  const s = String(v).trim().split(SEPARATORS.group).join('').replace(SEPARATORS.decimal, '.');
  return parseFloat(s) || 0;
};

/** A typed amount as an exact machine string ('1.234,56' → '1234.56'), never
    a float, so 8-decimal crypto amounts survive. '' for empty, null for
    anything that is not a number. The server validates it again. */
function normalizeAmount(v) {
  let s = String(v).trim().replace(/[\s  ]/g, '');
  if (s === '') return '';
  if (SEPARATORS.group.trim() !== '') s = s.split(SEPARATORS.group).join('');
  s = s.replace(SEPARATORS.decimal, '.').replace(/^\+/, '').replace('−', '-');
  return /^-?(\d+\.?\d*|\.\d+)$/.test(s) ? s : null;
}

function fmtCompact(n) {
  const a = Math.abs(n);
  const s = n < 0 ? '−' : '';
  const one = x => numberFormat(0, 1).format(x);
  if (a >= 1e9) return s + one(a / 1e9) + 'B';
  if (a >= 1e6) return s + one(a / 1e6) + 'M';
  if (a >= 1e3) return s + one(a / 1e3) + 'k';
  return s + fmt(a, 0);
}

/* ---------- Dates ----------
   Dates arrive as 'YYYY-MM-DD' and are read at noon local time,
   so no time zone can push them to the previous day. */
const TODAY = new Date();
const dfDate = new Intl.DateTimeFormat(LOCALE, { day: 'numeric', month: 'short', year: 'numeric' });
const dfDay = new Intl.DateTimeFormat(LOCALE, { weekday: 'long', day: 'numeric', month: 'short' });

function parseD(s) {
  const [y, m, d] = s.split('-').map(Number);
  return new Date(y, m - 1, d, 12);
}
function fmtDate(s) {
  return dfDate.format(parseD(s));
}
function fmtDayLabel(s) {
  const d = parseD(s);
  const today = new Date(TODAY.getFullYear(), TODAY.getMonth(), TODAY.getDate(), 12);
  const diff = Math.round((today - d) / 86400000);
  if (diff === 0) return t('today');
  if (diff === 1) return t('yesterday');
  return dfDay.format(d);
}

/* ---------- Server requests ----------
   JSON in, JSON out, CSRF token attached. Throws on non-2xx with the
   server's error message when it sent one. */
async function api(path, { method = 'GET', data } = {}) {
  const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
  // A FormData body (a file upload) is sent as it is; the browser sets its content type.
  const form = typeof FormData !== 'undefined' && data instanceof FormData;
  const res = await fetch(CFG.baseUrl.replace(/\/$/, '') + '/' + path.replace(/^\//, ''), {
    method,
    headers: {
      'Accept': 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      'X-CSRF-Token': token,
      ...(data !== undefined && !form ? { 'Content-Type': 'application/json' } : {}),
    },
    body: form ? data : data !== undefined ? JSON.stringify(data) : undefined,
    credentials: 'same-origin',
  });
  const body = await res.json().catch(() => ({}));
  // Anything saved may have settled (or caused) a notice: the bell asks again on the next page.
  if (method !== 'GET' && typeof forgetNotices === 'function') forgetNotices();
  if (res.status === 401 && CFG.signedIn) {
    // The session ended (idle too long, or signed out in another tab): say so, then go to the sign-in page.
    toast(body.error || t('request_failed'), 'err');
    setTimeout(() => location.assign(CFG.baseUrl.replace(/\/$/, '') + '/login'), 1500);
  }
  if (!res.ok) {
    const err = new Error(body.error || t('request_failed'));
    err.status = res.status;
    err.errors = body.errors || {};
    throw err;
  }
  return body;
}

/* ---------- Forms ----------
   Validation errors come back from the server as { field: message }.
   Each message goes under its field, the field is marked invalid, and
   focus moves to the first problem. */
function clearFieldErrors(form) {
  form.querySelectorAll('.hint-error[data-for]').forEach(el => el.remove());
  form.querySelectorAll('[aria-invalid="true"]').forEach(el => {
    el.removeAttribute('aria-invalid');
    el.removeAttribute('aria-describedby');
  });
}

function showFieldErrors(form, errors) {
  clearFieldErrors(form);
  let first = null;
  for (const [name, message] of Object.entries(errors)) {
    const input = form.querySelector(`[name="${CSS.escape(name)}"]`);
    const field = input?.closest('.field') || form.querySelector(`[data-field="${CSS.escape(name)}"]`);
    if (!field) { toast(message, 'err'); continue; }
    const hint = document.createElement('span');
    hint.className = 'hint hint-error';
    hint.dataset.for = name;
    hint.id = `${form.id || 'f'}-${name}-error`;
    hint.textContent = message;
    field.appendChild(hint);
    if (input && input.type !== 'hidden') {
      input.setAttribute('aria-invalid', 'true');
      input.setAttribute('aria-describedby', hint.id);
      first = first || input;
    }
  }
  first?.focus();
}

/** Fills ':name' placeholders in a string already translated by the server. */
function fillText(s, map) {
  // Longest names first, so ':page' cannot eat the start of ':pages'.
  return Object.entries(map).sort((a, b) => b[0].length - a[0].length)
    .reduce((out, [k, v]) => out.split(':' + k).join(String(v)), s);
}

/** One-click action (archive, restore, delete): optional confirm, POST,
    then follow the server's redirect, which shows the result as a toast. */
async function postAction(path, confirmText) {
  if (confirmText && !(await confirmDialog(confirmText))) return;
  try {
    const res = await api(path, { method: 'POST', data: {} });
    location.href = res.redirect;
  } catch (err) {
    toast(err.message, 'err');
  }
}

/** Sends a form as JSON. Resolves with the response body; on validation
    errors shows them on the form and resolves with null. */
async function submitJson(form, path, data) {
  const button = form.querySelector('[type="submit"]');
  if (button) button.disabled = true;
  try {
    clearFieldErrors(form);
    return await api(path, { method: 'POST', data });
  } catch (err) {
    if (err.status === 422) showFieldErrors(form, err.errors);
    else toast(err.message, 'err');
    return null;
  } finally {
    if (button) button.disabled = false;
  }
}

/* ---------- Navigation ---------- */
function toggleNav() { document.body.classList.toggle('nav-open'); }
function closeNav() { document.body.classList.remove('nav-open'); }

/* ---------- Dropdowns ----------
   A click outside closes open menus. Menus marked data-keep-open (filter
   checklists) stay open while you tick several boxes inside them. */
document.addEventListener('click', e => {
  const trigger = e.target.closest('[data-drop]');
  const keep = e.target.closest('.drop-menu[data-keep-open]')?.closest('.drop');
  document.querySelectorAll('.drop.on').forEach(d => {
    if (d !== keep && (!trigger || d !== trigger.closest('.drop'))) d.classList.remove('on');
  });
  if (trigger) trigger.closest('.drop')?.classList.toggle('on');
});

document.addEventListener('keydown', e => {
  if (e.key !== 'Escape') return;
  // One layer at a time: an open menu first, then the top dialog, then a drawer.
  const menus = document.querySelectorAll('.drop.on');
  if (menus.length) { menus.forEach(d => d.classList.remove('on')); return; }
  if (openModals.length) { closeModal(openModals[openModals.length - 1]); return; }
  document.querySelectorAll('.drawer.on').forEach(d => d.classList.remove('on'));
});

/* ---------- Modals ----------
   A dialog takes the keyboard while it is open: Tab stays inside it, Escape
   closes the top one, and closing returns focus to whatever opened it. */
const openModals = [];        // ids, bottom to top
const modalOpeners = {};      // id -> element that had focus when it opened

function focusables(el) {
  return [...el.querySelectorAll('a[href], button:not([disabled]), input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])')]
    .filter(n => !n.closest('[hidden]'));
}
function openModal(id) {
  const m = document.getElementById(id);
  if (!m) return;
  if (!openModals.includes(id)) {
    modalOpeners[id] = document.activeElement;
    openModals.push(id);
  }
  m.classList.add('on');
  document.body.style.overflow = 'hidden';
  (m.querySelector('[data-autofocus]') || m.querySelector('input:not([type=hidden]),select,textarea') || focusables(m)[0])?.focus();
}
function closeModal(id) {
  const m = id ? document.getElementById(id) : document.getElementById(openModals[openModals.length - 1] || '') || document.querySelector('.veil.on');
  if (!m) return;
  m.classList.remove('on');
  const at = openModals.indexOf(m.id);
  if (at >= 0) openModals.splice(at, 1);
  if (!openModals.length) document.body.style.overflow = '';
  const opener = modalOpeners[m.id];
  delete modalOpeners[m.id];
  if (opener && document.contains(opener) && typeof opener.focus === 'function') opener.focus();
  m.dispatchEvent(new CustomEvent('qf:modal-close'));
}
document.addEventListener('click', e => {
  if (e.target.classList?.contains('veil')) closeModal(e.target.id);
});
document.addEventListener('keydown', e => {
  if (e.key !== 'Tab' || !openModals.length) return;
  const m = document.getElementById(openModals[openModals.length - 1]);
  const items = m ? focusables(m) : [];
  if (!items.length) return;
  const first = items[0], last = items[items.length - 1];
  if (!m.contains(document.activeElement)) { e.preventDefault(); first.focus(); }
  else if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
  else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
});

/* ---------- Confirmation ----------
   The app's own dialog instead of the browser's: same look as the rest,
   works with the keyboard, and the message is set as text.
   const ok = await confirmDialog('Delete it?', { confirm: 'Delete', danger: true }); */
function confirmDialog(message, opts = {}) {
  let m = document.getElementById('confirmModal');
  if (!m) {
    m = document.createElement('div');
    m.className = 'veil';
    m.id = 'confirmModal';
    m.setAttribute('role', 'alertdialog');
    m.setAttribute('aria-modal', 'true');
    m.setAttribute('aria-describedby', 'confirmText');
    const dlg = document.createElement('div');
    dlg.className = 'dlg dlg-sm confirm';
    const body = document.createElement('div');
    body.className = 'dlg-bd';
    const text = document.createElement('p');
    text.id = 'confirmText';
    text.className = 'confirm-tx';
    body.append(text);
    const foot = document.createElement('div');
    foot.className = 'dlg-ft';
    const no = document.createElement('button');
    no.type = 'button';
    no.className = 'btn btn-quiet';
    no.dataset.confirmNo = '';
    const yes = document.createElement('button');
    yes.type = 'button';
    yes.dataset.confirmYes = '';
    yes.dataset.autofocus = '';
    foot.append(no, yes);
    dlg.append(body, foot);
    m.append(dlg);
    document.body.append(m);
  }
  m.querySelector('#confirmText').textContent = message;
  const yes = m.querySelector('[data-confirm-yes]');
  const no = m.querySelector('[data-confirm-no]');
  yes.textContent = opts.confirm || t('confirm');
  yes.className = 'btn ' + (opts.danger ? 'btn-danger' : 'btn-primary');
  no.textContent = t('cancel');

  return new Promise(resolve => {
    let answer = false;
    const done = () => {
      yes.removeEventListener('click', onYes);
      no.removeEventListener('click', onNo);
      m.removeEventListener('qf:modal-close', done);
      resolve(answer);
    };
    const onYes = () => { answer = true; closeModal('confirmModal'); };
    const onNo = () => closeModal('confirmModal');
    yes.addEventListener('click', onYes);
    no.addEventListener('click', onNo);
    m.addEventListener('qf:modal-close', done);   // Escape or a click outside answers "no"
    openModal('confirmModal');
  });
}

/* ---------- Drawers ---------- */
function openDrawer(id) { document.getElementById(id)?.classList.add('on'); }
function closeDrawer(id) {
  (id ? document.getElementById(id) : document.querySelector('.drawer.on'))?.classList.remove('on');
}

/* ---------- Toasts ----------
   The message is set as text, never HTML: it may contain user data. */
function toast(msg, kind = 'ok') {
  let wrap = document.querySelector('.toasts');
  if (!wrap) {
    wrap = document.createElement('div');
    wrap.className = 'toasts';
    // Announced by screen readers without taking focus.
    wrap.setAttribute('role', 'status');
    wrap.setAttribute('aria-live', 'polite');
    document.body.appendChild(wrap);
  }
  const el = document.createElement('div');
  el.className = `toast ${kind}`;
  if (kind === 'err') el.setAttribute('role', 'alert');
  const rule = document.createElement('span');
  rule.className = 'rule';
  const text = document.createElement('span');
  text.textContent = msg;
  el.append(rule, text);
  wrap.appendChild(el);
  setTimeout(() => {
    el.style.opacity = '0';
    el.style.transform = 'translateY(6px)';
    setTimeout(() => el.remove(), 200);
  }, 3000);
}

/* ---------- Segmented controls ---------- */
document.addEventListener('click', e => {
  const b = e.target.closest('.seg button');
  if (!b) return;
  b.parentElement.querySelectorAll('button').forEach(x => x.classList.remove('on'));
  b.classList.add('on');
});

/* ---------- Notices ----------
   The bell lists what needs attention: budgets over or near their limit,
   accounts that do not match their last check, old or missing rates.
   They are asked for after the page has rendered and kept for a few minutes
   in this tab, so moving between pages does not ask again; anything saved
   (any POST) drops the copy, because it may have settled a notice. */
const NOTICES_KEY = 'qf-notices';
const NOTICES_MINUTES = 5;

function forgetNotices() {
  try { sessionStorage.removeItem(NOTICES_KEY); } catch (e) { /* nothing kept */ }
}

(function () {
  const bell = document.getElementById('noticeBell');
  const list = document.getElementById('noticeList');
  if (!bell || !list || !CFG.signedIn) return;
  const badge = document.getElementById('noticeCount');
  const empty = list.querySelector('[data-empty]');

  function show(items) {
    list.querySelectorAll('.notice').forEach(n => n.remove());
    for (const item of items) {
      const a = document.createElement('a');
      a.className = 'drop-i notice';
      a.href = item.url;
      const mark = document.createElement('span');
      mark.className = 'notice-mark ' + (item.level === 'debit' ? 'over' : '');
      mark.setAttribute('aria-hidden', 'true');
      const text = document.createElement('span');
      text.className = 'notice-tx';
      const title = document.createElement('span');
      title.className = 'notice-tt';
      title.textContent = item.title;
      const detail = document.createElement('span');
      detail.className = 'notice-dt';
      detail.textContent = item.detail;
      text.append(title, detail);
      a.append(mark, text);
      list.append(a);
    }
    if (empty) empty.hidden = items.length > 0;
    if (badge) {
      badge.hidden = items.length === 0;
      badge.textContent = items.length > 9 ? '9+' : String(items.length);
    }
    bell.setAttribute('aria-label', items.length ? t('notices_count', { count: items.length }) : bell.dataset.label);
  }

  let kept = null;
  try { kept = JSON.parse(sessionStorage.getItem(NOTICES_KEY) || 'null'); } catch (e) { kept = null; }
  // A copy kept by whoever used this tab before is never shown to someone else.
  if (kept && kept.user === CFG.userId && Date.now() - kept.at < NOTICES_MINUTES * 60000 && Array.isArray(kept.items)) {
    show(kept.items);
    return;
  }
  api('/notices').then(res => {
    show(res.items || []);
    try { sessionStorage.setItem(NOTICES_KEY, JSON.stringify({ at: Date.now(), user: CFG.userId, items: res.items || [] })); } catch (e) { /* asked again next page */ }
  }).catch(() => { /* the bell stays empty; the next page asks again */ });
})();

/* ---------- Topbar search ----------
   Pages, accounts, categories and movements that match what is typed.
   The server searches (GET /search); results are built as DOM nodes with
   textContent, never HTML, because they contain the user's own text.
   Arrows move, Enter opens, Escape closes. */
(function () {
  const input = document.getElementById('seek-input');
  const pop = document.getElementById('seek-results');
  if (!input || !pop) return;

  let options = [];      // the result elements, in order
  let active = -1;
  let asked = 0;         // newest request wins; slower, older answers are dropped
  let timer = null;

  function close() {
    pop.hidden = true;
    pop.replaceChildren();
    options = [];
    active = -1;
    input.setAttribute('aria-expanded', 'false');
    input.removeAttribute('aria-activedescendant');
  }

  function mark(index) {
    options.forEach((o, i) => o.setAttribute('aria-selected', i === index ? 'true' : 'false'));
    active = index;
    if (options[index]) {
      input.setAttribute('aria-activedescendant', options[index].id);
      options[index].scrollIntoView?.({ block: 'nearest' });
    } else {
      input.removeAttribute('aria-activedescendant');
    }
  }

  /** One result: a link, or for a movement a button that opens it. */
  function option(item, group) {
    const movement = group === 'movements';
    const el = document.createElement(movement ? 'button' : 'a');
    el.className = 'seek-i';
    el.id = 'seek-o' + options.length;
    el.setAttribute('role', 'option');
    el.setAttribute('aria-selected', 'false');
    if (movement) {
      el.type = 'button';
      el.dataset.movement = item.id;
    } else {
      el.href = item.url;
    }
    const lead = document.createElement(item.icon ? 'i' : 'span');
    lead.className = item.icon ? 'bi ' + item.icon + ' seek-ic' : 'swatch swatch-sm';
    lead.setAttribute('aria-hidden', 'true');
    if (item.color) lead.style.background = item.color;
    if (item.icon || item.color) el.append(lead);

    const text = document.createElement('span');
    text.className = 'seek-tx';
    const label = document.createElement('span');
    label.className = 'seek-lb';
    label.textContent = item.label;
    text.append(label);
    if (item.note) {
      const note = document.createElement('span');
      note.className = 'seek-nt';
      note.textContent = item.note;
      text.append(note);
    }
    el.append(text);
    if (item.amount) {
      const amount = document.createElement('span');
      amount.className = 'fig seek-am ' + (item.sign || '');
      amount.textContent = item.amount;
      el.append(amount);
    }
    options.push(el);
    return el;
  }

  function render(res) {
    pop.replaceChildren();
    options = [];
    for (const group of ['pages', 'accounts', 'categories', 'movements']) {
      if (!res[group] || !res[group].length) continue;
      const head = document.createElement('div');
      head.className = 'drop-lbl';
      head.textContent = t('search_' + group);
      pop.append(head, ...res[group].map(item => option(item, group)));
    }
    if (res.all) {
      const all = option({ label: t('search_all'), icon: 'bi-arrow-right', url: res.all }, 'all');
      all.classList.add('seek-all');
      pop.append(all);
    }
    if (!options.length) {
      const none = document.createElement('div');
      none.className = 'seek-none';
      none.textContent = t('search_none', { q: res.q });
      pop.append(none);
    }
    pop.hidden = false;
    input.setAttribute('aria-expanded', 'true');
    mark(options.length ? 0 : -1);
  }

  async function search() {
    const q = input.value.trim();
    if (q.length < 2) { close(); return; }
    const mine = ++asked;
    try {
      const res = await api('/search?q=' + encodeURIComponent(q));
      if (mine === asked && document.activeElement === input) render(res);
    } catch (err) {
      if (mine === asked) close();
    }
  }

  function open(el) {
    if (!el) return;
    if (el.dataset.movement && typeof window.openMovement === 'function') {
      close();
      input.blur();
      window.openMovement(Number(el.dataset.movement));
    } else if (el.href) {
      location.assign(el.href);
    }
  }

  input.addEventListener('input', () => {
    clearTimeout(timer);
    timer = setTimeout(search, 180);
  });
  input.addEventListener('focus', () => { if (input.value.trim().length >= 2 && pop.hidden) search(); });
  input.addEventListener('keydown', e => {
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      if (!options.length) return;
      e.preventDefault();
      mark((active + (e.key === 'ArrowDown' ? 1 : options.length - 1)) % options.length);
    } else if (e.key === 'Enter') {
      if (options[active]) { e.preventDefault(); open(options[active]); }
    } else if (e.key === 'Escape') {
      if (!pop.hidden) { e.stopPropagation(); close(); } else { input.blur(); }
    }
  });
  pop.addEventListener('mousedown', e => e.preventDefault());   // keep focus in the box while clicking a result
  pop.addEventListener('click', e => {
    const el = e.target.closest('.seek-i');
    if (el && el.dataset.movement) { e.preventDefault(); open(el); }
  });
  document.addEventListener('click', e => { if (!e.target.closest('#seek')) close(); });
})();

/* ---------- Shortcuts ---------- */
document.addEventListener('keydown', e => {
  const typing = /^(INPUT|TEXTAREA|SELECT)$/.test(e.target.tagName);
  if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
    e.preventDefault();
    document.getElementById('seek-input')?.focus();
    return;
  }
  if (typing) return;
  if (e.key === 'n' && !e.ctrlKey && !e.metaKey && !e.altKey && typeof window.openMovement === 'function'
      && !document.querySelector('.veil.on')) {
    e.preventDefault();
    window.openMovement();
  }
});

/* ---------- Password visibility ---------- */
function togglePw(btn) {
  const inp = btn.parentElement.querySelector('input');
  const hidden = inp.type === 'password';
  inp.type = hidden ? 'text' : 'password';
  btn.querySelector('i').className = hidden ? 'bi bi-eye-slash' : 'bi bi-eye';
  btn.setAttribute('aria-label', hidden ? t('hide_password') : t('show_password'));
}

/* ---------- Rail ----------
   The collapsed state is a preference, so it persists. It is restored
   by an inline script at the top of <body>, before the shell paints. */
function syncRailLabel() {
  const on = document.body.classList.contains('rail');
  document.querySelector('.sb-fold')?.setAttribute('aria-label', on ? t('expand_menu') : t('collapse_menu'));
}
function toggleRail() {
  const on = document.body.classList.toggle('rail');
  store.set('qf-rail', on ? '1' : '0');
  syncRailLabel();
}

/* ---------- Toast across a reload ----------
   For actions that reload the page to show fresh data. */
function reloadWithToast(message) {
  try { sessionStorage.setItem('qf-toast', message); } catch (e) { /* the reload still happens */ }
  location.reload();
}
(function () {
  let message = null;
  try { message = sessionStorage.getItem('qf-toast'); sessionStorage.removeItem('qf-toast'); } catch (e) {}
  if (message) toast(message);
})();

syncThemeIcon();
syncRailLabel();
