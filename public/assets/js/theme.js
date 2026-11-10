// Loaded in <head>, before the page is drawn, so the saved theme never flashes.
(function () {
  try {
    var t = localStorage.getItem('wk_theme');
    if (t === 'dark' || t === 'light') document.documentElement.setAttribute('data-theme', t);
  } catch (e) { /* storage blocked: the system theme is used */ }
})();
