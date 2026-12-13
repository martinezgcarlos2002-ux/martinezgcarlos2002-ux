<?php
declare(strict_types=1);
/** @var array<string, mixed> $etiquetaCuenta */
/** @var string $etiquetaModo completa|finca */
$partesEtiqueta = Productor::etiquetaPartes($etiquetaCuenta);
if (($etiquetaModo ?? 'completa') === 'finca') {
    $partesEtiqueta = array_values(array_filter(
        $partesEtiqueta,
        static fn (array $parte): bool => ($parte['clase'] ?? '') === 'finca'
    ));
}
foreach ($partesEtiqueta as $parte): ?>
<span class="badge rounded-pill <?= $parte['tono'] === 'leche' ? 'text-bg-info' : 'text-bg-light border text-dark' ?>"><?= e($parte['texto']) ?></span>
<?php endforeach;