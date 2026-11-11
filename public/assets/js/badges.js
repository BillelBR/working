// Badges: draws the QR code of every badge, and the small controls of the page (select all / none, department filter).
(function () {
  'use strict';

  if (window.qrcode) {
    Array.prototype.forEach.call(document.querySelectorAll('[data-badge]'), function (el) {
      var qr = window.qrcode(0, 'M');
      qr.addData(el.getAttribute('data-badge'));
      qr.make();
      el.innerHTML = qr.createSvgTag({ cellSize: 6, margin: 0, scalable: true });
    });
  }

  var bar = document.getElementById('printed-bar');
  window.addEventListener('afterprint', function () { if (bar) bar.hidden = false; });

  var form = document.getElementById('badge-form');
  if (!form) return;
  var boxes = function () { return Array.prototype.slice.call(form.querySelectorAll('input[type=checkbox][name="sel[]"]')); };
  var count = document.getElementById('b-count');
  var refresh = function () { if (count) count.textContent = boxes().filter(function (b) { return b.checked; }).length; };
  boxes().forEach(function (b) { b.addEventListener('change', refresh); });
  Array.prototype.forEach.call(form.querySelectorAll('[data-sel]'), function (btn) {
    btn.addEventListener('click', function () { var on = btn.getAttribute('data-sel') === 'all'; boxes().forEach(function (b) { b.checked = on; }); refresh(); });
  });
  // another department: the list changes, so the old choice of people no longer applies
  var dep = form.querySelector('[data-reset-sel]');
  if (dep) dep.addEventListener('change', function () {
    Array.prototype.forEach.call(form.querySelectorAll('input[name="sel[]"]'), function (i) { i.disabled = true; });
    form.submit();
  });
})();
