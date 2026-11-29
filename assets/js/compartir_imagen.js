/**
 * Convierte el mensaje de WhatsApp de un documento (Compartir.php) en una tarjeta PNG legible.
 * Dibuja en Canvas sin librerías ni red: *negrita*, _sección_, viñetas "•", pares "etiqueta: monto"
 * con el monto a la derecha y el último total en negrita resaltado en un recuadro.
 *
 * window.AdaraImagenTexto.generar(texto, { logo }) -> Promise<Blob image/png>
 */
(function (global) {
  'use strict';

  var ANCHO = 1080;
  var MARGEN = 64;
  var FUENTE = '"Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif';
  var COLOR = { navy: '#1e3a5f', texto: '#1e293b', suave: '#64748b', linea: '#e2e8f0', fondo: '#ffffff' };

  function sinMarcas(s) { return String(s).replace(/[*_]/g, ''); }
  function esNegrita(s) { return /^\*[^*].*\*$/.test(s); }
  function esSeccion(s) { return /^_[^_].*_$/.test(s); }

  function fuente(ctx, tam, peso, estilo) {
    ctx.font = (estilo || 'normal') + ' ' + (peso || 400) + ' ' + tam + 'px ' + FUENTE;
  }

  function partir(ctx, texto, ancho) {
    var palabras = String(texto).split(/\s+/);
    var lineas = [];
    var actual = '';
    palabras.forEach(function (p) {
      var prueba = actual ? actual + ' ' + p : p;
      if (ctx.measureText(prueba).width <= ancho || !actual) {
        actual = prueba;
      } else {
        lineas.push(actual);
        actual = p;
      }
    });
    if (actual) lineas.push(actual);
    return lineas.length ? lineas : [''];
  }

  /** Separa "etiqueta: monto" o "• detalle — monto" cuando el final es una cifra. */
  function parMonto(linea) {
    var m = linea.match(/^(.*?)(?:\s—\s|:\s)(\*?[+\-−]?\$?[\d.,]+(?:[,.]\d+)?(?:\/L|\s?L)?\*?(?:\s.*)?)$/);
    if (!m || !/\d/.test(m[2])) return null;
    return { etiqueta: m[1], valor: m[2] };
  }

  function colorTotal(texto) {
    if (/\$0,00(?!\d)/.test(texto)) return '#15803d';
    if (/favor de la empresa/i.test(texto)) return COLOR.navy;
    if (/liquidado|pagada/i.test(texto)) return '#15803d';
    return '#b91c1c';
  }

  function cargarLogo(url) {
    return new Promise(function (resolve) {
      if (!url) { resolve(null); return; }
      var img = new Image();
      // Un logo de otro dominio sin CORS no carga (se dibuja sin logo) en vez de bloquear la exportación.
      img.crossOrigin = 'anonymous';
      img.onload = function () { resolve(img); };
      img.onerror = function () { resolve(null); };
      img.src = url;
    });
  }

  function rectRedondo(ctx, x, y, w, h, r) {
    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.arcTo(x + w, y, x + w, y + h, r);
    ctx.arcTo(x + w, y + h, x, y + h, r);
    ctx.arcTo(x, y + h, x, y, r);
    ctx.arcTo(x, y, x + w, y, r);
    ctx.closePath();
  }

  /** Arma la lista de bloques con su alto; dibujar() recorre la misma lista. */
  function maquetar(ctx, lineas) {
    var ancho = ANCHO - MARGEN * 2;
    var bloques = [];
    var ultimoTotal = -1;
    lineas.forEach(function (l, i) { if (esNegrita(l) && /\$/.test(l)) ultimoTotal = i; });

    lineas.forEach(function (linea, i) {
      if (linea.trim() === '') { bloques.push({ tipo: 'espacio', alto: 16 }); return; }
      if (i === ultimoTotal) {
        fuente(ctx, 34, 800);
        var t = sinMarcas(linea);
        var par = parMonto(t);
        var partes = partir(ctx, par ? par.etiqueta : t, ancho - 360);
        bloques.push({ tipo: 'total', par: par, partes: partes, color: colorTotal(t), alto: Math.max(96, partes.length * 44 + 52) });
        return;
      }
      if (esSeccion(linea)) {
        var pie = /^_Generado por/i.test(linea);
        fuente(ctx, pie ? 22 : 24, pie ? 400 : 700, pie ? 'italic' : 'normal');
        var p = partir(ctx, sinMarcas(linea).toUpperCase(), ancho);
        if (pie) p = partir(ctx, sinMarcas(linea), ancho);
        bloques.push({ tipo: pie ? 'pie' : 'seccion', partes: p, alto: p.length * 34 + (pie ? 18 : 30) });
        return;
      }
      if (esNegrita(linea)) {
        fuente(ctx, 36, 800);
        var pn = partir(ctx, sinMarcas(linea), ancho);
        bloques.push({ tipo: 'titulo', partes: pn, alto: pn.length * 48 + 6 });
        return;
      }
      var vineta = /^•\s/.test(linea);
      var limpio = vineta ? linea.replace(/^•\s/, '') : linea;
      var par2 = parMonto(limpio);
      fuente(ctx, 28, 400);
      if (par2) {
        var anchoValor = Math.min(420, ctx.measureText(sinMarcas(par2.valor)).width + 8);
        var pe = partir(ctx, sinMarcas(par2.etiqueta), ancho - anchoValor - 24 - (vineta ? 28 : 0));
        bloques.push({ tipo: 'par', vineta: vineta, etiqueta: pe, valor: sinMarcas(par2.valor), fuerte: /\*/.test(par2.valor), alto: pe.length * 40 + 8 });
        return;
      }
      var pl = partir(ctx, sinMarcas(limpio), ancho - (vineta ? 28 : 0));
      bloques.push({ tipo: 'texto', vineta: vineta, partes: pl, fuerte: /\*/.test(limpio), alto: pl.length * 40 + 4 });
    });
    return bloques;
  }

  function generar(texto, opciones) {
    opciones = opciones || {};
    return dibujar(texto, opciones).catch(function (err) {
      if (opciones.logo && err && err.name === 'SecurityError') return dibujar(texto, { logo: '' });
      throw err;
    });
  }

  function dibujar(texto, opciones) {
    var lineas = String(texto || '').replace(/\r/g, '').split('\n');
    var empresa = lineas.length && esNegrita(lineas[0]) ? sinMarcas(lineas.shift()) : '';
    var datos = lineas.length && lineas[0].trim() !== '' && !esNegrita(lineas[0]) && empresa ? lineas.shift() : '';
    while (lineas.length && lineas[0].trim() === '') lineas.shift();
    while (lineas.length && lineas[lineas.length - 1].trim() === '') lineas.pop();

    return cargarLogo(opciones.logo).then(function (logo) {
      var canvas = document.createElement('canvas');
      var ctx = canvas.getContext('2d');
      var bloques = maquetar(ctx, lineas);
      var cabecera = empresa ? 168 : 40;
      var alto = cabecera + 40 + bloques.reduce(function (a, b) { return a + b.alto; }, 0) + 48;
      canvas.width = ANCHO;
      canvas.height = Math.ceil(alto);

      ctx.fillStyle = COLOR.fondo;
      ctx.fillRect(0, 0, canvas.width, canvas.height);
      ctx.textBaseline = 'alphabetic';

      if (empresa) {
        ctx.fillStyle = COLOR.navy;
        ctx.fillRect(0, 0, ANCHO, cabecera);
        ctx.fillStyle = '#f97316';
        ctx.fillRect(0, cabecera - 8, ANCHO, 8);
        var x = MARGEN;
        if (logo) {
          ctx.fillStyle = '#ffffff';
          rectRedondo(ctx, MARGEN, 28, 104, 104, 18);
          ctx.fill();
          ctx.save();
          rectRedondo(ctx, MARGEN + 6, 34, 92, 92, 14);
          ctx.clip();
          var escala = Math.min(92 / logo.width, 92 / logo.height);
          ctx.drawImage(logo, MARGEN + 6 + (92 - logo.width * escala) / 2, 34 + (92 - logo.height * escala) / 2, logo.width * escala, logo.height * escala);
          ctx.restore();
          x = MARGEN + 128;
        }
        ctx.fillStyle = '#ffffff';
        fuente(ctx, 38, 800);
        partir(ctx, empresa, ANCHO - x - MARGEN).slice(0, 2).forEach(function (t, i) { ctx.fillText(t, x, 78 + i * 44); });
        if (datos) {
          ctx.fillStyle = 'rgba(255,255,255,.8)';
          fuente(ctx, 24, 400);
          ctx.fillText(sinMarcas(datos), x, 136);
        }
      }

      var y = cabecera + 40;
      var ancho = ANCHO - MARGEN * 2;
      bloques.forEach(function (b) {
        if (b.tipo === 'titulo') {
          ctx.fillStyle = COLOR.navy;
          fuente(ctx, 36, 800);
          b.partes.forEach(function (t, i) { ctx.fillText(t, MARGEN, y + 38 + i * 48); });
        } else if (b.tipo === 'seccion') {
          ctx.fillStyle = COLOR.linea;
          ctx.fillRect(MARGEN, y + 8, ancho, 2);
          ctx.fillStyle = COLOR.suave;
          fuente(ctx, 24, 700);
          b.partes.forEach(function (t, i) { ctx.fillText(t, MARGEN, y + 42 + i * 34); });
        } else if (b.tipo === 'pie') {
          ctx.fillStyle = COLOR.suave;
          fuente(ctx, 22, 400, 'italic');
          ctx.textAlign = 'center';
          b.partes.forEach(function (t, i) { ctx.fillText(t, ANCHO / 2, y + 34 + i * 34); });
          ctx.textAlign = 'left';
        } else if (b.tipo === 'par' || b.tipo === 'texto') {
          var sangria = b.vineta ? 28 : 0;
          if (b.vineta) {
            ctx.fillStyle = '#f97316';
            ctx.beginPath();
            ctx.arc(MARGEN + 8, y + 26, 5, 0, Math.PI * 2);
            ctx.fill();
          }
          ctx.fillStyle = COLOR.texto;
          fuente(ctx, 28, b.tipo === 'texto' && b.fuerte ? 700 : 400);
          (b.etiqueta || b.partes).forEach(function (t, i) { ctx.fillText(t, MARGEN + sangria, y + 34 + i * 40); });
          if (b.tipo === 'par') {
            fuente(ctx, 28, b.fuerte ? 800 : 600);
            ctx.fillStyle = /^[\-−]/.test(b.valor) ? '#b91c1c' : (/^\+/.test(b.valor) ? '#1d4ed8' : COLOR.texto);
            ctx.textAlign = 'right';
            ctx.fillText(b.valor, ANCHO - MARGEN, y + 34);
            ctx.textAlign = 'left';
          }
        } else if (b.tipo === 'total') {
          ctx.fillStyle = b.color;
          rectRedondo(ctx, MARGEN, y + 8, ancho, b.alto - 16, 18);
          ctx.fill();
          ctx.fillStyle = '#ffffff';
          fuente(ctx, 34, 800);
          var base = y + 8 + (b.alto - 16) / 2 - (b.partes.length - 1) * 22 + 12;
          b.partes.forEach(function (t, i) { ctx.fillText(t, MARGEN + 28, base + i * 44); });
          if (b.par) {
            fuente(ctx, 40, 800);
            ctx.textAlign = 'right';
            ctx.fillText(sinMarcas(b.par.valor), ANCHO - MARGEN - 28, y + 8 + (b.alto - 16) / 2 + 14);
            ctx.textAlign = 'left';
          }
        }
        y += b.alto;
      });

      return new Promise(function (resolve, reject) {
        try {
          canvas.toBlob(function (blob) {
            if (blob) resolve(blob); else reject(new Error('El navegador no pudo crear la imagen.'));
          }, 'image/png');
        } catch (e) {
          reject(e);
        }
      });
    });
  }

  global.AdaraImagenTexto = { generar: generar };
})(window);
