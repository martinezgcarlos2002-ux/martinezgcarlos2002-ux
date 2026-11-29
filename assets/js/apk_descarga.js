/**
 * La APK publicada es una TWA (Bubblewrap, paquete com.adara.erp): Chrome no deja
 * cambiar el user agent, así que "ADARA-App" no llega. Se reconoce la app instalada
 * por el modo standalone, por el referrer android-app:// del paquete, por Capacitor
 * (builds viejos) o por el user agent. Al reconocerla deja la cookie adara_app=1,
 * que helpers/vista_movil.php lee para la vista simplificada. El botón "Ver versión
 * web completa" (data-forzar-web) sigue ganando y no se recarga de vuelta.
 */
(function () {
  'use strict';

  var PAQUETE = 'android-app://com.adara.erp';

  function enAppInstalada() {
    var cap = window.Capacitor;
    if (cap) {
      if (typeof cap.isNativePlatform === 'function' && cap.isNativePlatform()) return true;
      if (typeof cap.getPlatform === 'function' && cap.getPlatform() !== 'web') return true;
    }
    if (/\bADARA-App\b/.test(navigator.userAgent || '')) return true;
    if (window.navigator.standalone === true) return true;
    if (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) return true;
    return (document.referrer || '').indexOf(PAQUETE) === 0;
  }

  function marcarCookie() {
    var segura = location.protocol === 'https:' ? '; Secure' : '';
    document.cookie = 'adara_app=1; Path=/; Max-Age=31536000; SameSite=Lax' + segura;
  }

  function yaMarcada() {
    return /(?:^|; )adara_app=1(?:;|$)/.test(document.cookie);
  }

  var seccion = document.getElementById('apk-download-section');
  if (!enAppInstalada()) {
    if (seccion) seccion.hidden = false;
    return;
  }

  var primeraVez = !yaMarcada();
  marcarCookie();
  document.documentElement.classList.add('es-app-nativa');
  if (seccion) seccion.remove();

  var cuerpo = document.body;
  if (primeraVez && cuerpo && cuerpo.classList.contains('app') && !cuerpo.classList.contains('vista-movil') && !cuerpo.hasAttribute('data-forzar-web')) {
    location.reload();
  }
})();
