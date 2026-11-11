// Enrolment of one employee's face and hand: five samples of the face (turning the head a little), or of the open hand.
(function () {
  'use strict';
  var root = document.getElementById('enroll');
  if (!root || !window.WKBio) return;
  var Bio = window.WKBio;
  var cfg = JSON.parse(root.getAttribute('data-cfg'));
  var S = cfg.s;
  var $ = function (id) { return document.getElementById(id); };
  var video = $('e-video'), overlay = $('e-overlay'), octx = overlay.getContext('2d');
  var msg = $('e-msg'), dots = Array.prototype.slice.call($('e-dots').children);
  var faceBtn = $('e-face'), handBtn = $('e-hand'), openBtn = $('e-open'), consent = $('e-consent');
  var SAMPLES = 5, busy = false, ready = false;

  // the badge of this employee
  var qrBox = $('e-qr');
  if (qrBox && window.qrcode) {
    var qr = window.qrcode(0, 'M'); qr.addData(qrBox.getAttribute('data-payload')); qr.make();
    qrBox.innerHTML = qr.createSvgTag({ cellSize: 6, margin: 0, scalable: true });
  }

  function say(text, kind) {
    msg.hidden = !text; msg.textContent = text || '';
    msg.className = 'flash' + (kind ? ' ' + kind : '');
  }
  function setDots(n) { dots.forEach(function (d, i) { d.classList.toggle('on', i < n); }); }
  function sleep(ms) { return new Promise(function (r) { window.setTimeout(r, ms); }); }
  function box(b, color) {
    if (overlay.width !== video.videoWidth) { overlay.width = video.videoWidth; overlay.height = video.videoHeight; }
    octx.clearRect(0, 0, overlay.width, overlay.height);
    if (!b) return;
    octx.lineWidth = 4; octx.strokeStyle = color || '#7cf3a5';
    octx.strokeRect(b.x * overlay.width, b.y * overlay.height, b.w * overlay.width, b.h * overlay.height);
  }

  openBtn.addEventListener('click', function () {
    openBtn.disabled = true;
    say(S.loading, '');
    Bio.openCamera(video, '').then(function () {
      var jobs = [Bio.loadFace(cfg.vendor)];
      if (cfg.hand) jobs.push(Bio.loadHand(cfg.vendor).catch(function () { cfg.hand = false; if (handBtn) handBtn.disabled = true; }));
      return Promise.all(jobs);
    }).then(function () {
      ready = true; faceBtn.disabled = false; if (handBtn && cfg.hand) handBtn.disabled = false; say('', '');
    }).catch(function (err) {
      openBtn.disabled = false;
      say({ insecure: S.cam_insecure, denied: S.cam_denied, none: S.cam_none, busy: S.cam_busy }[err.code] || S.models_fail, 'err');
    });
  });

  function save(kind, vectors, side) {
    var fd = new FormData();
    fd.append('employee_id', cfg.employee); fd.append('kind', kind); fd.append('vectors', JSON.stringify(vectors));
    fd.append('consent', consent.checked ? '1' : '0'); if (side) fd.append('side', side);
    return fetch(cfg.save, { method: 'POST', body: fd, headers: { Accept: 'application/json', 'X-CSRF-Token': cfg.csrf }, credentials: 'same-origin' })
      .then(function (r) { return r.json().catch(function () { return { ok: false, message: S.net }; }); })
      .catch(function () { return { ok: false, message: S.net }; });
  }

  function finish(kind, res, side) {
    if (res.ok) {
      say(res.message, 'ok');
      var cell = $(kind === 'face' ? 'e-faces' : 'e-hands');
      if (cell) { cell.textContent = ''; var bd = document.createElement('span'); bd.className = 'badge ok'; bd.textContent = res.message; cell.appendChild(bd); }
      root.setAttribute('data-saved-' + kind, String(res.saved));
    } else { say(res.message, 'err'); setDots(0); }
    busy = false; faceBtn.disabled = false; if (handBtn && cfg.hand) handBtn.disabled = false;
    box(null);
  }

  function begin() {
    if (!consent.checked) { say(S.e_consent, 'err'); return false; }
    if (busy || !ready) return false;
    busy = true; faceBtn.disabled = true; if (handBtn) handBtn.disabled = true; setDots(0); say('', '');
    return true;
  }

  // ---- face ----
  faceBtn.addEventListener('click', function () {
    if (!begin()) return;
    var samples = [], steady = 0, last = null, lastAt = 0, tries = 0;
    say(S.e_straight, '');
    (function step() {
      if (samples.length >= SAMPLES) {
        say(S.e_saving, '');
        var mean = Bio.mean(samples);
        if (samples.some(function (v) { return Bio.distance(v, mean) > 0.55; })) { return finish('face', { ok: false, message: S.e_steady }); }
        return save('face', samples).then(function (res) { finish('face', res); });
      }
      if (++tries > 500) return finish('face', { ok: false, message: S.e_noface });
      Bio.findFace(video).then(function (f) {
        if (!f) { steady = 0; box(null); say(S.e_noface, ''); return sleep(250); }
        box(f, f.w >= 0.25 ? '#7cf3a5' : '#ffb454');
        if (f.w < 0.25) { steady = 0; say(S.e_closer, ''); return sleep(200); }
        var moved = last ? Math.hypot(f.x - last.x, f.y - last.y) : 1;
        last = f; steady = moved < 0.05 ? steady + 1 : 0;
        if (steady < 2 || Date.now() - lastAt < 1100) return sleep(120);
        return Bio.faceVector(video).then(function (v) {
          if (!v || !v.straight) { say(S.e_straight, ''); return sleep(200); }
          // each sample must differ a little from the one before: the head has turned
          if (samples.length && Bio.distance(samples[samples.length - 1], v.vec) < 0.04) { say(S.e_turn, ''); return sleep(250); }
          samples.push(v.vec); lastAt = Date.now(); steady = 0; setDots(samples.length);
          say(S.e_sample.replace(':n', samples.length).replace(':t', SAMPLES) + ' · ' + S.e_turn, '');
        });
      }).then(step).catch(function () { window.setTimeout(step, 300); });
    })();
  });

  // ---- hand ----
  if (handBtn) handBtn.addEventListener('click', function () {
    if (!begin()) return;
    var samples = [], sides = [], frames = [], lastAt = 0, tries = 0;
    say(S.e_palm, '');
    (function step() {
      if (samples.length >= SAMPLES) {
        say(S.e_saving, '');
        var left = sides.filter(function (s) { return s === 'left'; }).length;
        return save('hand', samples, left > sides.length / 2 ? 'left' : 'right').then(function (res) { finish('hand', res); });
      }
      if (++tries > 900) return finish('hand', { ok: false, message: S.e_palm });
      var h = Bio.findHand(video);
      if (!h || !h.features || h.w < 0.16) { frames = []; box(h, '#ffb454'); say(h ? S.e_closer : S.e_palm, ''); return window.setTimeout(step, 120); }
      box(h, h.open && h.flat ? '#7cf3a5' : '#ffb454');
      if (!(h.open && h.flat)) { frames = []; say(S.e_palm, ''); return window.setTimeout(step, 120); }
      frames.push(h.features); if (frames.length > 6) frames.shift();
      if (frames.length >= 6 && Date.now() - lastAt > 1200) {
        samples.push(Bio.median(frames)); sides.push(h.side); frames = []; lastAt = Date.now(); setDots(samples.length);
        say(S.e_sample.replace(':n', samples.length).replace(':t', SAMPLES) + ' · ' + S.e_steady, '');
      }
      window.setTimeout(step, 80);
    })();
  });
})();
