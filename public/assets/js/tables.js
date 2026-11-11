// Every list gets what a professional list has: search in the rows, sortable columns, a count, comfortable / compact density, a sticky header
// on long lists, and CSV export (opens in Excel). Nothing is needed in the pages: it reads the table that is already there.
(function () {
  'use strict';
  var lang = (document.documentElement.lang || 'en').slice(0, 2);
  var D = {
    en: { search: 'Search in this list…', rows: 'rows', of: 'of', export: 'Excel / CSV', compact: 'Compact', comfy: 'Comfortable', none: 'No row matches your search.', clear: 'Clear' },
    fr: { search: 'Rechercher dans cette liste…', rows: 'lignes', of: 'sur', export: 'Excel / CSV', compact: 'Compact', comfy: 'Confortable', none: 'Aucune ligne ne correspond.', clear: 'Effacer' },
    ar: { search: 'ابحث في هذه القائمة…', rows: 'سطر', of: 'من', export: 'Excel / CSV', compact: 'مضغوط', comfy: 'مريح', none: 'لا يوجد سطر مطابق لبحثك.', clear: 'مسح' }
  };
  var T = D[lang] || D.en;
  var collator;
  try { collator = new Intl.Collator(lang === 'ar' ? 'ar' : lang, { numeric: true, sensitivity: 'base' }); } catch (e) { collator = new Intl.Collator(undefined, { numeric: true, sensitivity: 'base' }); }

  var el = function (tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text !== undefined) e.textContent = text; return e; };
  var icon = function (name) { var s = document.createElementNS('http://www.w3.org/2000/svg', 'svg'); s.setAttribute('class', 'icon'); s.setAttribute('aria-hidden', 'true'); var u = document.createElementNS('http://www.w3.org/2000/svg', 'use'); u.setAttribute('href', '#i-' + name); s.appendChild(u); return s; };
  var clean = function (s) { return String(s).replace(/\s+/g, ' ').trim(); };
  var plain = function (s) { return clean(s).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); };

  /** A cell as something sortable: number, date (dd/mm/yyyy or yyyy-mm-dd), time, or text. */
  function key(cell) {
    var raw = cell.getAttribute('data-sort');
    var t = clean(raw !== null ? raw : cell.textContent);
    if (t === '' || t === '-') return { k: 0, v: '' };
    var m = /^(\d{1,2})\/(\d{1,2})\/(\d{4})(?:\D+(\d{1,2}):(\d{2}))?/.exec(t);
    if (m) return { k: 1, v: +m[3] * 1e8 + +m[2] * 1e6 + +m[1] * 1e4 + (m[4] ? +m[4] * 100 + +m[5] : 0) };
    m = /^(\d{4})-(\d{2})-(\d{2})/.exec(t);
    if (m) return { k: 1, v: +m[1] * 1e8 + +m[2] * 1e6 + +m[3] * 1e4 };
    m = /^(\d{1,2}):(\d{2})$/.exec(t);
    if (m) return { k: 1, v: +m[1] * 60 + +m[2] };
    var n = t.replace(/[\s  ,]/g, '').replace(/[^\d.\-+]/g, '');
    if (n !== '' && /^[+-]?\d+(\.\d+)?$/.test(n) && /^[+-]?[\d\s ,.]+/.test(t)) return { k: 1, v: parseFloat(n) };
    return { k: 2, v: t };
  }
  function cmp(a, b) {
    if (a.k !== b.k) return a.k === 0 ? 1 : (b.k === 0 ? -1 : a.k - b.k);       // empty cells go last
    if (a.k === 2) return collator.compare(a.v, b.v);
    return a.v - b.v;
  }

  function enhance(table) {
    if (table.getAttribute('data-tbl') === '1') return;
    var tb = table.tBodies[0];
    if (!tb) return;
    // rows come in groups: a row whose first cell spans the table (a hint line) belongs to the row before it
    var groups = [];
    Array.prototype.forEach.call(tb.rows, function (tr) {
      var c = tr.cells[0];
      var span = c && parseInt(c.getAttribute('colspan') || '1', 10) > 1;
      if (span && groups.length && !c.classList.contains('empty')) groups[groups.length - 1].push(tr); else if (!(span && c.classList.contains('empty'))) groups.push([tr]);
    });
    if (!groups.length) return;
    table.setAttribute('data-tbl', '1');
    var wrap = table.closest('.table-wrap') || table.parentNode;
    var card = table.closest('.card');
    var total = groups.length;

    // ---- toolbar
    var bar = el('div', 'tbl-bar');
    var searchBox = null;
    if (total >= 6) {
      var lab = el('label', 'tbl-search'); lab.appendChild(icon('search'));
      searchBox = el('input', ''); searchBox.type = 'search'; searchBox.placeholder = T.search; searchBox.setAttribute('aria-label', T.search); searchBox.autocomplete = 'off';
      lab.appendChild(searchBox); bar.appendChild(lab);
    }
    var count = el('span', 'tbl-count'); bar.appendChild(count);
    bar.appendChild(el('span', 'tbl-grow'));
    var dens = el('button', 'btn sm ghost tbl-dens'); dens.type = 'button';
    var csv = el('button', 'btn sm tbl-csv'); csv.type = 'button'; csv.appendChild(icon('download')); csv.appendChild(document.createTextNode(' ' + T.export));
    if (total >= 6) bar.appendChild(dens);
    bar.appendChild(csv);
    wrap.parentNode.insertBefore(bar, wrap);
    var none = el('div', 'tbl-none', T.none); none.hidden = true; wrap.appendChild(none);

    // ---- density (kept on this computer)
    var density = 'comfy';
    try { density = localStorage.getItem('wk_density') || 'comfy'; } catch (e) { /* ignore */ }
    function applyDensity() { table.classList.toggle('compact', density === 'compact'); dens.textContent = density === 'compact' ? T.comfy : T.compact; }
    dens.addEventListener('click', function () { density = density === 'compact' ? 'comfy' : 'compact'; try { localStorage.setItem('wk_density', density); } catch (e) { /* ignore */ } applyDensity(); });
    applyDensity();
    if (total > 14) wrap.classList.add('tall');                                      // long list: its own scroll, so the header stays in view

    // ---- search
    function visibleGroups() { return groups.filter(function (g) { return !g[0].hidden; }); }
    function refreshCount(q) {
      var n = visibleGroups().length;
      count.textContent = q ? n + ' ' + T.of + ' ' + total : total + ' ' + T.rows;
      none.hidden = n > 0;
    }
    if (searchBox) {
      var texts = groups.map(function (g) { return plain(g.map(function (r) { return r.textContent; }).join(' ')); });
      searchBox.addEventListener('input', function () {
        var q = plain(searchBox.value);
        groups.forEach(function (g, i) { var hide = q !== '' && texts[i].indexOf(q) === -1; g.forEach(function (r) { r.hidden = hide; }); });
        refreshCount(q);
      });
    }
    refreshCount('');

    // ---- sort
    var heads = table.tHead ? Array.prototype.slice.call(table.tHead.rows[0].cells) : [];
    var sorted = { col: -1, dir: 1 };
    heads.forEach(function (th, i) {
      if (clean(th.textContent) === '' || th.hasAttribute('data-nosort')) return;
      th.classList.add('sortable'); th.tabIndex = 0; th.setAttribute('role', 'button'); th.setAttribute('aria-sort', 'none');
      var go = function () {
        sorted.dir = sorted.col === i ? -sorted.dir : 1; sorted.col = i;
        var keyed = groups.map(function (g, idx) { var c = g[0].cells[i]; return { g: g, k: c ? key(c) : { k: 0, v: '' }, idx: idx }; });
        keyed.sort(function (a, b) { var r = cmp(a.k, b.k); if (a.k.k === 0 || b.k.k === 0) return r; return (r * sorted.dir) || (a.idx - b.idx); });
        groups = keyed.map(function (x) { return x.g; });
        groups.forEach(function (g) { g.forEach(function (r) { tb.appendChild(r); }); });
        heads.forEach(function (h, j) { h.setAttribute('aria-sort', j === i ? (sorted.dir === 1 ? 'ascending' : 'descending') : 'none'); });
        if (searchBox) searchBox.dispatchEvent(new Event('input'));
      };
      th.addEventListener('click', go);
      th.addEventListener('keydown', function (ev) { if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); go(); } });
    });

    // ---- export of what is on screen (UTF-8 with a mark so that Excel reads Arabic and French correctly)
    csv.addEventListener('click', function () {
      var skip = [];
      heads.forEach(function (h, i) { if (clean(h.textContent) === '') skip.push(i); });
      var q = function (s) { s = clean(s); if (/^[=+\-@]/.test(s)) s = "'" + s; return '"' + s.replace(/"/g, '""') + '"'; };
      var rows = [heads.filter(function (h, i) { return skip.indexOf(i) === -1; }).map(function (h) { return q(h.textContent); }).join(';')];
      visibleGroups().forEach(function (g) {
        var tr = g[0];
        rows.push(Array.prototype.filter.call(tr.cells, function (c, i) { return skip.indexOf(i) === -1; }).map(function (c) { return q(c.textContent); }).join(';'));
      });
      var blob = new Blob(['﻿' + rows.join('\r\n')], { type: 'text/csv;charset=utf-8' });
      var a = document.createElement('a');
      var h1 = document.querySelector('h1');
      var d = new Date(), stamp = d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
      a.href = URL.createObjectURL(blob); a.download = clean((h1 ? h1.textContent : 'list')).replace(/[^\w؀-ۿ-]+/g, '_') + '-' + stamp + '.csv';
      document.body.appendChild(a); a.click(); a.remove(); window.setTimeout(function () { URL.revokeObjectURL(a.href); }, 2000);
    });
    if (card) card.classList.add('has-bar');
  }

  function run() {
    Array.prototype.forEach.call(document.querySelectorAll('.card table.table:not(.sheet)'), function (t) {
      if (t.closest('dialog') || t.closest('.statement') || t.hasAttribute('data-notools')) return;
      enhance(t);
    });
  }
  run();
})();
