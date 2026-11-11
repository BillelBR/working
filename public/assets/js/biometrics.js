// What the entrance camera can see: motion, a QR badge, a face (128 numbers), a hand (finger proportions).
// Everything runs in the browser, offline; only numbers leave the page. Used by the entrance page and by the enrolment page.
(function (global) {
  'use strict';

  var Bio = {};

  // ---- camera ---------------------------------------------------------------------------------

  /** Opens the camera. On failure the error has .code: insecure | denied | none | busy. */
  Bio.openCamera = function (video, deviceId) {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      var e0 = new Error('insecure'); e0.code = 'insecure'; return Promise.reject(e0);
    }
    var video_c = { width: { ideal: 1280 }, height: { ideal: 720 } };
    if (deviceId) video_c.deviceId = { exact: deviceId };
    return navigator.mediaDevices.getUserMedia({ video: video_c, audio: false }).then(function (stream) {
      video.srcObject = stream;
      return new Promise(function (resolve) {
        var done = function () { video.play().catch(function () {}); resolve(stream); };
        if (video.readyState >= 2) done(); else video.onloadeddata = done;
      });
    }).catch(function (err) {
      var code = 'busy';
      var n = err && err.name;
      if (n === 'NotAllowedError' || n === 'SecurityError') code = 'denied';
      else if (n === 'NotFoundError' || n === 'OverconstrainedError') code = 'none';
      var e = new Error(code); e.code = code; throw e;
    });
  };

  Bio.cameras = function () {
    return navigator.mediaDevices.enumerateDevices().then(function (list) {
      return list.filter(function (d) { return d.kind === 'videoinput'; });
    });
  };

  // ---- motion ---------------------------------------------------------------------------------

  /** Compares small grey copies of two frames: returns the share of the picture that changed. */
  Bio.Motion = function () {
    var c = document.createElement('canvas');
    c.width = 64; c.height = 48;
    var ctx = c.getContext('2d', { willReadFrequently: true });
    var prev = null;
    this.reset = function () { prev = null; };
    this.update = function (video) {
      if (!video.videoWidth) return 0;
      ctx.drawImage(video, 0, 0, 64, 48);
      var d = ctx.getImageData(0, 0, 64, 48).data;
      var cur = new Uint8Array(64 * 48);
      for (var i = 0, j = 0; i < d.length; i += 4, j++) cur[j] = (d[i] * 77 + d[i + 1] * 150 + d[i + 2] * 29) >> 8;
      var changed = 0;
      if (prev) {
        for (var k = 0; k < cur.length; k++) if (Math.abs(cur[k] - prev[k]) > 24) changed++;
      }
      var ratio = prev ? changed / cur.length : 0;
      prev = cur;
      return ratio;
    };
  };

  // ---- QR badge -------------------------------------------------------------------------------

  var qrCanvas = document.createElement('canvas');
  var qrCtx = qrCanvas.getContext('2d', { willReadFrequently: true });

  /** @returns {string|null} the text of a QR code in the picture */
  Bio.readQr = function (video) {
    if (!video.videoWidth || typeof global.jsQR !== 'function') return null;
    var w = Math.min(800, video.videoWidth);
    var h = Math.round(w * video.videoHeight / video.videoWidth);
    qrCanvas.width = w; qrCanvas.height = h;
    qrCtx.drawImage(video, 0, 0, w, h);
    var img = qrCtx.getImageData(0, 0, w, h);
    var r = global.jsQR(img.data, w, h, { inversionAttempts: 'attemptBoth' });
    return r && r.data ? r.data : null;
  };

  // ---- face -----------------------------------------------------------------------------------

  var faceOpts = null;

  Bio.loadFace = function (vendor) {
    var fa = global.faceapi;
    if (!fa) return Promise.reject(new Error('face library missing'));
    return fa.tf.setBackend('webgl').catch(function () { return false; }).then(function (ok) {
      return ok === false ? fa.tf.setBackend('cpu') : ok;
    }).then(function () { return fa.tf.ready(); }).then(function () {
      var url = vendor + 'faceapi/model';
      return Promise.all([fa.nets.tinyFaceDetector.loadFromUri(url), fa.nets.faceLandmark68TinyNet.loadFromUri(url), fa.nets.faceRecognitionNet.loadFromUri(url)]);
    }).then(function () {
      faceOpts = new fa.TinyFaceDetectorOptions({ inputSize: 320, scoreThreshold: 0.55 });
      Bio.faceReady = true;
    });
  };

  /** Quick look: is there a face, how big, where. Box values are shares of the picture (0..1). */
  Bio.findFace = function (video) {
    if (!Bio.faceReady || !video.videoWidth) return Promise.resolve(null);
    return global.faceapi.detectSingleFace(video, faceOpts).then(function (d) {
      if (!d) return null;
      var b = d.relativeBox;
      return { x: b.x, y: b.y, w: b.width, h: b.height, score: d.score };
    });
  };

  /** The 128-number template of the face in front of the camera, only when it looks straight at the camera. */
  Bio.faceVector = function (video) {
    if (!Bio.faceReady || !video.videoWidth) return Promise.resolve(null);
    return global.faceapi.detectSingleFace(video, faceOpts).withFaceLandmarks(true).withFaceDescriptor().then(function (r) {
      if (!r) return null;
      var p = r.landmarks.positions;
      var left = p[0].x, right = p[16].x, nose = p[30].x;
      var yaw = (nose - left) / Math.max(1, right - left);          // 0.5 = straight
      var b = r.detection.relativeBox;
      return { vec: Array.prototype.slice.call(r.descriptor), yaw: yaw, straight: yaw > 0.34 && yaw < 0.66, box: { x: b.x, y: b.y, w: b.width, h: b.height }, score: r.detection.score };
    });
  };

  // ---- proof of life ----------------------------------------------------------------------------
  // A flat picture (a print, a phone screen) cannot move the nose between the two sides of the face: only a real head can turn.
  // yaw = position of the nose between the jaw edges: 0.5 straight, lower = head turned to the PERSON'S right, higher = to the left.
  var TURN = 0.10, CENTER_LO = 0.42, CENTER_HI = 0.58;

  Bio.faceMesh = function (video) {
    if (!Bio.faceReady || !video.videoWidth) return Promise.resolve(null);
    return global.faceapi.detectSingleFace(video, faceOpts).withFaceLandmarks(true).then(function (r) {
      if (!r) return null;
      var p = r.landmarks.positions;
      var yaw = (p[30].x - p[0].x) / Math.max(1, p[16].x - p[0].x);
      var b = r.detection.relativeBox;
      return { yaw: yaw, x: b.x, y: b.y, w: b.width, h: b.height };
    });
  };

  /**
   * Asks for the head turns in `turns` (['right'], ['left', 'right']...), with a "look straight" step before, between and after, and checks every
   * step on the landmarks. onStep({kind:'straight'|'turn', dir}) is called when a step starts. Resolves {ok, reason: ok|timeout|noface|cancel}.
   */
  Bio.liveFace = function (video, turns, onStep, opts) {
    opts = opts || {};
    var stepMs = opts.stepMs || 7000, lostMs = 2500;
    var seq = [];
    turns.forEach(function (d) { seq.push({ kind: 'straight' }); seq.push({ kind: 'turn', dir: d }); });
    seq.push({ kind: 'straight' });
    return new Promise(function (resolve) {
      var i = 0, hits = 0, started = Date.now(), seen = Date.now(), frames = 0;
      var enter = function (k) { i = k; hits = 0; started = Date.now(); if (onStep) onStep(seq[k]); };
      var done = function (ok, reason) { resolve({ ok: ok, reason: reason, frames: frames }); };
      enter(0);
      (function tick() {
        if (opts.cancel && opts.cancel()) return done(false, 'cancel');
        Bio.faceMesh(video).then(function (m) {
          var now = Date.now();
          frames++;
          if (!m) {
            if (now - seen > lostMs) return done(false, 'noface');
          } else {
            seen = now;
            if (opts.onFrame) opts.onFrame(m, seq[i]);
            var st = seq[i], good;
            if (st.kind === 'straight') good = m.yaw >= CENTER_LO && m.yaw <= CENTER_HI;
            else good = st.dir === 'right' ? m.yaw <= 0.5 - TURN : m.yaw >= 0.5 + TURN;
            hits = good ? hits + 1 : 0;
            if (hits >= 2) {
              if (i + 1 >= seq.length) return done(true, 'ok');
              enter(i + 1);
            }
          }
          if (Date.now() - started > stepMs) return done(false, 'timeout');
          window.setTimeout(tick, 25);
        }).catch(function () { window.setTimeout(tick, 150); });
      })();
    });
  };

  Bio.distance = function (a, b) {
    var s = 0;
    for (var i = 0; i < a.length; i++) { var d = a[i] - b[i]; s += d * d; }
    return Math.sqrt(s);
  };

  Bio.mean = function (list) {
    var out = new Array(list[0].length).fill(0);
    list.forEach(function (v) { for (var i = 0; i < v.length; i++) out[i] += v[i] / list.length; });
    return out;
  };

  // ---- hand -----------------------------------------------------------------------------------

  var handLandmarker = null;

  Bio.loadHand = function (vendor) {
    var base = vendor + 'mediapipe/';
    return import(base + 'vision_bundle.js').then(function (mp) {
      return mp.FilesetResolver.forVisionTasks(base + 'wasm').then(function (fileset) {
        var make = function (delegate) {
          return mp.HandLandmarker.createFromOptions(fileset, {
            baseOptions: { modelAssetPath: base + 'hand_landmarker.task', delegate: delegate },
            runningMode: 'VIDEO', numHands: 1, minHandDetectionConfidence: 0.6, minHandPresenceConfidence: 0.6, minTrackingConfidence: 0.5
          });
        };
        return make('GPU').catch(function () { return make('CPU'); });
      });
    }).then(function (lm) { handLandmarker = lm; Bio.handReady = true; });
  };

  function dist3(a, b) { var x = a.x - b.x, y = a.y - b.y, z = a.z - b.z; return Math.sqrt(x * x + y * y + z * z); }

  /** 24 proportions of the hand, each divided by the wrist-to-middle-finger-base length: they do not change with the distance to the camera. */
  Bio.handFeatures = function (w) {
    var ref = dist3(w[0], w[9]);
    if (ref < 1e-6) return null;
    var pairs = [
      [1, 2], [2, 3], [3, 4], [5, 6], [6, 7], [7, 8], [9, 10], [10, 11], [11, 12], [13, 14], [14, 15], [15, 16], [17, 18], [18, 19], [19, 20],   // finger bones
      [0, 1], [0, 5], [0, 13], [0, 17], [1, 5],                                                                                                 // palm
      [5, 9], [9, 13], [13, 17], [5, 17]                                                                                                       // knuckle widths
    ];
    return pairs.map(function (p) { return dist3(w[p[0]], w[p[1]]) / ref; });
  };

  /**
   * One look for a hand. open = fingers stretched and thumb out; flat = the palm faces the camera; size = share of the picture width.
   * @returns {{x:number,y:number,w:number,h:number,open:boolean,flat:boolean,side:string,features:number[],score:number}|null}
   */
  Bio.findHand = function (video) {
    if (!handLandmarker || !video.videoWidth) return null;
    var r = handLandmarker.detectForVideo(video, performance.now());
    if (!r || !r.landmarks || !r.landmarks.length) return null;
    var lm = r.landmarks[0], wl = r.worldLandmarks[0];
    var vw = video.videoWidth, vh = video.videoHeight;
    var minx = 1, maxx = 0, miny = 1, maxy = 0;
    lm.forEach(function (p) { minx = Math.min(minx, p.x); maxx = Math.max(maxx, p.x); miny = Math.min(miny, p.y); maxy = Math.max(maxy, p.y); });
    var px = function (i) { return { x: lm[i].x * vw, y: lm[i].y * vh }; };
    var d2 = function (a, b) { return Math.hypot(a.x - b.x, a.y - b.y); };
    var wrist = px(0), refPx = d2(wrist, px(9)) || 1;
    var open = true;
    [[8, 6], [12, 10], [16, 14], [20, 18]].forEach(function (f) { if (d2(wrist, px(f[0])) < d2(wrist, px(f[1])) * 1.15) open = false; });
    if (d2(px(4), px(5)) < refPx * 0.45) open = false;
    var a = { x: wl[5].x - wl[0].x, y: wl[5].y - wl[0].y, z: wl[5].z - wl[0].z }, b = { x: wl[17].x - wl[0].x, y: wl[17].y - wl[0].y, z: wl[17].z - wl[0].z };
    var n = { x: a.y * b.z - a.z * b.y, y: a.z * b.x - a.x * b.z, z: a.x * b.y - a.y * b.x };
    var nl = Math.sqrt(n.x * n.x + n.y * n.y + n.z * n.z) || 1;
    var flat = Math.abs(n.z) / nl > 0.82;
    var hd = (r.handedness || r.handednesses || [[{}]])[0][0] || {};
    return {
      x: minx, y: miny, w: maxx - minx, h: maxy - miny, open: open, flat: flat,
      side: String(hd.categoryName || 'right').toLowerCase() === 'left' ? 'left' : 'right', score: hd.score || 0, features: Bio.handFeatures(wl), landmarks: lm
    };
  };

  /** Proof of life for a hand: close it into a fist, then open it again (a picture of a hand cannot). onStep({kind:'close'|'open'}). */
  Bio.liveHand = function (video, onStep, opts) {
    opts = opts || {};
    var stepMs = opts.stepMs || 7000, lostMs = 2500, seq = [{ kind: 'close' }, { kind: 'open' }];
    return new Promise(function (resolve) {
      var i = 0, hits = 0, started = Date.now(), seen = Date.now();
      var enter = function (k) { i = k; hits = 0; started = Date.now(); if (onStep) onStep(seq[k]); };
      var done = function (ok, reason) { resolve({ ok: ok, reason: reason }); };
      enter(0);
      (function tick() {
        if (opts.cancel && opts.cancel()) return done(false, 'cancel');
        var h = null;
        try { h = Bio.findHand(video); } catch (e) { h = null; }
        var now = Date.now();
        if (!h) { if (now - seen > lostMs) return done(false, 'nohand'); }
        else {
          seen = now;
          var good = seq[i].kind === 'close' ? !h.open : (h.open && h.flat);
          hits = good ? hits + 1 : 0;
          if (hits >= 2) { if (i + 1 >= seq.length) return done(true, 'ok'); enter(i + 1); }
        }
        if (Date.now() - started > stepMs) return done(false, 'timeout');
        window.setTimeout(tick, 60);
      })();
    });
  };

  /** Per-feature median of several looks at the same hand. */
  Bio.median = function (list) {
    var n = list[0].length, out = [];
    for (var i = 0; i < n; i++) {
      var col = list.map(function (v) { return v[i]; }).sort(function (a, b) { return a - b; });
      out.push(col[Math.floor(col.length / 2)]);
    }
    return out;
  };

  // ---- pictures -------------------------------------------------------------------------------

  /** A small JPEG of what the camera sees now (kept as proof of the punch). */
  Bio.snapshot = function (video, width) {
    if (!video.videoWidth) return '';
    var c = document.createElement('canvas');
    c.width = width || 360; c.height = Math.round(c.width * video.videoHeight / video.videoWidth);
    c.getContext('2d').drawImage(video, 0, 0, c.width, c.height);
    return c.toDataURL('image/jpeg', 0.72);
  };

  global.WKBio = Bio;
})(window);
