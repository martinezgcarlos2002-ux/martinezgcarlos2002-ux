/**
 * PNG local del documento (Canvas, sin librerías ni red).
 * Si hay un documento estructurado (el mismo detalle del impreso), dibuja esa hoja.
 * Si no, arma la tarjeta a partir del texto de WhatsApp.
 *
 * window.AdaraImagenTexto.generar(texto, { logo, marca, documento }) -> Promise<Blob image/png>
 */
(function (global) {
  'use strict';

  var ANCHO = 1080;
  var ESCALA = 2;
  var MARGEN = 48;
  var FUENTE = '"Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif';
  var COLOR = {
    navy: '#1e3a5f',
    texto: '#1e293b',
    suave: '#64748b',
    linea: '#e2e8f0',
    fondo: '#ffffff',
    naranja: '#f97316',
    verde: '#15803d',
    rojo: '#b91c1c',
    azul: '#1d4ed8',
    fila: '#f8fafc',
    total: '#eef2ff'
  };

  function fuente(ctx, tam, peso, estilo) {
    ctx.font = (estilo || 'normal') + ' ' + (peso || 400) + ' ' + tam + 'px ' + FUENTE;
  }

  function partir(ctx, texto, ancho) {
    var palabras = [];
    String(texto == null ? '' : texto).split(/\s+/).filter(function (p) { return p !== ''; }).forEach(function (p) {
      if (ctx.measureText(p).width <= ancho) { palabras.push(p); return; }
      var trozo = '';
      p.split('').forEach(function (ch) {
        if (ctx.measureText(trozo + ch).width <= ancho) trozo += ch;
        else { if (trozo) palabras.push(trozo); trozo = ch; }
      });
      if (trozo) palabras.push(trozo);
    });
    var lineas = [];
    var actual = '';
    palabras.forEach(function (p) {
      var prueba = actual ? actual + ' ' + p : p;
      if (ctx.measureText(prueba).width <= ancho || !actual) actual = prueba;
      else { lineas.push(actual); actual = p; }
    });
    if (actual) lineas.push(actual);
    return lineas.length ? lineas : [''];
  }

  function partirBloque(ctx, texto, ancho) {
    var trozos = String(texto == null ? '' : texto).split('\n');
    var lineas = [];
    trozos.forEach(function (t) { partir(ctx, t, ancho).forEach(function (l) { lineas.push(l); }); });
    return lineas.length ? lineas : [''];
  }

  function cargarImagen(url) {
    return new Promise(function (resolve) {
      if (!url) { resolve(null); return; }
      var img = new Image();
      img.crossOrigin = 'anonymous';
      img.onload = function () { resolve(img); };
      img.onerror = function () { resolve(null); };
      img.src = url;
    });
  }

  function rectRedondo(ctx, x, y, w, h, r) {
    var radio = Math.max(0, Math.min(r, w / 2, h / 2));
    ctx.beginPath();
    ctx.moveTo(x + radio, y);
    ctx.arcTo(x + w, y, x + w, y + h, radio);
    ctx.arcTo(x + w, y + h, x, y + h, radio);
    ctx.arcTo(x, y + h, x, y, radio);
    ctx.arcTo(x, y, x + w, y, radio);
    ctx.closePath();
  }

  function blobDe(canvas) {
    return new Promise(function (resolve, reject) {
      try {
        canvas.toBlob(function (blob) {
          if (blob) resolve(blob); else reject(new Error('El navegador no pudo crear la imagen.'));
        }, 'image/png');
      } catch (e) {
        reject(e);
      }
    });
  }

  function prepararLienzo(alto) {
    var canvas = document.createElement('canvas');
    canvas.width = ANCHO * ESCALA;
    canvas.height = Math.ceil(alto) * ESCALA;
    var ctx = canvas.getContext('2d');
    ctx.setTransform(ESCALA, 0, 0, ESCALA, 0, 0);
    ctx.fillStyle = COLOR.fondo;
    ctx.fillRect(0, 0, ANCHO, alto);
    ctx.textBaseline = 'alphabetic';
    return { canvas: canvas, ctx: ctx };
  }

  function anchosColumnas(tabla, ancho) {
    var n = tabla.columnas.length;
    var pesos = [];
    var i;
    for (i = 0; i < n; i++) {
      var align = (tabla.alineacion && tabla.alineacion[i]) || 'left';
      var texto = String(tabla.columnas[i] || '');
      pesos.push(align === 'right' ? Math.max(1.1, texto.length / 8) : Math.max(1.6, texto.length / 6));
    }
    (tabla.filas || []).slice(0, 8).forEach(function (fila) {
      fila.forEach(function (celda, idx) {
        if (idx >= n) return;
        var largo = String(celda || '').split('\n')[0].length;
        if (((tabla.alineacion && tabla.alineacion[idx]) || 'left') !== 'right' && largo > 18) {
          pesos[idx] += Math.min(3, largo / 24);
        }
      });
    });
    var suma = pesos.reduce(function (a, b) { return a + b; }, 0) || 1;
    var usados = 0;
    return pesos.map(function (p, idx) {
      if (idx === n - 1) return Math.max(72, ancho - usados);
      var w = Math.floor(ancho * p / suma);
      usados += w;
      return w;
    });
  }

  function medirDocumento(ctx, doc, marca, conLogo) {
    var ancho = ANCHO - MARGEN * 2;
    var bloques = [];
    var altoCab = medirCabecera(ctx, marca, conLogo);
    (doc.partes || []).forEach(function (parte, i) {
      if (i % 2 === 0) {
        var par = [parte, (doc.partes || [])[i + 1] || null];
        var h = Math.max(altoParte(ctx, par[0], ancho / 2 - 16), par[1] ? altoParte(ctx, par[1], ancho / 2 - 16) : 0);
        bloques.push({ tipo: 'partes', items: par, alto: h + 16 });
      }
    });
    (doc.tablas || []).forEach(function (tabla) {
      var cols = anchosColumnas(tabla, ancho - 16);
      var cuerpo = medirTabla(ctx, tabla, cols);
      bloques.push({ tipo: 'tabla', tabla: tabla, cols: cols, cuerpo: cuerpo, alto: 24 + cuerpo.alto + 8 });
    });
    if ((doc.calculo || []).length) {
      var hCalc = 16;
      doc.calculo.forEach(function (f) {
        fuente(ctx, 20, String(f.tono || '').indexOf('total') === 0 ? 800 : 500);
        hCalc += partirBloque(ctx, f.etiqueta, ancho * 0.62 - 200).length * 28 + 10;
      });
      if (doc.equivalente) hCalc += 32;
      if (doc.formula) hCalc += 36;
      bloques.push({ tipo: 'calculo', alto: hCalc + 20 });
    } else if (doc.formula) {
      bloques.push({ tipo: 'formula', alto: 40 });
    }
    bloques.push({ tipo: 'pie', alto: (marca && marca.sello ? 92 : 56) + (marca && marca.soporte ? 28 : 0) });
    var alto = altoCab + 20 + bloques.reduce(function (a, b) { return a + b.alto; }, 0) + 24;
    return { altoCab: altoCab, bloques: bloques, alto: alto };
  }

  function medirCabecera(ctx, marca, conLogo) {
    var x = MARGEN + (conLogo ? 116 : 0);
    var anchoTxt = ANCHO - x - MARGEN - 280;
    fuente(ctx, 18, 400);
    var dir = partir(ctx, (marca && marca.direccion) || '', Math.max(180, anchoTxt));
    var n = 1 + (marca && marca.rif ? 1 : 0) + (marca && marca.telefono ? 1 : 0) + dir.length;
    return Math.max(148, 36 + n * 26 + 18);
  }

  function altoParte(ctx, parte, ancho) {
    if (!parte) return 0;
    fuente(ctx, 22, 700);
    var valor = partirBloque(ctx, parte.valor || '', ancho - 20);
    fuente(ctx, 18, 400);
    var extra = 0;
    (parte.lineas || []).forEach(function (l) { extra += partirBloque(ctx, l, ancho - 20).length * 24; });
    return 28 + valor.length * 28 + extra + 16;
  }

  function medirTabla(ctx, tabla, cols) {
    fuente(ctx, 16, 400);
    var filas = (tabla.filas || []).map(function (fila) {
      var lineas = fila.map(function (celda, i) {
        return partirBloque(ctx, celda, Math.max(40, (cols[i] || 80) - 16));
      });
      var n = lineas.reduce(function (m, l) { return Math.max(m, l.length); }, 1);
      return { lineas: lineas, alto: n * 16 + 6 };
    });
    var alto = 28 + filas.reduce(function (a, f) { return a + f.alto; }, 0) + (tabla.totales ? 24 : 0);
    return { filas: filas, alto: alto };
  }

  function dibujarCabecera(ctx, marca, logo, doc, alto) {
    ctx.fillStyle = COLOR.fondo;
    ctx.fillRect(0, 0, ANCHO, alto);
    ctx.fillStyle = COLOR.naranja;
    ctx.fillRect(0, alto - 6, ANCHO, 6);
    var x = MARGEN;
    if (logo) {
      ctx.fillStyle = '#f8fafc';
      rectRedondo(ctx, MARGEN, 24, 96, 96, 16);
      ctx.fill();
      ctx.save();
      rectRedondo(ctx, MARGEN + 6, 30, 84, 84, 12);
      ctx.clip();
      var escala = Math.min(84 / logo.width, 84 / logo.height);
      ctx.drawImage(logo, MARGEN + 6 + (84 - logo.width * escala) / 2, 30 + (84 - logo.height * escala) / 2, logo.width * escala, logo.height * escala);
      ctx.restore();
      x = MARGEN + 116;
    }
    var anchoTxt = ANCHO - x - MARGEN - 280;
    var y = 42;
    ctx.fillStyle = COLOR.navy;
    fuente(ctx, 28, 800);
    partir(ctx, (marca && marca.nombre) || '', Math.max(180, anchoTxt)).slice(0, 2).forEach(function (t) {
      ctx.fillText(t, x, y);
      y += 32;
    });
    ctx.fillStyle = COLOR.texto;
    fuente(ctx, 18, 500);
    if (marca && marca.rif) { ctx.fillText('RIF: ' + marca.rif, x, y); y += 24; }
    if (marca && marca.telefono) { ctx.fillText('Tel: ' + marca.telefono, x, y); y += 24; }
    ctx.fillStyle = COLOR.suave;
    fuente(ctx, 17, 400);
    partir(ctx, (marca && marca.direccion) || '', Math.max(180, anchoTxt)).forEach(function (t) {
      ctx.fillText(t, x, y);
      y += 22;
    });

    var dx = ANCHO - MARGEN;
    ctx.textAlign = 'right';
    ctx.fillStyle = COLOR.navy;
    fuente(ctx, 22, 800);
    ctx.fillText(doc.titulo || 'DOCUMENTO', dx, 46);
    fuente(ctx, 16, 600);
    ctx.fillStyle = COLOR.texto;
    var my = 72;
    if (doc.subtitulo) { ctx.fillText(doc.subtitulo, dx, my); my += 22; }
    fuente(ctx, 15, 400);
    ctx.fillStyle = COLOR.suave;
    (doc.meta || []).forEach(function (m) { ctx.fillText(m, dx, my); my += 20; });
    ctx.textAlign = 'left';
  }

  function dibujarPartes(ctx, bloque, y) {
    var ancho = ANCHO - MARGEN * 2;
    var col = ancho / 2 - 8;
    bloque.items.forEach(function (parte, i) {
      if (!parte) return;
      var x = MARGEN + i * (col + 16);
      ctx.fillStyle = '#f8fafc';
      rectRedondo(ctx, x, y, col, bloque.alto - 16, 12);
      ctx.fill();
      ctx.fillStyle = COLOR.suave;
      fuente(ctx, 13, 700);
      ctx.fillText(String(parte.etiqueta || '').toUpperCase(), x + 14, y + 24);
      ctx.fillStyle = COLOR.navy;
      fuente(ctx, 20, 700);
      var yy = y + 50;
      partirBloque(ctx, parte.valor || '', col - 28).forEach(function (t) {
        ctx.fillText(t, x + 14, yy);
        yy += 26;
      });
      ctx.fillStyle = COLOR.texto;
      fuente(ctx, 16, 400);
      (parte.lineas || []).forEach(function (linea) {
        partirBloque(ctx, linea, col - 28).forEach(function (t) {
          ctx.fillText(t, x + 14, yy);
          yy += 22;
        });
      });
    });
  }

  function dibujarTabla(ctx, bloque, y) {
    var tabla = bloque.tabla;
    var cols = bloque.cols;
    var ancho = ANCHO - MARGEN * 2;
    ctx.fillStyle = COLOR.navy;
    fuente(ctx, 15, 800);
    ctx.fillText(String(tabla.titulo || '').toUpperCase(), MARGEN, y + 14);
    var top = y + 18;
    ctx.fillStyle = COLOR.navy;
    ctx.fillRect(MARGEN, top, ancho, 24);
    ctx.fillStyle = '#ffffff';
    fuente(ctx, 13, 700);
    var x = MARGEN;
    tabla.columnas.forEach(function (c, i) {
      var align = (tabla.alineacion && tabla.alineacion[i]) || 'left';
      ctx.textAlign = align === 'right' ? 'right' : 'left';
      ctx.fillText(c, align === 'right' ? x + cols[i] - 8 : x + 8, top + 16);
      x += cols[i];
    });
    ctx.textAlign = 'left';
    var yy = top + 24;
    bloque.cuerpo.filas.forEach(function (fila, idx) {
      if (idx % 2 === 1) {
        ctx.fillStyle = COLOR.fila;
        ctx.fillRect(MARGEN, yy, ancho, fila.alto);
      }
      ctx.fillStyle = COLOR.texto;
      fuente(ctx, 14, 400);
      var cx = MARGEN;
      fila.lineas.forEach(function (lineas, i) {
        var align = (tabla.alineacion && tabla.alineacion[i]) || 'left';
        ctx.textAlign = align === 'right' ? 'right' : 'left';
        lineas.forEach(function (t, li) {
          ctx.fillText(t, align === 'right' ? cx + cols[i] - 8 : cx + 8, yy + 14 + li * 16);
        });
        cx += cols[i];
      });
      ctx.textAlign = 'left';
      yy += fila.alto;
    });
    if (tabla.totales) {
      ctx.fillStyle = COLOR.total;
      ctx.fillRect(MARGEN, yy, ancho, 24);
      ctx.fillStyle = COLOR.navy;
      fuente(ctx, 14, 800);
      var tx = MARGEN;
      tabla.totales.forEach(function (c, i) {
        var align = (tabla.alineacion && tabla.alineacion[i]) || 'left';
        ctx.textAlign = align === 'right' ? 'right' : 'left';
        ctx.fillText(String(c || ''), align === 'right' ? tx + cols[i] - 8 : tx + 8, yy + 16);
        tx += cols[i];
      });
      ctx.textAlign = 'left';
    }
  }

  function colorTono(tono) {
    if (tono === 'productor' || tono === 'total-deuda') return COLOR.rojo;
    if (tono === 'empresa' || tono === 'total-empresa') return COLOR.navy;
    if (tono === 'pagado' || tono === 'total-cero') return COLOR.verde;
    return COLOR.texto;
  }

  function dibujarCalculo(ctx, doc, y, alto) {
    var ancho = ANCHO - MARGEN * 2;
    var caja = Math.min(640, ancho);
    var x = MARGEN + ancho - caja;
    ctx.fillStyle = '#f8fafc';
    rectRedondo(ctx, x, y, caja, alto - 8, 12);
    ctx.fill();
    var yy = y + 28;
    (doc.calculo || []).forEach(function (f) {
      var total = String(f.tono || '').indexOf('total') === 0;
      fuente(ctx, 18, total ? 800 : 500);
      var lineasPrev = partirBloque(ctx, f.etiqueta, caja - 210);
      if (total) {
        ctx.fillStyle = colorTono(f.tono);
        ctx.fillRect(x + 8, yy - 18, caja - 16, lineasPrev.length * 28 + 16);
        ctx.fillStyle = '#ffffff';
      } else {
        ctx.fillStyle = colorTono(f.tono);
      }
      var lineas = partirBloque(ctx, f.etiqueta, caja - 210);
      lineas.forEach(function (t, i) { ctx.fillText(t, x + 16, yy + i * 26); });
      ctx.textAlign = 'right';
      fuente(ctx, total ? 22 : 18, 800);
      ctx.fillText(String(f.valor || ''), x + caja - 16, yy);
      ctx.textAlign = 'left';
      yy += lineas.length * 28 + 10;
    });
    if (doc.equivalente) {
      ctx.fillStyle = COLOR.azul;
      fuente(ctx, 16, 700);
      ctx.fillText(doc.equivalente, x + 16, yy);
      yy += 28;
    }
    if (doc.formula) {
      ctx.fillStyle = COLOR.suave;
      fuente(ctx, 14, 400, 'italic');
      ctx.fillText(doc.formula, x + 16, yy);
    }
  }

  function dibujarPie(ctx, doc, marca, sello, y) {
    ctx.fillStyle = COLOR.linea;
    ctx.fillRect(MARGEN, y + 8, ANCHO - MARGEN * 2, 1);
    var x = MARGEN;
    if (sello) {
      var escala = Math.min(64 / sello.width, 64 / sello.height);
      ctx.drawImage(sello, MARGEN, y + 18, sello.width * escala, sello.height * escala);
      x = MARGEN + 80;
    }
    ctx.fillStyle = COLOR.navy;
    fuente(ctx, 16, 700);
    ctx.fillText((marca && marca.nombre) || '', x, y + 36);
    ctx.fillStyle = COLOR.suave;
    fuente(ctx, 14, 400);
    var datos = [marca && marca.rif ? 'RIF: ' + marca.rif : '', marca && marca.telefono ? 'Tel: ' + marca.telefono : ''].filter(Boolean).join(' · ');
    if (datos) ctx.fillText(datos, x, y + 56);
    partir(ctx, doc.pie || '', ANCHO - x - MARGEN).forEach(function (t, i) {
      ctx.fillText(t, x, y + (datos ? 76 : 56) + i * 18);
    });
    if (marca && marca.soporte) {
      ctx.fillStyle = COLOR.rojo;
      fuente(ctx, 14, 800);
      ctx.fillText('MODO SOPORTE · documento de consulta', MARGEN, y + (sello ? 96 : 78));
    }
  }

  function dibujarDocumento(opciones) {
    var doc = opciones.documento;
    var marca = opciones.marca || {};
    return Promise.all([cargarImagen(opciones.logo), cargarImagen(marca.sello)]).then(function (imgs) {
      var logo = imgs[0];
      var sello = imgs[1];
      var medidaCtx = document.createElement('canvas').getContext('2d');
      var med = medirDocumento(medidaCtx, doc, marca, !!logo);
      var lienzo = prepararLienzo(med.alto);
      var ctx = lienzo.ctx;
      dibujarCabecera(ctx, marca, logo, doc, med.altoCab);
      var y = med.altoCab + 16;
      med.bloques.forEach(function (b) {
        if (b.tipo === 'partes') dibujarPartes(ctx, b, y);
        else if (b.tipo === 'tabla') dibujarTabla(ctx, b, y);
        else if (b.tipo === 'calculo') dibujarCalculo(ctx, doc, y, b.alto);
        else if (b.tipo === 'formula' && doc.formula) {
          ctx.fillStyle = COLOR.suave;
          fuente(ctx, 15, 400, 'italic');
          ctx.fillText(doc.formula, MARGEN, y + 24);
        } else if (b.tipo === 'pie') dibujarPie(ctx, doc, marca, sello, y);
        y += b.alto;
      });
      return blobDe(lienzo.canvas);
    });
  }

  /* ----- Tarjeta de respaldo a partir del texto de WhatsApp ----- */

  function sinMarcas(s) { return String(s).replace(/[*_]/g, ''); }
  function esNegrita(s) { return /^\*[^*].*\*$/.test(s); }
  function esSeccion(s) { return /^_[^_].*_$/.test(s); }

  function parMonto(linea) {
    var m = linea.match(/^(.*?)(?:\s—\s|:\s)(\*?[+\-−]?\$?[\d.,]+(?:[,.]\d+)?(?:\/L|\s?L)?\*?(?:\s.*)?)$/);
    if (!m || !/\d/.test(m[2])) return null;
    return { etiqueta: m[1], valor: m[2] };
  }

  function maquetarTexto(ctx, lineas) {
    var ancho = ANCHO - MARGEN * 2;
    var bloques = [];
    var ultimoTotal = -1;
    lineas.forEach(function (l, i) { if (esNegrita(l) && /\$/.test(l)) ultimoTotal = i; });
    lineas.forEach(function (linea, i) {
      if (linea.trim() === '') { bloques.push({ tipo: 'espacio', alto: 16 }); return; }
      if (i === ultimoTotal) {
        fuente(ctx, 30, 800);
        var t = sinMarcas(linea);
        var par = parMonto(t);
        var partes = partir(ctx, par ? par.etiqueta : t, ancho - 320);
        bloques.push({ tipo: 'total', par: par, partes: partes, alto: Math.max(88, partes.length * 40 + 48) });
        return;
      }
      if (esSeccion(linea)) {
        fuente(ctx, 20, 700);
        var p = partir(ctx, sinMarcas(linea), ancho);
        bloques.push({ tipo: 'seccion', partes: p, alto: p.length * 30 + 24 });
        return;
      }
      if (esNegrita(linea)) {
        fuente(ctx, 32, 800);
        var pn = partir(ctx, sinMarcas(linea), ancho);
        bloques.push({ tipo: 'titulo', partes: pn, alto: pn.length * 42 + 6 });
        return;
      }
      var vineta = /^•\s/.test(linea);
      var limpio = vineta ? linea.replace(/^•\s/, '') : linea;
      var par2 = parMonto(limpio);
      fuente(ctx, 24, 400);
      if (par2) {
        var anchoValor = Math.min(380, ctx.measureText(sinMarcas(par2.valor)).width + 8);
        var pe = partir(ctx, sinMarcas(par2.etiqueta), ancho - anchoValor - 24 - (vineta ? 24 : 0));
        bloques.push({ tipo: 'par', vineta: vineta, etiqueta: pe, valor: sinMarcas(par2.valor), alto: pe.length * 34 + 8 });
        return;
      }
      var pl = partir(ctx, sinMarcas(limpio), ancho - (vineta ? 24 : 0));
      bloques.push({ tipo: 'texto', vineta: vineta, partes: pl, alto: pl.length * 34 + 4 });
    });
    return bloques;
  }

  function dibujarTexto(texto, opciones) {
    var lineas = String(texto || '').replace(/\r/g, '').split('\n');
    var empresa = lineas.length && esNegrita(lineas[0]) ? sinMarcas(lineas.shift()) : '';
    var datos = lineas.length && lineas[0].trim() !== '' && !esNegrita(lineas[0]) && empresa ? lineas.shift() : '';
    while (lineas.length && lineas[0].trim() === '') lineas.shift();
    while (lineas.length && lineas[lineas.length - 1].trim() === '') lineas.pop();
    return cargarImagen(opciones.logo).then(function (logo) {
      var medida = document.createElement('canvas').getContext('2d');
      var bloques = maquetarTexto(medida, lineas);
      fuente(medida, 20, 400);
      var datosLineas = datos ? partir(medida, sinMarcas(datos), ANCHO - MARGEN - (logo ? 140 : 0) - MARGEN) : [];
      var cabecera = empresa ? Math.max(150, 70 + datosLineas.length * 26) : 32;
      var alto = cabecera + 36 + bloques.reduce(function (a, b) { return a + b.alto; }, 0) + 40;
      var lienzo = prepararLienzo(alto);
      var ctx = lienzo.ctx;
      if (empresa) {
        ctx.fillStyle = COLOR.fondo;
        ctx.fillRect(0, 0, ANCHO, cabecera);
        ctx.fillStyle = COLOR.naranja;
        ctx.fillRect(0, cabecera - 6, ANCHO, 6);
        var x = MARGEN;
        if (logo) {
          ctx.drawImage(logo, MARGEN, 28, 88, 88);
          x = MARGEN + 108;
        }
        ctx.fillStyle = COLOR.navy;
        fuente(ctx, 32, 800);
        ctx.fillText(empresa, x, 64);
        ctx.fillStyle = COLOR.suave;
        fuente(ctx, 18, 400);
        datosLineas.forEach(function (t, i) { ctx.fillText(t, x, 96 + i * 24); });
      }
      var y = cabecera + 28;
      var ancho = ANCHO - MARGEN * 2;
      bloques.forEach(function (b) {
        if (b.tipo === 'titulo') {
          ctx.fillStyle = COLOR.navy;
          fuente(ctx, 30, 800);
          b.partes.forEach(function (t, i) { ctx.fillText(t, MARGEN, y + 32 + i * 40); });
        } else if (b.tipo === 'seccion') {
          ctx.fillStyle = COLOR.suave;
          fuente(ctx, 18, 700);
          b.partes.forEach(function (t, i) { ctx.fillText(t, MARGEN, y + 24 + i * 28); });
        } else if (b.tipo === 'par' || b.tipo === 'texto') {
          ctx.fillStyle = COLOR.texto;
          fuente(ctx, 22, 400);
          (b.etiqueta || b.partes).forEach(function (t, i) { ctx.fillText(t, MARGEN + (b.vineta ? 18 : 0), y + 26 + i * 32); });
          if (b.tipo === 'par') {
            fuente(ctx, 22, 700);
            ctx.textAlign = 'right';
            ctx.fillText(b.valor, ANCHO - MARGEN, y + 26);
            ctx.textAlign = 'left';
          }
        } else if (b.tipo === 'total') {
          ctx.fillStyle = COLOR.navy;
          rectRedondo(ctx, MARGEN, y + 6, ancho, b.alto - 12, 14);
          ctx.fill();
          ctx.fillStyle = '#ffffff';
          fuente(ctx, 26, 800);
          b.partes.forEach(function (t, i) { ctx.fillText(t, MARGEN + 20, y + 44 + i * 34); });
          if (b.par) {
            ctx.textAlign = 'right';
            ctx.fillText(sinMarcas(b.par.valor), ANCHO - MARGEN - 20, y + 48);
            ctx.textAlign = 'left';
          }
        }
        y += b.alto;
      });
      return blobDe(lienzo.canvas);
    });
  }

  function generar(texto, opciones) {
    opciones = opciones || {};
    var doc = opciones.documento;
    var trabajo = doc && doc.titulo ? dibujarDocumento(opciones) : dibujarTexto(texto, opciones);
    return trabajo.catch(function (err) {
      if (opciones.logo && err && err.name === 'SecurityError') {
        var copia = { logo: '', marca: opciones.marca, documento: opciones.documento };
        if (copia.marca) copia.marca = Object.assign({}, copia.marca, { sello: '' });
        return doc && doc.titulo ? dibujarDocumento(copia) : dibujarTexto(texto, { logo: '' });
      }
      throw err;
    });
  }

  global.AdaraImagenTexto = { generar: generar };
})(window);
