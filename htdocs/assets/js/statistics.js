/* ============================================================
   QuickFinance — statistics page
   Everything is drawn by the server and every filter is in the
   URL. This only turns the "leave out adjustments" switch into a
   page change.
   ============================================================ */
(function () {
  const sw = document.getElementById('statsAdjustments');
  if (!sw) return;
  sw.addEventListener('change', () => {
    location.assign(sw.checked ? sw.dataset.on : sw.dataset.off);
  });
})();
