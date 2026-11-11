// Draws the QR code of every badge on the printable page.
(function () {
  'use strict';
  if (!window.qrcode) return;
  Array.prototype.forEach.call(document.querySelectorAll('[data-badge]'), function (el) {
    var qr = window.qrcode(0, 'M');
    qr.addData(el.getAttribute('data-badge'));
    qr.make();
    el.innerHTML = qr.createSvgTag({ cellSize: 6, margin: 0, scalable: true });
  });
})();
