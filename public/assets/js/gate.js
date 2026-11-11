// The entrance page: a camera on the guard's computer waits for movement, then looks for a QR badge, a hand or a face,
// asks the server who it is, shows the answer and says it aloud in the language of the page.
(function () {
  'use strict';
  var root = document.getElementById('gate');
  if (!root || !window.WKBio) return;
  var Bio = window.WKBio;
  var cfg = JSON.parse(root.getAttribute('data-cfg'));
  var S = cfg.s, flags = cfg.flags;

  var $ = function (id) { return document.getElementById(id); };
  var video = $('g-video'), overlay = $('g-overlay'), octx = overlay.getContext('2d');
  var stateEl = $('g-state'), stateText = $('g-state-text'), hintEl = $('g-hint'), camBox = $('g-cam');
  var resEl = $('g-result'), resIcon = $('g-result-icon'), resTitle = $('g-result-title'), resSub = $('g-result-sub');
  var startBox = $('g-start'), startMsg = $('g-start-msg');
  var camSelect = $('g-camera');

  var MOTION_T = 0.012;          // share of the picture that must change to count as someone arriving
  var ACTIVE_MS = 10000;         // how long the camera keeps looking after the last sign of life
  var RESULT_MS = 3600;          // how long an answer stays on screen
  var HAND_FRAMES = 8, FACE_MIN_W = 0.2, HAND_MIN_W = 0.16;

  var mode = 'auto', running = false, busy = false, state = 'boot';
  var motion = new Bio.Motion(), hits = [], lastSign = 0, unknownRun = 0, coolUntil = 0;
  var faceSeen = 0, lastFaceBox = null, handFrames = [], handSides = [], lastHint = '', hintAt = 0;
  var recent = null;                 // what was just recognised: it is not sent again for a while
  var stream = null;

  // ---- screen state --------------------------------------------------------------------------

  function setState(s, text) {
    state = s;
    root.setAttribute('data-state', s);
    camBox.setAttribute('data-active', s === 'active' || s === 'busy' ? '1' : '0');
    stateText.textContent = text || ({ idle: S.idle, active: S.scanning, busy: S.wait, boot: S.loading }[s] || '');
  }

  function hint(text) {
    var now = Date.now();
    if (!text) { hintEl.hidden = true; lastHint = ''; return; }
    if (text === lastHint && now - hintAt < 600) return;
    lastHint = text; hintAt = now;
    hintEl.textContent = text; hintEl.hidden = false;
  }

  function showResult(kind, title, sub, ic) {
    resEl.setAttribute('data-kind', kind);
    resTitle.textContent = title;
    resSub.textContent = sub || '';
    var use = resIcon.querySelector('use');
    if (use) use.setAttribute('href', '#i-' + (ic || 'door'));
  }

  function idleResult() { showResult('idle', S.idle, '', 'door'); }

  // ---- sound ---------------------------------------------------------------------------------

  var audio = null, voices = [], noVoice = false;
  function audioCtx() {
    if (!audio) { var C = window.AudioContext || window.webkitAudioContext; if (C) audio = new C(); }
    if (audio && audio.state === 'suspended') audio.resume();
    return audio;
  }
  function tone(list) {
    var a = audioCtx(); if (!a) return;
    var t = a.currentTime;
    list.forEach(function (n) {
      var o = a.createOscillator(), g = a.createGain();
      o.type = 'sine'; o.frequency.value = n[0];
      g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(0.35, t + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, t + n[1] / 1000);
      o.connect(g); g.connect(a.destination); o.start(t); o.stop(t + n[1] / 1000 + 0.02);
      t += n[1] / 1000;
    });
  }
  var TONES = { ok: [[660, 110], [880, 160]], bad: [[240, 170], [190, 260]], warn: [[520, 140], [520, 140]], stop: [[300, 200], [300, 200], [200, 380]] };

  function loadVoices() {
    if (!('speechSynthesis' in window)) { noVoice = true; return; }
    voices = window.speechSynthesis.getVoices() || [];
    var want = cfg.speech.slice(0, 2).toLowerCase();
    var mine = voices.filter(function (v) { return v.lang && v.lang.toLowerCase().indexOf(want) === 0; });
    noVoice = mine.length === 0 && voices.length > 0;
  }
  function pickVoice() {
    var want = cfg.speech.slice(0, 2).toLowerCase();
    var mine = voices.filter(function (v) { return v.lang && v.lang.toLowerCase().indexOf(want) === 0; });
    var saved = '';
    try { saved = localStorage.getItem('wk_voice_' + want) || ''; } catch (e) { /* ignore */ }
    var byName = mine.filter(function (v) { return v.name === saved; })[0];
    return byName || mine.filter(function (v) { return v.localService; })[0] || mine[0] || null;
  }
  function say(text) {
    if (!flags.speak || !text || !('speechSynthesis' in window)) return;
    var v = pickVoice();
    if (!v) return;                                    // no voice for this language on this computer: the tone and the screen answer
    try {
      window.speechSynthesis.cancel();
      var u = new SpeechSynthesisUtterance(text);
      u.voice = v; u.lang = v.lang; u.volume = 1; u.rate = 0.95;
      window.speechSynthesis.speak(u);
      root.setAttribute('data-last-speech', text);
    } catch (e) { /* ignore */ }
  }
  // recorded sentences (public/assets/audio/<language>/<name>.mp3): they work on every computer, with no voice installed
  var CLIPS = ['ok_in', 'ok_out', 'unknown', 'duplicate', 'inactive', 'suspended', 'left', 'refused', 'test', 'notlive', 'turn_left', 'turn_right', 'look_straight', 'close_hand', 'open_hand'];
  var clips = {};
  function preloadClips() {
    CLIPS.forEach(function (k) {
      var a = new Audio(cfg.audio + k + '.mp3');
      a.preload = 'auto';
      a.addEventListener('error', function () { a.setAttribute('data-bad', '1'); });
      clips[k] = a;
    });
  }
  function play(key, fallbackText) {
    var a = clips[key];
    if (!flags.speak) return;
    if (!a || a.getAttribute('data-bad') === '1') { say(fallbackText); return; }
    try {
      Object.keys(clips).forEach(function (k) { clips[k].pause(); });
      a.currentTime = 0;
      root.setAttribute('data-last-sound', key);
      var p = a.play();
      if (p && p.catch) p.catch(function () { say(fallbackText); });
    } catch (e) { say(fallbackText); }
  }
  function feedback(kind, soundKey, text) {
    tone(TONES[kind] || TONES.warn);
    if (!soundKey) return;
    window.setTimeout(function () { play(soundKey, text); }, kind === 'ok' ? 260 : (kind === 'stop' ? 800 : 340));
  }

  if ('speechSynthesis' in window) {
    loadVoices();
    window.speechSynthesis.onvoiceschanged = function () { loadVoices(); };
  }
  // ---- talking to the server ------------------------------------------------------------------

  function post(fields) {
    var fd = new FormData();
    Object.keys(fields).forEach(function (k) { fd.append(k, fields[k]); });
    fd.append('mode', mode);
    return fetch(cfg.punch, { method: 'POST', body: fd, headers: { Accept: 'application/json', 'X-CSRF-Token': cfg.csrf }, credentials: 'same-origin' })
      .then(function (r) {
        return r.text().then(function (txt) {
          var j = null;
          try { j = JSON.parse(txt); } catch (e) { /* the sign-in page came back */ }
          if (!j) return { ok: false, status: 'session', message: S.session_end };
          return j;
        });
      }).catch(function () { return { ok: false, status: 'net', message: S.net }; });
  }

  function sleep(ms) { return new Promise(function (r) { window.setTimeout(r, ms); }); }

  function addRecent(res) {
    var ul = $('g-recent'), empty = $('g-recent-empty');
    if (empty) empty.remove();
    var li = document.createElement('li');
    var t = document.createElement('span'); t.className = 'time num'; t.textContent = res.time;
    var n = document.createElement('span'); n.style.flex = '1'; n.textContent = res.name;
    var b = document.createElement('span'); b.className = 'badge ' + (res.direction === 'in' ? 'ok' : 'info'); b.textContent = res.direction === 'in' ? S['in'] : S.out;
    li.appendChild(t); li.appendChild(n); li.appendChild(b);
    ul.insertBefore(li, ul.firstChild);
    while (ul.children.length > 6) ul.removeChild(ul.lastChild);
  }

  /** Sends what the camera saw and shows and says the answer. `key` identifies it so that it is not sent twice in a row. */
  function decide(method, fields, key) {
    busy = true; hint(''); drawBox(null);
    setState('busy');
    fields.method = method;
    if (flags.photo) fields.photo = Bio.snapshot(video);
    return post(fields).then(function (res) {
      var st = res.status || (res.ok ? 'ok' : 'unknown');
      var kind = 'bad', ic = 'x', title = res.message, sub = '';
      if (res.ok) { kind = res.direction === 'in' ? 'in' : 'out'; ic = 'check'; title = res.name; sub = res.message + ' · ' + res.time; addRecent(res); unknownRun = 0; recent = { key: key, until: Date.now() + 20000 }; }
      else if (st === 'duplicate') { kind = 'warn'; ic = 'info'; title = res.name || res.message; sub = res.message; recent = { key: key, until: Date.now() + 20000 }; }
      else if (st === 'unknown' || st === 'notlive') { unknownRun++; }
      else if (st === 'inactive') { kind = 'warn'; ic = 'alert'; title = res.name || ''; sub = res.message; }
      else if (res.blocked) { kind = 'blocked'; ic = 'x'; title = res.name || ''; sub = res.message; recent = { key: key, until: Date.now() + 20000 }; }
      showResult(kind, title, sub, ic);
      root.setAttribute('data-last-status', st);
      feedback(res.ok ? 'ok' : (kind === 'blocked' ? 'stop' : (kind === 'warn' ? 'warn' : 'bad')), res.sound || '', res.message);
      return sleep(res.blocked ? RESULT_MS + 2400 : RESULT_MS);        // a refusal stays longer on screen: the guard must see it
    }).then(function () {
      busy = false; motion.reset(); hits = []; faceSeen = 0; lastFaceBox = null; handFrames = []; handSides = [];
      idleResult();
      if (unknownRun >= 3) { unknownRun = 0; coolUntil = Date.now() + 8000; }      // someone keeps failing: stop talking for a moment
      setState('idle');
    });
  }

  // ---- proof of life -------------------------------------------------------------------------

  var lastPromptKey = '', lastPromptAt = 0;
  function prompt(step) {
    var key = step.kind === 'turn' ? (step.dir === 'right' ? 'turn_right' : 'turn_left') : (step.kind === 'close' ? 'close_hand' : (step.kind === 'open' ? 'open_hand' : 'look_straight'));
    var arrow = step.kind === 'turn' ? (step.dir === 'right' ? '  \u2192' : '\u2190  ') : '';
    hintEl.className = 'gate-hint live';
    hintEl.textContent = arrow && step.dir === 'left' ? arrow + S[key] : S[key] + arrow;
    hintEl.hidden = false;
    var now = Date.now();
    if (key !== lastPromptKey || now - lastPromptAt > 3000) { lastPromptKey = key; lastPromptAt = now; play(key, S[key]); }
  }
  function liveEnd() { hintEl.className = 'gate-hint'; hint(''); lastPromptKey = ''; }
  function turnsFor(level) { var t = Math.random() < 0.5 ? ['right', 'left'] : ['left', 'right']; return t.slice(0, Math.max(1, Math.min(2, level))); }

  /** A face was recognised from a still look: the person must now prove being alive, and the same person must come back to look straight. */
  function liveFace(vec1) {
    busy = true; hint('');
    setState('busy', S.live_check);
    return Bio.liveFace(video, turnsFor(flags.liveness), prompt).then(function (r) {
      liveEnd();
      if (!r.ok) return decide('face', { fail: 'notlive' }, 'live');
      var vecs = [];
      var grab = function (i) {
        if (i >= 3) return Promise.resolve();
        return Bio.faceVector(video).then(function (v) { if (v && v.straight) vecs.push(v.vec); return grab(i + 1); });
      };
      return grab(0).then(function () {
        // the face that comes back must be the face that was recognised (nobody swaps during the turn)
        if (vecs.length < 2 || Bio.distance(vec1, Bio.mean(vecs)) > 0.45) return decide('face', { fail: 'notlive' }, 'live');
        var vec = Bio.mean([vec1, Bio.mean(vecs)]);
        return decide('face', { vec: JSON.stringify(vec), live: '1' }, 'face:' + Date.now());
      });
    });
  }

  function liveHand(side) {
    busy = true; hint('');
    setState('busy', S.live_check);
    return Bio.liveHand(video, prompt).then(function (r) {
      liveEnd();
      if (!r.ok) return decide('hand', { fail: 'notlive' }, 'live');
      var frames = [], tries = 0;
      return new Promise(function (resolve) {
        (function step() {
          var h = Bio.findHand(video);
          if (h && h.features && h.open && h.flat) frames.push(h.features);
          if (frames.length >= HAND_FRAMES) return resolve(true);
          if (++tries > 120) return resolve(false);
          window.setTimeout(step, 60);
        })();
      }).then(function (ok) {
        if (!ok) return decide('hand', { fail: 'notlive' }, 'live');
        return decide('hand', { vec: JSON.stringify(Bio.median(frames)), side: side, live: '1' }, 'hand');
      });
    });
  }

  function suppressed(key) { return recent && recent.key === key && Date.now() < recent.until; }

  // ---- looking -------------------------------------------------------------------------------

  function drawBox(b, color) {
    if (overlay.width !== video.videoWidth) { overlay.width = video.videoWidth; overlay.height = video.videoHeight; }
    octx.clearRect(0, 0, overlay.width, overlay.height);
    if (!b) return;
    octx.lineWidth = 4; octx.strokeStyle = color || '#7cf3a5';
    octx.strokeRect(b.x * overlay.width, b.y * overlay.height, b.w * overlay.width, b.h * overlay.height);
  }

  function scanOnce() {
    var now = Date.now();
    if (motion.update(video) > MOTION_T) lastSign = now;

    if (flags.qr) {
      var q = Bio.readQr(video);
      if (q) {
        lastSign = now;
        if (q.indexOf('WKB1.') !== 0) { hint(S.refused); return Promise.resolve(); }
        if (suppressed('qr:' + q)) { return Promise.resolve(); }
        return decide('qr', { code: q }, 'qr:' + q);
      }
    }

    if (flags.hand && Bio.handReady) {
      var h = Bio.findHand(video);
      if (h && h.features) {
        lastSign = now;
        var big = h.w >= HAND_MIN_W || h.h >= 0.3;
        if (big) {
          drawBox(h, h.open && h.flat ? '#7cf3a5' : '#ffb454');
          if (!(h.open && h.flat)) { handFrames = []; handSides = []; hint(S.show_hand); return Promise.resolve(); }
          hint('');
          handFrames.push(h.features); handSides.push(h.side);
          if (handFrames.length >= HAND_FRAMES) {
            var feat = Bio.median(handFrames);
            var left = handSides.filter(function (s) { return s === 'left'; }).length;
            var side = left > handSides.length / 2 ? 'left' : 'right';
            handFrames = []; handSides = [];
            if (suppressed('hand')) return Promise.resolve();
            return flags.liveness > 0 ? liveHand(side) : decide('hand', { vec: JSON.stringify(feat), side: side }, 'hand');
          }
          return Promise.resolve();
        }
        hint(S.show_hand);
      } else { handFrames = []; handSides = []; }
    }

    if (flags.face && Bio.faceReady) {
      return Bio.findFace(video).then(function (f) {
        if (!f) { faceSeen = 0; lastFaceBox = null; drawBox(null); return; }
        lastSign = Date.now();
        drawBox(f, f.w >= FACE_MIN_W ? '#7cf3a5' : '#ffb454');
        if (f.w < FACE_MIN_W) { faceSeen = 0; hint(S.face_far); return; }
        var moved = lastFaceBox ? Math.hypot((f.x + f.w / 2) - (lastFaceBox.x + lastFaceBox.w / 2), (f.y + f.h / 2) - (lastFaceBox.y + lastFaceBox.h / 2)) : 1;
        lastFaceBox = f;
        faceSeen = moved < 0.06 ? faceSeen + 1 : 1;
        if (faceSeen < 2) return;
        hint('');
        var vecs = [];
        var grab = function (i) {
          if (i >= 3) return Promise.resolve();
          return Bio.faceVector(video).then(function (v) { if (v && v.straight) vecs.push(v.vec); return grab(i + 1); });
        };
        return grab(0).then(function () {
          if (vecs.length < 2 || Bio.distance(vecs[0], vecs[1]) > 0.4) { return; }   // not steady or not looking straight: try again
          faceSeen = 0;
          var vec = Bio.mean(vecs);
          if (recent && recent.key.indexOf('face:') === 0 && Date.now() < recent.until && Bio.distance(vec, recent.vec) < 0.4) return;
          var go = flags.liveness > 0 ? liveFace(vec) : decide('face', { vec: JSON.stringify(vec) }, 'face:' + Date.now());
          return go.then(function () {
            if (recent) { recent.vec = vec; recent.key = 'face:same'; }
          });
        });
      });
    }
    return Promise.resolve();
  }

  function loop() {
    if (!running) return;
    var now = Date.now();
    if (busy || now < coolUntil) { window.setTimeout(loop, 200); return; }
    if (state === 'idle') {
      var r = motion.update(video);
      hits.push(r > MOTION_T ? 1 : 0); if (hits.length > 4) hits.shift();
      if (hits.reduce(function (a, b) { return a + b; }, 0) >= 2) { hits = []; lastSign = now; setState('active'); }
      window.setTimeout(loop, 140);
      return;
    }
    scanOnce().catch(function (err) { if (window.console) console.error('gate scan:', err && err.message ? err.message : err); }).then(function () {
      if (!busy && Date.now() - lastSign > ACTIVE_MS) { drawBox(null); hint(''); motion.reset(); setState('idle'); }
      window.setTimeout(loop, 25);
    });
  }

  // ---- start ---------------------------------------------------------------------------------

  var camMsg = { insecure: S.cam_insecure, denied: S.cam_denied, none: S.cam_none, busy: S.cam_busy };

  function fillCameras(current) {
    Bio.cameras().then(function (list) {
      if (list.length < 2) { camSelect.hidden = true; return; }
      camSelect.innerHTML = '';
      list.forEach(function (d, i) {
        var o = document.createElement('option'); o.value = d.deviceId; o.textContent = d.label || (S.camera + ' ' + (i + 1));
        if (current && d.deviceId === current) o.selected = true;
        camSelect.appendChild(o);
      });
      camSelect.hidden = false;
    }).catch(function () { /* ignore */ });
  }

  function openCamera(deviceId) {
    if (stream) stream.getTracks().forEach(function (t) { t.stop(); });
    return Bio.openCamera(video, deviceId).then(function (s) {
      stream = s;
      var track = s.getVideoTracks()[0];
      track.addEventListener('ended', function () {
        running = false; setState('boot', S.cam_busy); showResult('bad', S.cam_busy, '', 'alert');
        window.setTimeout(function () { openCamera(deviceId).then(function () { running = true; setState('idle'); idleResult(); loop(); }).catch(function () {}); }, 4000);
      });
      var id = track.getSettings().deviceId; try { localStorage.setItem('wk_gate_cam', id || ''); } catch (e) { /* ignore */ }
      fillCameras(id);
    });
  }

  function loadModels() {
    var jobs = [];
    var failed = false;
    if (flags.face) jobs.push(Bio.loadFace(cfg.vendor).catch(function () { failed = true; }));
    if (flags.hand) jobs.push(Bio.loadHand(cfg.vendor).catch(function () { failed = true; }));
    return Promise.all(jobs).then(function () { return failed; });
  }

  $('g-go').addEventListener('click', function () {
    audioCtx();                                           // the click lets the browser play sound and speak
    preloadClips();
    if ('speechSynthesis' in window) { try { window.speechSynthesis.speak(new SpeechSynthesisUtterance('')); } catch (e) { /* ignore */ } }
    startMsg.hidden = true;
    var saved = ''; try { saved = localStorage.getItem('wk_gate_cam') || ''; } catch (e) { /* ignore */ }
    openCamera(saved).catch(function (err) {
      if (saved && err.code === 'none') return openCamera('');       // the remembered camera is gone: take the default one
      throw err;
    }).then(function () {
      startBox.hidden = true;
      setState('boot', S.loading);
      showResult('idle', S.loading, '', 'camera');
      return loadModels();
    }).then(function (failed) {
      if (failed) { hint(S.models_fail); window.setTimeout(function () { hint(''); }, 8000); }
      idleResult();
      running = true; setState('idle'); loop();
      try { if (navigator.wakeLock) navigator.wakeLock.request('screen').catch(function () {}); } catch (e) { /* ignore */ }
    }).catch(function (err) {
      startMsg.textContent = camMsg[err.code] || S.cam_busy; startMsg.hidden = false;
    });
  });

  camSelect.addEventListener('change', function () { openCamera(camSelect.value).catch(function (e) { hint(camMsg[e.code] || S.cam_busy); }); });
  $('g-voice').addEventListener('click', function () { audioCtx(); if (!Object.keys(clips).length) preloadClips(); tone(TONES.ok); window.setTimeout(function () { play('test', S.voice_test); }, 300); });
  $('g-full').addEventListener('click', function () {
    if (document.fullscreenElement) document.exitFullscreen(); else if (root.requestFullscreen) root.requestFullscreen().catch(function () {});
  });
  Array.prototype.forEach.call(document.querySelectorAll('[data-mode]'), function (b) {
    b.addEventListener('click', function () {
      mode = b.getAttribute('data-mode');
      Array.prototype.forEach.call(document.querySelectorAll('[data-mode]'), function (x) { x.classList.toggle('on', x === b); });
    });
  });

  // the clock shows the time of the server
  var timeEl = $('g-time'), base = cfg.now, tz = cfg.tz * 1000, loaded = Date.now();
  window.setInterval(function () {
    var d = new Date(base + (Date.now() - loaded) + tz), p = function (n) { return (n < 10 ? '0' : '') + n; };
    timeEl.textContent = p(d.getUTCHours()) + ':' + p(d.getUTCMinutes()) + ':' + p(d.getUTCSeconds());
  }, 1000);

  setState('boot', S.start);
})();
