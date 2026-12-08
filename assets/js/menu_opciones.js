/**
 * Menú «Opciones» de las barras de módulo. Sin onclick: clic en el botón, fuera o Escape.
 */
(function () {
  'use strict';

  function panelDe(menu) { return menu.querySelector('.menu-opciones-panel'); }
  function botonDe(menu) { return menu.querySelector('.menu-opciones-btn'); }

  function cerrar(menu, devolverFoco) {
    var btn = botonDe(menu);
    var panel = panelDe(menu);
    if (!btn || !panel || panel.hidden) return;
    panel.hidden = true;
    btn.setAttribute('aria-expanded', 'false');
    if (devolverFoco) btn.focus();
  }

  function cerrarTodos(excepto) {
    document.querySelectorAll('.menu-opciones').forEach(function (menu) {
      if (menu !== excepto) cerrar(menu, false);
    });
  }

  document.addEventListener('click', function (ev) {
    var btn = ev.target.closest('.menu-opciones-btn');
    if (btn) {
      var menu = btn.closest('.menu-opciones');
      var panel = panelDe(menu);
      var abierto = btn.getAttribute('aria-expanded') === 'true';
      cerrarTodos(abierto ? null : menu);
      if (panel) panel.hidden = abierto;
      btn.setAttribute('aria-expanded', abierto ? 'false' : 'true');
      return;
    }
    var dentro = ev.target.closest('.menu-opciones');
    if (!dentro) {
      cerrarTodos(null);
      return;
    }
    if (ev.target.closest('.menu-opciones-panel a, .menu-opciones-panel button')) {
      cerrar(dentro, false);
    }
  });

  document.addEventListener('keydown', function (ev) {
    if (ev.key !== 'Escape') return;
    document.querySelectorAll('.menu-opciones').forEach(function (menu) {
      var btn = botonDe(menu);
      if (btn && btn.getAttribute('aria-expanded') === 'true') cerrar(menu, true);
    });
  });
})();
