/**
 * Barra "Compartir por WhatsApp" de los documentos (Compartir::barra en PHP).
 * Solo envía texto: wa.me, el menú nativo de compartir (Web Share API) o el portapapeles.
 * Sin JavaScript el enlace wa.me generado en el servidor sigue funcionando.
 */
(function () {
  'use strict';

  var MAX = 4000;

  function waHref(tel, texto) {
    var limpio = /^\d{10,15}$/.test(tel || '') ? tel : '';
    return 'https://wa.me/' + limpio + '?text=' + encodeURIComponent(texto);
  }

  function copiarRespaldo(area) {
    if (!area) return false;
    area.select();
    try { return document.execCommand('copy'); } catch (e) { return false; }
  }

  function init(caja) {
    if (caja.getAttribute('data-iniciado') === '1') return;
    caja.setAttribute('data-iniciado', '1');

    var area = caja.querySelector('.js-wa-texto');
    var enlaces = Array.prototype.slice.call(caja.querySelectorAll('.js-wa'));
    var estado = caja.querySelector('.js-wa-estado');
    var temporizador = null;

    function texto() { return (area ? area.value : '').slice(0, MAX); }
    function aviso(msg) {
      if (!estado) return;
      estado.textContent = msg;
      clearTimeout(temporizador);
      temporizador = setTimeout(function () { estado.textContent = ''; }, 4000);
    }
    function actualizar() {
      enlaces.forEach(function (a) { a.href = waHref(a.getAttribute('data-tel'), texto()); });
    }

    if (area) area.addEventListener('input', actualizar);

    var share = caja.querySelector('.js-wa-share');
    if (share && typeof navigator.share === 'function') {
      share.hidden = false;
      share.addEventListener('click', function () {
        navigator.share({ title: caja.getAttribute('data-titulo') || document.title, text: texto() })
          .catch(function (err) {
            if (!err || err.name !== 'AbortError') aviso('No se pudo abrir el menú de compartir.');
          });
      });
    }

    var vista = caja.querySelector('details');
    function copiaManual() {
      if (vista) vista.open = true;
      if (area) { area.focus(); area.select(); }
      aviso('Este navegador no permite copiar solo: el texto quedó seleccionado, cópialo a mano.');
    }

    var copiar = caja.querySelector('.js-wa-copiar');
    if (copiar) {
      copiar.addEventListener('click', function () {
        var listo = function () { aviso('Mensaje copiado. Pégalo en WhatsApp.'); };
        if (navigator.clipboard && window.isSecureContext) {
          navigator.clipboard.writeText(texto()).then(listo, copiaManual);
        } else if (copiarRespaldo(area)) {
          listo();
        } else {
          copiaManual();
        }
      });
    }

    iniciarImagen(caja, texto, aviso, area);

    if (window.location.hash === '#compartir') {
      if (vista) vista.open = true;
      var principal = enlaces[0];
      if (principal) principal.focus();
    }
  }

  /**
   * Imagen PNG del mismo mensaje (compartir_imagen.js). Teléfono: menú de compartir con el archivo.
   * Computadora: copiar al portapapeles para pegar en WhatsApp Web. Sin ninguna de las dos: descargar.
   */
  function iniciarImagen(caja, texto, aviso, area) {
    var acciones = caja.querySelector('.js-img-acciones');
    if (!acciones || !window.AdaraImagenTexto || !document.createElement('canvas').getContext) return;

    var archivo = caja.getAttribute('data-archivo') || 'documento.png';
    var logo = caja.getAttribute('data-logo') || '';
    var titulo = caja.getAttribute('data-titulo') || document.title;
    var tactil = window.matchMedia('(pointer: coarse)').matches
      || window.matchMedia('(display-mode: standalone)').matches
      || window.navigator.standalone === true
      || (document.referrer || '').indexOf('android-app://com.adara.erp') === 0
      || /ADARA-App/.test(navigator.userAgent);
    var puedeCompartir = false;
    try {
      puedeCompartir = typeof navigator.canShare === 'function'
        && navigator.canShare({ files: [new File([new Blob([''], { type: 'image/png' })], 'prueba.png', { type: 'image/png' })] });
    } catch (e) { puedeCompartir = false; }
    var puedeCopiar = !!(window.isSecureContext && navigator.clipboard && typeof navigator.clipboard.write === 'function' && typeof window.ClipboardItem === 'function');

    var bShare = acciones.querySelector('.js-img-share');
    var bCopiar = acciones.querySelector('.js-img-copiar');
    var bDescargar = acciones.querySelector('.js-img-descargar');
    var bVer = acciones.querySelector('.js-img-ver');
    var preview = caja.querySelector('.js-img-preview');

    bShare.hidden = !(puedeCompartir && tactil);
    bCopiar.hidden = !(puedeCopiar && bShare.hidden);
    bDescargar.hidden = !(bShare.hidden && bCopiar.hidden);
    acciones.hidden = false;

    var imagen = null;
    var urlPreview = null;
    function preparar() {
      imagen = window.AdaraImagenTexto.generar(texto(), { logo: logo });
      imagen.catch(function () {});
      if (preview && !preview.hidden) mostrarPreview();
      return imagen;
    }
    function actual() { return imagen || preparar(); }
    function mostrarPreview() {
      actual().then(function (blob) {
        if (urlPreview) URL.revokeObjectURL(urlPreview);
        urlPreview = URL.createObjectURL(blob);
        preview.textContent = '';
        var img = document.createElement('img');
        img.src = urlPreview;
        img.alt = 'Vista previa de la imagen que se enviará';
        preview.appendChild(img);
      });
    }
    function descargar() {
      actual().then(function (blob) {
        var a = document.createElement('a');
        var url = URL.createObjectURL(blob);
        a.href = url;
        a.download = archivo;
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(function () { URL.revokeObjectURL(url); }, 4000);
        aviso('Imagen descargada: adjúntala en WhatsApp.');
      }, function (err) { aviso(err.message || 'No se pudo crear la imagen.'); });
    }

    var espera = null;
    if (area) {
      area.addEventListener('input', function () {
        clearTimeout(espera);
        imagen = null;
        espera = setTimeout(preparar, 500);
      });
    }

    bShare.addEventListener('click', function () {
      actual().then(function (blob) {
        var file = new File([blob], archivo, { type: 'image/png' });
        return navigator.share({ files: [file], title: titulo });
      }).catch(function (err) {
        if (err && err.name === 'AbortError') return;
        bDescargar.hidden = false;
        aviso('No se pudo abrir el menú de compartir. Usa "Descargar PNG".');
      });
    });

    bCopiar.addEventListener('click', function () {
      var item;
      try {
        item = new window.ClipboardItem({ 'image/png': actual() });
      } catch (e) {
        item = null;
      }
      var escribir = item
        ? navigator.clipboard.write([item])
        : actual().then(function (blob) { return navigator.clipboard.write([new window.ClipboardItem({ 'image/png': blob })]); });
      escribir.then(function () {
        aviso('Imagen copiada, pega en WhatsApp con Ctrl+V.');
      }, function () {
        bDescargar.hidden = false;
        aviso('Este navegador no permite copiar imágenes. Usa "Descargar PNG".');
      });
    });

    bDescargar.addEventListener('click', descargar);

    bVer.addEventListener('click', function () {
      preview.hidden = !preview.hidden;
      bVer.setAttribute('aria-expanded', preview.hidden ? 'false' : 'true');
      if (!preview.hidden) mostrarPreview();
    });

    preparar();
  }

  function arrancar() {
    Array.prototype.forEach.call(document.querySelectorAll('.js-compartir'), init);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', arrancar);
  else arrancar();
})();
