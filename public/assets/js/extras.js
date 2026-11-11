// Small things every page has: menus made with <details> close when you click elsewhere, and the bell (unread number, new notifications as a small
// message and, if the person allowed it, as a desktop notification). Nothing here is needed for the pages to work.
(function () {
  'use strict';
  var lang = (document.documentElement.lang || 'en').slice(0, 2);
  var D = {
    en: { on: 'Desktop notifications: on', off: 'Desktop notifications: off (click to allow)', blocked: 'Desktop notifications are blocked in the browser settings', title: 'New notification', open: 'Open' },
    fr: { on: 'Notifications du bureau : activées', off: 'Notifications du bureau : désactivées (cliquer pour autoriser)', blocked: 'Les notifications du bureau sont bloquées dans le navigateur', title: 'Nouvelle notification', open: 'Ouvrir' },
    ar: { on: 'إشعارات سطح المكتب: مفعّلة', off: 'إشعارات سطح المكتب: متوقفة (اضغط للسماح)', blocked: 'إشعارات سطح المكتب محظورة في إعدادات المتصفح', title: 'إشعار جديد', open: 'فتح' }
  };
  var T = D[lang] || D.en;

  // ---- menus: close a <details class="sv|exp"> on an outside click or Escape
  document.addEventListener('click', function (ev) {
    Array.prototype.forEach.call(document.querySelectorAll('details.sv[open], details.exp[open]'), function (d) {
      if (!d.contains(ev.target)) d.removeAttribute('open');
    });
  });
  document.addEventListener('keydown', function (ev) {
    if (ev.key !== 'Escape') return;
    Array.prototype.forEach.call(document.querySelectorAll('details.sv[open], details.exp[open]'), function (d) { d.removeAttribute('open'); });
  });
  // a menu that would leave the screen (a phone, a button near the edge) is pushed back inside
  document.addEventListener('toggle', function (ev) {
    var d = ev.target;
    if (!d.matches || !d.matches('details.sv, details.exp') || !d.open) return;
    var pop = d.querySelector('.sv-pop, .exp-pop');
    if (!pop) return;
    pop.style.transform = '';
    var r = pop.getBoundingClientRect(), vw = document.documentElement.clientWidth, dx = 0;
    if (r.left < 8) dx = 8 - r.left; else if (r.right > vw - 8) dx = vw - 8 - r.right;
    if (dx) pop.style.transform = 'translateX(' + Math.round(dx) + 'px)';
  }, true);
  // opening a dialog from inside a menu closes the menu
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('details [data-dialog]');
    if (b) { var d = b.closest('details'); if (d) d.removeAttribute('open'); }
  });

  // ---- the bell
  var bell = document.querySelector('[data-notify]');
  if (!bell) return;
  var badge = bell.querySelector('[data-notify-n]');
  var store = function (k, v) { try { if (v === undefined) return localStorage.getItem(k); localStorage.setItem(k, v); } catch (e) { /* ignore */ } return null; };
  var stack = null;

  function setCount(n) {
    if (!badge) return;
    badge.hidden = !(n > 0);
    badge.textContent = n > 99 ? '99+' : String(n);
  }
  function toast(item) {
    if (!stack) { stack = document.createElement('div'); stack.className = 'toast-stack'; stack.setAttribute('role', 'status'); document.body.appendChild(stack); }
    var t = document.createElement('div'); t.className = 'toast';
    var a = document.createElement('a'); a.href = item.link; a.textContent = item.text; t.appendChild(a);
    stack.appendChild(t);
    window.setTimeout(function () { t.remove(); }, 9000);
  }
  function desktop(item) {
    try {
      if (!('Notification' in window) || Notification.permission !== 'granted') return false;
      var n = new Notification(T.title, { body: item.text, tag: 'wk-' + item.id, lang: lang, dir: lang === 'ar' ? 'rtl' : 'ltr' });
      n.onclick = function () { window.focus(); window.location.href = item.link; n.close(); };
      return true;
    } catch (e) { return false; }
  }
  var busy = false;
  function poll() {
    if (busy) return;
    busy = true;
    var last = parseInt(store('wk_notif_last') || '-1', 10);
    fetch(bell.getAttribute('data-poll') + '?after=' + (last < 0 ? 0 : last), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (j) {
        busy = false;
        if (!j || !j.ok) return;
        setCount(j.unread);
        if (last < 0) { store('wk_notif_last', String(j.last)); return; }          // first time on this browser: nothing is "new"
        if (j.fresh && j.fresh.length) {
          j.fresh.forEach(function (it) { if (!desktop(it) || !document.hidden) toast(it); });
          bell.classList.remove('ring'); void bell.offsetWidth; bell.classList.add('ring');
          store('wk_notif_last', String(j.last));
        } else if (j.last > last) {
          store('wk_notif_last', String(j.last));
        }
      })
      .catch(function () { busy = false; });
  }
  window.setInterval(poll, 60000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden) poll(); });
  poll();

  // ---- the page of notifications: the button that asks for the browser's permission
  var btn = document.querySelector('[data-notify-enable]');
  if (btn && 'Notification' in window) {
    var label = btn.querySelector('[data-notify-label]');
    var hint = document.querySelector('[data-notify-hint]');
    var refresh = function () {
      var p = Notification.permission;
      btn.hidden = false;
      if (hint) hint.hidden = p === 'granted';
      label.textContent = p === 'granted' ? T.on : (p === 'denied' ? T.blocked : T.off);
      btn.disabled = p !== 'default';
    };
    btn.addEventListener('click', function () {
      var r = Notification.requestPermission(function () { refresh(); });
      if (r && r.then) r.then(refresh);
    });
    refresh();
  }
})();
