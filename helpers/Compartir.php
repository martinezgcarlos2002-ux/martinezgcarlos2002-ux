<?php
declare(strict_types=1);

/**
 * Mensajes de texto para compartir documentos por WhatsApp sin generar archivos.
 *
 * El texto usa el formato de WhatsApp (*negrita*, _cursiva_). Se recorta para que el
 * enlace wa.me no supere lo que Android y WhatsApp aceptan; el documento completo
 * sigue disponible en ADARA para imprimir.
 */
final class Compartir
{
    private const MAX_RENGLONES = 15;
    private const MAX_CARACTERES = 1800;
    private const ESTADOS_FACTURA = ['pagada' => 'Pagada', 'vencida' => 'Vencida', 'por_vencer' => 'Por vencer', 'vigente' => 'Vigente', 'anulada' => 'Anulada'];

    /**
     * Número internacional solo con dígitos (584141234567) para wa.me, o '' si no es utilizable.
     * Sin código de país se asume Venezuela (0414-1234567 o 414-1234567).
     */
    public static function telefono(?string $raw): string
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return '';
        }
        $internacional = str_starts_with($raw, '+') || str_starts_with($raw, '00');
        $d = preg_replace('/\D+/', '', $raw) ?? '';
        if (str_starts_with($raw, '00')) {
            $d = substr($d, 2);
        }
        if (!$internacional) {
            if (strlen($d) === 11 && str_starts_with($d, '0')) {
                $d = '58' . substr($d, 1);
            } elseif (strlen($d) === 10 && str_starts_with($d, '4')) {
                $d = '58' . $d;
            }
        }
        return preg_match('/^[1-9]\d{9,14}$/', $d) ? $d : '';
    }

    /**
     * @param array<string, mixed> $factura forma de FacturaController::jsonFactura
     * @param array<string, mixed> $cliente
     * @param list<array<string, mixed>> $renglones
     */
    public static function factura(array $factura, array $cliente, array $renglones): string
    {
        $doc = trim((string) ($cliente['documento'] ?? ''));
        $l = self::cabecera();
        $l[] = '*Factura N° ' . self::limpio($factura['numero']) . '*';
        $l[] = 'Cliente: ' . self::limpio($cliente['nombre'] ?? $factura['cliente']) . ($doc !== '' ? ' (' . self::limpio($doc) . ')' : '');
        $l[] = 'Emisión: ' . self::fecha((string) $factura['emision']) . ' · Vence: ' . self::fecha((string) $factura['vence']);
        if ($renglones !== []) {
            $l[] = '';
            $l[] = '_Detalle_';
            foreach (array_slice($renglones, 0, self::MAX_RENGLONES) as $r) {
                $desc = self::limpio($r['descripcion'] ?? '');
                $l[] = '• ' . num($r['cantidad']) . ' x ' . ($desc !== '' ? $desc : 'Producto') . ' — ' . self::usd($r['subtotal']);
            }
            $l = array_merge($l, self::resto(count($renglones), 'renglón', 'renglones'));
        }
        $l[] = '';
        $l[] = 'Total: *' . self::usd($factura['monto']) . '*';
        if ((float) $factura['pagado'] > 0) {
            $l[] = 'Pagado: ' . self::usd($factura['pagado']);
        }
        if ((float) ($factura['credito'] ?? 0) > 0) {
            $l[] = 'Saldo a favor aplicado: ' . self::usd($factura['credito']);
        }
        if ((float) $factura['devuelto'] > 0) {
            $l[] = 'Devuelto: ' . self::usd($factura['devuelto']);
        }
        $l[] = '*Saldo pendiente: ' . self::usd($factura['saldo']) . '*';
        $l[] = 'Estado: ' . (self::ESTADOS_FACTURA[$factura['estado']] ?? self::limpio($factura['estado']));
        return self::cerrar($l);
    }

    /**
     * @param array<string, mixed> $cliente forma de FacturaController::jsonCliente
     * @param list<array{fecha:string, descripcion:string, debito:string, credito:string, saldo:string}> $asientos
     */
    public static function estadoCuenta(array $cliente, array $asientos, string $hoy): string
    {
        $saldo = $asientos !== [] ? $asientos[array_key_last($asientos)]['saldo'] : '0.00';
        $doc = trim((string) $cliente['documento']);
        $l = self::cabecera();
        $l[] = '*Estado de cuenta al ' . self::fecha($hoy) . '*';
        $l[] = 'Cliente: ' . self::limpio($cliente['nombre']) . ($doc !== '' ? ' (' . self::limpio($doc) . ')' : '');
        if ($asientos !== []) {
            $ultimos = array_slice($asientos, -self::MAX_RENGLONES);
            $l[] = '';
            $l[] = count($asientos) > count($ultimos) ? '_Últimos ' . count($ultimos) . ' movimientos_' : '_Movimientos_';
            foreach ($ultimos as $a) {
                $monto = (float) $a['debito'] > 0 ? '+' . self::usd($a['debito']) : '−' . self::usd($a['credito']);
                $l[] = '• ' . self::fecha($a['fecha']) . ' ' . self::limpio($a['descripcion']) . ': ' . $monto;
            }
        }
        $l[] = '';
        $l[] = '*Saldo pendiente: ' . self::usd($saldo) . '*';
        if ((float) $cliente['credito'] > 0) {
            $l[] = 'Saldo a favor: ' . self::usd($cliente['credito']);
        }
        return self::cerrar($l);
    }

    /** @param list<array{nombre:string, precio_usd:float, precio_bs:?float}> $items */
    public static function listaPrecios(array $items, ?string $tasa, string $hoy): string
    {
        $l = self::cabecera();
        $l[] = '*Lista de precios · ' . self::fecha($hoy) . '*';
        if ($tasa !== null) {
            $l[] = '_Tasa: 1 USD = Bs. ' . num($tasa) . '_';
        }
        $l[] = '';
        foreach ($items as $it) {
            $l[] = '• ' . self::limpio($it['nombre']) . ': *' . self::usd($it['precio_usd']) . '*'
                . ($it['precio_bs'] !== null ? ' (Bs. ' . num($it['precio_bs']) . ')' : '');
        }
        if ($items === []) {
            $l[] = 'No hay productos con precio publicado.';
        }
        return self::cerrar($l);
    }

    /** @param array<string, mixed> $doc documento de ProductoresController::documentosDesdeRequest */
    public static function liquidacion(array $doc, string $desde, string $hasta, ?string $tasa): string
    {
        $p = $doc['productor'];
        $saldo = (float) $doc['saldo_usd'];
        $conTasa = $tasa !== null && (float) $tasa > 0;
        $l = self::cabecera();
        $l[] = '*Liquidación de leche*';
        $l[] = 'Productor: ' . self::limpio($p['nombre']) . (!empty($p['documento']) ? ' (' . self::limpio($p['documento']) . ')' : '');
        $l[] = 'Período: ' . self::fecha($desde) . ' al ' . self::fecha($hasta);
        $l[] = '';
        $l[] = 'Litros entregados: *' . num($doc['litros'], 1) . ' L* en ' . count($doc['entregas']) . ' entrega' . (count($doc['entregas']) === 1 ? '' : 's');
        if ($doc['precio_promedio'] !== null) {
            $l[] = 'Precio promedio: ' . self::usd($doc['precio_promedio'], 4) . '/L';
        }
        $arrastre = (float) ($doc['arrastre_usd'] ?? 0);
        $periodo = !empty($doc['arrastre_desde']) && !empty($doc['arrastre_hasta'])
            ? ' (semanas ' . self::fecha((string) $doc['arrastre_desde']) . ' al ' . self::fecha((string) $doc['arrastre_hasta']) . ')'
            : '';
        $l[] = '';
        $l[] = '_Cálculo_';
        $l[] = 'Producción del período: ' . self::usd($doc['facturado_usd']);
        $l[] = match (true) {
            $arrastre > 0 => '(+) Saldo pendiente a favor del productor' . $periodo . ': +' . self::usd($arrastre),
            $arrastre < 0 => '(−) Saldo a favor de la empresa / deuda del productor' . $periodo . ': ' . self::usd($arrastre),
            default       => 'Saldo de semanas anteriores: $0,00',
        };
        $l[] = '(−) Abonos y mercancía: ' . ((float) $doc['pagado_usd'] > 0 ? '-' : '') . self::usd($doc['pagado_usd']);
        $l[] = '*' . match (true) {
            $saldo > 0 => 'Neto a pagar al productor',
            $saldo < 0 => 'Saldo a favor de la empresa (se descuenta la próxima semana)',
            default    => 'Liquidado',
        } . ': ' . self::usd(abs($saldo)) . '*';
        if ($conTasa && $saldo > 0) {
            $l[] = 'Equivalente: Bs. ' . num($saldo * (float) $tasa) . ' (tasa ' . num($tasa) . ')';
        }

        // El detalle va al final: si el mensaje se recorta, se pierde la lista y no el neto.
        $pagos = $doc['pagos'] ?? [];
        if ($pagos !== []) {
            $l[] = '';
            $l[] = '_Pagos y deducciones del período_';
            foreach (array_slice($pagos, 0, self::MAX_RENGLONES) as $pago) {
                $tipo = PagoProductor::ETIQUETAS[(string) $pago['tipo']] ?? self::limpio($pago['tipo']);
                $l[] = '• ' . self::fecha((string) $pago['fecha']) . ' ' . $tipo . ': ' . self::usd($pago['monto_usd']);
            }
            $l = array_merge($l, self::resto(count($pagos), 'pago', 'pagos'));
        }
        return self::cerrar($l);
    }

    /**
     * @param array<string, mixed> $venta
     */
    public static function ticket(array $venta, string $cliente, string $metodo): string
    {
        $items = $venta['items'] ?? [];
        $l = self::cabecera();
        $l[] = '*Factura de venta ' . self::limpio($venta['numero']) . '*';
        $l[] = 'Fecha: ' . (new DateTimeImmutable((string) $venta['fecha']))->format('d/m/Y H:i');
        $l[] = 'Cliente: ' . self::limpio($cliente !== '' ? $cliente : 'CONSUMIDOR FINAL');
        $l[] = '';
        foreach (array_slice($items, 0, self::MAX_RENGLONES) as $it) {
            $l[] = '• ' . num($it['cantidad'], 3) . ' x ' . self::limpio($it['nombre']) . ' — ' . self::usd($it['subtotal_usd']);
        }
        $l = array_merge($l, self::resto(count($items), 'producto', 'productos'));
        $l[] = '';
        $l[] = 'Total: *' . self::usd($venta['total_usd']) . '* · Bs. ' . num($venta['total_bs']);
        $l[] = 'Pago: ' . self::limpio($metodo) . ' · Tasa ' . num($venta['tasa_bs_por_usd'], 4);
        $l[] = '';
        $l[] = 'Gracias por su compra.';
        return self::cerrar($l);
    }

    /**
     * Barra de compartir para las barras de herramientas de los documentos (clase no-print).
     * $telefono ya normalizado con telefono(); vacío = el usuario elige el contacto en WhatsApp.
     */
    public static function barra(string $texto, string $telefono = '', string $destinatario = '', string $titulo = ''): string
    {
        $wa = static fn (string $tel): string => 'https://wa.me/' . $tel . '?text=' . rawurlencode($texto);
        $nombre = $destinatario !== '' ? mb_strimwidth($destinatario, 0, 28, '…') : '';
        $archivo = trim((string) preg_replace('/[^A-Za-z0-9]+/', '_', iconv('UTF-8', 'ASCII//TRANSLIT', $titulo !== '' ? $titulo : 'documento') ?: 'documento'), '_');
        ob_start();
        ?>
<div class="compartir-wa js-compartir no-print" id="compartir" data-titulo="<?= e($titulo) ?>"
     data-archivo="<?= e(($archivo !== '' ? $archivo : 'documento') . '_' . date('Y-m-d') . '.png') ?>" data-logo="<?= e(marca_logo_src()) ?>">
  <div class="compartir-wa-acciones">
    <a class="btn-wa js-wa" data-tel="<?= e($telefono) ?>" href="<?= e($wa($telefono)) ?>" target="_blank" rel="noopener noreferrer">
      <i class="bi bi-whatsapp" aria-hidden="true"></i> <?= $telefono !== '' && $nombre !== '' ? 'WhatsApp a ' . e($nombre) : 'Enviar por WhatsApp' ?>
    </a>
    <?php if ($telefono !== ''): ?>
    <a class="btn-wa-sec js-wa" data-tel="" href="<?= e($wa('')) ?>" target="_blank" rel="noopener noreferrer" title="Elegir el contacto en WhatsApp">
      <i class="bi bi-person-lines-fill" aria-hidden="true"></i> Otro contacto
    </a>
    <?php endif; ?>
    <button type="button" class="btn-wa-sec js-wa-share" hidden><i class="bi bi-share" aria-hidden="true"></i> Compartir…</button>
    <button type="button" class="btn-wa-sec js-wa-copiar"><i class="bi bi-clipboard" aria-hidden="true"></i> Copiar texto</button>
  </div>
  <div class="compartir-wa-acciones compartir-wa-imagen js-img-acciones" hidden>
    <span class="compartir-wa-etiqueta"><i class="bi bi-image" aria-hidden="true"></i> Como imagen:</span>
    <button type="button" class="btn-wa js-img-share" hidden><i class="bi bi-share-fill" aria-hidden="true"></i> Compartir imagen</button>
    <button type="button" class="btn-wa-sec js-img-copiar" hidden><i class="bi bi-clipboard-check" aria-hidden="true"></i> Copiar imagen</button>
    <button type="button" class="btn-wa-sec js-img-descargar" hidden><i class="bi bi-download" aria-hidden="true"></i> Descargar PNG</button>
    <button type="button" class="btn-wa-sec js-img-ver"><i class="bi bi-eye" aria-hidden="true"></i> Vista previa</button>
  </div>
  <span class="compartir-wa-estado js-wa-estado" role="status" aria-live="polite"></span>
  <details class="compartir-wa-vista">
    <summary>Ver o editar el mensaje antes de enviarlo</summary>
    <label class="visually-hidden" for="compartirTexto">Mensaje para WhatsApp</label>
    <textarea id="compartirTexto" class="js-wa-texto" rows="10" maxlength="4000"><?= e($texto) ?></textarea>
    <small>El texto viaja como mensaje. La imagen se genera en este dispositivo a partir del mismo texto y no se guarda en el servidor.</small>
  </details>
  <div class="compartir-wa-preview js-img-preview" hidden></div>
</div>
<script src="<?= e(asset_v('js/compartir_imagen.js')) ?>" nonce="<?= e(csp_nonce()) ?>" defer></script>
<script src="<?= e(asset_v('js/compartir.js')) ?>" nonce="<?= e(csp_nonce()) ?>" defer></script>
        <?php
        return (string) ob_get_clean();
    }

    /** @return list<string> */
    private static function cabecera(): array
    {
        $l = ['*' . self::limpio(marca()['nombre_empresa']) . '*'];
        $datos = self::limpio(marca_datos());
        if ($datos !== '') {
            $l[] = $datos;
        }
        $l[] = '';
        return $l;
    }

    /** @return list<string> */
    private static function resto(int $total, string $singular, string $plural): array
    {
        $faltan = $total - self::MAX_RENGLONES;
        return $faltan > 0 ? ['_… y ' . $faltan . ' ' . ($faltan === 1 ? $singular : $plural) . ' más en el documento completo_'] : [];
    }

    /** @param list<string> $lineas */
    private static function cerrar(array $lineas): string
    {
        $lineas[] = '';
        $lineas[] = '_Generado por ' . APP_NAME . ' el ' . date('d/m/Y H:i') . '_';
        $texto = implode("\n", $lineas);
        if (mb_strlen($texto) > self::MAX_CARACTERES) {
            $texto = rtrim(mb_substr($texto, 0, self::MAX_CARACTERES - 40)) . "\n_… mensaje recortado; pide el documento completo._";
        }
        return $texto;
    }

    /** Sin saltos de línea ni los caracteres que WhatsApp interpreta como formato. */
    private static function limpio(mixed $v): string
    {
        $s = preg_replace('/[\x00-\x1F\x7F*_~`]+/u', ' ', (string) $v) ?? '';
        return trim(preg_replace('/\s+/u', ' ', $s) ?? '');
    }

    private static function usd(mixed $v, int $decimales = 2): string
    {
        return ((float) $v < 0 ? '-' : '') . '$' . num(abs((float) $v), $decimales);
    }

    private static function fecha(string $iso): string
    {
        return $iso !== '' ? date('d/m/Y', strtotime($iso)) : '—';
    }
}
