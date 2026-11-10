// Payment dialog: shows the net amount while the person types.
(function () {
  'use strict';
  var dlg = document.getElementById('dlg-pay');
  if (!dlg) return;
  var f = dlg.querySelector('form');
  var net = document.getElementById('p-net');
  function num(v) { v = String(v || '').replace(/\s/g, '').replace(',', '.'); var n = parseFloat(v); return isFinite(n) ? n : 0; }
  function update() {
    var v = num(f.base_amount.value) + num(f.additions.value) - num(f.deductions.value);
    net.textContent = v.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }
  ['base_amount', 'additions', 'deductions'].forEach(function (n) { f[n].addEventListener('input', update); });
  document.addEventListener('click', function (ev) {
    if (ev.target.closest('[data-dialog="dlg-pay"]')) window.setTimeout(update, 0);   // app.js fills the fields first
  });
})();
