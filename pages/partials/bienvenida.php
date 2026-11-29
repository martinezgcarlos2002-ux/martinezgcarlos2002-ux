<?php
declare(strict_types=1);

/**
 * Bienvenida del primer ingreso del día (o de cada entrada a Modo Soporte).
 * AuthController / MasterController dejan $_SESSION['bienvenida']; aquí se consume una sola vez.
 * El modal sale oculto: bienvenida.js lo muestra solo si data-fecha es hoy y este dispositivo
 * no lo mostró ya, porque el Service Worker puede servir esta página guardada sin conexión.
 */
$tipoBienvenida = $_SESSION['bienvenida'] ?? null;
unset($_SESSION['bienvenida']);
$enSoporte = Auth::enSoporte();
if (!in_array($tipoBienvenida, ['usuario', 'soporte'], true) || ($tipoBienvenida === 'soporte') !== $enSoporte) {
    return;
}
$userBienvenida = current_user();
if ($userBienvenida === null) {
    return;
}

$pila = static function (string $nombre): string {
    $primero = explode(' ', trim(preg_replace('/\s+/u', ' ', $nombre) ?? ''))[0] ?? '';
    return mb_convert_case(mb_strtolower($primero), MB_CASE_TITLE, 'UTF-8');
};
$roles = ['maestro' => 'Usuario maestro', 'admin' => 'Administrador', 'empleado' => 'Empleado'];
$diasSemana = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
$meses = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
$fechaLarga = $diasSemana[(int) date('w')] . ', ' . (int) date('j') . ' de ' . $meses[(int) date('n')] . ' de ' . date('Y');

$empresaBienvenida = marca()['nombre_empresa'];
$rolBienvenida = $roles[$userBienvenida['rol']] ?? $userBienvenida['rol'];
$tenantBienvenida = is_int($_SESSION['tenant_id'] ?? null) ? $_SESSION['tenant_id'] : 0;
if ($enSoporte) {
    $nombreReal = (string) ($_SESSION['impersonado_por_nombre'] ?? 'Soporte técnico');
    $clave = 'adara_bienvenida_soporte_' . $tenantBienvenida . '_' . Auth::getAuditUserId();
} else {
    $nombreReal = (string) $userBienvenida['nombre'];
    $clave = 'adara_bienvenida_usuario_' . $tenantBienvenida . '_' . $userBienvenida['id'];
    $tasaBienvenida = TasaCambio::vigente(get_db());
    $alertasBienvenida = NotificationHelper::getAlertas($userBienvenida);
    $nAlertas = count($alertasBienvenida['cierres']) + count($alertasBienvenida['atrasados']) + count($alertasBienvenida['cxc']);
}
?>
<div class="modal fade bienvenida-modal" id="modalBienvenida" tabindex="-1" aria-labelledby="bienvenidaTitulo" aria-hidden="true"
     data-fecha="<?= e(date('Y-m-d')) ?>" data-clave="<?= e($clave) ?>">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="bienvenida-cabecera<?= $enSoporte ? ' bienvenida-soporte' : '' ?>">
        <?php if ($enSoporte): ?>
        <span class="bienvenida-icono" aria-hidden="true"><i class="bi bi-life-preserver"></i></span>
        <?php else: ?>
        <img src="<?= e(marca_logo_src()) ?>" alt="" class="bienvenida-logo">
        <?php endif; ?>
        <p class="bienvenida-saludo"><span class="js-saludo">Hola</span>,</p>
        <h2 class="bienvenida-nombre" id="bienvenidaTitulo"><?= e($pila($nombreReal) ?: 'bienvenido') ?></h2>
        <p class="bienvenida-fecha"><?= e(ucfirst($fechaLarga)) ?></p>
      </div>
      <div class="modal-body">
        <?php if ($enSoporte): ?>
        <div class="bienvenida-aviso" role="note">
          <strong><i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i> Modo soporte técnico</strong>
          <p class="mb-0">Estás viendo <?= e($empresaBienvenida) ?> como <strong><?= e($userBienvenida['nombre']) ?></strong> (<?= e($rolBienvenida) ?>). Cada cambio queda registrado a tu nombre, <?= e($nombreReal) ?> (ID maestro <?= (int) Auth::getAuditUserId() ?>), no al del cliente.</p>
        </div>
        <?php else: ?>
        <p class="bienvenida-intro">Qué bueno verte de nuevo en <?= e(rtrim($empresaBienvenida, '. ')) ?>.</p>
        <ul class="bienvenida-datos">
          <li><i class="bi bi-person-badge" aria-hidden="true"></i><span>Entraste como <strong><?= e($rolBienvenida) ?></strong></span></li>
          <li><i class="bi bi-currency-exchange" aria-hidden="true"></i><span><?= $tasaBienvenida !== null
              ? 'Tasa BCV vigente: <strong>Bs. ' . e(num($tasaBienvenida['tasa'])) . '</strong>'
              : 'Todavía no hay tasa BCV registrada hoy.' ?></span></li>
          <li><i class="bi bi-bell" aria-hidden="true"></i><span><?= $nAlertas > 0
              ? 'Tienes <strong>' . $nAlertas . ' ' . ($nAlertas === 1 ? 'aviso pendiente' : 'avisos pendientes') . '</strong> en la campana.'
              : 'No tienes avisos pendientes.' ?></span></li>
        </ul>
        <?php endif; ?>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn <?= $enSoporte ? 'btn-danger' : 'btn-primary' ?> w-100" data-bs-dismiss="modal"><?= $enSoporte ? 'Entendido' : 'Empezar' ?></button>
      </div>
    </div>
  </div>
</div>
<script src="<?= e(asset_v('js/bienvenida.js')) ?>" nonce="<?= e(csp_nonce()) ?>" defer></script>
