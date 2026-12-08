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

    function pulso(boton) {
      if (!boton) return;
      boton.classList.add('is-ok');
      setTimeout(function () { boton.classList.remove('is-ok'); }, 1200);
    }

    var copiar = caja.querySelector('.js-wa-copiar');
    if (copiar) {
      copiar.addEventListener('click', function () {
        var listo = function () { pulso(copiar); aviso('Mensaje copiado. Pégalo en WhatsApp.'); };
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

  function leerJson(caja, clase) {
    var el = caja.querySelector(clase);
    if (!el || !el.textContent.trim()) return null;
    try { return JSON.parse(el.textContent); } catch (e) { return null; }
  }

  /**
   * PNG del documento estructurado (o del texto, si no hay documento).
   * Un solo botón de imagen: comparte en el teléfono, copia en el escritorio o descarga.
   */
  function iniciarImagen(caja, texto, aviso, area) {
    var bImagen = caja.querySelector('.js-img-accion');
    var bVer = caja.querySelector('.js-img-ver');
    if (!bImagen || !bVer || !window.AdaraImagenTexto || !document.createElement('canvas').getContext) return;

    var archivo = caja.getAttribute('data-archivo') || 'documento.png';
    var logo = caja.getAttribute('data-logo') || '';
    var titulo = caja.getAttribute('data-titulo') || document.title;
    var enApp = /(?:^|; )adara_app=1(?:;|$)/.test(document.cookie);
    var tactil = enApp
      || window.matchMedia('(pointer: coarse)').matches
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
    var modo = (puedeCompartir && tactil) ? 'share' : (puedeCopiar ? 'copy' : 'download');
    var rotulos = {
      share: ['Compartir imagen', 'Compartir la imagen del documento'],
      copy: ['Copiar imagen', 'Copiar la imagen del documento'],
      download: ['Descargar imagen PNG', 'Descargar la imagen del documento']
    };
    bImagen.title = rotulos[modo][0];
    bImagen.setAttribute('aria-label', rotulos[modo][1]);
    bImagen.hidden = false;
    bVer.hidden = false;

    var preview = caja.querySelector('.js-img-preview');
    var imagen = null;
    var urlPreview = null;
    function opciones() {
      var doc = leerJson(caja, '.js-doc-json');
      return {
        logo: logo,
        marca: leerJson(caja, '.js-marca-json') || {},
        documento: doc && doc.titulo ? doc : null
      };
    }
    function preparar() {
      imagen = window.AdaraImagenTexto.generar(texto(), opciones());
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
      }, function (err) { aviso(err.message || 'No se pudo crear la imagen.'); });
    }
    function descargar() {
      return actual().then(function (blob) {
        var a = document.createElement('a');
        var url = URL.createObjectURL(blob);
        a.href = url;
        a.download = archivo;
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(function () { URL.revokeObjectURL(url); }, 4000);
        aviso('Imagen descargada: adjúntala en WhatsApp.');
      });
    }
    function pulso() {
      bImagen.classList.add('is-ok');
      setTimeout(function () { bImagen.classList.remove('is-ok'); }, 1200);
    }

    var espera = null;
    function invalidar() {
      clearTimeout(espera);
      imagen = null;
      espera = setTimeout(preparar, 400);
    }
    if (area) area.addEventListener('input', invalidar);
    caja.addEventListener('adara-doc', invalidar);

    bImagen.addEventListener('click', function () {
      if (modo === 'share') {
        actual().then(function (blob) {
          var file = new File([blob], archivo, { type: 'image/png' });
          return navigator.share({ files: [file], title: titulo });
        }).then(function () { pulso(); }, function (err) {
          if (err && err.name === 'AbortError') return;
          modo = 'download';
          bImagen.title = rotulos.download[0];
          bImagen.setAttribute('aria-label', rotulos.download[1]);
          descargar().catch(function (e) { aviso(e.message || 'No se pudo crear la imagen.'); });
        });
        return;
      }
      if (modo === 'copy') {
        var item;
        try { item = new window.ClipboardItem({ 'image/png': actual() }); } catch (e) { item = null; }
        var escribir = item
          ? navigator.clipboard.write([item])
          : actual().then(function (blob) { return navigator.clipboard.write([new window.ClipboardItem({ 'image/png': blob })]); });
        escribir.then(function () {
          pulso();
          aviso('Imagen copiada. Pégala en WhatsApp con Ctrl+V.');
        }, function () {
          modo = 'download';
          bImagen.title = rotulos.download[0];
          descargar().catch(function (e) { aviso(e.message || 'No se pudo crear la imagen.'); });
        });
        return;
      }
      descargar().then(pulso, function (err) { aviso(err.message || 'No se pudo crear la imagen.'); });
    });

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
