<?php
declare(strict_types=1);
$logo = asset('img/ADARA LOGO.jpg');
$login = url('login');
$sitio = sitio_publico();
$aviso = base_path() . 'aviso-legal.html';
$desc = 'ADARA ERP reúne recepción de leche, liquidación, producción, facturas, nómina, transporte y gas para queseras y centros de acopio.';
$jsonLd = [
    '@context' => 'https://schema.org',
    '@graph' => [
        [
            '@type' => 'Organization',
            '@id' => $sitio . '#organizacion',
            'name' => 'ADARA Enterprise Software',
            'url' => $sitio,
            'logo' => $sitio . 'assets/img/ADARA%20LOGO.jpg',
            'email' => 'notificaciones@adarasystem.online',
            'description' => 'ADARA Enterprise Software desarrolla ADARA ERP para queseras y centros de acopio de leche.',
            'contactPoint' => [
                '@type' => 'ContactPoint',
                'contactType' => 'sales',
                'email' => 'notificaciones@adarasystem.online',
                'availableLanguage' => ['Spanish'],
            ],
        ],
        [
            '@type' => 'WebSite',
            '@id' => $sitio . '#sitio',
            'url' => $sitio,
            'name' => 'ADARA ERP',
            'inLanguage' => 'es',
            'description' => $desc,
            'publisher' => ['@id' => $sitio . '#organizacion'],
        ],
        [
            '@type' => 'SoftwareApplication',
            'name' => 'ADARA ERP',
            'applicationCategory' => 'BusinessApplication',
            'operatingSystem' => 'Web, Android',
            'inLanguage' => 'es',
            'description' => $desc,
            'url' => $sitio,
            'provider' => ['@id' => $sitio . '#organizacion'],
            'offers' => [
                '@type' => 'Offer',
                'url' => $sitio . '#planes',
                'availability' => 'https://schema.org/OnlineOnly',
                'description' => 'Suscripción por empresa. La cotización se envía por correo; no hay un precio público único.',
            ],
        ],
        [
            '@type' => 'AboutPage',
            '@id' => $sitio . '#equipo',
            'url' => $sitio . '#equipo',
            'name' => 'ADARA Enterprise Software',
            'isPartOf' => ['@id' => $sitio . '#sitio'],
        ],
        [
            '@type' => 'ContactPage',
            '@id' => $sitio . '#contacto',
            'url' => $sitio . '#contacto',
            'name' => 'Contacto ADARA ERP',
            'isPartOf' => ['@id' => $sitio . '#sitio'],
        ],
    ],
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ADARA ERP — Gestión agroindustrial para queseras</title>
<meta name="description" content="<?= e($desc) ?>">
<meta name="robots" content="index, follow">
<link rel="canonical" href="<?= e($sitio) ?>">
<link rel="alternate" type="text/markdown" href="<?= e($sitio) ?>portada.txt" title="ADARA ERP en Markdown">
<meta property="og:type" content="website">
<meta property="og:locale" content="es_VE">
<meta property="og:site_name" content="ADARA ERP">
<meta property="og:title" content="ADARA ERP — Gestión agroindustrial para queseras">
<meta property="og:description" content="<?= e($desc) ?>">
<meta property="og:url" content="<?= e($sitio) ?>">
<meta property="og:image" content="<?= e($sitio) ?>assets/img/ADARA%20LOGO.jpg">
<meta name="twitter:card" content="summary">
<meta name="twitter:title" content="ADARA ERP — Gestión agroindustrial para queseras">
<meta name="twitter:description" content="<?= e($desc) ?>">
<link rel="icon" type="image/png" href="<?= e(asset('img/favicon.png')) ?>">
<link rel="stylesheet" href="<?= e(asset_v('css/portada.css')) ?>">
<script type="application/ld+json"><?= json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script nonce="<?= e(csp_nonce()) ?>">
(function () {
  var tool = {
    name: 'describir_adara',
    description: 'Describe el sitio público de ADARA ERP: qué hace, para quién es y cómo pedir una demo. No consulta datos de empresas.',
    inputSchema: { type: 'object', properties: {}, additionalProperties: false },
    execute: function () {
      return { content: [{ type: 'text', text: 'ADARA ERP, de ADARA Enterprise Software, es el sistema para queseras y centros de acopio: recepción de leche, liquidación, producción, facturas, nómina, transporte y gas. Contacto: notificaciones@adarasystem.online. La suscripción es por empresa y la cotización se pide por correo.' }] };
    }
  };
  var ctx = document.modelContext || navigator.modelContext;
  if (ctx && typeof ctx.registerTool === 'function') {
    ctx.registerTool(tool);
  }
})();
</script>
</head>
<body class="portada">
<header class="portada-top">
  <a class="portada-marca" href="#inicio">
    <img src="<?= e($logo) ?>" alt="ADARA" width="42" height="42">
    <span><strong>ADARA</strong><small>Enterprise Software</small></span>
  </a>
  <nav class="portada-nav" aria-label="Secciones">
    <a href="#modulos">Módulos</a>
    <a href="#equipo">Nosotros</a>
    <a href="#planes">Planes</a>
    <a href="#contacto">Contacto</a>
    <a href="<?= e($aviso) ?>">Aviso legal</a>
    <a class="btn-entrar" href="<?= e($login) ?>">Iniciar sesión</a>
  </nav>
</header>

<main id="inicio">
  <section class="portada-hero">
    <div>
      <p class="portada-kicker">ERP para la quesera y el acopio</p>
      <h1>La operación del día, en un solo sistema.</h1>
      <p>ADARA ERP reúne la gestión agroindustrial, comercial y financiera en dólares y bolívares: recepción de leche, liquidación, producción, facturas, nómina, transporte y gas. Funciona en la oficina y en el teléfono, también cuando la señal falla.</p>
      <div class="portada-acciones">
        <a class="btn-entrar" href="<?= e($login) ?>">Iniciar sesión</a>
        <a class="btn-demo" href="#contacto">Solicitar información / Demo</a>
      </div>
    </div>
    <aside class="portada-panel">
      <strong>Antes de entrar</strong>
      <ul>
        <li>Cada empresa ve solo sus propios datos.</li>
        <li>La app Android abre directo el acceso de trabajo.</li>
        <li>El escritorio conserva el enlace directo al inicio de sesión.</li>
      </ul>
    </aside>
  </section>

  <section id="modulos">
    <h2>Módulos</h2>
    <div class="portada-grid">
      <article class="portada-card"><h3>Acopio y liquidación</h3><p>Recepción de leche, ciclos de cierre y cuenta de cada productor.</p></article>
      <article class="portada-card"><h3>Producción y cavas</h3><p>El día de planta, el catálogo y el inventario de la quesera.</p></article>
      <article class="portada-card"><h3>Facturación, CxC y POS</h3><p>Facturas, abonos, punto de venta y estado de cuenta.</p></article>
      <article class="portada-card"><h3>Nómina</h3><p>Semana de trabajo, préstamos y cobranzas a terceros.</p></article>
      <article class="portada-card"><h3>Transporte y gas</h3><p>Fletes, flota y despacho de cilindros.</p></article>
      <article class="portada-card"><h3>Banco y modo sin señal</h3><p>Conciliación y una cola local para seguir cargando si se cae la red.</p></article>
    </div>
  </section>

  <section id="novedades">
    <h2>Novedades</h2>
    <div class="portada-novedades">
      <article class="portada-novedad">
        <h3>ADARA 1.1.4, en preparación</h3>
        <p>Portada de acceso, avisos de suscripción más livianos y la base para que un mismo titular tenga varias fincas o tipos de leche, cada una con su cuenta.</p>
      </article>
      <article class="portada-card">
        <h3>Ya en uso</h3>
        <p>Control semanal por el día real de cierre, compartir documentos y el balance del libro de caja y banco.</p>
      </article>
    </div>
  </section>

  <section id="planes">
    <h2>Planes</h2>
    <article class="portada-card">
      <h3>Suscripción por empresa</h3>
      <p>Cada quesera o centro de acopio contrata su propia suscripción. No publicamos un precio único: la cotización depende del tamaño de la operación. Se pide por correo y se coordina una demo. El acceso de trabajo, las facturas y los datos de cada empresa no son públicos.</p>
    </article>
  </section>

  <section id="equipo">
    <h2>Nuestro equipo y respaldo</h2>
    <article class="portada-equipo">
      <h3>ADARA Enterprise Software</h3>
      <p>El sistema lo desarrolla y acompaña ADARA Enterprise Software. El soporte entra con usted a la empresa cuando hace falta, sin mezclar los datos de una quesera con los de otra. Para una demo, use el contacto de esta página o el acceso de soporte después de iniciar sesión.</p>
    </article>
  </section>
</main>

<footer class="portada-pie" id="contacto">
  <address>
    <strong>ADARA ERP</strong>
    <div>ADARA Enterprise Software</div>
    <div>Sitio: <a href="<?= e($sitio) ?>">adarasystem.online</a></div>
    <div>Información y demo: <a href="mailto:notificaciones@adarasystem.online">notificaciones@adarasystem.online</a></div>
    <div>
      <a href="#equipo">Nosotros</a>
      · <a href="#planes">Planes</a>
      · <a href="#contacto">Contacto</a>
      · <a href="<?= e($aviso) ?>">Aviso legal</a>
    </div>
  </address>
  <a class="btn-entrar-pie" href="<?= e($login) ?>">Iniciar sesión</a>
</footer>
</body>
</html>
