/* ============================================================
   QuickFinance — Demo data layer
   Static mock data used by every page of the prototype.
   In the PHP/Laravel build this is replaced by API responses.
   ============================================================ */

/* ---------- Currencies ---------- */
// base = the user's reporting currency (everything is normalised to it)
const CURRENCIES = [
  { code:'USD', name:'US Dollar',        sym:'$',   type:'fiat',   dec:2, rate:1,        flag:'🇺🇸' },
  { code:'EUR', name:'Euro',             sym:'€',   type:'fiat',   dec:2, rate:1.0850,   flag:'🇪🇺' },
  { code:'COP', name:'Peso Colombiano',  sym:'$',   type:'fiat',   dec:0, rate:0.0002558, flag:'🇨🇴' },
  { code:'MXN', name:'Peso Mexicano',    sym:'$',   type:'fiat',   dec:2, rate:0.0540,   flag:'🇲🇽' },
  { code:'BRL', name:'Real Brasileiro',  sym:'R$',  type:'fiat',   dec:2, rate:0.1845,   flag:'🇧🇷' },
  { code:'ARS', name:'Peso Argentino',   sym:'$',   type:'fiat',   dec:2, rate:0.00098,  flag:'🇦🇷' },
  { code:'GBP', name:'Pound Sterling',   sym:'£',   type:'fiat',   dec:2, rate:1.2680,   flag:'🇬🇧' },
  { code:'THB', name:'Thai Baht',        sym:'฿',   type:'fiat',   dec:2, rate:0.0288,   flag:'🇹🇭' },
  { code:'USDT',name:'Tether',           sym:'₮',   type:'stable', dec:2, rate:0.9998,   flag:'🪙' },
  { code:'USDC',name:'USD Coin',         sym:'$',   type:'stable', dec:2, rate:1.0001,   flag:'🪙' },
  { code:'BTC', name:'Bitcoin',          sym:'₿',   type:'crypto', dec:8, rate:64820.00, flag:'🪙' },
  { code:'ETH', name:'Ethereum',         sym:'Ξ',   type:'crypto', dec:6, rate:3155.40,  flag:'🪙' },
];
const BASE_CCY = 'USD';
const ccy = c => CURRENCIES.find(x => x.code === c) || CURRENCIES[0];

/* ---------- Categories ----------
   Sourced 1:1 from the user's current app (40 expense / 13 income). */
const CATS_EXPENSE = [
  { id:'e01', name:'Pérdida cripto',        icon:'bi-graph-down-arrow',    color:'#8b5cf6', group:'Finanzas',   budget:0,   sys:false },
  { id:'e02', name:'Gasolina',              icon:'bi-fuel-pump-fill',      color:'#f43f5e', group:'Transporte', budget:180, sys:true },
  { id:'e03', name:'Crédito',               icon:'bi-credit-card-2-back',  color:'#f59e0b', group:'Finanzas',   budget:0,   sys:true },
  { id:'e04', name:'Pago servicios',        icon:'bi-receipt-cutoff',      color:'#3a62f0', group:'Hogar',      budget:220, sys:true },
  { id:'e05', name:'Gastos del shop',       icon:'bi-shop',                color:'#06b6d4', group:'Negocio',    budget:400, sys:false },
  { id:'e06', name:'Trámites',              icon:'bi-file-earmark-text',   color:'#8b5cf6', group:'Otros',      budget:0,   sys:false },
  { id:'e07', name:'Comisiones',            icon:'bi-percent',             color:'#f59e0b', group:'Finanzas',   budget:60,  sys:true },
  { id:'e08', name:'Tarjeta de créd.',      icon:'bi-credit-card',         color:'#fb7185', group:'Finanzas',   budget:0,   sys:true },
  { id:'e09', name:'Banco',                 icon:'bi-bank2',               color:'#f59e0b', group:'Finanzas',   budget:40,  sys:true },
  { id:'e10', name:'Préstamo',              icon:'bi-cash-stack',          color:'#10b981', group:'Finanzas',   budget:0,   sys:true },
  { id:'e11', name:'Transferencia',         icon:'bi-arrow-left-right',    color:'#06b6d4', group:'Finanzas',   budget:0,   sys:true },
  { id:'e12', name:'Comida e bebida',       icon:'bi-cup-straw',           color:'#10b981', group:'Alimentación',budget:520,sys:true },
  { id:'e13', name:'Roupas',                icon:'bi-bag-heart',           color:'#2dd4a7', group:'Compras',    budget:150, sys:true },
  { id:'e14', name:'Frutas',                icon:'bi-apple',               color:'#f43f5e', group:'Alimentación',budget:80, sys:true },
  { id:'e15', name:'Fazer compra',          icon:'bi-cart3',               color:'#10b981', group:'Alimentación',budget:340,sys:true },
  { id:'e16', name:'Transporte',            icon:'bi-bus-front',           color:'#10b981', group:'Transporte', budget:160, sys:true },
  { id:'e17', name:'Habitação',             icon:'bi-house-door-fill',     color:'#f59e0b', group:'Hogar',      budget:900, sys:true },
  { id:'e18', name:'Viagem',                icon:'bi-airplane-fill',       color:'#3a62f0', group:'Viajes',     budget:600, sys:true },
  { id:'e19', name:'Bebidas',               icon:'bi-cup-hot-fill',        color:'#8b5cf6', group:'Alimentación',budget:90, sys:true },
  { id:'e20', name:'Conta de serviço púb.', icon:'bi-droplet-fill',        color:'#06b6d4', group:'Hogar',      budget:130, sys:true },
  { id:'e21', name:'Presente',              icon:'bi-gift-fill',           color:'#f43f5e', group:'Otros',      budget:70,  sys:true },
  { id:'e22', name:'Educação',              icon:'bi-mortarboard-fill',    color:'#f59e0b', group:'Personal',   budget:200, sys:true },
  { id:'e23', name:'Legumes',               icon:'bi-flower1',             color:'#10b981', group:'Alimentación',budget:60, sys:true },
  { id:'e24', name:'Lanches',               icon:'bi-egg-fried',           color:'#f43f5e', group:'Alimentación',budget:110,sys:true },
  { id:'e25', name:'Conta de telefone',     icon:'bi-phone-fill',          color:'#10b981', group:'Hogar',      budget:45,  sys:true },
  { id:'e26', name:'Infantil',              icon:'bi-balloon-fill',        color:'#8b5cf6', group:'Familia',    budget:0,   sys:true },
  { id:'e27', name:'Desporto',              icon:'bi-bicycle',             color:'#06b6d4', group:'Personal',   budget:75,  sys:true },
  { id:'e28', name:'Imposto',               icon:'bi-file-earmark-ruled',  color:'#f43f5e', group:'Finanzas',   budget:0,   sys:true },
  { id:'e29', name:'Digital',               icon:'bi-display',             color:'#3a62f0', group:'Suscripciones',budget:95,sys:true },
  { id:'e30', name:'Saúde',                 icon:'bi-heart-pulse-fill',    color:'#f43f5e', group:'Salud',      budget:180, sys:true },
  { id:'e31', name:'Entretenimento',        icon:'bi-controller',          color:'#8b5cf6', group:'Ocio',       budget:140, sys:true },
  { id:'e32', name:'Automóvel',             icon:'bi-car-front-fill',      color:'#8b5cf6', group:'Transporte', budget:250, sys:true },
  { id:'e33', name:'Social',                icon:'bi-people-fill',         color:'#f59e0b', group:'Ocio',       budget:160, sys:true },
  { id:'e34', name:'Seguro',                icon:'bi-shield-check',        color:'#8b5cf6', group:'Finanzas',   budget:120, sys:true },
  { id:'e35', name:'Escritório',            icon:'bi-pencil-fill',         color:'#3a62f0', group:'Negocio',    budget:80,  sys:true },
  { id:'e36', name:'Livro',                 icon:'bi-book-fill',           color:'#3a62f0', group:'Personal',   budget:40,  sys:true },
  { id:'e37', name:'Cigarro',               icon:'bi-fire',                color:'#f43f5e', group:'Personal',   budget:0,   sys:true },
  { id:'e38', name:'Animal de estimação',   icon:'bi-heart-fill',          color:'#fb7185', group:'Familia',    budget:90,  sys:true },
  { id:'e39', name:'Beleza',                icon:'bi-scissors',            color:'#f43f5e', group:'Personal',   budget:70,  sys:true },
  { id:'e40', name:'Hamburger',             icon:'bi-basket2-fill',        color:'#f59e0b', group:'Alimentación',budget:60, sys:true },
];

const CATS_INCOME = [
  { id:'i01', name:'Ganancia BTC',     icon:'bi-currency-bitcoin',    color:'#8b5cf6', group:'Inversión', sys:false },
  { id:'i02', name:'Devol. préstamo',  icon:'bi-arrow-return-left',   color:'#f59e0b', group:'Finanzas',  sys:true },
  { id:'i03', name:'Préstamo',         icon:'bi-credit-card-2-front', color:'#f59e0b', group:'Finanzas',  sys:true },
  { id:'i04', name:'Crédito',          icon:'bi-calculator-fill',     color:'#3a62f0', group:'Finanzas',  sys:true },
  { id:'i05', name:'Renda',            icon:'bi-house-check-fill',    color:'#06b6d4', group:'Pasivo',    sys:true },
  { id:'i06', name:'Donação',          icon:'bi-box2-heart-fill',     color:'#10b981', group:'Otros',     sys:true },
  { id:'i07', name:'Dividendos',       icon:'bi-graph-up-arrow',      color:'#10b981', group:'Inversión', sys:true },
  { id:'i08', name:'Restituição',      icon:'bi-arrow-counterclockwise',color:'#8b5cf6',group:'Finanzas', sys:true },
  { id:'i09', name:'Salário',          icon:'bi-wallet-fill',         color:'#f43f5e', group:'Trabajo',   sys:true },
  { id:'i10', name:'Venda',            icon:'bi-tag-fill',            color:'#3a62f0', group:'Negocio',   sys:true },
  { id:'i11', name:'Prêmio',           icon:'bi-trophy-fill',         color:'#f59e0b', group:'Otros',     sys:true },
  { id:'i12', name:'Cupão',            icon:'bi-ticket-perforated-fill',color:'#f43f5e',group:'Otros',    sys:true },
  { id:'i13', name:'Outro',            icon:'bi-grid-fill',           color:'#fb7185', group:'Otros',     sys:true },
];

const catById = id => [...CATS_EXPENSE, ...CATS_INCOME].find(c => c.id === id)
  || { name:'Sin categoría', icon:'bi-three-dots', color:'#94a3b8' };

/* ---------- Accounts / wallets ---------- */
const ACCOUNTS = [
  { id:'a1', name:'Bancolombia Ahorros', kind:'bank',    ccy:'COP',  bal: 4820000,  icon:'bi-bank2',            color:'#f59e0b', last:'4471' },
  { id:'a2', name:'Wise Multi-currency', kind:'bank',    ccy:'EUR',  bal: 1245.80,  icon:'bi-globe2',           color:'#10b981', last:'8820' },
  { id:'a3', name:'Nu Bank',             kind:'bank',    ccy:'BRL',  bal: 2160.40,  icon:'bi-bank',             color:'#8b5cf6', last:'0192' },
  { id:'a4', name:'Revolut',             kind:'card',    ccy:'USD',  bal: 986.22,   icon:'bi-credit-card-fill', color:'#3a62f0', last:'3310' },
  { id:'a5', name:'Binance',             kind:'exchange',ccy:'USDT', bal: 5420.00,  icon:'bi-currency-exchange',color:'#f59e0b', last:'—'    },
  { id:'a6', name:'Ledger Cold Wallet',  kind:'crypto',  ccy:'BTC',  bal: 0.14820,  icon:'bi-safe2-fill',       color:'#06b6d4', last:'—'    },
  { id:'a7', name:'Efectivo COP',        kind:'cash',    ccy:'COP',  bal: 340000,   icon:'bi-cash-coin',        color:'#2dd4a7', last:'—'    },
  { id:'a8', name:'Efectivo USD',        kind:'cash',    ccy:'USD',  bal: 210.00,   icon:'bi-cash',             color:'#10b981', last:'—'    },
];
const acctById = id => ACCOUNTS.find(a => a.id === id) || { name:'—', icon:'bi-wallet2', color:'#94a3b8' };

const ACCOUNT_KINDS = {
  bank:    { label:'Cuenta bancaria', icon:'bi-bank2' },
  card:    { label:'Tarjeta',         icon:'bi-credit-card-fill' },
  cash:    { label:'Efectivo',        icon:'bi-cash-coin' },
  exchange:{ label:'Exchange',        icon:'bi-currency-exchange' },
  crypto:  { label:'Wallet cripto',   icon:'bi-safe2-fill' },
};

/* ---------- Transaction types ---------- */
/* Movement types. Colour comes from the ledger's money roles:
   out is debit, in is credit, and the three paired types are
   structural, so they take the accent rather than a hue of
   their own. */
const TX_TYPES = {
  expense:    { label:'Gasto',         color:'var(--debit)',  sign:-1 },
  income:     { label:'Ingreso',       color:'var(--credit)', sign: 1 },
  transfer:   { label:'Traspaso',      color:'var(--accent)', sign: 0 },
  conversion: { label:'Conversión',    color:'var(--accent)', sign: 0 },
  trade:      { label:'Cripto',        color:'var(--accent)', sign: 0 },
};

/* Adjustment sub-types — the "small stuff" (fees, cashback, interest…) */
const ADJ_TYPES = [
  { id:'fee',      label:'Comisión',        icon:'bi-percent',            color:'#f59e0b', dir:'expense', hint:'Cargo del banco, exchange o plataforma' },
  { id:'cashback', label:'Cashback',        icon:'bi-arrow-counterclockwise', color:'#10b981', dir:'income', hint:'Devolución sobre una compra previa' },
  { id:'interest', label:'Interés ganado',  icon:'bi-piggy-bank-fill',    color:'#2dd4a7', dir:'income',  hint:'Rendimiento de ahorro o staking' },
  { id:'charge',   label:'Interés pagado',  icon:'bi-graph-down-arrow',   color:'#f43f5e', dir:'expense', hint:'Intereses de tarjeta o préstamo' },
  { id:'refund',   label:'Reembolso',       icon:'bi-arrow-return-left',  color:'#3a62f0', dir:'income',  hint:'Devolución total o parcial' },
  { id:'rounding', label:'Ajuste de saldo', icon:'bi-sliders',            color:'#8b5cf6', dir:'both',    hint:'Cuadra el saldo real con el registrado' },
];

/* ---------- Transactions ---------- */
// amt is always in the transaction's own currency; base = converted to USD
const TX = [
  { id:1,  d:'2026-09-14', type:'expense', cat:'e12', desc:'Almuerzo — Café Quindío', acct:'a1', amt:38000,  ccy:'COP',  base:9.35,   tags:['nomad'], note:'', merch:'Café Quindío' },
  { id:2,  d:'2026-09-14', type:'expense', cat:'e29', desc:'Suscripción Figma',       acct:'a4', amt:15.00,  ccy:'USD',  base:15.00,  tags:['work','recurrente'], recur:true },
  { id:3,  d:'2026-09-14', type:'income',  cat:'i09', desc:'Salario — Acme Corp',     acct:'a5', amt:2400.00,ccy:'USDT', base:2399.52,tags:['work'] },
  { id:4,  d:'2026-09-13', type:'expense', cat:'e16', desc:'Uber al aeropuerto',      acct:'a4', amt:18.40,  ccy:'USD',  base:18.40,  tags:['viaje'] },
  { id:5,  d:'2026-09-13', type:'conversion', desc:'USDT → COP',                      acct:'a5', to:'a1', amt:500.00, ccy:'USDT', toAmt:1955000, toCcy:'COP', base:499.90, rate:3910, fee:2.50, feeCcy:'USDT' },
  { id:6,  d:'2026-09-13', type:'expense', cat:'e07', desc:'Comisión retiro ATM',     acct:'a1', amt:7500,   ccy:'COP',  base:1.85,   adj:'fee' },
  { id:7,  d:'2026-09-12', type:'expense', cat:'e17', desc:'Airbnb Medellín — Sept',  acct:'a4', amt:620.00, ccy:'USD',  base:620.00, tags:['nomad','vivienda'] },
  { id:8,  d:'2026-09-12', type:'income',  cat:'i13', desc:'Cashback Revolut',        acct:'a4', amt:4.80,   ccy:'USD',  base:4.80,   adj:'cashback' },
  { id:9,  d:'2026-09-11', type:'trade',   desc:'Compra BTC',                          acct:'a5', to:'a6', amt:1000.00,ccy:'USDT', toAmt:0.01542, toCcy:'BTC', base:999.80, rate:64850, fee:1.00, feeCcy:'USDT' },
  { id:10, d:'2026-09-11', type:'expense', cat:'e02', desc:'Gasolina',                acct:'a7', amt:145000, ccy:'COP',  base:35.67,  tags:['auto'] },
  { id:11, d:'2026-09-10', type:'expense', cat:'e31', desc:'Netflix',                 acct:'a4', amt:13.99,  ccy:'USD',  base:13.99,  recur:true, tags:['recurrente'] },
  { id:12, d:'2026-09-10', type:'income',  cat:'i07', desc:'Dividendos VOO',          acct:'a4', amt:86.20,  ccy:'USD',  base:86.20,  tags:['inversión'] },
  { id:13, d:'2026-09-09', type:'expense', cat:'e15', desc:'Mercado Éxito',           acct:'a1', amt:284300, ccy:'COP',  base:69.94,  tags:[] },
  { id:14, d:'2026-09-09', type:'transfer',desc:'Wise → Efectivo USD',                acct:'a2', to:'a8', amt:200.00, ccy:'EUR', toAmt:214.60, toCcy:'USD', base:217.00, rate:1.073, fee:1.80, feeCcy:'EUR' },
  { id:15, d:'2026-09-08', type:'expense', cat:'e30', desc:'Consulta médica',         acct:'a3', amt:320.00, ccy:'BRL',  base:59.04,  tags:['salud'] },
  { id:16, d:'2026-09-08', type:'income',  cat:'i10', desc:'Venta freelance — logo',  acct:'a2', amt:450.00, ccy:'EUR',  base:488.25, tags:['work'] },
  { id:17, d:'2026-09-07', type:'expense', cat:'e18', desc:'Vuelo BOG → GRU',         acct:'a4', amt:312.00, ccy:'USD',  base:312.00, tags:['viaje'] },
  { id:18, d:'2026-09-07', type:'expense', cat:'e19', desc:'Café especialidad',       acct:'a7', amt:18000,  ccy:'COP',  base:4.43 },
  { id:19, d:'2026-09-06', type:'income',  cat:'i05', desc:'Renta apartamento',       acct:'a1', amt:1800000,ccy:'COP',  base:442.80, tags:['pasivo'] },
  { id:20, d:'2026-09-06', type:'expense', cat:'e25', desc:'Plan móvil Claro',        acct:'a1', amt:68000,  ccy:'COP',  base:16.73,  recur:true },
  { id:21, d:'2026-09-05', type:'expense', cat:'e13', desc:'Zapatillas running',      acct:'a4', amt:89.90,  ccy:'USD',  base:89.90,  tags:['compras'] },
  { id:22, d:'2026-09-05', type:'income',  cat:'i13', desc:'Interés cuenta ahorro',   acct:'a5', amt:12.40,  ccy:'USDT', base:12.40,  adj:'interest' },
  { id:23, d:'2026-09-04', type:'expense', cat:'e33', desc:'Cena con amigos',         acct:'a1', amt:156000, ccy:'COP',  base:38.38,  tags:['social'] },
  { id:24, d:'2026-09-04', type:'trade',   desc:'Venta USDC',                          acct:'a5', to:'a4', amt:300.00, ccy:'USDC', toAmt:299.85, toCcy:'USD', base:300.03, rate:0.9995, fee:0.30, feeCcy:'USDC' },
  { id:25, d:'2026-09-03', type:'expense', cat:'e05', desc:'Stock para la tienda',    acct:'a3', amt:1250.00,ccy:'BRL',  base:230.63, tags:['negocio'] },
  { id:26, d:'2026-09-03', type:'expense', cat:'e35', desc:'Coworking mensual',       acct:'a2', amt:180.00, ccy:'EUR',  base:195.30, recur:true, tags:['work','nomad'] },
  { id:27, d:'2026-09-02', type:'expense', cat:'e34', desc:'Seguro viaje anual',      acct:'a4', amt:240.00, ccy:'USD',  base:240.00, tags:['viaje'] },
  { id:28, d:'2026-09-02', type:'income',  cat:'i01', desc:'Ganancia trade BTC',      acct:'a5', amt:184.60, ccy:'USDT', base:184.56, tags:['cripto'] },
  { id:29, d:'2026-09-01', type:'expense', cat:'e22', desc:'Curso online',            acct:'a4', amt:49.00,  ccy:'USD',  base:49.00,  tags:['educación'] },
  { id:30, d:'2026-09-01', type:'expense', cat:'e20', desc:'Servicios públicos',      acct:'a1', amt:210000, ccy:'COP',  base:51.66,  recur:true },
];

/* ---------- Currency balances (multi-currency wallet view) ---------- */
const CCY_BAL = [
  { code:'COP',  bal: 5160000,  inflow: 1800000, outflow: 938800,  base:1269.36, chg: 4.2 },
  { code:'USDT', bal: 5420.00,  inflow: 2597.00, outflow: 1303.50, base:5418.92, chg:12.8 },
  { code:'USD',  bal: 1196.22,  inflow: 390.85,  outflow: 1358.29, base:1196.22, chg:-8.1 },
  { code:'EUR',  bal: 1245.80,  inflow: 450.00,  outflow: 381.80,  base:1351.69, chg: 2.4 },
  { code:'BRL',  bal: 2160.40,  inflow: 0,       outflow: 1570.00, base: 398.59, chg:-6.7 },
  { code:'BTC',  bal: 0.14820,  inflow: 0.01542, outflow: 0,       base:9606.32, chg: 3.9 },
];

/* ---------- Budgets ---------- */
const BUDGETS = [
  { cat:'e12', limit:520, spent:412.60 },
  { cat:'e17', limit:900, spent:620.00 },
  { cat:'e15', limit:340, spent:298.40 },
  { cat:'e18', limit:600, spent:312.00 },
  { cat:'e29', limit: 95, spent:104.98 },
  { cat:'e32', limit:250, spent: 35.67 },
];

/* ---------- Icon palette for the category editor ---------- */
const ICON_SET = [
  'bi-cup-straw','bi-cart3','bi-house-door-fill','bi-car-front-fill','bi-airplane-fill',
  'bi-heart-pulse-fill','bi-bag-heart','bi-controller','bi-mortarboard-fill','bi-phone-fill',
  'bi-fuel-pump-fill','bi-bus-front','bi-bicycle','bi-basket2-fill','bi-egg-fried',
  'bi-apple','bi-flower1','bi-cup-hot-fill','bi-gift-fill','bi-people-fill',
  'bi-shield-check','bi-pencil-fill','bi-book-fill','bi-fire','bi-heart-fill',
  'bi-scissors','bi-balloon-fill','bi-droplet-fill','bi-display','bi-shop',
  'bi-bank2','bi-credit-card','bi-cash-stack','bi-wallet-fill','bi-piggy-bank-fill',
  'bi-currency-bitcoin','bi-graph-up-arrow','bi-graph-down-arrow','bi-percent','bi-coin',
  'bi-trophy-fill','bi-ticket-perforated-fill','bi-tag-fill','bi-briefcase-fill','bi-tools',
  'bi-camera-fill','bi-music-note-beamed','bi-film','bi-palette-fill','bi-globe2',
  'bi-suitcase-lg-fill','bi-umbrella-fill','bi-tree-fill','bi-lightning-charge-fill','bi-grid-fill',
];

const COLOR_SET = [
  '#f43f5e','#fb7185','#f59e0b','#fbbf24','#10b981','#2dd4a7',
  '#06b6d4','#0ea5e9','#3a62f0','#5d87fc','#8b5cf6','#a78bfa',
  '#ec4899','#f97316','#84cc16','#14b8a6','#6366f1','#64748b',
];

/* ---------- Saved views / quick filters ---------- */
const SAVED_VIEWS = [
  { id:'v1', name:'Gastos nómada',   icon:'bi-globe2',      n:42 },
  { id:'v2', name:'Todo en cripto',  icon:'bi-coin',        n:18 },
  { id:'v3', name:'Recurrentes',     icon:'bi-arrow-repeat',n: 9 },
  { id:'v4', name:'Sin categorizar', icon:'bi-question-circle', n:3 },
];
