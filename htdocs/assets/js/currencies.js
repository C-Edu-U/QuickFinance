/* ============================================================
   QuickFinance — currencies page
   Fetch rates now, set or remove your own rate for a day.
   ============================================================ */
(function () {
  const page = document.getElementById('ccyPage');
  if (!page) return;

  document.getElementById('ratesRefresh').addEventListener('click', async e => {
    e.currentTarget.disabled = true;
    try {
      const res = await api('/currencies/refresh', { method: 'POST', data: {} });
      reloadWithToast(res.message);
    } catch (err) {
      toast(err.message, 'err');
      e.currentTarget.disabled = false;
    }
  });

  const form = document.getElementById('rateForm');
  const F = n => form.elements.namedItem(n);
  page.querySelectorAll('[data-set-rate]').forEach(b => b.addEventListener('click', () => {
    clearFieldErrors(form);
    F('currency_code').value = b.dataset.setRate;
    F('per_usd').value = b.dataset.perUsd;
    openModal('rateModal');
    F('per_usd').focus();
  }));

  form.addEventListener('submit', async e => {
    e.preventDefault();
    const typed = normalizeAmount(F('per_usd').value);
    const res = await submitJson(form, '/currencies/rates', {
      currency_code: F('currency_code').value,
      rate_date: F('rate_date').value,
      per_usd: typed === null ? F('per_usd').value : typed,
    });
    if (res) reloadWithToast(res.message);
  });

  page.querySelectorAll('[data-remove-rate]').forEach(b => b.addEventListener('click', async () => {
    try {
      const res = await api('/currencies/rates/delete', { method: 'POST', data: { currency_code: b.dataset.code, rate_date: b.dataset.date } });
      reloadWithToast(res.message);
    } catch (err) {
      toast(err.message, 'err');
    }
  }));
})();
