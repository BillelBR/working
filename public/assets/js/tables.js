// Every list gets what a professional list has: search in the rows, sortable columns, a count, comfortable / compact density, a sticky header
// on long lists, and export to Excel (.xlsx), PDF or CSV. Nothing is needed in the pages: it reads the table that is already there.
(function () {
  'use strict';
  var lang = (document.documentElement.lang || 'en').slice(0, 2);
  var D = {
    en: { search: 'Search in this list…', rows: 'rows', of: 'of', export: 'Export', xlsx: 'Excel file', pdf: 'PDF file', csv: 'CSV (text)', wait: 'Preparing…', compact: 'Compact', comfy: 'Comfortable', none: 'No row matches your search.', clear: 'Clear' },
    fr: { search: 'Rechercher dans cette liste…', rows: 'lignes', of: 'sur', export: 'Exporter', xlsx: 'Fichier Excel', pdf: 'Fichier PDF', csv: 'CSV (texte)', wait: 'Préparation…', compact: 'Compact', comfy: 'Confortable', none: 'Aucune ligne ne correspond.', clear: 'Effacer' },
    ar: { search: 'ابحث في هذه القائمة…', rows: 'سطر', of: 'من', export: 'تصدير', xlsx: 'ملف Excel', pdf: 'ملف PDF', csv: 'CSV (نص)', wait: 'جارٍ التحضير…', compact: 'مضغوط', comfy: 'مريح', none: 'لا يوجد سطر مطابق لبحثك.', clear: 'مسح' }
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


  /** The text of a cell with its pieces kept apart ("Ali Ben" "#101" instead of "Ali Ben#101"). */
  function cellText(c) {
    var parts = [], w = document.createTreeWalker(c, NodeFilter.SHOW_TEXT, null);
    while (w.nextNode()) { var par = w.currentNode.parentElement; if (par && par.closest('.avatar, [aria-hidden="true"]')) continue; var t = clean(w.currentNode.nodeValue); if (t !== '') parts.push(t); }
    return parts.join(' ');
  }
  /** A cell as Excel should hold it: a real date, time or number when it looks like one, text otherwise (codes with a leading zero stay text). */
  function typed(c) {
    var t = cellText(c);
    if (t === '' || t === '-') return '';
    var m = /^(\d{1,2})\/(\d{1,2})\/(\d{4})$/.exec(t);
    if (m) return ['d', m[3] + '-' + ('0' + m[2]).slice(-2) + '-' + ('0' + m[1]).slice(-2)];
    m = /^(\d{1,2}):(\d{2})$/.exec(t);
    if (m && +m[1] < 24 && +m[2] < 60) return ['t', +m[1] * 60 + +m[2]];
    m = /^(\d+)h(\d{2})$/.exec(t);
    if (m && +m[2] < 60) return ['t', +m[1] * 60 + +m[2]];
    m = /^(\d+) min$/.exec(t);
    if (m && +m[1] < 1440) return ['t', +m[1]];
    m = /^([+-]?\d[\d  ]*(?:\.\d+)?)(?:\s+([A-Za-z]{1,5}))?$/.exec(t);
    if (m) {
      var digits = m[1].replace(/[\s ]/g, '');
      var plainInt = /^[+-]?\d+$/.test(digits);
      if (plainInt && (/^[+-]?0\d/.test(digits) || digits.replace(/^[+-]/, '').length > 9 || (m[1].indexOf(' ') !== -1 && !m[2]))) return t;
      return ['n', digits, m[2] || ''];
    }
    return t;
  }
  function stamp() { var d = new Date(); return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); }
  function pageTitle() { var h1 = document.querySelector('h1'); return clean(h1 ? h1.textContent : 'list'); }
  /** Sends what is on screen to the server, which answers with a real .xlsx or a PDF (a plain form post, so the browser saves the file itself). */
  function serverExport(fmt, headers, rows) {
    var meta = document.querySelector('meta[name="export-url"]'), tok = document.querySelector('meta[name="csrf"]');
    if (!meta || !tok) return false;
    var f = document.createElement('form'); f.method = 'post'; f.action = meta.content; f.style.display = 'none';
    var add = function (n, v) { var i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; f.appendChild(i); };
    add('_csrf', tok.content); add('fmt', fmt); add('title', pageTitle()); add('payload', JSON.stringify({ headers: headers, rows: rows }));
    document.body.appendChild(f); f.submit(); window.setTimeout(function () { f.remove(); }, 3000);
    return true;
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
    var csv = el('details', 'exp');
    var sum = el('summary', 'btn sm tbl-csv'); sum.appendChild(icon('download')); sum.appendChild(document.createTextNode(' ' + T.export)); csv.appendChild(sum);
    var pop = el('div', 'exp-pop'); csv.appendChild(pop);
    var mk = function (ic, text, ext, fn) {
      var b = el('button', ''); b.type = 'button'; b.appendChild(icon(ic)); b.appendChild(document.createTextNode(text)); b.appendChild(el('small', '', ext));
      b.addEventListener('click', function () { fn(b); }); pop.appendChild(b); return b;
    };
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

    // ---- export of what is on screen: Excel (real .xlsx) and PDF made by the server, or CSV made here (UTF-8 with a mark so that Excel reads Arabic and French)
    function collect() {
      var skip = [];
      heads.forEach(function (h, i) { if (clean(h.textContent) === '') skip.push(i); });
      var keep = function (c, i) { return skip.indexOf(i) === -1; };
      return {
        headers: heads.filter(keep).map(function (h) { return cellText(h); }),
        cells: visibleGroups().map(function (g) { return Array.prototype.filter.call(g[0].cells, keep); })
      };
    }
    mk('sheet', T.xlsx, '.xlsx', function (b) { var d = collect(); if (serverExport('xlsx', d.headers, d.cells.map(function (r) { return r.map(typed); }))) { csv.removeAttribute('open'); } });
    mk('file', T.pdf, '.pdf', function (b) {
      var d = collect(); b.disabled = true;
      if (serverExport('pdf', d.headers, d.cells.map(function (r) { return r.map(function (c) { var x = typed(c); return x; }); }))) { csv.removeAttribute('open'); }
      window.setTimeout(function () { b.disabled = false; }, 6000);
    });
    mk('download', T.csv, '.csv', function () {
      var d = collect();
      var q = function (s) { s = clean(s); if (/^[=+\-@]/.test(s)) s = "'" + s; return '"' + s.replace(/"/g, '""') + '"'; };
      var rows = [d.headers.map(q).join(';')];
      d.cells.forEach(function (r) { rows.push(r.map(function (c) { return q(cellText(c)); }).join(';')); });
      var blob = new Blob(['\ufeff' + rows.join('\r\n')], { type: 'text/csv;charset=utf-8' });
      var a = document.createElement('a');
      a.href = URL.createObjectURL(blob); a.download = pageTitle().replace(/[^\w\u0600-\u06ff-]+/g, '_') + '-' + stamp() + '.csv';
      document.body.appendChild(a); a.click(); a.remove(); window.setTimeout(function () { URL.revokeObjectURL(a.href); }, 2000);
      csv.removeAttribute('open');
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
