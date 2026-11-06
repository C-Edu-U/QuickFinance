/* ============================================================
   QuickFinance — shared runtime
   ============================================================ */

/* ---------- Theme ---------- */
(function () {
  const saved = localStorage.getItem('qf-theme');
  const sys = matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
  document.documentElement.setAttribute('data-theme', saved || sys);
})();

function toggleTheme() {
  const next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
  document.documentElement.setAttribute('data-theme', next);
  localStorage.setItem('qf-theme', next);
  document.querySelectorAll('[data-theme-icon]').forEach(el => {
    el.className = next === 'dark' ? 'bi bi-sun' : 'bi bi-moon';
  });
  window.dispatchEvent(new CustomEvent('qf:theme', { detail: { theme: next } }));
}

/* ---------- Numbers ----------
   One convention throughout: es-CO grouping (1.234,56).
   Compact axis labels use the same separators. */
function fmt(n, dec = 2) {
  return Number(n).toLocaleString('es-CO', {
    minimumFractionDigits: dec,
    maximumFractionDigits: dec,
  });
}

/** Split integer and decimal so decimals can be de-emphasised
    without shrinking them below legibility. */
function fmtParts(n, dec = 2) {
  const s = fmt(Math.abs(n), dec);
  const i = s.lastIndexOf(',');
  return dec === 0 || i < 0 ? { int: s, dec: '' } : { int: s.slice(0, i), dec: s.slice(i) };
}

/** Marked-up figure: decimals in a muted span, sign as a real
    minus glyph rather than a hyphen. */
function figure(n, dec = 2, opts = {}) {
  const p = fmtParts(n, dec);
  const sign = n < 0 ? '−' : opts.signed && n > 0 ? '+' : '';
  const sym = opts.sym || '';
  return `${sign}${sym}${p.int}${p.dec ? `<span class="fig-dec">${p.dec}</span>` : ''}`;
}

/** Read a user-typed amount in es-CO form (1.234,56) back to a number. */
const parseNum = v => parseFloat(String(v).replace(/\./g, '').replace(',', '.')) || 0;

function fmtCompact(n) {
  const a = Math.abs(n);
  const s = n < 0 ? '−' : '';
  if (a >= 1e9) return s + fmt(a / 1e9, 1).replace(',0', '') + 'B';
  if (a >= 1e6) return s + fmt(a / 1e6, 1).replace(',0', '') + 'M';
  if (a >= 1e3) return s + fmt(a / 1e3, 1).replace(',0', '') + 'k';
  return s + fmt(a, 0);
}

/* ---------- Dates ---------- */
const MONTHS = ['ene', 'feb', 'mar', 'abr', 'may', 'jun',
                'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
const DAYS = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
const TODAY = new Date('2026-09-14T12:00:00');

function parseD(s) {
  const [y, m, d] = s.split('-').map(Number);
  return new Date(y, m - 1, d, 12);
}
function fmtDate(s) {
  const d = parseD(s);
  return `${d.getDate()} ${MONTHS[d.getMonth()]} ${d.getFullYear()}`;
}
function fmtDayLabel(s) {
  const d = parseD(s);
  const diff = Math.round((TODAY - d) / 86400000);
  if (diff === 0) return 'Hoy';
  if (diff === 1) return 'Ayer';
  return `${DAYS[d.getDay()]} ${d.getDate()} ${MONTHS[d.getMonth()]}`;
}

/* ---------- Navigation ---------- */
function toggleNav() { document.body.classList.toggle('nav-open'); }
function closeNav() { document.body.classList.remove('nav-open'); }

/* ---------- Dropdowns ---------- */
document.addEventListener('click', e => {
  const trigger = e.target.closest('[data-drop]');
  document.querySelectorAll('.drop.on').forEach(d => {
    if (!trigger || d !== trigger.closest('.drop')) d.classList.remove('on');
  });
  if (trigger) trigger.closest('.drop')?.classList.toggle('on');
});

document.addEventListener('keydown', e => {
  if (e.key !== 'Escape') return;
  document.querySelectorAll('.drop.on').forEach(d => d.classList.remove('on'));
  document.querySelectorAll('.veil.on').forEach(m => m.classList.remove('on'));
  document.querySelectorAll('.drawer.on').forEach(d => d.classList.remove('on'));
  document.body.style.overflow = '';
});

/* ---------- Modals ---------- */
function openModal(id) {
  const m = document.getElementById(id);
  if (!m) return;
  m.classList.add('on');
  document.body.style.overflow = 'hidden';
  m.querySelector('input:not([type=hidden]),select,textarea')?.focus();
}
function closeModal(id) {
  (id ? document.getElementById(id) : document.querySelector('.veil.on'))?.classList.remove('on');
  document.body.style.overflow = '';
}
document.addEventListener('click', e => {
  if (e.target.classList?.contains('veil')) closeModal(e.target.id);
});

/* ---------- Drawers ---------- */
function openDrawer(id) { document.getElementById(id)?.classList.add('on'); }
function closeDrawer(id) {
  (id ? document.getElementById(id) : document.querySelector('.drawer.on'))?.classList.remove('on');
}

/* ---------- Toasts ---------- */
function toast(msg, kind = 'ok') {
  let wrap = document.querySelector('.toasts');
  if (!wrap) {
    wrap = document.createElement('div');
    wrap.className = 'toasts';
    document.body.appendChild(wrap);
  }
  const t = document.createElement('div');
  t.className = `toast ${kind}`;
  t.innerHTML = `<span class="rule"></span><span>${msg}</span>`;
  wrap.appendChild(t);
  setTimeout(() => {
    t.style.opacity = '0';
    t.style.transform = 'translateY(6px)';
    setTimeout(() => t.remove(), 200);
  }, 3000);
}

/* ---------- Segmented controls ---------- */
document.addEventListener('click', e => {
  const b = e.target.closest('.seg button');
  if (!b) return;
  b.parentElement.querySelectorAll('button').forEach(x => x.classList.remove('on'));
  b.classList.add('on');
});

/* ---------- Shortcuts ---------- */
document.addEventListener('keydown', e => {
  const typing = /^(INPUT|TEXTAREA|SELECT)$/.test(e.target.tagName);
  if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
    e.preventDefault();
    document.getElementById('seek-input')?.focus();
    return;
  }
  if (typing) return;
  if (e.key === 'n' && !e.ctrlKey && !e.metaKey && document.getElementById('txModal')) {
    e.preventDefault();
    openModal('txModal');
  }
});

/* ---------- Password visibility ---------- */
function togglePw(btn) {
  const inp = btn.parentElement.querySelector('input');
  const hidden = inp.type === 'password';
  inp.type = hidden ? 'text' : 'password';
  btn.querySelector('i').className = hidden ? 'bi bi-eye-slash' : 'bi bi-eye';
  btn.setAttribute('aria-label', hidden ? 'Ocultar contraseña' : 'Mostrar contraseña');
}

/* ---------- Rail ----------
   The collapsed state is a preference, so it persists. */
function toggleRail() {
  const on = document.body.classList.toggle('rail');
  localStorage.setItem('qf-rail', on ? '1' : '0');
  document.querySelector('.sb-fold')?.setAttribute(
    'aria-label', on ? 'Desplegar el menú' : 'Plegar el menú');
}
/* Applied in mountShell, before first paint of the shell, so the rail
   never flashes open on load. */
function restoreRail() {
  if (localStorage.getItem('qf-rail') === '1') document.body.classList.add('rail');
}

/* ---------- Shell ---------- */
function renderSidebar(active) {
  const nav = [
    { sec: 'Libro' },
    { id: 'dashboard',    href: 'dashboard.html',    label: 'Resumen',      icon: 'bi-journal-text' },
    { id: 'transactions', href: 'transactions.html', label: 'Movimientos',  icon: 'bi-list-ul', n: '1.284' },
    { id: 'accounts',     href: 'accounts.html',     label: 'Cuentas',      icon: 'bi-wallet2', n: '8' },
    { id: 'currencies',   href: 'currencies.html',   label: 'Divisas',      icon: 'bi-currency-exchange', n: '6' },
    { sec: 'Análisis' },
    { id: 'stats',        href: 'statistics.html',   label: 'Estadísticas', icon: 'bi-graph-up' },
    { id: 'budgets',      href: 'budgets.html',      label: 'Presupuestos', icon: 'bi-pie-chart' },
    { sec: 'Ajustes' },
    { id: 'categories',   href: 'categories.html',   label: 'Categorías',   icon: 'bi-tags', n: '53' },
    { id: 'settings',     href: 'settings.html',     label: 'Preferencias', icon: 'bi-sliders' },
  ];

  const items = nav.map(x => x.sec
    ? `<div class="sb-sec">${x.sec}</div>`
    : `<a class="nav-i${x.id === active ? ' on' : ''}" href="${x.href}" data-label="${x.label}">
         <i class="bi ${x.icon} ic"></i>
         <span class="lb">${x.label}</span>
         ${x.n ? `<span class="n">${x.n}</span>` : ''}
       </a>`).join('');

  const railed = document.body.classList.contains('rail');

  return `
  <aside class="sidebar">
    <div class="sb-mast">
      <span class="sb-mark" aria-hidden="true"></span>
      <span class="sb-name">QuickFinance</span>
      <button class="sb-fold d-none d-lg-grid" onclick="toggleRail()"
              aria-label="${railed ? 'Desplegar el menú' : 'Plegar el menú'}">
        <i class="bi bi-chevron-double-left"></i>
      </button>
      <button class="sb-fold d-lg-none" onclick="closeNav()" aria-label="Cerrar el menú"
              style="margin-left:auto">
        <i class="bi bi-x-lg"></i>
      </button>
    </div>

    <nav class="sb-nav">${items}</nav>

    <div class="sb-foot">
      <div class="drop">
        <button class="sb-who" data-drop aria-label="Cuenta y preferencias">
          <span class="cipher">ED</span>
          <span class="who-tx">
            <span class="who-nm">Eduardo</span>
            <span class="who-sub">Libro personal</span>
          </span>
          <i class="bi bi-chevron-expand t-fine"></i>
        </button>
        <div class="drop-menu up left" style="min-width:212px">
          <div class="drop-lbl">Moneda de reporte</div>
          <button class="drop-i">USD <i class="bi bi-check2 tick"></i></button>
          <button class="drop-i">EUR</button>
          <div class="drop-sep"></div>
          <a class="drop-i" href="settings.html">Preferencias</a>
          <button class="drop-i" onclick="toggleTheme()">Cambiar tema</button>
          <div class="drop-sep"></div>
          <a class="drop-i danger" href="login.html">Cerrar sesión</a>
        </div>
      </div>
    </div>
  </aside>
  <div class="sb-veil" onclick="closeNav()"></div>`;
}

function renderTopbar() {
  const dark = document.documentElement.getAttribute('data-theme') === 'dark';
  return `
  <header class="topbar">
    <button class="btn btn-quiet btn-icon d-lg-none" onclick="toggleNav()" aria-label="Abrir menú">
      <i class="bi bi-list" style="font-size:17px"></i>
    </button>

    <div class="seek">
      <i class="bi bi-search"></i>
      <input id="seek-input" type="search" autocomplete="off"
             placeholder="Buscar movimientos, cuentas, categorías" aria-label="Buscar">
      <kbd>⌘K</kbd>
    </div>

    <div class="d-flex align-items-center gap-1 ms-auto">
      <button class="btn btn-quiet btn-icon" onclick="toggleTheme()" aria-label="Cambiar tema">
        <i data-theme-icon class="bi ${dark ? 'bi-sun' : 'bi-moon'}"></i>
      </button>

      <div class="drop">
        <button class="btn btn-quiet btn-icon" data-drop aria-label="Avisos">
          <i class="bi bi-bell"></i>
        </button>
        <div class="drop-menu" style="min-width:290px">
          <div class="drop-lbl">Avisos</div>
          <button class="drop-i" style="align-items:flex-start">
            <span class="mark mark-flag" style="min-height:26px"></span>
            <span><span class="d-block w-500" style="color:var(--ink)">Digital sobre presupuesto</span>
            <span class="t-fine ink-3 fig">104,98 de 95,00</span></span>
          </button>
          <button class="drop-i" style="align-items:flex-start">
            <span class="mark mark-accent" style="min-height:26px"></span>
            <span><span class="d-block w-500" style="color:var(--ink)">3 recurrentes esta semana</span>
            <span class="t-fine ink-3">Netflix · Figma · Coworking</span></span>
          </button>
          <button class="drop-i" style="align-items:flex-start">
            <span class="mark mark-flag" style="min-height:26px"></span>
            <span><span class="d-block w-500" style="color:var(--ink)">BRL sin conciliar</span>
            <span class="t-fine ink-3 fig">Diferencia 2,40</span></span>
          </button>
        </div>
      </div>

      <button class="btn btn-primary ms-2" onclick="openModal('txModal')">
        Registrar
      </button>
    </div>
  </header>`;
}

function mountShell(active) {
  restoreRail();
  document.getElementById('shell-sidebar').innerHTML = renderSidebar(active);
  document.getElementById('shell-topbar').innerHTML = renderTopbar();
}
