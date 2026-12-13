<?php
declare(strict_types=1);
$sitio = sitio_publico();
$inicio = base_path();
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Aviso legal — ADARA ERP</title>
<meta name="description" content="Aviso legal de ADARA ERP: quién publica el sitio, cómo pedir información y qué datos no son públicos.">
<meta name="robots" content="index, follow">
<link rel="canonical" href="<?= e($sitio) ?>aviso-legal">
<link rel="icon" type="image/png" href="<?= e(asset('img/favicon.png')) ?>">
<link rel="stylesheet" href="<?= e(asset_v('css/portada.css')) ?>">
</head>
<body class="portada">
<main class="portada-legal" id="aviso-legal">
  <p><a href="<?= e($inicio) ?>">ADARA ERP</a></p>
  <h1>Aviso legal</h1>
  <p>Este sitio lo publica ADARA Enterprise Software en adarasystem.online. ADARA ERP es el sistema de gestión para queseras y centros de acopio de leche.</p>
  <h2>Contacto</h2>
  <address>
    ADARA Enterprise Software<br>
    <a href="mailto:notificaciones@adarasystem.online">notificaciones@adarasystem.online</a>
  </address>
  <h2>Qué es público</h2>
  <p>La portada describe el producto y cómo pedir una demo. Las facturas, los productores, la nómina, el inventario y el resto de la operación de cada empresa solo se ven después de iniciar sesión, y cada empresa ve únicamente sus datos.</p>
  <h2>Cookies</h2>
  <p>Las páginas públicas pueden guardar una cookie técnica de sesión (ADARA_SID) para el formulario de acceso. No usamos cookies de publicidad.</p>
  <h2>Planes</h2>
  <p>El acceso es una suscripción por empresa. No hay un precio único en esta página: la cotización se envía por el correo de contacto.</p>
</main>
</body>
</html>
