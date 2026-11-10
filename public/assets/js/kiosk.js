// Entrance screen: draws the QR code of the clock page address and replaces it every 30 seconds (the code in it changes every minute).
(function () {
  'use strict';
  var root = document.getElementById('kiosk');
  if (!root || typeof qrcode === 'undefined') return;
  var holder = document.getElementById('kiosk-qr');
  var urlEl = document.getElementById('kiosk-url');
  var timeEl = document.getElementById('kiosk-time');
  var last = '';

  function draw(text) {
    var qr = qrcode(0, 'M');
    qr.addData(text);
    qr.make();
    holder.innerHTML = qr.createSvgTag({ cellSize: 8, margin: 0, scalable: true });
  }

  function refresh() {
    fetch(root.getAttribute('data-token'), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (!d.ok || d.url === last) return;
        last = d.url;
        draw(d.url);
        urlEl.textContent = d.url.replace(/\?q=.*$/, '');
      }).catch(function () { /* keep the code that is on screen */ });
  }

  var serverBase = parseInt(timeEl.getAttribute('data-now'), 10);
  var serverTz = parseInt(timeEl.getAttribute('data-tz'), 10) * 1000;
  var loadedAt = Date.now();
  window.setInterval(function () {
    var n = new Date(serverBase + (Date.now() - loadedAt) + serverTz);
    var p = function (x) { return (x < 10 ? '0' : '') + x; };
    timeEl.textContent = p(n.getUTCHours()) + ':' + p(n.getUTCMinutes()) + ':' + p(n.getUTCSeconds());
  }, 1000);
  refresh();
  window.setInterval(refresh, 30000);
})();
