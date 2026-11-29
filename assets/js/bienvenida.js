/**
 * Modal de bienvenida (pages/partials/bienvenida.php).
 * Se muestra una vez por día y por dispositivo: la página puede volver a abrirse desde la
 * caché del Service Worker sin conexión y no debe saludar de nuevo.
 */
(function () {
  'use strict';

  var modal = document.getElementById('modalBienvenida');
  if (!modal || !window.bootstrap || !window.bootstrap.Modal) return;

  function pad(n) { return String(n).padStart(2, '0'); }
  var ahora = new Date();
  var hoy = ahora.getFullYear() + '-' + pad(ahora.getMonth() + 1) + '-' + pad(ahora.getDate());
  if (modal.getAttribute('data-fecha') !== hoy) return;

  var clave = modal.getAttribute('data-clave') || 'adara_bienvenida';
  try {
    if (window.localStorage.getItem(clave) === hoy) return;
    window.localStorage.setItem(clave, hoy);
  } catch (e) {
    // Sin almacenamiento local (modo privado): se muestra igual; el servidor ya lo limita al primer ingreso.
  }

  var hora = ahora.getHours();
  var saludo = modal.querySelector('.js-saludo');
  if (saludo) saludo.textContent = hora >= 5 && hora < 12 ? 'Buenos días' : (hora >= 12 && hora < 19 ? 'Buenas tardes' : 'Buenas noches');

  window.bootstrap.Modal.getOrCreateInstance(modal).show();
})();
