<?php
declare(strict_types=1);

/**
 * Modal "Registrar pago unificado". Lo abre cualquier botón con
 * data-bs-target="#modalPagoUnificado" data-productor-id data-nombre y, opcional, data-volver="deudas".
 * La vista previa la calcula assets/js/pago_unificado.js con los datos de productores_pago_unificado_datos;
 * el servidor repite el reparto (PagoUnificadoProductor::distribuir) y compara la firma.
 */
?>
<div class="modal fade" id="modalPagoUnificado" tabindex="-1" aria-labelledby="tituloPagoUnificado" aria-hidden="true"
     data-url-datos="<?= e(url('productores_pago_unificado_datos')) ?>">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form class="modal-content modal-navy" method="post" action="<?= e(url('productores_pago_unificado')) ?>" id="formPagoUnificado" autocomplete="off" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="productor_id" value="">
      <input type="hidden" name="firma" value="">
      <input type="hidden" name="volver" value="">
      <div class="modal-header">
        <h5 class="modal-title" id="tituloPagoUnificado"><i class="bi bi-cash-stack"></i> Pago unificado <span class="fw-normal js-pu-nombre"></span></h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-light border d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 mb-3">
          <div>
            <div class="small text-muted">Deuda con el productor</div>
            <div class="fs-5 fw-bold text-danger js-pu-deuda">—</div>
            <div class="small text-muted js-pu-semanas"></div>
          </div>
          <button type="button" class="btn btn-sm btn-outline-primary js-pu-todo" disabled><i class="bi bi-check2-all"></i> Pagar toda la deuda</button>
        </div>
        <div class="alert alert-danger py-2 small d-none js-pu-error" role="alert"></div>

        <div class="row g-2">
          <div class="col-6 col-md-4">
            <label class="form-label" for="puMonto">Monto total</label>
            <input type="number" class="form-control" id="puMonto" name="monto" min="0.01" step="0.01" required placeholder="0.00" inputmode="decimal">
          </div>
          <div class="col-6 col-md-2">
            <label class="form-label" for="puMoneda">Moneda</label>
            <select class="form-select" id="puMoneda" name="moneda">
              <?php foreach (PagoProductor::MONEDAS as $m): ?><option value="<?= e($m) ?>"><?= e($m) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-6 col-md-3">
            <label class="form-label" for="puTipo">Método</label>
            <select class="form-select" id="puTipo" name="tipo" required>
              <?php foreach (PagoProductor::TIPOS as $valor => $etiqueta): ?>
                <option value="<?= e($valor) ?>" data-banco="<?= PagoProductor::esBancario($valor) ? '1' : '0' ?>"><?= e($etiqueta) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-6 col-md-3">
            <label class="form-label" for="puFecha">Fecha del pago</label>
            <input type="date" class="form-control" id="puFecha" name="fecha" required max="<?= e(date('Y-m-d')) ?>" value="<?= e(date('Y-m-d')) ?>">
          </div>
          <div class="col-md-5">
            <label class="form-label" for="puReferencia">Referencia <span class="text-danger d-none js-pu-ref-req">*</span></label>
            <input type="text" class="form-control" id="puReferencia" name="referencia" maxlength="40">
          </div>
          <div class="col-md-7">
            <label class="form-label" for="puDescripcion">Observación</label>
            <input type="text" class="form-control" id="puDescripcion" name="descripcion" maxlength="180" placeholder="Opcional">
          </div>
        </div>
        <div class="small text-muted mt-1 js-pu-equivalente"></div>

        <h6 class="text-navy fw-bold mt-3 mb-2"><i class="bi bi-list-ol"></i> Desglose antes de confirmar</h6>
        <p class="small text-muted mb-2">El pago cubre primero la semana más antigua. La deuda de cada semana se arrastra a la siguiente, por eso "Pendiente acumulado" incluye lo que viene de atrás.</p>
        <div class="table-responsive">
          <table class="table table-sm table-bordered align-middle mb-0 table-navy" id="tblPagoUnificado">
            <thead>
              <tr>
                <th>Semana</th>
                <th class="text-end">Pendiente acumulado</th>
                <th class="text-end">Se aplica</th>
                <th class="text-end">Queda</th>
                <th class="text-center">Resultado</th>
              </tr>
            </thead>
            <tbody>
              <tr><td colspan="5" class="text-center text-muted py-3">Cargando…</td></tr>
            </tbody>
            <tfoot>
              <tr class="fila-total">
                <td>Total</td>
                <td class="text-end js-pu-tot-deuda">—</td>
                <td class="text-end js-pu-tot-aplica">—</td>
                <td class="text-end js-pu-tot-queda">—</td>
                <td></td>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
        <button type="submit" class="btn btn-success js-pu-confirmar" disabled><i class="bi bi-check2-circle"></i> <span>Confirmar pago</span></button>
      </div>
    </form>
  </div>
</div>
<script src="<?= e(asset_v('js/pago_unificado.js')) ?>" nonce="<?= e(csp_nonce()) ?>" defer></script>
