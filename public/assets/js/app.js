// Behaviour of the pages. No inline scripts anywhere (the Content-Security-Policy forbids them): everything is driven by data- attributes.
(function () {
  'use strict';

  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  // theme switch
  var themeBtn = $('[data-theme-toggle]');
  if (themeBtn) {
    themeBtn.addEventListener('click', function () {
      var cur = document.documentElement.getAttribute('data-theme');
      if (!cur) cur = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
      var next = cur === 'dark' ? 'light' : 'dark';
      document.documentElement.setAttribute('data-theme', next);
      try { localStorage.setItem('wk_theme', next); } catch (e) { /* ignore */ }
    });
  }

  // collapse the sidebar to icons only (desktop); the choice is kept on the device
  var collapseBtn = $('[data-nav-collapse]');
  if (collapseBtn) {
    collapseBtn.addEventListener('click', function () {
      var mini = document.documentElement.classList.toggle('nav-mini');
      try { localStorage.setItem('wk_nav', mini ? 'mini' : 'full'); } catch (e) { /* ignore */ }
    });
  }

  // mobile menu
  $$('[data-menu-toggle]').forEach(function (btn) {
    btn.addEventListener('click', function (ev) { ev.stopPropagation(); document.body.classList.toggle('nav-open'); });
  });
  document.addEventListener('click', function (ev) {
    if (document.body.classList.contains('nav-open') && !ev.target.closest('.sidebar')) document.body.classList.remove('nav-open');
  });
  document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') document.body.classList.remove('nav-open'); });

  // phones: tables become a list of cards; each cell carries the name of its column
  $$('table.table:not(.sheet)').forEach(function (tb) {
    var heads = $$('thead th', tb).map(function (th) { return th.textContent.trim(); });
    if (!heads.length) return;
    $$('tbody tr', tb).forEach(function (tr) {
      var i = 0;
      Array.prototype.forEach.call(tr.children, function (td) {
        var span = parseInt(td.getAttribute('colspan') || '1', 10);
        if (span === 1 && heads[i]) td.setAttribute('data-label', heads[i]);
        if (td.querySelector('.person')) td.classList.add('lead');
        else if (span === 1 && heads[i] && td.firstChild && !td.classList.contains('actions')) {
          var cv = document.createElement('div'); cv.className = 'cv';
          while (td.firstChild) cv.appendChild(td.firstChild);
          td.appendChild(cv);
        }
        i += span;
      });
    });
    tb.classList.add('cards-m');
  });

  // dialogs: <button data-dialog="id" data-fill='{"name":"value"}'> opens <dialog id="id"> and fills its fields
  function fill(dlg, data) {
    var form = $('form', dlg);
    if (!form) return;
    form.reset();
    $$('[data-default]', form).forEach(function (el) { el.value = el.getAttribute('data-default'); });
    Object.keys(data || {}).forEach(function (k) {
      var v = data[k];
      var els = form.querySelectorAll('[name="' + k + '"], [name="' + k + '[]"]');
      Array.prototype.forEach.call(els, function (el) {
        if (el.type === 'checkbox') {
          el.checked = Array.isArray(v) ? v.map(String).indexOf(el.value) !== -1 : (String(v) === el.value || v === true);
        } else if (el.type === 'radio') {
          el.checked = String(v) === el.value;
        } else {
          el.value = v === null ? '' : v;
        }
      });
      var out = form.querySelector('[data-out="' + k + '"]');
      if (out) out.textContent = v;
    });
  }
  document.addEventListener('click', function (ev) {
    var open = ev.target.closest('[data-dialog]');
    if (open) {
      var dlg = document.getElementById(open.getAttribute('data-dialog'));
      if (!dlg) return;
      var data = {};
      try { data = JSON.parse(open.getAttribute('data-fill') || '{}'); } catch (e) { data = {}; }
      fill(dlg, data);
      var title = open.getAttribute('data-title');
      if (title) { var h = $('[data-dlg-title]', dlg); if (h) h.textContent = title; }
      dlg.showModal();
      var first = $('input:not([type=hidden]):not([readonly]), select, textarea', dlg);
      if (first) first.focus();
      return;
    }
    var close = ev.target.closest('[data-close]');
    if (close) { var d = close.closest('dialog'); if (d) d.close(); return; }
    if (ev.target.tagName === 'DIALOG') ev.target.close();   // click on the backdrop
  });

  // confirmation before a destructive action
  document.addEventListener('submit', function (ev) {
    var msg = ev.target.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) ev.preventDefault();
  });

  // filters that apply themselves
  $$('[data-autosubmit]').forEach(function (el) {
    el.addEventListener('change', function () { var f = el.closest('form'); if (f) f.submit(); });
  });

  // copy a text to the clipboard: <button data-copy="id-of-the-field">
  $$('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
      var el = document.getElementById(b.getAttribute('data-copy'));
      if (!el) return;
      var done = function () { var old = b.innerHTML; b.textContent = '\u2713'; window.setTimeout(function () { b.innerHTML = old; }, 1400); };
      if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(el.value).then(done); }
      else { el.focus(); el.select(); try { document.execCommand('copy'); done(); } catch (e) { /* the text stays selected: Ctrl+C */ } }
    });
  });

  // print button
  $$('[data-print]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });

  // dashboard: refresh the numbers and the latest punches every 20 seconds
  var live = $('[data-live]');
  if (live) {
    var url = live.getAttribute('data-live');
    var tick = function () {
      fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (d) {
          if (!d || !d.ok) return;
          Object.keys(d.stats).forEach(function (k) { var el = $('[data-stat="' + k + '"]'); if (el) el.textContent = d.stats[k]; });
          var feed = $('[data-feed]');
          if (feed) {
            if (!d.recent.length) { return; }
            feed.innerHTML = '';
            d.recent.forEach(function (r) {
              var li = document.createElement('li');
              var t = document.createElement('span'); t.className = 'time num'; t.textContent = r.time;
              var n = document.createElement('span'); n.style.flex = '1'; n.textContent = r.name; if (!r.known) n.className = 'muted';
              var s = document.createElement('span'); s.className = 'badge'; s.textContent = r.method + ' · ' + r.source;
              li.appendChild(t); li.appendChild(n); li.appendChild(s); feed.appendChild(li);
            });
          }
          var stamp = $('[data-stamp]'); if (stamp) stamp.textContent = d.time;
        }).catch(function () { /* offline for a moment: try again next time */ });
    };
    window.setInterval(tick, 20000);
  }
})();
