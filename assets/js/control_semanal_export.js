/**
 * Exporta la tabla principal del Control Semanal a Excel (SheetJS) o PDF (jsPDF + autotable).
 * Expande colspan para que la fila de Totales (tfoot) alinee cada monto con su columna.
 * El formato de cada columna sale de data-fmt en su <th>: los montos viajan como números
 * (Excel puede sumarlos) y se alinean a la derecha en el PDF.
 */
(function () {
  'use strict';

  var FORMATOS_XLSX = { usd: '"$"#,##0.00', litros: '#,##0.0', precio: '0.0000', entero: '0' };
  var ANCHO_XLSX = { texto: 14, usd: 13, litros: 10, precio: 10, entero: 5 };
  var NUMERICOS = { usd: true, litros: true, precio: true, entero: true };

  function cfg() {
    var t = document.getElementById('tblMasiva');
    return {
      table: t,
      title: (t && t.getAttribute('data-export-title')) || 'Control Semanal de Productores',
      subtitle: (t && t.getAttribute('data-export-subtitle')) || '',
      filename: (t && t.getAttribute('data-export-filename')) || 'Control_Semanal_Productores',
      note: (t && t.getAttribute('data-export-note')) || ''
    };
  }

  function visible(el) {
    return el && !el.classList.contains('d-none') && el.style.display !== 'none';
  }

  /** Texto visible de la celda: <br> cuenta como espacio y la nota de fechas va aparte. */
  function cellParts(cell) {
    if (cell.classList.contains('no-export')) return { texto: '', nota: '', esInput: false };
    var inp = cell.querySelector('input, select, textarea');
    if (inp) return { texto: String(inp.value || '').trim(), nota: '', esInput: true };
    var copia = cell.cloneNode(true);
    var nota = '';
    copia.querySelectorAll('.nota-arrastre').forEach(function (n) {
      nota = String(n.textContent || '').replace(/\s+/g, ' ').trim();
      n.remove();
    });
    copia.querySelectorAll('br').forEach(function (br) { br.replaceWith(' '); });
    copia.querySelectorAll('.d-block').forEach(function (n) { n.before(' '); });
    return { texto: String(copia.textContent || '').replace(/\s+/g, ' ').trim(), nota: nota, esInput: false };
  }

  function spanOf(cell) {
    var n = parseInt(cell.getAttribute('colspan') || '1', 10);
    return n > 0 ? n : 1;
  }

  /** "$1.234,56", "-$161,55", "1.009,0" (formato venezolano) o "12.5" (valor de un input). */
  function aNumero(texto, esInput) {
    if (texto === '' || texto === '—') return null;
    if (esInput) {
      var n = parseFloat(texto);
      return isFinite(n) ? n : null;
    }
    var limpio = texto.replace(/\s/g, '');
    if (!/^-?\$?-?[\d.]+(,\d+)?$/.test(limpio)) return null;
    var negativo = limpio.indexOf('-') !== -1;
    var v = parseFloat(limpio.replace(/[-$]/g, '').replace(/\./g, '').replace(',', '.'));
    return isFinite(v) ? (negativo ? -v : v) : null;
  }

  function formatosDe(table) {
    var fila = table.querySelector('thead tr');
    var out = [];
    if (!fila) return out;
    Array.prototype.forEach.call(fila.cells, function (th) {
      var fmt = th.getAttribute('data-fmt') || 'texto';
      for (var i = 0; i < spanOf(th); i++) out.push(fmt);
    });
    return out;
  }

  /** @return {Array<Array<{texto:string, nota:string, esInput:boolean}>>} */
  function rowsOf(section, skipHidden) {
    var rows = [];
    if (!section) return rows;
    section.querySelectorAll('tr').forEach(function (tr) {
      if (skipHidden && !visible(tr)) return;
      var row = [];
      tr.querySelectorAll('th, td').forEach(function (cell) {
        var parte = cellParts(cell);
        parte.span = spanOf(cell);
        row.push(parte);
        for (var i = 1; i < parte.span; i++) row.push({ texto: '', nota: '', esInput: false, relleno: true });
      });
      if (row.length) rows.push(row);
    });
    return rows;
  }

  function tableSections(table) {
    return {
      formatos: formatosDe(table),
      head: rowsOf(table.querySelector('thead'), false),
      body: rowsOf(table.querySelector('tbody'), true),
      foot: rowsOf(table.querySelector('tfoot'), false)
    };
  }

  function aviso(msg) {
    window.alert(msg);
  }

  var MIME_XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

  /**
   * Web: descarga normal. App Android: caché + menú de compartir (descargas_app.js).
   * Sin el helper (página sin layout), cae a la descarga de la propia librería.
   */
  function entregar(archivo, respaldo) {
    var helper = window.AdaraDescargas;
    if (!helper || typeof helper.guardar !== 'function') {
      respaldo();
      return;
    }
    helper.guardar(archivo).catch(function (error) {
      console.error('ADARA: exportación fallida', error);
      aviso(error && error.message ? error.message : 'No se pudo guardar el archivo.');
    });
  }

  /**
   * Hoja con título y una o más tablas una debajo de otra, en las mismas columnas: el resumen diario
   * queda alineado con la planilla. Los montos son números con formato; los colspan se combinan.
   * @param {Array<{titulo?:string, s:object}>} bloques
   */
  function hojaExcel(bloques, titulo, subtitulo, nota) {
    var aoa = [[titulo]];
    if (subtitulo) aoa.push([subtitulo]);
    var formatoCelda = {};
    var merges = [];
    var principal = bloques[0].s.formatos;
    var anchos = principal.map(function (fmt) { return ANCHO_XLSX[fmt] || 12; });

    bloques.forEach(function (b, bi) {
      aoa.push([]);
      if (b.titulo) aoa.push([b.titulo]);
      var s = b.s;
      function fila(r, numerica) {
        var idx = aoa.length;
        aoa.push(r.map(function (c, i) {
          if (c.relleno) return null;
          if (c.span > 1) merges.push({ s: { r: idx, c: i }, e: { r: idx, c: i + c.span - 1 } });
          var fmt = s.formatos[i] || 'texto';
          if (!numerica || !NUMERICOS[fmt]) return c.nota ? (c.texto + '\n' + c.nota) : c.texto;
          var n = aNumero(c.texto, c.esInput);
          if (n === null) return c.texto;
          formatoCelda[idx + ':' + i] = FORMATOS_XLSX[fmt];
          return n;
        }));
      }
      s.head.forEach(function (r) { fila(r, false); });
      s.body.concat(s.foot).forEach(function (r) { fila(r, true); });
      if (bi === 0 && nota) aoa.push([nota]);
    });

    var ws = XLSX.utils.aoa_to_sheet(aoa);
    Object.keys(formatoCelda).forEach(function (k) {
      var p = k.split(':');
      var celda = ws[XLSX.utils.encode_cell({ r: +p[0], c: +p[1] })];
      if (celda && celda.t === 'n') celda.z = formatoCelda[k];
    });
    bloques[0].s.body.forEach(function (r) {
      r.forEach(function (c, col) {
        if ((principal[col] || 'texto') === 'texto' && !c.relleno && c.span === 1) {
          var visible = c.nota ? c.texto + ' ' + c.nota : c.texto;
          anchos[col] = Math.max(anchos[col], Math.min(String(visible).length + 2, 42));
        }
      });
    });
    ws['!cols'] = anchos.map(function (w) { return { wch: w }; });
    if (merges.length) ws['!merges'] = merges;
    return ws;
  }

  function exportarExcel() {
    if (typeof XLSX === 'undefined') {
      aviso('Cargando librería de Excel. Intenta de nuevo en un momento.');
      return;
    }
    var c = cfg();
    var s = tableSections(c.table);
    if (!s.head.length && !s.body.length) {
      aviso('No hay datos para exportar.');
      return;
    }
    var wb = XLSX.utils.book_new();
    var bloques = [{ s: s }];
    var resumen = document.getElementById('tblResumenLeche');
    if (resumen) bloques.push({ titulo: 'Resumen Diario de Leche', s: tableSections(resumen) });
    XLSX.utils.book_append_sheet(wb, hojaExcel(bloques, c.title, c.subtitle, c.note), 'Control semanal');
    var nombre = c.filename + '.xlsx';
    entregar(
      { nombre: nombre, base64: XLSX.write(wb, { bookType: 'xlsx', type: 'base64' }), mime: MIME_XLSX },
      function () { XLSX.writeFile(wb, nombre); }
    );
  }

  /** Celdas para autotable: el texto tal como se ve en pantalla, la nota de fechas en otra línea y los colspan. */
  function filasPdf(filas) {
    return filas.map(function (r) {
      var out = [];
      r.forEach(function (c) {
        if (c.relleno) return;
        var contenido = c.nota ? c.texto + '\n' + c.nota : c.texto;
        out.push(c.span > 1 ? { content: contenido, colSpan: c.span } : contenido);
      });
      return out;
    });
  }

  function alinearPdf(formatos) {
    return function (data) {
      var fmt = formatos[data.column.index] || 'texto';
      if (data.section === 'head') {
        data.cell.styles.halign = fmt === 'texto' ? 'left' : 'center';
        data.cell.styles.valign = 'middle';
      } else if (NUMERICOS[fmt] && fmt !== 'entero') {
        data.cell.styles.halign = 'right';
      } else if (fmt === 'entero') {
        data.cell.styles.halign = 'center';
      }
    };
  }

  function exportarPdf() {
    if (typeof window.jspdf === 'undefined' || !window.jspdf.jsPDF) {
      aviso('Cargando librería de PDF. Intenta de nuevo en un momento.');
      return;
    }
    var c = cfg();
    var s = tableSections(c.table);
    if (!s.head.length && !s.body.length) {
      aviso('No hay datos para exportar.');
      return;
    }
    var JsPDF = window.jspdf.jsPDF;
    var doc = new JsPDF({ orientation: 'landscape', unit: 'mm', format: 'a3' });
    doc.setFontSize(13);
    doc.setTextColor(30, 58, 95);
    doc.text(c.title, 14, 14);
    if (c.subtitle) {
      doc.setFontSize(9);
      doc.setTextColor(100);
      doc.text(c.subtitle, 14, 20);
    }
    var anchos = { entero: 8, precio: 14, litros: 14, usd: 20 };
    var columnas = {};
    s.formatos.forEach(function (fmt, i) {
      if (anchos[fmt]) columnas[i] = { cellWidth: anchos[fmt] };
    });
    doc.autoTable({
      head: filasPdf(s.head),
      body: filasPdf(s.body),
      foot: filasPdf(s.foot),
      showFoot: 'lastPage',
      startY: c.subtitle ? 24 : 18,
      styles: { fontSize: 6.5, cellPadding: 1.2, overflow: 'linebreak', valign: 'middle' },
      headStyles: { fillColor: [30, 58, 95], textColor: 255, fontStyle: 'bold' },
      footStyles: { fillColor: [30, 58, 95], textColor: 255, fontStyle: 'bold' },
      alternateRowStyles: { fillColor: [240, 246, 255] },
      columnStyles: columnas,
      didParseCell: alinearPdf(s.formatos),
      margin: { left: 10, right: 10 }
    });
    var resumen = document.getElementById('tblResumenLeche');
    var yNota = (doc.lastAutoTable && doc.lastAutoTable.finalY ? doc.lastAutoTable.finalY : 24) + 6;
    if (c.note) {
      doc.setFontSize(8);
      doc.setTextColor(80);
      var lineasNota = doc.splitTextToSize(c.note, 400);
      doc.text(lineasNota, 14, yNota);
      yNota += lineasNota.length * 4;
    }
    if (resumen) {
      var res = tableSections(resumen);
      if (res.head.length) {
        var principal = doc.lastAutoTable;
        var y = (c.note ? yNota : (principal && principal.finalY ? principal.finalY : 30)) + 8;
        // Mismos anchos que la planilla: cada día del resumen cae bajo el mismo día de arriba.
        var mismos = {};
        (principal ? principal.columns : []).forEach(function (col, i) { mismos[i] = { cellWidth: col.width }; });
        doc.setFontSize(11);
        doc.setTextColor(30, 58, 95);
        doc.text('Resumen Diario de Leche', 14, y);
        doc.autoTable({
          head: filasPdf(res.head),
          body: filasPdf(res.body),
          foot: filasPdf(res.foot),
          showFoot: 'lastPage',
          startY: y + 3,
          styles: { fontSize: 6.5, cellPadding: 1.2, valign: 'middle', overflow: 'linebreak' },
          headStyles: { fillColor: [30, 58, 95], textColor: 255, fontStyle: 'bold' },
          footStyles: { fillColor: [30, 58, 95], textColor: 255, fontStyle: 'bold' },
          columnStyles: mismos,
          didParseCell: alinearPdf(res.formatos),
          margin: { left: 10, right: 10 }
        });
      }
    }
    var nombre = c.filename + '.pdf';
    entregar(
      { nombre: nombre, blob: doc.output('blob'), mime: 'application/pdf' },
      function () { doc.save(nombre); }
    );
  }

  document.addEventListener('click', function (ev) {
    var btn = ev.target.closest('.js-export-xlsx, .js-export-pdf');
    if (!btn) return;
    ev.preventDefault();
    if (btn.classList.contains('js-export-xlsx')) exportarExcel();
    else exportarPdf();
  });
})();
