// Web clock page: live time, optional GPS and selfie, and a punch without reloading the page.
(function () {
  'use strict';
  var app = document.getElementById('clock-app');
  if (!app) return;
  var form = document.getElementById('clock-form');
  var result = document.getElementById('clock-result');
  var btn = document.getElementById('clock-btn');
  var timeEl = document.getElementById('clock-time');
  var needGeo = app.getAttribute('data-geo') === '1';
  var needSelfie = app.getAttribute('data-selfie') === '1';

  // the clock shows the time of the SERVER (the one the punch will use), whatever the clock of this phone says
  var serverBase = parseInt(timeEl.getAttribute('data-now'), 10);
  var serverTz = parseInt(timeEl.getAttribute('data-tz'), 10) * 1000;
  var loadedAt = Date.now();
  window.setInterval(function () {
    var d = new Date(serverBase + (Date.now() - loadedAt) + serverTz);
    var p = function (n) { return (n < 10 ? '0' : '') + n; };
    timeEl.textContent = p(d.getUTCHours()) + ':' + p(d.getUTCMinutes()) + ':' + p(d.getUTCSeconds());
  }, 1000);

  function show(ok, text) {
    result.hidden = false;
    result.className = 'clock-result ' + (ok ? 'ok' : 'err');
    result.innerHTML = '';
    var big = document.createElement('div');
    big.className = 'big';
    big.textContent = text;
    result.appendChild(big);
  }

  if (!form) return;

  var stream = null;
  var video = document.getElementById('selfie-video');
  var box = document.getElementById('selfie-box');
  var camError = '';
  if (needSelfie && navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
    navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: 480 }, audio: false }).then(function (s) {
      stream = s; video.srcObject = s; box.style.display = 'block'; video.play();
    }).catch(function () { camError = app.getAttribute('data-msg-cam'); });
  } else if (needSelfie) {
    camError = app.getAttribute('data-msg-cam');
  }

  function position() {
    return new Promise(function (resolve, reject) {
      if (!needGeo) return resolve(null);
      if (!navigator.geolocation) return reject(new Error(app.getAttribute('data-msg-geo')));
      navigator.geolocation.getCurrentPosition(function (p) { resolve(p.coords); }, function () { reject(new Error(app.getAttribute('data-msg-geo'))); }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 20000 });
    });
  }

  function photo() {
    if (!needSelfie) return '';
    if (!stream || !video.videoWidth) throw new Error(camError || app.getAttribute('data-msg-cam'));
    var c = document.createElement('canvas');
    var w = 360;
    c.width = w; c.height = Math.round(w * video.videoHeight / video.videoWidth);
    c.getContext('2d').drawImage(video, 0, 0, c.width, c.height);
    return c.toDataURL('image/jpeg', 0.7);
  }

  form.addEventListener('submit', function (ev) {
    ev.preventDefault();
    btn.disabled = true;
    var label = btn.textContent;
    btn.textContent = app.getAttribute('data-msg-wait');
    position().then(function (coords) {
      var data = new FormData(form);
      if (coords) { data.set('lat', coords.latitude); data.set('lng', coords.longitude); }
      data.set('selfie', photo());
      return fetch(app.getAttribute('data-url'), { method: 'POST', body: data, headers: { Accept: 'application/json', 'X-CSRF-Token': app.getAttribute('data-csrf') }, credentials: 'same-origin' });
    }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok && j.ok, j: j }; }); })
      .then(function (res) {
        show(res.ok, res.j.message);
        if (res.ok) {
          form.reset();
          window.setTimeout(function () { result.hidden = true; document.getElementById('code').focus(); }, 8000);
        } else {
          document.getElementById('pin').value = '';
        }
      })
      .catch(function (e) { show(false, (e && e.message) ? e.message : app.getAttribute('data-msg-net')); })
      .then(function () { btn.disabled = false; btn.textContent = label; });
  });
})();
