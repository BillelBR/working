// Enrolment of one employee's face and hand, with a proof of life: the face samples are taken between head turns (a photo cannot turn),
// the hand samples around closing and opening the fist. Nothing is saved when the proof fails.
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
  var busy = false, ready = false;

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
  function stepText(step) {
    if (step.kind === 'turn') return step.dir === 'right' ? S.turn_right + '  →' : '←  ' + S.turn_left;
    if (step.kind === 'close') return S.close_hand;
    if (step.kind === 'open') return S.open_hand;
    return S.look_straight;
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
    fd.append('consent', consent.checked ? '1' : '0'); fd.append('live', '1'); if (side) fd.append('side', side);
    return fetch(cfg.save, { method: 'POST', body: fd, headers: { Accept: 'application/json', 'X-CSRF-Token': cfg.csrf }, credentials: 'same-origin' })
      .then(function (r) { return r.json().catch(function () { return { ok: false, message: S.net }; }); })
      .catch(function () { return { ok: false, message: S.net }; });
  }

  function finish(kind, res) {
    if (res.ok) {
      say(res.message, 'ok');
      var cell = $(kind === 'face' ? 'e-faces' : 'e-hands');
      if (cell) { cell.textContent = ''; var bd = document.createElement('span'); bd.className = 'badge ok'; bd.textContent = res.message + ' · ' + S.e_live_badge; cell.appendChild(bd); }
      root.setAttribute('data-saved-' + kind, String(res.saved));
      var next = $('e-next'); if (next) next.hidden = false;
    } else { say(res.message, 'err'); setDots(0); root.setAttribute('data-failed-' + kind, res.reason || 'save'); }
    busy = false; faceBtn.disabled = false; if (handBtn && cfg.hand) handBtn.disabled = false;
    box(null);
  }

  function begin() {
    if (!consent.checked) { say(S.e_consent, 'err'); return false; }
    if (busy || !ready) return false;
    busy = true; faceBtn.disabled = true; if (handBtn) handBtn.disabled = true; setDots(0); say('', '');
    return true;
  }

  function fail(reason) { var e = new Error(reason); e.reason = reason; return e; }

  // ---- face ----
  faceBtn.addEventListener('click', async function () {
    if (!begin()) return;
    var samples = [];
    // waits for a steady face looking straight at the camera and keeps `count` more samples
    var grab = async function (count) {
      var steady = 0, last = null, lastAt = 0, tries = 0, gotNew = Date.now(), sawFace = false;
      say(S.look_straight, '');
      while (count > 0) {
        if (++tries > 500) throw fail('noface');
        // a face that stays there but never gives a different look, frame after frame exactly the same: a still picture
        if (Date.now() - gotNew > 12000) throw fail(sawFace ? 'notlive' : 'noface');
        var f = await Bio.findFace(video);
        if (!f) { steady = 0; box(null); say(S.e_noface, ''); await sleep(250); continue; }
        sawFace = true;
        box(f, f.w >= 0.25 ? '#7cf3a5' : '#ffb454');
        if (f.w < 0.25) { steady = 0; say(S.e_closer, ''); await sleep(200); continue; }
        var moved = last ? Math.hypot(f.x - last.x, f.y - last.y) : 1;
        last = f; steady = moved < 0.05 ? steady + 1 : 0;
        if (steady < 2 || Date.now() - lastAt < 600) { await sleep(100); continue; }
        var v = await Bio.faceVector(video);
        if (!v || !v.straight) { say(S.look_straight, ''); await sleep(150); continue; }
        if (samples.length && Bio.distance(samples[samples.length - 1], v.vec) < 0.012) { await sleep(200); continue; }   // the very same frame again
        samples.push(v.vec); lastAt = Date.now(); gotNew = Date.now(); steady = 0; count--; setDots(samples.length);
        say(S.e_sample.replace(':n', samples.length).replace(':t', 5), '');
      }
    };
    try {
      var order = Math.random() < 0.5 ? ['right', 'left'] : ['left', 'right'];
      await grab(2);
      for (var k = 0; k < 2; k++) {
        var r = await Bio.liveFace(video, [order[k]], function (st) { say(stepText(st), ''); });
        if (!r.ok) throw fail(r.reason === 'noface' ? 'noface' : 'notlive');
        await grab(k === 0 ? 1 : 2);
      }
      var mean = Bio.mean(samples);
      if (samples.some(function (v) { return Bio.distance(v, mean) > 0.55; })) throw fail('swap');   // not the same person all along
      say(S.e_saving, '');
      finish('face', await save('face', samples));
    } catch (e) {
      finish('face', { ok: false, reason: e.reason || 'error', message: e.reason === 'notlive' ? S.e_notlive : (e.reason === 'swap' ? S.e_steady : S.e_noface) });
    }
  });

  // ---- hand ----
  if (handBtn) handBtn.addEventListener('click', async function () {
    if (!begin()) return;
    var samples = [], sides = [];
    var grab = async function (count) {
      var frames = [], lastAt = 0, tries = 0;
      say(S.e_palm, '');
      while (count > 0) {
        if (++tries > 700) throw fail('nohand');
        var h = Bio.findHand(video);
        if (!h || !h.features || h.w < 0.16) { frames = []; box(h, '#ffb454'); say(h ? S.e_closer : S.e_palm, ''); await sleep(120); continue; }
        box(h, h.open && h.flat ? '#7cf3a5' : '#ffb454');
        if (!(h.open && h.flat)) { frames = []; say(S.e_palm, ''); await sleep(120); continue; }
        frames.push(h.features); if (frames.length > 6) frames.shift();
        if (frames.length >= 6 && Date.now() - lastAt > 900) {
          samples.push(Bio.median(frames)); sides.push(h.side); frames = []; lastAt = Date.now(); count--; setDots(samples.length);
          say(S.e_sample.replace(':n', samples.length).replace(':t', 5) + ' · ' + S.e_steady, '');
        }
        await sleep(80);
      }
    };
    try {
      await grab(3);
      var r = await Bio.liveHand(video, function (st) { say(stepText(st), ''); });
      if (!r.ok) throw fail('notlive');
      await grab(2);
      var left = sides.filter(function (s) { return s === 'left'; }).length;
      say(S.e_saving, '');
      finish('hand', await save('hand', samples, left > sides.length / 2 ? 'left' : 'right'));
    } catch (e) {
      finish('hand', { ok: false, reason: e.reason || 'error', message: e.reason === 'notlive' ? S.e_notlive : S.e_palm });
    }
  });
})();
