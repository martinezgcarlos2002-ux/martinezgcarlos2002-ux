<?php
declare(strict_types=1);

/**
 * @var list<array<string, mixed>> $filas
 * @var array<string, string> $tipos
 * @var array<string, string> $metodos
 */
$tipos = $tipos ?? Venta::TIPOS_CLIENTE;
$metodos = $metodos ?? Venta::METODOS_PAGO;
$puedeAnular = $puedeAnular ?? false;
$etiquetaTipo = static function (array $f) use ($tipos): string {
    $base = $tipos[$f['tipo_cliente']] ?? (string) $f['tipo_cliente'];
    if (($f['tipo_cliente'] ?? '') !== 'exclusivo') {
        return $base;
    }
    $entidad = Venta::ENTIDADES[$f['entidad_tipo'] ?? ''] ?? '';
    return $entidad !== '' ? $base . ' (' . $entidad . ')' : $base;
};

layout_start('Historial de facturación', 'ventas');
?>
<ul class="nav nav-tabs mb-3">
  <li class="nav-item"><a class="nav-link" href="<?= e(url('ventas_nueva')) ?>">Nueva venta</a></li>
  <li class="nav-item"><a class="nav-link active" href="<?= e(url('ventas_historial')) ?>">Historial de facturación</a></li>
</ul>

<div class="card">
  <div class="card-header">Facturas emitidas</div>
  <div class="table-responsive">
    <table class="table table-sm table-hover align-middle mb-0">
      <thead class="table-light">
        <tr>
          <th>Fecha</th>
          <th>Nro. factura</th>
          <th>Cliente</th>
          <th>Tipo</th>
          <th>Método</th>
          <th class="text-end">Total USD</th>
          <th>Emitido por</th>
          <th>Estado</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
      <?php if ($filas === []): ?>
        <tr><td colspan="9" class="text-center text-muted py-4">Aún no hay ventas registradas.</td></tr>
      <?php endif; ?>
      <?php foreach ($filas as $f): ?>
        <tr>
          <td><?= e((new DateTimeImmutable((string) $f['fecha']))->format('d/m/Y H:i')) ?></td>
          <td class="fw-semibold"><?= e($f['numero']) ?></td>
          <td><?= e($f['cliente']) ?></td>
          <td><?= e($etiquetaTipo($f)) ?></td>
          <td><?= e($metodos[$f['metodo_pago']] ?? $f['metodo_pago']) ?></td>
          <td class="text-end">$<?= e(num($f['total_usd'])) ?></td>
          <td><span class="badge-emisor"><?= e($f['emisor']) ?></span></td>
          <td>
            <?php if (($f['estado'] ?? '') === 'anulada'): ?>
              <span class="badge text-bg-danger">Anulada</span>
            <?php else: ?>
              <span class="badge text-bg-success">Emitida</span>
            <?php endif; ?>
          </td>
          <td class="text-end text-nowrap">
            <a class="btn btn-sm btn-outline-primary" href="<?= e(url('ventas_ticket', ['id' => (int) $f['id']])) ?>">Ver ticket PDF</a>
            <?php if ($puedeAnular && ($f['estado'] ?? '') === 'emitida'): ?>
              <button type="button" class="btn btn-sm btn-outline-danger js-anular"
                      data-bs-toggle="modal" data-bs-target="#modalAnularVenta"
                      data-id="<?= (int) $f['id'] ?>"
                      data-numero="<?= e((string) $f['numero']) ?>">Anular</button>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($puedeAnular): ?>
<div class="modal fade" id="modalAnularVenta" tabindex="-1" aria-labelledby="tituloAnularVenta" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" method="post" action="<?= e(url('ventas_anular')) ?>" autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="venta_id" id="anularVentaId" value="">
      <div class="modal-header">
        <h6 class="modal-title text-danger" id="tituloAnularVenta">Anular <span id="anularVentaNumero"></span></h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <div class="modal-body">
        <p class="small text-muted">La factura conserva su número. Se devuelve el stock y se revierte el dinero o el descuento. Esta acción no se repite.</p>
        <label class="form-label" for="anularMotivo">Motivo <span class="text-danger">*</span></label>
        <input type="text" class="form-control" id="anularMotivo" name="motivo" minlength="5" maxlength="255" required>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
        <button type="submit" class="btn btn-sm btn-danger">Anular venta</button>
      </div>
    </form>
  </div>
</div>
<script nonce="<?= e(csp_nonce()) ?>">
document.getElementById('modalAnularVenta').addEventListener('show.bs.modal', function (ev) {
  var btn = ev.relatedTarget;
  if (!btn) return;
  document.getElementById('anularVentaId').value = btn.getAttribute('data-id') || '';
  document.getElementById('anularVentaNumero').textContent = btn.getAttribute('data-numero') || '';
  document.getElementById('anularMotivo').value = '';
});
</script>
<?php endif; ?>
<?php
layout_end();
