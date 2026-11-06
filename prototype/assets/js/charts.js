/* ============================================================
   QuickFinance — charts
   Ledger discipline: flat fills, hairline grids, no gradients,
   no glow. Colour carries meaning (in/out) or ordered rank,
   never decoration.
   ============================================================ */

const CHARTS = {};
function destroyCharts() {
  Object.keys(CHARTS).forEach(k => { CHARTS[k]?.destroy(); delete CHARTS[k]; });
}

function pal() {
  const s = getComputedStyle(document.documentElement);
  const v = n => s.getPropertyValue(n).trim();
  const dark = document.documentElement.getAttribute('data-theme') === 'dark';
  return {
    dark,
    ink: v('--ink'), ink2: v('--ink-2'), ink3: v('--ink-3'),
    paper: v('--paper'), paper2: v('--paper-2'), paper3: v('--paper-3'),
    rule: v('--rule-hair'),
    accent: v('--accent'),
    credit: v('--credit'),
    debit: v('--debit'),
    flag: v('--flag'),
    /* Ordered ramp for categorical series: one hue family stepped
       by lightness, so rank is readable and no slice shouts. */
    ramp: dark
      ? ['#7c9ae0', '#5f7fc4', '#4a68a8', '#3a5389', '#2d4170', '#213257', '#8fa9e6']
      : ['#23408e', '#3a5aa8', '#5876bd', '#7892cf', '#9aafdf', '#bcc9ec', '#1a3170'],
  };
}

/* Shared axis and tooltip treatment. */
function axes(p, opts = {}) {
  return {
    x: {
      grid: { display: false },
      border: { color: p.rule },
      ticks: {
        color: p.ink3,
        font: { family: 'system-ui', size: 10.5, weight: '500' },
        padding: 6,
      },
      stacked: !!opts.stacked,
    },
    y: {
      grid: { color: p.rule, drawTicks: false },
      border: { display: false, dash: [2, 3] },
      ticks: {
        color: p.ink3,
        font: { family: 'system-ui', size: 10.5, weight: '500' },
        padding: 8,
        callback: v => (opts.prefix || '') + fmtCompact(v),
      },
      stacked: !!opts.stacked,
    },
  };
}

function base(p, opts = {}) {
  return {
    responsive: true,
    maintainAspectRatio: false,
    interaction: { mode: 'index', intersect: false },
    plugins: {
      legend: opts.legend === false ? { display: false } : {
        position: 'top',
        align: 'end',
        labels: {
          boxWidth: 8, boxHeight: 8, usePointStyle: true, pointStyle: 'rect',
          padding: 14, color: p.ink2,
          font: { family: 'system-ui', size: 11, weight: '500' },
        },
      },
      tooltip: {
        backgroundColor: p.dark ? '#23262d' : '#14161a',
        titleColor: p.dark ? '#eceae4' : '#faf9f6',
        bodyColor: p.dark ? '#a8aab0' : '#d3cfc4',
        borderColor: p.dark ? '#4d515c' : 'transparent',
        borderWidth: 1,
        padding: 10,
        cornerRadius: 5,
        displayColors: true,
        boxWidth: 8, boxHeight: 8, boxPadding: 4,
        usePointStyle: true,
        titleFont: { family: 'system-ui', size: 11.5, weight: '600' },
        bodyFont: { family: 'system-ui', size: 11.5 },
        callbacks: opts.tip || {},
      },
    },
    scales: opts.noScales ? undefined : axes(p, opts),
  };
}

const MONTHS6 = ['abr', 'may', 'jun', 'jul', 'ago', 'sep'];
const SERIES = {
  income:  [3120, 2980, 3450, 3210, 3220, 3618],
  expense: [2410, 2680, 2190, 2540, 2154, 2087],
  net:     [710, 300, 1260, 670, 1066, 1531],
  worth:   [14200, 14900, 16100, 16800, 18020, 19241],
};

const money = p => ({ label: c => ` ${c.dataset.label}: ${fmt(c.raw, 2)}` });

/* ---------- Landing ---------- */
function buildLandingCharts() {
  const p = pal();

  const a = document.getElementById('heroChart');
  if (a) {
    CHARTS.hero = new Chart(a.getContext('2d'), {
      type: 'bar',
      data: {
        labels: MONTHS6,
        datasets: [
          { label: 'Entradas', data: SERIES.income, backgroundColor: p.credit, borderRadius: 2, barPercentage: .64, categoryPercentage: .7 },
          { label: 'Salidas', data: SERIES.expense, backgroundColor: p.debit, borderRadius: 2, barPercentage: .64, categoryPercentage: .7 },
        ],
      },
      options: base(p, { prefix: '', tip: money(p) }),
    });
  }

  const b = document.getElementById('lpChart1');
  if (b) {
    CHARTS.lp1 = new Chart(b.getContext('2d'), {
      type: 'bar',
      data: {
        labels: MONTHS6,
        datasets: [
          { label: 'Entradas', data: SERIES.income, backgroundColor: p.credit, borderRadius: 2, barPercentage: .66, categoryPercentage: .68, order: 2 },
          { label: 'Salidas', data: SERIES.expense, backgroundColor: p.debit, borderRadius: 2, barPercentage: .66, categoryPercentage: .68, order: 2 },
          { label: 'Neto', data: SERIES.net, type: 'line', borderColor: p.ink, borderWidth: 1.5,
            tension: 0, pointRadius: 2.5, pointBackgroundColor: p.paper, pointBorderColor: p.ink,
            pointBorderWidth: 1.5, order: 1 },
        ],
      },
      options: base(p, { tip: money(p) }),
    });
  }

  const c = document.getElementById('lpChart2');
  if (c) {
    CHARTS.lp2 = new Chart(c.getContext('2d'), {
      type: 'bar',
      data: {
        labels: ['Habitación', 'Comida', 'Viajes', 'Transporte', 'Negocio', 'Otros'],
        datasets: [{ data: [620, 412, 312, 250, 230, 263], backgroundColor: p.ramp, borderRadius: 2, barPercentage: .7 }],
      },
      options: {
        ...base(p, { legend: false }),
        indexAxis: 'y',
        scales: {
          x: { grid: { color: p.rule, drawTicks: false }, border: { display: false },
               ticks: { color: p.ink3, font: { family: 'system-ui', size: 10.5 }, callback: v => fmtCompact(v) } },
          y: { grid: { display: false }, border: { color: p.rule },
               ticks: { color: p.ink2, font: { family: 'system-ui', size: 11 } } },
        },
        plugins: { ...base(p, { legend: false }).plugins,
          tooltip: { ...base(p, {}).plugins.tooltip, callbacks: { label: c2 => ` ${fmt(c2.raw, 2)}` } } },
      },
    });
  }
}

/* ---------- Dashboard ---------- */
function buildDashCharts() {
  const p = pal();

  const cf = document.getElementById('cashflowChart');
  if (cf) {
    CHARTS.cf = new Chart(cf.getContext('2d'), {
      type: 'bar',
      data: {
        labels: MONTHS6,
        datasets: [
          { label: 'Entradas', data: SERIES.income, backgroundColor: p.credit, borderRadius: 2, barPercentage: .64, categoryPercentage: .7, order: 2 },
          { label: 'Salidas', data: SERIES.expense, backgroundColor: p.debit, borderRadius: 2, barPercentage: .64, categoryPercentage: .7, order: 2 },
          { label: 'Neto', data: SERIES.net, type: 'line', borderColor: p.ink, borderWidth: 1.5,
            tension: 0, pointRadius: 2.5, pointBackgroundColor: p.paper, pointBorderColor: p.ink,
            pointBorderWidth: 1.5, order: 1 },
        ],
      },
      options: base(p, { tip: money(p) }),
    });
  }

  const cat = document.getElementById('catBar');
  if (cat) {
    const rows = [
      ['Habitación', 620.00], ['Comida e bebida', 412.60], ['Viagem', 312.00],
      ['Fazer compra', 298.40], ['Negocio', 230.63], ['Transporte', 160.07],
      ['Digital', 104.98],
    ];
    CHARTS.cat = new Chart(cat.getContext('2d'), {
      type: 'bar',
      data: {
        labels: rows.map(r => r[0]),
        datasets: [{ data: rows.map(r => r[1]), backgroundColor: p.ramp, borderRadius: 2, barPercentage: .72 }],
      },
      options: {
        ...base(p, { legend: false }),
        indexAxis: 'y',
        scales: {
          x: { grid: { color: p.rule, drawTicks: false }, border: { display: false },
               ticks: { color: p.ink3, font: { family: 'system-ui', size: 10.5 }, callback: v => fmtCompact(v) } },
          y: { grid: { display: false }, border: { color: p.rule },
               ticks: { color: p.ink2, font: { family: 'system-ui', size: 11 } } },
        },
        plugins: { ...base(p, { legend: false }).plugins,
          tooltip: { ...base(p, {}).plugins.tooltip, callbacks: { label: c => ` ${fmt(c.raw, 2)}` } } },
      },
    });
  }
}

/* ---------- Statistics ---------- */
function buildStatsCharts() {
  const p = pal();

  const nw = document.getElementById('nwChart');
  if (nw) {
    CHARTS.nw = new Chart(nw.getContext('2d'), {
      type: 'line',
      data: {
        labels: MONTHS6,
        datasets: [{
          label: 'Patrimonio', data: SERIES.worth,
          borderColor: p.accent, backgroundColor: 'transparent',
          borderWidth: 1.75, tension: 0,
          pointRadius: 3, pointBackgroundColor: p.paper,
          pointBorderColor: p.accent, pointBorderWidth: 1.5,
        }],
      },
      options: base(p, { legend: false, tip: { label: c => ` ${fmt(c.raw, 2)}` } }),
    });
  }

  const ie = document.getElementById('ieChart');
  if (ie) {
    CHARTS.ie = new Chart(ie.getContext('2d'), {
      type: 'bar',
      data: {
        labels: MONTHS6,
        datasets: [
          { label: 'Entradas', data: SERIES.income, backgroundColor: p.credit, borderRadius: 2, barPercentage: .66, categoryPercentage: .68, order: 2 },
          { label: 'Salidas', data: SERIES.expense, backgroundColor: p.debit, borderRadius: 2, barPercentage: .66, categoryPercentage: .68, order: 2 },
          { label: 'Neto', data: SERIES.net, type: 'line', borderColor: p.ink, borderWidth: 1.5,
            tension: 0, pointRadius: 2.5, pointBackgroundColor: p.paper, pointBorderColor: p.ink,
            pointBorderWidth: 1.5, order: 1 },
        ],
      },
      options: base(p, { tip: money(p) }),
    });
  }

  const cd = document.getElementById('catDonut');
  if (cd) {
    const rows = [
      ['Habitación', 620], ['Comida e bebida', 412.60], ['Viagem', 312],
      ['Fazer compra', 298.40], ['Negocio', 230.63], ['Transporte', 160.07], ['Otros', 253.76],
    ];
    CHARTS.cd = new Chart(cd.getContext('2d'), {
      type: 'bar',
      data: {
        labels: rows.map(r => r[0]),
        datasets: [{ data: rows.map(r => r[1]), backgroundColor: p.ramp, borderRadius: 2, barPercentage: .72 }],
      },
      options: {
        ...base(p, { legend: false }),
        indexAxis: 'y',
        scales: {
          x: { grid: { color: p.rule, drawTicks: false }, border: { display: false },
               ticks: { color: p.ink3, font: { family: 'system-ui', size: 10.5 }, callback: v => fmtCompact(v) } },
          y: { grid: { display: false }, border: { color: p.rule },
               ticks: { color: p.ink2, font: { family: 'system-ui', size: 11 } } },
        },
        plugins: { ...base(p, { legend: false }).plugins,
          tooltip: { ...base(p, {}).plugins.tooltip, callbacks: { label: c => ` ${fmt(c.raw, 2)}` } } },
      },
    });
  }

  const sc = document.getElementById('ccyStack');
  if (sc) {
    CHARTS.sc = new Chart(sc.getContext('2d'), {
      type: 'bar',
      data: {
        labels: MONTHS6,
        datasets: [
          { label: 'COP',  data: [820, 910, 760, 880, 940, 938], backgroundColor: p.ramp[0] },
          { label: 'USD',  data: [640, 720, 590, 680, 520, 558], backgroundColor: p.ramp[1] },
          { label: 'USDT', data: [420, 380, 310, 410, 290, 303], backgroundColor: p.ramp[2] },
          { label: 'EUR',  data: [310, 360, 290, 340, 220, 182], backgroundColor: p.ramp[3] },
          { label: 'BRL',  data: [220, 310, 240, 230, 184, 106], backgroundColor: p.ramp[4] },
        ],
      },
      options: base(p, { stacked: true, tip: money(p) }),
    });
  }

  const dr = document.getElementById('dailyChart');
  if (dr) {
    const spend = [42, 0, 118, 64, 29, 0, 86, 215, 54, 38, 0, 72, 96, 41, 0,
                   0, 134, 58, 77, 0, 62, 189, 45, 31, 0, 88, 52, 0, 120, 69];
    const avg = spend.map((_, i) => {
      const w = spend.slice(Math.max(0, i - 6), i + 1);
      return w.reduce((a, b) => a + b, 0) / w.length;
    });
    CHARTS.daily = new Chart(dr.getContext('2d'), {
      type: 'bar',
      data: {
        labels: spend.map((_, i) => i + 1),
        datasets: [
          { label: 'Gasto del día', data: spend, backgroundColor: p.paper3,
            borderColor: p.rule, borderWidth: 1, borderRadius: 1, order: 2 },
          { label: 'Media 7 días', data: avg, type: 'line', borderColor: p.accent,
            borderWidth: 1.5, tension: 0, pointRadius: 0, order: 1 },
        ],
      },
      options: base(p, { tip: money(p) }),
    });
  }

  const wd = document.getElementById('weekdayChart');
  if (wd) {
    CHARTS.wd = new Chart(wd.getContext('2d'), {
      type: 'bar',
      data: {
        labels: ['lun', 'mar', 'mié', 'jue', 'vie', 'sáb', 'dom'],
        datasets: [
          { label: 'Este mes', data: [62, 48, 71, 55, 128, 164, 89],
            backgroundColor: p.accent, borderRadius: 2, barPercentage: .58, categoryPercentage: .7 },
          { label: 'Mes anterior', data: [71, 55, 64, 68, 112, 142, 96],
            backgroundColor: p.paper3, borderColor: p.rule, borderWidth: 1,
            borderRadius: 2, barPercentage: .58, categoryPercentage: .7 },
        ],
      },
      options: base(p, { tip: money(p) }),
    });
  }

  const bg = document.getElementById('budgetChart');
  if (bg) {
    const rows = BUDGETS.map(b => ({ ...b, c: catById(b.cat) }));
    CHARTS.bg = new Chart(bg.getContext('2d'), {
      type: 'bar',
      data: {
        labels: rows.map(r => r.c.name),
        datasets: [
          { label: 'Gastado', data: rows.map(r => r.spent),
            backgroundColor: rows.map(r => (r.spent > r.limit ? p.debit : p.accent)),
            borderRadius: 2, barPercentage: .6 },
          { label: 'Límite', data: rows.map(r => r.limit),
            backgroundColor: p.paper3, borderColor: p.rule, borderWidth: 1,
            borderRadius: 2, barPercentage: .6 },
        ],
      },
      options: {
        ...base(p),
        indexAxis: 'y',
        scales: {
          x: { grid: { color: p.rule, drawTicks: false }, border: { display: false },
               ticks: { color: p.ink3, font: { family: 'system-ui', size: 10.5 }, callback: v => fmtCompact(v) } },
          y: { grid: { display: false }, border: { color: p.rule },
               ticks: { color: p.ink2, font: { family: 'system-ui', size: 11 } } },
        },
      },
    });
  }

  const fx = document.getElementById('fxChart');
  if (fx) {
    const data = [-84, 132, -46, 218, -91, 176];
    CHARTS.fx = new Chart(fx.getContext('2d'), {
      type: 'bar',
      data: {
        labels: MONTHS6,
        datasets: [{
          label: 'Efecto de cambio', data,
          backgroundColor: data.map(v => (v >= 0 ? p.credit : p.debit)),
          borderRadius: 2, barPercentage: .56,
        }],
      },
      options: base(p, {
        legend: false,
        tip: { label: c => ` ${c.raw >= 0 ? '+' : '−'}${fmt(Math.abs(c.raw), 2)}` },
      }),
    });
  }
}
