// Loaded in <head>, before the page is drawn, so the saved theme never flashes.
(function () {
  try {
    var t = localStorage.getItem('wk_theme');
    if (t === 'dark' || t === 'light') document.documentElement.setAttribute('data-theme', t);
    if (localStorage.getItem('wk_nav') === 'mini') document.documentElement.classList.add('nav-mini');
  } catch (e) { /* storage blocked: the system theme is used */ }
})();
