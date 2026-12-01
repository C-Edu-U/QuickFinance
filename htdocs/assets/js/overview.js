/* ============================================================
   QuickFinance — overview
   A latest-movement row opens that movement in the dialog.
   ============================================================ */
(function () {
  const rows = document.getElementById('recentRows');
  if (!rows) return;
  const open = row => openMovement(Number(row.dataset.open));
  rows.addEventListener('click', e => {
    const row = e.target.closest('tr[data-open]');
    if (row) open(row);
  });
  rows.addEventListener('keydown', e => {
    const row = e.target.closest('tr[data-open]');
    if (row && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); open(row); }
  });
})();
