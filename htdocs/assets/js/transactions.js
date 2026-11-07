/* ============================================================
   QuickFinance — transactions page
   Rows open the movement dialog; Enter does the same from the keyboard.
   ============================================================ */
(function () {
  document.querySelectorAll('#txPage tr.tx-row').forEach(row => {
    const open = () => window.openMovement(Number(row.dataset.id));
    row.addEventListener('click', open);
    row.addEventListener('keydown', e => {
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); open(); }
    });
  });
})();
