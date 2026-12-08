<?php
declare(strict_types=1);

/**
 * Rendición de cobranzas a terceros. El logo usa la misma marca blanca que el resto de los reportes.
 *
 * @var string $hoy
 * @var string $empresa
 * @var list<array<string, mixed>> $filas
 * @var array<string, string> $totales
 * @var array{estado:?string, semana:?string, tercero:?string, entrega:?string, q:string} $filtros
 * @var array<string, mixed>|null $entrega
 * @var string|null $tasa
 */
$filtros = $filtros ?? ['estado' => null, 'semana' => null, 'tercero' => null, 'entrega' => null, 'q' => ''];
$entrega = $entrega ?? null;
$tasa = $tasa ?? null;
$dmy = static fn (string $iso): string => $iso !== '' ? date('d/m/Y', strtotime($iso)) : '';
$usd = static fn (mixed $n): string => '$' . num($n);
$grupos = [];
foreach ($filas as $f) {
    if (($f['estado'] ?? '') === 'anulado') {
        continue;
    }
    $clave = (string) ($f['semana_descuento'] ?? 'sin');
    $grupos[$clave][] = $f;
}
$descontado = 0.0;
$entregadoUsd = 0.0;
foreach ($filas as $f) {
    if (($f['estado'] ?? '') !== 'descontado') {
        continue;
    }
    $descontado += (float) $f['monto_usd'];
    if (($f['entrega_estado'] ?? '') === 'activa') {
        $entregadoUsd += (float) $f['monto_usd'];
    }
}
$pagada = $entrega !== null && $entrega['entrega_id'] !== null && (float) ($entrega['por_entregar'] ?? 1) <= 0;
$tituloDoc = 'Rendición ' . ($filtros['tercero'] ?? 'terceros');
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Rendición de cobranzas – <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="<?= e(BOOTSTRAP_CSS['href']) ?>" integrity="<?= e(BOOTSTRAP_CSS['integrity']) ?>" crossorigin="anonymous">
<link rel="stylesheet" href="<?= e(BOOTSTRAP_ICONS_CSS['href']) ?>" integrity="<?= e(BOOTSTRAP_ICONS_CSS['integrity']) ?>" crossorigin="anonymous">
<link rel="stylesheet" href="<?= e(asset_v('css/transporte_pdf.css')) ?>">
<link rel="stylesheet" href="<?= e(asset_v('css/compartir.css')) ?>">
</head>
<body class="rendicion">
<div class="barra no-print d-flex gap-2 p-2">
  <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('empleados', ['tab' => 'cobranzas'])) ?>">Volver</a>
  <button type="button" class="btn btn-primary btn-sm" id="btnImprimir">Imprimir / Guardar PDF</button>
</div>
<?= Compartir::barra(
    Compartir::rendicionCobranzas($filas, $filtros, $entrega),
    '',
    (string) ($filtros['tercero'] ?? ''),
    $tituloDoc,
    Compartir::documentoRendicion($filas, $filtros, $entrega, $tasa)
) ?>
<section class="hoja">
  <header class="doc-header">
    <div class="brand">
      <img src="<?= e(marca_logo_src()) ?>" alt="<?= e(marca()['nombre_empresa']) ?>" class="logo" width="72" height="72">
      <div>
        <h1><?= e($empresa) ?></h1>
        <?php if (marca_datos() !== ''): ?><p><?= e(marca_datos()) ?></p><?php endif; ?>
      </div>
    </div>
    <div>
      <div class="doc-title">RENDICIÓN</div>
      <div class="doc-num">Cobranzas a terceros</div>
      <div class="doc-num"><?= e($dmy($hoy)) ?></div>
    </div>
  </header>
  <div class="doc-body">
    <table class="info-row" width="100%">
      <tr>
        <td class="info-box" width="50%">
          <div class="label">Tercero</div>
          <div class="value"><?= e($filtros['tercero'] ?? 'Todos los terceros') ?></div>
          <div class="sub">Semana: <?= $filtros['semana'] !== null ? e($dmy($filtros['semana'])) : 'Todas' ?></div>
        </td>
        <td class="info-box" width="50%">
          <div class="label">Estado de entrega al tercero</div>
          <?php if ($pagada): ?>
            <div class="value">Entregado el <?= e($dmy((string) $entrega['fecha_entrega'])) ?></div>
            <div class="sub">
              <?= e(CobranzaTercero::METODOS_ENTREGA[(string) ($entrega['metodo_pago'] ?? '')] ?? (string) ($entrega['metodo_pago'] ?? '')) ?>
              <?php if (($entrega['referencia'] ?? '') !== '' && $entrega['referencia'] !== null): ?> · Ref. <?= e((string) $entrega['referencia']) ?><?php endif; ?>
            </div>
            <?php if (($entrega['observacion'] ?? '') !== '' && $entrega['observacion'] !== null): ?>
              <div class="sub"><?= e((string) $entrega['observacion']) ?></div>
            <?php endif; ?>
          <?php else: ?>
            <div class="value">Pendiente por entregar</div>
          <?php endif; ?>
        </td>
      </tr>
    </table>

    <?php foreach ($grupos as $semana => $items):
        $sub = 0.0;
        foreach ($items as $f) {
            if ($f['estado'] === 'descontado') {
                $sub += (float) $f['monto_usd'];
            }
        }
    ?>
    <div class="section-title">Semana <?= $semana !== 'sin' ? e($dmy($semana)) : 'sin semana de descuento' ?></div>
    <table class="grid">
      <thead>
        <tr>
          <th>Fecha</th>
          <th>Empleado</th>
          <th>Cédula</th>
          <?php if ($filtros['tercero'] === null): ?><th>Tercero</th><?php endif; ?>
          <th>Concepto</th>
          <th class="text-end">USD</th>
          <th class="text-end">Bs</th>
          <th>Cobro</th>
          <th>Entrega</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($items as $f):
          $bs = $f['moneda_origen'] === 'VES'
              ? (float) $f['monto_origen']
              : ($tasa !== null ? (float) $f['monto_usd'] * (float) $tasa : null);
          $ya = ($f['entrega_estado'] ?? '') === 'activa';
      ?>
        <tr>
          <td><?= e($dmy((string) $f['fecha'])) ?></td>
          <td><?= e((string) $f['empleado']) ?></td>
          <td><?= e((string) $f['cedula']) ?></td>
          <?php if ($filtros['tercero'] === null): ?><td><?= e((string) $f['acreedor']) ?></td><?php endif; ?>
          <td><?= e((string) $f['concepto']) ?></td>
          <td align="right"><?= e($usd($f['monto_usd'])) ?></td>
          <td align="right"><?= $bs !== null ? 'Bs ' . e(num($bs)) : '—' ?></td>
          <td><?= e(CobranzaTercero::ESTADOS[$f['estado']] ?? (string) $f['estado']) ?></td>
          <td><?= $f['estado'] === 'descontado' ? ($ya ? 'Entregado' : 'Por entregar') : '—' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr>
          <td colspan="<?= $filtros['tercero'] === null ? 5 : 4 ?>">Subtotal descontado</td>
          <td align="right"><?= e($usd($sub)) ?></td>
          <td colspan="3"></td>
        </tr>
      </tfoot>
    </table>
    <?php endforeach; ?>
    <?php if ($grupos === []): ?>
      <p>Sin cobranzas para este filtro.</p>
    <?php endif; ?>

    <div class="resumen-box">
      <div class="resumen-row"><span>Total a entregar</span><span><?= e($usd($descontado)) ?></span></div>
      <div class="resumen-row"><span>Total entregado</span><span><?= e($usd($entregadoUsd)) ?></span></div>
      <?php if ($tasa !== null && $descontado > 0): ?>
        <div class="resumen-row"><span>Equivalente Bs</span><span>Bs <?= e(num($descontado * (float) $tasa)) ?></span></div>
      <?php endif; ?>
    </div>
  </div>
</section>
<script nonce="<?= e(csp_nonce()) ?>">
document.getElementById('btnImprimir').addEventListener('click', function () { window.print(); });
</script>
</body>
</html>
