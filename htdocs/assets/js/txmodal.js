/* ============================================================
   QuickFinance — movement entry
   One form, five movement types. Paired types (traspaso,
   conversión, cripto) swap in the two-sided ledger entry.
   ============================================================ */

const TXM = { type: 'expense', adj: null };

function txmCats(kind) {
  const list = kind === 'income' ? CATS_INCOME : CATS_EXPENSE;
  const groups = {};
  list.forEach(c => { (groups[c.group] ||= []).push(c); });
  return Object.entries(groups).map(([g, items]) => `
    <optgroup label="${g}">
      ${items.map(c => `<option value="${c.id}">${c.name}</option>`).join('')}
    </optgroup>`).join('');
}

function txmCcys(sel) {
  const groups = { fiat: 'Fiat', stable: 'Stablecoins', crypto: 'Cripto' };
  return Object.keys(groups).map(t => `
    <optgroup label="${groups[t]}">
      ${CURRENCIES.filter(c => c.type === t).map(c =>
        `<option value="${c.code}"${c.code === sel ? ' selected' : ''}>${c.code}</option>`).join('')}
    </optgroup>`).join('');
}

function txmAccts(sel) {
  return ACCOUNTS.map(a =>
    `<option value="${a.id}"${a.id === sel ? ' selected' : ''}>${a.name} · ${a.ccy}</option>`).join('');
}

function renderTxModal() {
  return `
<div class="veil" id="txModal" role="dialog" aria-modal="true" aria-labelledby="txmTitle">
  <div class="dlg dlg-md" onclick="event.stopPropagation()">

    <div class="dlg-hd">
      <div>
        <h2 id="txmTitle" class="sheet-title">Registrar gasto</h2>
        <div class="sub">Asiento nuevo en el libro</div>
      </div>
      <button class="btn btn-quiet btn-icon" onclick="closeModal('txModal')" aria-label="Cerrar">
        <i class="bi bi-x-lg"></i>
      </button>
    </div>

    <div class="dlg-bd">

      <div class="field">
        <div class="seg seg-block" id="txmTypes">
          ${Object.entries(TX_TYPES).map(([k, t], i) => `
            <button type="button"${i === 0 ? ' class="on"' : ''} data-type="${k}"
                    onclick="txmSetType('${k}')">${t.label}</button>`).join('')}
        </div>
      </div>

      <!-- ===== Single-sided entry ===== -->
      <div id="txmSingle">

        <div class="field">
          <label class="lbl" for="txmAmount">Importe <span class="req">*</span></label>
          <div class="joint">
            <input class="inp inp-amount" id="txmAmount" type="text" inputmode="decimal"
                   placeholder="0,00" autocomplete="off">
            <select class="unit" id="txmCcy" onchange="txmRate()" aria-label="Divisa">
              ${txmCcys('COP')}
            </select>
          </div>
          <span class="hint" id="txmConv"></span>
        </div>

        <div class="g g-2 g-tight">
          <div class="field">
            <label class="lbl" for="txmCat">Categoría <span class="req">*</span></label>
            <select class="sel" id="txmCat">
              <option value="">Sin asignar</option>
              ${txmCats('expense')}
            </select>
          </div>
          <div class="field">
            <label class="lbl" for="txmDate">Fecha <span class="req">*</span></label>
            <input class="inp" id="txmDate" type="date" value="2026-09-14">
          </div>
        </div>

        <div class="field">
          <label class="lbl" for="txmDesc">Concepto</label>
          <input class="inp" id="txmDesc" type="text" placeholder="Almuerzo en Café Quindío"
                 autocomplete="off">
        </div>

        <div class="field">
          <label class="lbl" for="txmAcct">Cuenta</label>
          <select class="sel" id="txmAcct">${txmAccts('a1')}</select>
        </div>

        <details id="txmMore" style="border-top:1px solid var(--rule-hair);padding-top:var(--s-4)">
          <summary style="cursor:pointer;font-size:var(--t-fine);color:var(--ink-2);
                          list-style:none;display:flex;align-items:center;gap:var(--s-2)">
            <i class="bi bi-chevron-right" style="font-size:10px"></i> Detalle adicional
          </summary>

          <div style="padding-top:var(--s-4)">
            <div class="g g-2 g-tight">
              <div class="field">
                <label class="lbl" for="txmMerch">Comercio <span class="opt">opcional</span></label>
                <input class="inp" id="txmMerch" type="text" placeholder="Éxito" autocomplete="off">
              </div>
              <div class="field">
                <label class="lbl" for="txmCard">Tarjeta <span class="opt">opcional</span></label>
                <select class="sel" id="txmCard">
                  <option value="">Ninguna</option>
                  <option>Revolut ···3310</option>
                  <option>Bancolombia ···4471</option>
                  <option>Nu ···0192</option>
                  <option>Wise ···8820</option>
                </select>
              </div>
            </div>

            <div class="field">
              <label class="lbl">Naturaleza del asiento <span class="opt">comisión, cashback, interés</span></label>
              <div class="d-flex flex-wrap gap-2">
                ${ADJ_TYPES.map(a => `
                  <button type="button" class="chip" data-adj="${a.id}"
                          onclick="txmSetAdj('${a.id}', this)" title="${a.hint}">${a.label}</button>`).join('')}
              </div>
              <span class="hint">
                Un asiento marcado así entra en el saldo pero queda fuera de las medias de gasto.
              </span>
            </div>

            <div class="field">
              <label class="lbl" for="txmTags">Etiquetas <span class="opt">opcional</span></label>
              <input class="inp" id="txmTags" type="text" placeholder="nomad, trabajo" autocomplete="off">
              <span class="hint">Separadas por comas. Para cortes puntuales — un viaje, un proyecto.</span>
            </div>

            <div class="field">
              <label class="lbl" for="txmNote">Nota <span class="opt">opcional</span></label>
              <textarea class="inp" id="txmNote" rows="2"></textarea>
            </div>

            <label class="d-flex align-items-center gap-3 mb-3" style="cursor:pointer">
              <span class="switch"><input type="checkbox" id="txmRecur"><span class="tr"></span></span>
              <span class="t-body">Se repite cada mes</span>
            </label>
            <label class="d-flex align-items-center gap-3" style="cursor:pointer">
              <span class="switch"><input type="checkbox" id="txmExcl"><span class="tr"></span></span>
              <span class="t-body">Excluir de las estadísticas</span>
            </label>
          </div>
        </details>
      </div>

      <!-- ===== Two-sided entry ===== -->
      <div id="txmPaired" hidden>

        <!-- The ledger's two columns, ruled. -->
        <div style="border:1px solid var(--rule);border-radius:var(--r-3);overflow:hidden;
                    margin-bottom:var(--s-4)">
          <div style="display:grid;grid-template-columns:1fr 1fr">

            <div style="padding:var(--s-4);border-right:1px solid var(--rule)">
              <div class="colhead" style="margin-bottom:var(--s-3)">Sale</div>
              <div class="field" style="margin-bottom:var(--s-3)">
                <select class="sel" id="txmFromAcct" aria-label="Cuenta de origen">
                  ${txmAccts('a5')}
                </select>
              </div>
              <div class="joint">
                <input class="inp inp-amount" id="txmOutAmt" type="text" inputmode="decimal"
                       placeholder="0,00" oninput="txmCalc()" autocomplete="off"
                       style="font-size:var(--t-lead)">
                <select class="unit" id="txmOutCcy" onchange="txmCalc()" aria-label="Divisa de origen">
                  ${txmCcys('USDT')}
                </select>
              </div>
            </div>

            <div style="padding:var(--s-4)">
              <div class="colhead" style="margin-bottom:var(--s-3)">Entra</div>
              <div class="field" style="margin-bottom:var(--s-3)">
                <select class="sel" id="txmToAcct" aria-label="Cuenta de destino">
                  ${txmAccts('a1')}
                </select>
              </div>
              <div class="joint">
                <input class="inp inp-amount" id="txmInAmt" type="text" inputmode="decimal"
                       placeholder="0,00" oninput="txmCalcRate()" autocomplete="off"
                       style="font-size:var(--t-lead)">
                <select class="unit" id="txmInCcy" onchange="txmCalc()" aria-label="Divisa de destino">
                  ${txmCcys('COP')}
                </select>
              </div>
            </div>
          </div>

          <!-- Rate, read as a ledger footing. -->
          <div style="border-top:1px solid var(--rule);background:var(--paper-2);padding:var(--s-3) var(--s-4)">
            <div class="d-flex align-items-baseline justify-content-between gap-3">
              <span class="t-fine ink-2">Tasa aplicada</span>
              <span class="fig w-600" id="txmRateOut">—</span>
            </div>
            <div class="d-flex align-items-baseline justify-content-between gap-3" style="margin-top:var(--s-1)">
              <span class="t-fine ink-3">Mercado hoy</span>
              <span class="fig t-fine ink-3" id="txmRateMkt">—</span>
            </div>
            <div class="d-flex align-items-baseline justify-content-between gap-3"
                 style="margin-top:var(--s-2);padding-top:var(--s-2);border-top:1px solid var(--rule-hair)">
              <span class="t-fine ink-3">Diferencia</span>
              <span class="fig t-fine w-600" id="txmSpread">—</span>
            </div>
          </div>
        </div>

        <div class="g g-2 g-tight">
          <div class="field">
            <label class="lbl" for="txmFee">Comisión <span class="opt">opcional</span></label>
            <div class="joint">
              <input class="inp inp-num" id="txmFee" type="text" inputmode="decimal"
                     placeholder="0,00" autocomplete="off">
              <select class="unit" id="txmFeeCcy" aria-label="Divisa de la comisión">
                ${txmCcys('USDT')}
              </select>
            </div>
          </div>
          <div class="field">
            <label class="lbl" for="txmPairDate">Fecha <span class="req">*</span></label>
            <input class="inp" id="txmPairDate" type="date" value="2026-09-14">
          </div>
        </div>

        <div class="field">
          <label class="lbl" for="txmPairDesc">Concepto</label>
          <input class="inp" id="txmPairDesc" type="text" autocomplete="off"
                 placeholder="Retiro a pesos para gastos del mes">
        </div>

        <p class="hint" id="txmPairNote" style="border-left:1px solid var(--rule);
           padding-left:var(--s-3);margin-top:var(--s-4)"></p>
      </div>

    </div>

    <div class="dlg-ft">
      <button class="btn btn-quiet start" onclick="closeModal('txModal')">Cancelar</button>
      <button class="btn btn-outline" onclick="txmSave(true)">Guardar y seguir</button>
      <button class="btn btn-primary" onclick="txmSave(false)">Guardar</button>
    </div>
  </div>
</div>`;
}

/* ---------- Behaviour ---------- */
function txmSetType(t) {
  TXM.type = t;
  document.querySelectorAll('#txmTypes button').forEach(b =>
    b.classList.toggle('on', b.dataset.type === t));

  const paired = ['transfer', 'conversion', 'trade'].includes(t);
  document.getElementById('txmSingle').hidden = paired;
  document.getElementById('txmPaired').hidden = !paired;
  document.getElementById('txmTitle').textContent = 'Registrar ' + TX_TYPES[t].label.toLowerCase();

  if (!paired) {
    document.getElementById('txmCat').innerHTML =
      '<option value="">Sin asignar</option>' + txmCats(t);
  } else {
    const notes = {
      transfer: 'Un traspaso no es gasto ni ingreso: mueve saldo entre tus cuentas. La comisión sí se asienta como gasto.',
      conversion: 'La conversión cambia tu exposición por divisa. Si la tasa se aparta del mercado, la diferencia se asienta como resultado de cambio.',
      trade: 'La compra o venta ajusta el coste medio de la posición. Al vender, la diferencia se asienta en ganancia o pérdida de cripto.',
    };
    document.getElementById('txmPairNote').textContent = notes[t];
    txmCalc();
  }
}

function txmSetAdj(id, btn) {
  const was = TXM.adj === id;
  TXM.adj = was ? null : id;
  document.querySelectorAll('[data-adj]').forEach(b => b.classList.remove('on'));
  if (!was) btn.classList.add('on');
}

function txmRate() {
  const code = document.getElementById('txmCcy').value;
  const c = ccy(code);
  const el = document.getElementById('txmConv');
  if (code === BASE_CCY) { el.textContent = 'Ya está en tu moneda de reporte.'; return; }
  const line = c.rate >= 1
    ? `1 ${code} = ${fmt(c.rate, 4)} USD`
    : `1 USD = ${fmt(1 / c.rate, c.dec === 0 ? 0 : 2)} ${code}`;
  el.innerHTML = `Tasa de hoy <span class="fig">${line}</span>, guardada con el asiento.`;
}

function txmCalc() {
  const out = parseNum(document.getElementById('txmOutAmt').value);
  const oc = ccy(document.getElementById('txmOutCcy').value);
  const ic = ccy(document.getElementById('txmInCcy').value);
  const mkt = oc.rate / ic.rate;

  document.getElementById('txmRateMkt').textContent =
    `1 ${oc.code} = ${fmt(mkt, mkt >= 100 ? 0 : 4)} ${ic.code}`;

  const inp = document.getElementById('txmInAmt');
  if (out > 0 && !inp.value) inp.value = fmt(out * mkt, ic.dec);
  txmCalcRate();
}

function txmCalcRate() {
  const out = parseNum(document.getElementById('txmOutAmt').value);
  const inn = parseNum(document.getElementById('txmInAmt').value);
  const oc = ccy(document.getElementById('txmOutCcy').value);
  const ic = ccy(document.getElementById('txmInCcy').value);
  const rateEl = document.getElementById('txmRateOut');
  const spEl = document.getElementById('txmSpread');

  if (!out || !inn) { rateEl.textContent = '—'; spEl.textContent = '—'; spEl.className = 'fig t-fine w-600'; return; }

  const real = inn / out;
  const mkt = oc.rate / ic.rate;
  const diff = ((real - mkt) / mkt) * 100;

  rateEl.textContent = `1 ${oc.code} = ${fmt(real, real >= 100 ? 0 : 4)} ${ic.code}`;
  spEl.textContent = `${diff >= 0 ? '+' : '−'}${fmt(Math.abs(diff), 2)} %`;
  spEl.className = 'fig t-fine w-600 ' + (diff >= -0.5 ? 'credit' : 'debit');
}

/* Build the asiento from the form and push it onto TX so the ledger
   on screen actually changes. The PHP build replaces this with a POST. */
function txmCollect() {
  const paired = ['transfer', 'conversion', 'trade'].includes(TXM.type);
  const id = Math.max(0, ...TX.map(t => t.id)) + 1;

  if (paired) {
    const out = parseNum(document.getElementById('txmOutAmt').value);
    const inn = parseNum(document.getElementById('txmInAmt').value);
    const oc = document.getElementById('txmOutCcy').value;
    const ic = document.getElementById('txmInCcy').value;
    if (!out || !inn) return { error: 'Indica los dos importes' };

    return {
      tx: {
        id, type: TXM.type,
        d: document.getElementById('txmPairDate').value,
        desc: document.getElementById('txmPairDesc').value.trim()
              || `${oc} → ${ic}`,
        acct: document.getElementById('txmFromAcct').value,
        to: document.getElementById('txmToAcct').value,
        amt: out, ccy: oc, toAmt: inn, toCcy: ic,
        rate: inn / out,
        base: out * ccy(oc).rate,
        fee: parseNum(document.getElementById('txmFee').value) || undefined,
        feeCcy: document.getElementById('txmFeeCcy').value,
      },
    };
  }

  const amt = parseNum(document.getElementById('txmAmount').value);
  const cat = document.getElementById('txmCat').value;
  const code = document.getElementById('txmCcy').value;
  if (!amt) return { error: 'Indica un importe' };
  if (!cat) return { error: 'Elige una categoría' };

  const tags = document.getElementById('txmTags').value
    .split(',').map(t => t.trim()).filter(Boolean);

  return {
    tx: {
      id, type: TXM.type, cat,
      d: document.getElementById('txmDate').value,
      desc: document.getElementById('txmDesc').value.trim() || catById(cat).name,
      acct: document.getElementById('txmAcct').value,
      amt, ccy: code,
      base: amt * ccy(code).rate,
      merch: document.getElementById('txmMerch').value.trim() || undefined,
      note: document.getElementById('txmNote').value.trim() || undefined,
      tags,
      adj: TXM.adj || undefined,
      recur: document.getElementById('txmRecur').checked || undefined,
    },
  };
}

function txmReset() {
  ['txmAmount', 'txmDesc', 'txmOutAmt', 'txmInAmt', 'txmMerch',
   'txmTags', 'txmNote', 'txmFee'].forEach(id => {
    const e = document.getElementById(id); if (e) e.value = '';
  });
  TXM.adj = null;
  document.querySelectorAll('[data-adj]').forEach(b => b.classList.remove('on'));
  document.getElementById('txmRateOut').textContent = '—';
  document.getElementById('txmSpread').textContent = '—';
  document.getElementById('txmSpread').className = 'fig t-fine w-600';
}

function txmSave(again) {
  const { tx, error } = txmCollect();
  if (error) { toast(error, 'err'); return; }

  TX.unshift(tx);
  TX.sort((a, b) => b.d.localeCompare(a.d) || b.id - a.id);

  const label = TX_TYPES[TXM.type].label;

  if (again) {
    toast(`${label} asentado. Listo para el siguiente.`);
    txmReset();
    document.getElementById(
      ['transfer', 'conversion', 'trade'].includes(TXM.type) ? 'txmOutAmt' : 'txmAmount'
    )?.focus();
  } else {
    toast(`${label} asentado.`);
    closeModal('txModal');
    txmReset();
  }

  // Let the host page redraw whatever it shows.
  if (typeof refreshLedger === 'function') refreshLedger();
}

function mountTxModal() {
  document.body.insertAdjacentHTML('beforeend', renderTxModal());
  txmRate();
  txmCalc();
}
