// A real calendar for every date and month field: month grid, localised names, weekend shading, min/max, keyboard, quick ranges for filters.
// The native <input type="date|month"> stays in the page (hidden) and keeps the value, so forms, validation and scripts work exactly as before.
(function () {
  'use strict';
  var lang = (document.documentElement.lang || 'en').slice(0, 2);
  var rtl = document.documentElement.dir === 'rtl';
  var loc = lang === 'ar' ? 'ar-DZ-u-nu-latn' : (lang === 'fr' ? 'fr-FR' : 'en-GB');
  var D = {
    en: { today: 'Today', clear: 'Clear', pick: 'Choose a date', pickMonth: 'Choose a month', prev: 'Previous month', next: 'Next month', yesterday: 'Yesterday', week: 'This week', month: 'This month', d30: 'Last 30 days', year: 'This year', phD: 'dd/mm/yyyy', phM: 'mm/yyyy' },
    fr: { today: 'Aujourd’hui', clear: 'Effacer', pick: 'Choisir une date', pickMonth: 'Choisir un mois', prev: 'Mois précédent', next: 'Mois suivant', yesterday: 'Hier', week: 'Cette semaine', month: 'Ce mois', d30: '30 derniers jours', year: 'Cette année', phD: 'jj/mm/aaaa', phM: 'mm/aaaa' },
    ar: { today: 'اليوم', clear: 'مسح', pick: 'اختر تاريخًا', pickMonth: 'اختر شهرًا', prev: 'الشهر السابق', next: 'الشهر التالي', yesterday: 'أمس', week: 'هذا الأسبوع', month: 'هذا الشهر', d30: 'آخر 30 يومًا', year: 'هذه السنة', phD: 'يوم/شهر/سنة', phM: 'شهر/سنة' }
  };
  var T = D[lang] || D.en;

  var p2 = function (n) { return (n < 10 ? '0' : '') + n; };
  var iso = function (y, m, d) { return y + '-' + p2(m + 1) + '-' + p2(d); };
  var parse = function (v) { var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(v || ''); return m ? { y: +m[1], m: +m[2] - 1, d: +m[3] } : null; };
  var parseM = function (v) { var m = /^(\d{4})-(\d{2})$/.exec(v || ''); return m ? { y: +m[1], m: +m[2] - 1 } : null; };
  var show = function (v, month) { var x = month ? parseM(v) : parse(v); return x ? (month ? p2(x.m + 1) + '/' + x.y : p2(x.d) + '/' + p2(x.m + 1) + '/' + x.y) : ''; };
  var monthName = function (m) { return new Intl.DateTimeFormat(loc, { month: 'long' }).format(new Date(2024, m, 15)); };
  var monthShort = function (m) { return new Intl.DateTimeFormat(loc, { month: 'short' }).format(new Date(2024, m, 15)); };
  var dayName = function (i) { return new Intl.DateTimeFormat(loc, { weekday: 'short' }).format(new Date(2024, 0, 7 + i)); };    // 7 Jan 2024 is a Sunday
  var todayIso = function () { var n = new Date(); return iso(n.getFullYear(), n.getMonth(), n.getDate()); };
  var icon = function (name) { var s = document.createElementNS('http://www.w3.org/2000/svg', 'svg'); s.setAttribute('class', 'icon'); s.setAttribute('aria-hidden', 'true'); var u = document.createElementNS('http://www.w3.org/2000/svg', 'use'); u.setAttribute('href', '#i-' + name); s.appendChild(u); return s; };
  var el = function (tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text !== undefined) e.textContent = text; return e; };

  var pop = null, cur = null;      // the one open popover and what it edits

  function close(focusBack) {
    if (!pop) return;
    var c = cur; pop.remove(); var back = document.getElementById('dp-back'); if (back) back.remove();
    pop = null; cur = null;
    if (focusBack && c) c.btn.focus();
  }

  function open(ctl) {
    close(false);
    cur = ctl;
    var month = ctl.month, input = ctl.input;
    var sel = month ? parseM(input.value) : parse(input.value);
    var t = new Date();
    var view = sel ? { y: sel.y, m: sel.m } : { y: t.getFullYear(), m: t.getMonth() };
    var min = input.min || '', max = input.max || '';
    var focusIso = (sel && !month) ? iso(sel.y, sel.m, sel.d) : todayIso();
    pop = el('div', 'dp-pop'); pop.setAttribute('role', 'dialog'); pop.setAttribute('aria-label', month ? T.pickMonth : T.pick);
    var host = input.closest('dialog') || document.body;           // inside a modal dialog the popup must live in the dialog or it stays behind
    var narrow = window.matchMedia && window.matchMedia('(max-width: 640px)').matches;
    if (narrow) { pop.classList.add('sheet'); var back = el('div', 'dp-back'); back.id = 'dp-back'; back.addEventListener('click', function () { close(true); }); host.appendChild(back); }
    host.appendChild(pop);

    function disabled(s) { return (min && s < min.slice(0, s.length)) || (max && s > max.slice(0, s.length)); }
    function choose(v) {
      input.value = v;
      input.dispatchEvent(new Event('input', { bubbles: true }));
      input.dispatchEvent(new Event('change', { bubbles: true }));
      close(true);
    }

    function render() {
      pop.textContent = '';
      var head = el('div', 'dp-head');
      var prev = el('button', 'dp-nav'); prev.type = 'button'; prev.setAttribute('aria-label', T.prev); prev.appendChild(icon('chev-left')); if (rtl) prev.classList.add('flip');
      var next = el('button', 'dp-nav'); next.type = 'button'; next.setAttribute('aria-label', T.next); next.appendChild(icon('chev-right')); if (rtl) next.classList.add('flip');
      prev.addEventListener('click', function () { if (month) view.y--; else { view.m--; if (view.m < 0) { view.m = 11; view.y--; } } render(); });
      next.addEventListener('click', function () { if (month) view.y++; else { view.m++; if (view.m > 11) { view.m = 0; view.y++; } } render(); });
      var ms = el('select', 'dp-sel'); ms.setAttribute('aria-label', 'month');
      for (var m = 0; m < 12; m++) { var o = el('option', '', monthName(m)); o.value = m; if (m === view.m) o.selected = true; ms.appendChild(o); }
      ms.addEventListener('change', function () { view.m = +ms.value; render(); });
      var ys = el('select', 'dp-sel'); ys.setAttribute('aria-label', 'year');
      for (var y = view.y - 12; y <= view.y + 12; y++) { var oy = el('option', '', String(y)); oy.value = y; if (y === view.y) oy.selected = true; ys.appendChild(oy); }
      ys.addEventListener('change', function () { view.y = +ys.value; render(); });
      head.appendChild(prev);
      if (!month) head.appendChild(ms);
      head.appendChild(ys); head.appendChild(next);
      pop.appendChild(head);

      var today = todayIso();
      if (month) {
        var grid = el('div', 'dp-months');
        for (var k = 0; k < 12; k++) {
          (function (mm) {
            var v = view.y + '-' + p2(mm + 1);
            var b = el('button', 'dp-month' + (sel && sel.y === view.y && sel.m === mm ? ' on' : '') + (today.slice(0, 7) === v ? ' today' : ''), monthShort(mm)); b.type = 'button';
            b.disabled = disabled(v); b.addEventListener('click', function () { choose(v); });
            grid.appendChild(b);
          })(k);
        }
        pop.appendChild(grid);
      } else {
        var wd = el('div', 'dp-week');
        for (var i = 0; i < 7; i++) { var w = el('span', i >= 5 ? 'we' : '', dayName(i)); wd.appendChild(w); }
        pop.appendChild(wd);
        var days = el('div', 'dp-days'); days.setAttribute('role', 'grid');
        var first = new Date(view.y, view.m, 1), start = first.getDay();                       // Sunday first
        var cells = 42;
        for (var c = 0; c < cells; c++) {
          var d = new Date(view.y, view.m, 1 - start + c), v2 = iso(d.getFullYear(), d.getMonth(), d.getDate()), dow = d.getDay();
          var cls = 'dp-day' + (d.getMonth() !== view.m ? ' out' : '') + (dow === 5 || dow === 6 ? ' we' : '') + (v2 === today ? ' today' : '') + (sel && !month && v2 === iso(sel.y, sel.m, sel.d) ? ' on' : '');
          var b2 = el('button', cls, String(d.getDate())); b2.type = 'button'; b2.setAttribute('data-d', v2); b2.setAttribute('aria-label', show(v2, false));
          b2.disabled = disabled(v2); b2.tabIndex = v2 === focusIso ? 0 : -1;
          b2.addEventListener('click', (function (vv) { return function () { choose(vv); }; })(v2));
          days.appendChild(b2);
        }
        pop.appendChild(days);
      }
      var foot = el('div', 'dp-foot');
      var tb = el('button', 'dp-link', T.today); tb.type = 'button'; tb.disabled = disabled(month ? today.slice(0, 7) : today);
      tb.addEventListener('click', function () { choose(month ? today.slice(0, 7) : today); });
      foot.appendChild(tb);
      if (!input.required) { var cb = el('button', 'dp-link muted', T.clear); cb.type = 'button'; cb.addEventListener('click', function () { choose(''); }); foot.appendChild(cb); }
      pop.appendChild(foot);
    }
    render();
    place(ctl.btn, pop, narrow);
    var dayBtn = pop.querySelector('.dp-day[tabindex="0"]') || pop.querySelector('.dp-month.on') || pop.querySelector('.dp-link');
    if (dayBtn) dayBtn.focus();

    pop.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape') { ev.preventDefault(); ev.stopPropagation(); close(true); return; }
      var t2 = ev.target;
      if (!t2.classList || !t2.classList.contains('dp-day')) return;
      var d = parse(t2.getAttribute('data-d')), delta = 0;
      if (ev.key === 'ArrowLeft') delta = rtl ? 1 : -1; else if (ev.key === 'ArrowRight') delta = rtl ? -1 : 1;
      else if (ev.key === 'ArrowUp') delta = -7; else if (ev.key === 'ArrowDown') delta = 7;
      else if (ev.key === 'PageUp' || ev.key === 'PageDown') { var nd = new Date(d.y, d.m + (ev.key === 'PageUp' ? -1 : 1), d.d); view.y = nd.getFullYear(); view.m = nd.getMonth(); focusIso = iso(nd.getFullYear(), nd.getMonth(), nd.getDate()); ev.preventDefault(); render(); var f = pop.querySelector('.dp-day[data-d="' + focusIso + '"]'); if (f) f.focus(); return; }
      else return;
      ev.preventDefault();
      var n = new Date(d.y, d.m, d.d + delta); view.y = n.getFullYear(); view.m = n.getMonth(); focusIso = iso(n.getFullYear(), n.getMonth(), n.getDate());
      render(); var f2 = pop.querySelector('.dp-day[data-d="' + focusIso + '"]'); if (f2) f2.focus();
    });
  }

  function place(btn, popEl, narrow) {
    if (narrow) return;
    var r = btn.getBoundingClientRect(), pw = popEl.offsetWidth || 300, ph = popEl.offsetHeight || 340;
    var host = popEl.parentNode, hr = host.tagName === 'DIALOG' ? host.getBoundingClientRect() : { left: 0, top: 0 };
    var left = rtl ? r.right - pw : r.left;
    left = Math.max(8, Math.min(left, window.innerWidth - pw - 8));
    var top = r.bottom + 6;
    if (top + ph > window.innerHeight - 8) top = Math.max(8, r.top - ph - 6);
    popEl.style.left = (left - hr.left) + 'px'; popEl.style.top = (top - hr.top) + 'px';
  }

  document.addEventListener('mousedown', function (ev) { if (pop && !pop.contains(ev.target) && !(cur && cur.btn.contains(ev.target))) close(false); });
  window.addEventListener('resize', function () { close(false); });
  document.addEventListener('scroll', function (ev) { if (pop && !pop.contains(ev.target)) close(false); }, true);

  // ---- turn every field into a button + the hidden native field -------------------------------
  var valueDesc = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');

  function enhance(input) {
    if (input.getAttribute('data-dp') === '1') return;
    input.setAttribute('data-dp', '1');
    var month = input.type === 'month';
    var btn = el('button', 'input dp-btn'); btn.type = 'button';
    var label = el('span', 'dp-text'); btn.appendChild(label); btn.appendChild(icon('calendar'));
    btn.setAttribute('aria-haspopup', 'dialog');
    var lab = input.id ? document.querySelector('label[for="' + input.id + '"]') : null;
    if (lab) { btn.setAttribute('aria-label', lab.textContent.trim()); }
    input.classList.add('dp-native'); input.tabIndex = -1;
    input.insertAdjacentElement('afterend', btn);
    var ctl = { input: input, btn: btn, month: month };
    var refresh = function () {
      var v = valueDesc.get.call(input);
      label.textContent = show(v, month) || (month ? T.phM : T.phD);
      label.classList.toggle('empty', !v);
      btn.disabled = input.disabled;
    };
    Object.defineProperty(input, 'value', { get: function () { return valueDesc.get.call(this); }, set: function (v) { valueDesc.set.call(this, v); refresh(); }, configurable: true });
    btn.addEventListener('click', function () { if (pop && cur === ctl) close(true); else open(ctl); });
    btn.addEventListener('keydown', function (ev) { if (ev.key === 'ArrowDown') { ev.preventDefault(); open(ctl); } });
    input.addEventListener('focus', function () { btn.focus(); });        // a label click or a validation message lands on the button
    input.addEventListener('change', refresh);
    if (input.form) input.form.addEventListener('reset', function () { window.setTimeout(refresh, 0); });
    refresh();
  }

  // ---- quick ranges for the filters that have a "from" and a "to" -----------------------------
  function presets(form) {
    var from = form.querySelector('input[name="from"][type="date"]'), to = form.querySelector('input[name="to"][type="date"]');
    if (!from || !to || form.getAttribute('data-presets') === '1' || !form.classList.contains('filters')) return;
    form.setAttribute('data-presets', '1');
    var bar = el('div', 'dp-presets');
    var now = new Date(), y = now.getFullYear(), m = now.getMonth(), d = now.getDate(), dow = now.getDay();
    var ranges = [
      [T.today, iso(y, m, d), iso(y, m, d)],
      [T.yesterday, iso.apply(null, ymd(new Date(y, m, d - 1))), iso.apply(null, ymd(new Date(y, m, d - 1)))],
      [T.week, iso.apply(null, ymd(new Date(y, m, d - dow))), iso(y, m, d)],
      [T.month, iso(y, m, 1), iso(y, m, d)],
      [T.d30, iso.apply(null, ymd(new Date(y, m, d - 29))), iso(y, m, d)],
      [T.year, iso(y, 0, 1), iso(y, m, d)]
    ];
    ranges.forEach(function (r) {
      var b = el('button', 'dp-chip' + (valueDesc.get.call(from) === r[1] && valueDesc.get.call(to) === r[2] ? ' on' : ''), r[0]); b.type = 'button';
      b.addEventListener('click', function () { from.value = r[1]; to.value = (to.max && r[2] > to.max) ? to.max : r[2]; form.submit(); });
      bar.appendChild(b);
    });
    form.insertBefore(bar, form.firstChild);
  }
  function ymd(dt) { return [dt.getFullYear(), dt.getMonth(), dt.getDate()]; }

  function run() {
    Array.prototype.forEach.call(document.querySelectorAll('input[type="date"], input[type="month"]'), enhance);
    Array.prototype.forEach.call(document.querySelectorAll('form.filters'), presets);
  }
  run();
  document.addEventListener('DOMContentLoaded', run);
})();
