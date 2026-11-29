/**
 * Modal de pago unificado (pages/partials/pago_unificado_modal.php).
 * Reparte el monto en cascada desde la semana más antigua con la misma regla que
 * PagoUnificadoProductor::distribuir() y envía la firma del reparto: si el servidor
 * calcula otro (los saldos cambiaron), rechaza el pago en lugar de guardar algo distinto.
 */
(function () {
  'use strict';

  var modal = document.getElementById('modalPagoUnificado');
  if (!modal) return;
  var form = document.getElementById('formPagoUnificado');
  var urlDatos = modal.getAttribute('data-url-datos');
  var datos = null;
  var peticion = 0;

  function $(sel) { return form.querySelector(sel); }

  function dinero(centavos) {
    var neg = centavos < 0;
    var abs = Math.abs(centavos);
    var entero = String(Math.floor(abs / 100)).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    return (neg ? '-' : '') + '$' + entero + ',' + String(abs % 100).padStart(2, '0');
  }

  function fecha(iso) {
    var p = String(iso).split('-');
    return p.length === 3 ? p[2] + '/' + p[1] : iso;
  }

  /** Igual que round($x, 2) de PHP: pre-redondeo a 15 cifras y mitad hacia afuera. */
  function redondear2(v) {
    var x = Number((v * 100).toPrecision(15));
    return Math.sign(x) * Math.round(Math.abs(x));
  }

  function montoCentavosUsd() {
    var raw = String($('#puMonto').value || '').replace(',', '.').trim();
    if (!/^\d{1,9}(\.\d{1,2})?$/.test(raw) || Number(raw) <= 0) return null;
    if ($('#puMoneda').value === 'USD') return Math.round(Number(raw) * 100);
    if (!datos || !datos.tasa) return null;
    return redondear2(Number(raw) / Number(datos.tasa));
  }

  function distribuir(semanas, centavos) {
    var acumulado = 0;
    var aplicaciones = {};
    var partes = [];
    semanas.forEach(function (s) {
      var objetivo = Math.min(centavos, Math.max(acumulado, s.tope));
      if (objetivo > acumulado) {
        aplicaciones[s.inicio] = objetivo - acumulado;
        partes.push(s.inicio + ':' + (objetivo - acumulado));
        acumulado = objetivo;
      }
    });
    partes.push('activa:' + (centavos - acumulado));
    return { aplicaciones: aplicaciones, acumulado: acumulado, sobrante: centavos - acumulado, firma: partes.join('|') };
  }

  function celda(tr, texto, clase) {
    var td = document.createElement('td');
    if (clase) td.className = clase;
    td.textContent = texto;
    tr.appendChild(td);
    return td;
  }

  function insignia(td, texto, clase) {
    var b = document.createElement('span');
    b.className = 'badge ' + clase;
    b.textContent = texto;
    td.appendChild(b);
  }

  function error(msg) {
    var box = $('.js-pu-error');
    box.textContent = msg || '';
    box.classList.toggle('d-none', !msg);
  }

  function deuda() {
    if (!datos || !datos.semanas.length) return 0;
    return Math.max(0, datos.semanas[datos.semanas.length - 1].pendiente);
  }

  function pintar() {
    var tbody = form.querySelector('#tblPagoUnificado tbody');
    var boton = $('.js-pu-confirmar');
    tbody.textContent = '';
    if (!datos) return;

    var centavos = montoCentavosUsd();
    var plan = distribuir(datos.semanas, centavos || 0);
    var total = deuda();

    datos.semanas.forEach(function (s) {
      var aplica = plan.aplicaciones[s.inicio] || 0;
      var acumuladoHasta = 0;
      Object.keys(plan.aplicaciones).forEach(function (k) { if (k <= s.inicio) acumuladoHasta += plan.aplicaciones[k]; });
      var queda = s.pendiente - acumuladoHasta;
      var tr = document.createElement('tr');
      if (aplica > 0) tr.className = 'table-success';
      celda(tr, fecha(s.inicio) + ' – ' + fecha(s.fin) + (s.sin_cierre ? ' (se cerrará)' : ''));
      celda(tr, dinero(s.pendiente), 'text-end num');
      celda(tr, aplica > 0 ? dinero(aplica) : '—', 'text-end num fw-semibold');
      celda(tr, dinero(Math.max(0, queda)), 'text-end num');
      var res = celda(tr, '', 'text-center');
      if (queda <= 0) insignia(res, 'Saldada', 'text-bg-success');
      else if (aplica > 0) insignia(res, 'Parcial', 'text-bg-warning');
      else insignia(res, 'Sin abono', 'text-bg-secondary');
      tbody.appendChild(tr);
    });
    if (!datos.semanas.length) {
      var vacia = document.createElement('tr');
      celda(vacia, 'El productor no tiene semanas cerradas con deuda. Todo el monto irá a la semana activa como adelanto.', 'text-center text-muted py-3').colSpan = 5;
      tbody.appendChild(vacia);
    }
    if (plan.sobrante > 0) {
      var trA = document.createElement('tr');
      trA.className = 'table-info';
      celda(trA, 'Semana activa ' + fecha(datos.activa.inicio) + ' – ' + fecha(datos.activa.fin) + ' (adelanto)');
      celda(trA, '—', 'text-end');
      celda(trA, dinero(plan.sobrante), 'text-end num fw-semibold');
      celda(trA, '—', 'text-end');
      insignia(celda(trA, '', 'text-center'), 'Adelanto', 'text-bg-info');
      tbody.appendChild(trA);
    }

    $('.js-pu-tot-deuda').textContent = dinero(total);
    $('.js-pu-tot-aplica').textContent = dinero(centavos || 0);
    $('.js-pu-tot-queda').textContent = dinero(Math.max(0, total - plan.acumulado));

    var eq = $('.js-pu-equivalente');
    if ($('#puMoneda').value === 'VES') {
      eq.textContent = datos.tasa
        ? 'Equivale a ' + (centavos ? dinero(centavos) : '$0,00') + ' a la tasa ' + String(datos.tasa).replace('.', ',') + ' Bs/USD de esa fecha.'
        : 'No hay tasa BCV para esa fecha: registra la tasa antes de pagar en bolívares.';
    } else {
      eq.textContent = plan.sobrante > 0
        ? 'El monto supera la deuda: ' + dinero(plan.sobrante) + ' quedarán como adelanto de la semana activa.'
        : '';
    }

    var banco = $('#puTipo').selectedOptions[0].getAttribute('data-banco') === '1';
    $('.js-pu-ref-req').classList.toggle('d-none', !banco);
    var faltaRef = banco && $('#puReferencia').value.trim() === '';
    var listo = centavos !== null && centavos > 0 && !faltaRef;
    form.elements.firma.value = listo ? plan.firma : '';
    boton.disabled = !listo;
    boton.querySelector('span').textContent = listo ? 'Confirmar pago de ' + dinero(centavos) : 'Confirmar pago';
  }

  function cargar() {
    var id = form.elements.productor_id.value;
    var actual = ++peticion;
    datos = null;
    error('');
    form.querySelector('#tblPagoUnificado tbody').innerHTML = '<tr><td colspan="5" class="text-center text-muted py-3">Cargando…</td></tr>';
    $('.js-pu-confirmar').disabled = true;
    var url = urlDatos + '&productor_id=' + encodeURIComponent(id) + '&fecha=' + encodeURIComponent($('#puFecha').value);
    fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (actual !== peticion) return;
        if (!res.ok) throw new Error((res.errores && res.errores.general) || 'No se pudieron leer los saldos.');
        datos = res;
        var total = deuda();
        $('.js-pu-deuda').textContent = dinero(total);
        $('.js-pu-semanas').textContent = res.semanas.length
          ? res.semanas.length + (res.semanas.length === 1 ? ' semana pendiente' : ' semanas pendientes') + ', desde el ' + fecha(res.semanas[0].inicio)
          : 'Sin semanas pendientes';
        $('.js-pu-todo').disabled = total <= 0;
        pintar();
      })
      .catch(function (e) {
        if (actual !== peticion) return;
        error(e.message || 'Sin conexión: el pago unificado necesita señal para leer los saldos.');
      });
  }

  modal.addEventListener('show.bs.modal', function (ev) {
    var btn = ev.relatedTarget;
    if (!btn) return;
    form.reset();
    form.elements.productor_id.value = btn.getAttribute('data-productor-id') || '';
    form.elements.volver.value = btn.getAttribute('data-volver') || '';
    form.querySelector('.js-pu-nombre').textContent = '— ' + (btn.getAttribute('data-nombre') || '');
    $('.js-pu-deuda').textContent = '—';
    $('.js-pu-semanas').textContent = '';
    cargar();
  });

  $('#puFecha').addEventListener('change', cargar);
  ['#puMonto', '#puMoneda', '#puTipo', '#puReferencia'].forEach(function (sel) {
    $(sel).addEventListener('input', pintar);
    $(sel).addEventListener('change', pintar);
  });
  $('.js-pu-todo').addEventListener('click', function () {
    $('#puMoneda').value = 'USD';
    var c = deuda();
    $('#puMonto').value = (c / 100).toFixed(2);
    pintar();
  });
  form.addEventListener('submit', function (ev) {
    pintar();
    if (!form.elements.firma.value) {
      ev.preventDefault();
      return;
    }
    $('.js-pu-confirmar').disabled = true;
  });
})();
