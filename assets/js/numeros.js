/**
 * Cantidades en formato venezolano en todo el sistema: 100.000,200 (punto de miles, coma decimal).
 *
 * Toma los <input type="number"> y los de texto con inputmode="decimal", y los formatea mientras
 * se escribe. El punto de miles se pone solo; un "." tecleado (teclado numérico) se toma como coma.
 *
 * El resto del sistema no cambia: input.value devuelve el número en formato interno ("100000.200")
 * y acepta asignaciones en ese formato (o con coma); los formularios envían el formato interno
 * (evento formdata), así que el PHP y los demás scripts siguen leyendo lo mismo que antes.
 *
 * Excluir un campo: data-formato="no". Decimales: step del campo, data-decimales, o 4 en los de texto.
 */
(function () {
  'use strict';

  var nativo = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
  if (!nativo || !nativo.get || !nativo.set) return;
  var MARCA = 'adaraNumero';

  function crudo(el) { return nativo.get.call(el); }
  function escribir(el, v) { nativo.set.call(el, v); }

  /** "100.000,200" -> "100000.200" */
  function aMaquina(texto) {
    var t = String(texto == null ? '' : texto).replace(/\s/g, '').replace(/\./g, '').replace(',', '.');
    return t === '-' || t === '.' || t === '-.' ? '' : t;
  }

  /** "100000.2" -> "100.000,2"; conserva los decimales escritos. */
  function aPantalla(maquina) {
    var t = String(maquina == null ? '' : maquina).trim();
    if (t === '') return '';
    var negativo = t.charAt(0) === '-';
    if (negativo) t = t.slice(1);
    var partes = t.split('.');
    var entero = (partes[0] || '').replace(/^0+(?=\d)/, '');
    var miles = entero.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    return (negativo ? '-' : '') + (miles === '' && partes.length > 1 ? '0' : miles) + (partes.length > 1 ? ',' + partes[1] : '');
  }

  /** Un valor asignado por código: formato interno, o ya con coma ("1.234,56"). */
  function desdeCodigo(v) {
    if (v === null || v === undefined || v === '') return '';
    var s = String(v).trim();
    if (s.indexOf(',') !== -1) s = aMaquina(s);
    return /^-?\d*\.?\d*$/.test(s) ? s : '';
  }

  /** Pegado: "1,234.56", "1.234,56", "1234.56" o "1234,56". */
  function desdePegado(s) {
    s = String(s).replace(/[\s$]|bs/gi, '');
    var coma = s.lastIndexOf(','), punto = s.lastIndexOf('.');
    if (coma !== -1 && punto !== -1) {
      return coma > punto ? s.replace(/\./g, '').replace(',', '.') : s.replace(/,/g, '');
    }
    if (coma !== -1) return (s.match(/,/g) || []).length > 1 ? s.replace(/,/g, '') : s.replace(',', '.');
    if (punto !== -1 && (s.match(/\./g) || []).length > 1) return s.replace(/\./g, '');
    return s;
  }

  function decimalesDe(el, eraNumero) {
    var d = el.getAttribute('data-decimales');
    if (d !== null && /^\d+$/.test(d)) return Math.min(8, +d);
    var step = el.getAttribute('step');
    if (step === 'any') return 6;
    if (step && /^\d*\.\d+$/.test(step)) return step.split('.')[1].length;
    return eraNumero ? 0 : 4;
  }

  function califica(el) {
    if (el[MARCA] || el.getAttribute('data-formato') === 'no') return false;
    if (el.type === 'number') {
      var max = parseFloat(el.getAttribute('max'));
      var decimales = decimalesDe(el, true);
      // Años, días o porcentajes pequeños se dejan como están: no necesitan separador de miles.
      return decimales > 0 || isNaN(max) || max >= 10000;
    }
    return el.type === 'text' && (el.getAttribute('inputmode') || '').toLowerCase() === 'decimal';
  }

  function validar(el) {
    var cfg = el[MARCA];
    var v = aMaquina(crudo(el));
    var msg = '';
    if (v !== '') {
      var n = parseFloat(v);
      if (isNaN(n)) msg = 'Escribe un número válido.';
      else if (cfg.min !== null && n < cfg.min) msg = 'El valor mínimo es ' + aPantalla(String(cfg.min)) + '.';
      else if (cfg.max !== null && n > cfg.max) msg = 'El valor máximo es ' + aPantalla(String(cfg.max)) + '.';
    }
    el.setCustomValidity(msg);
  }

  /** Limpia y formatea lo que escribe el usuario conservando la posición del cursor. */
  function alEscribir(ev) {
    var el = ev.target;
    var cfg = el[MARCA];
    var texto = crudo(el);
    var cursor = el.selectionStart == null ? texto.length : el.selectionStart;

    if (ev.inputType === 'insertFromPaste' || ev.inputType === 'insertFromDrop') {
      var pegado = desdePegado(texto);
      texto = aPantalla(pegado.replace(/[^\d.\-]/g, ''));
      cursor = texto.length;
    } else if (texto.indexOf(',') === -1) {
      // Un "." recién insertado es la coma decimal (teclado numérico); los puntos de miles se ponen solos.
      // Se compara con el texto anterior porque no todos los teclados informan la tecla en ev.data.
      var previo = el._adaraPrevio || '';
      var ini = 0;
      while (ini < previo.length && ini < texto.length && previo.charAt(ini) === texto.charAt(ini)) ini++;
      var fin = 0;
      while (fin < previo.length - ini && fin < texto.length - ini && previo.charAt(previo.length - 1 - fin) === texto.charAt(texto.length - 1 - fin)) fin++;
      var punto = texto.slice(ini, texto.length - fin).indexOf('.');
      if (punto !== -1) texto = texto.slice(0, ini + punto) + ',' + texto.slice(ini + punto + 1);
    }

    var antes = texto.slice(0, cursor).replace(/[^\d,\-]/g, '').length;
    var negativo = cfg.negativos && /^\s*-/.test(texto);
    var limpio = texto.replace(/[^\d,]/g, '');
    var coma = limpio.indexOf(',');
    var entero = coma === -1 ? limpio : limpio.slice(0, coma);
    var decimal = coma === -1 ? null : limpio.slice(coma + 1).replace(/,/g, '').slice(0, cfg.decimales);
    if (cfg.decimales === 0) decimal = null;
    entero = entero.replace(/^0+(?=\d)/, '');
    if (entero === '' && decimal !== null) entero = '0';

    var salida = (negativo ? '-' : '') + entero.replace(/\B(?=(\d{3})+(?!\d))/g, '.') + (decimal !== null ? ',' + decimal : '');
    el._adaraPrevio = salida;
    if (salida !== crudo(el)) {
      escribir(el, salida);
      var pos = 0, contados = 0;
      while (pos < salida.length && contados < antes) {
        if (/[\d,\-]/.test(salida.charAt(pos))) contados++;
        pos++;
      }
      try { el.setSelectionRange(pos, pos); } catch (e) { /* algunos tipos no admiten selección */ }
    }
    validar(el);
  }

  function alTeclear(ev) {
    var el = ev.target;
    var cfg = el[MARCA];
    // Borrar sobre un punto de miles borra el dígito de al lado (el punto se vuelve a poner solo).
    if ((ev.key === 'Backspace' || ev.key === 'Delete') && el.selectionStart === el.selectionEnd) {
      var pos = el.selectionStart;
      var texto = crudo(el);
      if (ev.key === 'Backspace' && texto.charAt(pos - 1) === '.') el.setSelectionRange(pos - 1, pos - 1);
      if (ev.key === 'Delete' && texto.charAt(pos) === '.') el.setSelectionRange(pos + 1, pos + 1);
      return;
    }
    if ((ev.key !== 'ArrowUp' && ev.key !== 'ArrowDown') || !cfg.paso || el.readOnly || el.disabled) return;
    ev.preventDefault();
    var n = parseFloat(aMaquina(crudo(el))) || 0;
    n += ev.key === 'ArrowUp' ? cfg.paso : -cfg.paso;
    if (cfg.min !== null) n = Math.max(cfg.min, n);
    if (cfg.max !== null) n = Math.min(cfg.max, n);
    el.value = n.toFixed(cfg.decimales);
    el.dispatchEvent(new Event('input', { bubbles: true }));
  }

  function preparar(el) {
    if (!califica(el)) return;
    var eraNumero = el.type === 'number';
    var actual = eraNumero ? crudo(el) : desdeCodigo(crudo(el));
    var min = parseFloat(el.getAttribute('min'));
    var max = parseFloat(el.getAttribute('max'));
    var step = parseFloat(el.getAttribute('step'));
    var decimales = decimalesDe(el, eraNumero);
    el[MARCA] = {
      decimales: decimales,
      min: isNaN(min) ? null : min,
      max: isNaN(max) ? null : max,
      paso: eraNumero ? (isNaN(step) ? 1 : step) : 0,
      negativos: isNaN(min) || min < 0,
    };

    if (eraNumero) el.type = 'text';
    el.setAttribute('inputmode', decimales > 0 ? 'decimal' : 'numeric');
    el.setAttribute('autocomplete', 'off');
    if (el.placeholder) el.placeholder = el.placeholder.replace(/(\d)\.(\d)/g, '$1,$2');

    Object.defineProperty(el, 'value', {
      configurable: true,
      get: function () { return aMaquina(crudo(this)); },
      set: function (v) {
        var p = aPantalla(desdeCodigo(v));
        escribir(this, p);
        this._adaraPrevio = p;
        if (this[MARCA]) validar(this);
      },
    });
    Object.defineProperty(el, 'valueAsNumber', {
      configurable: true,
      get: function () { var v = this.value; return v === '' ? NaN : parseFloat(v); },
      set: function (n) { this.value = isFinite(n) ? String(n) : ''; },
    });

    var pantalla = aPantalla(actual);
    escribir(el, pantalla);
    el.defaultValue = pantalla;
    el._adaraPrevio = pantalla;
    el.addEventListener('focus', function () { el._adaraPrevio = crudo(el); });
    el.addEventListener('input', alEscribir);
    el.addEventListener('keydown', alTeclear);
    el.addEventListener('blur', function () { validar(el); });
    validar(el);
  }

  function prepararEn(raiz) {
    if (!raiz || !raiz.querySelectorAll) return;
    if (raiz.matches && raiz.matches('input')) preparar(raiz);
    Array.prototype.forEach.call(raiz.querySelectorAll('input[type="number"], input[inputmode="decimal"]'), preparar);
  }

  // Formularios (envío normal o new FormData(form)): el servidor recibe "100000.200".
  document.addEventListener('formdata', function (ev) {
    var form = ev.target;
    if (!form || !form.elements) return;
    var porNombre = {};
    Array.prototype.forEach.call(form.elements, function (el) {
      if (!el.name || el.disabled) return;
      (porNombre[el.name] = porNombre[el.name] || []).push(el);
    });
    Object.keys(porNombre).forEach(function (nombre) {
      var lista = porNombre[nombre];
      if (!lista.some(function (el) { return el[MARCA]; })) return;
      if (!lista.every(function (el) { return el[MARCA]; })) return;
      ev.formData.delete(nombre);
      lista.forEach(function (el) { ev.formData.append(nombre, el.value); });
    });
  }, true);

  function arrancar() {
    prepararEn(document.body);
    new MutationObserver(function (cambios) {
      cambios.forEach(function (c) { Array.prototype.forEach.call(c.addedNodes, function (n) { if (n.nodeType === 1) prepararEn(n); }); });
    }).observe(document.body, { childList: true, subtree: true });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', arrancar);
  else arrancar();

  window.AdaraNumeros = { aMaquina: aMaquina, aPantalla: aPantalla, preparar: prepararEn };
})();
