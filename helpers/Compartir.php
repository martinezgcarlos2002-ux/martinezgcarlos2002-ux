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
    private const DIAS = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];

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
        $nombreVisible = self::limpio($p['nombre']);
        $sufijo = self::sufijoProductor($p);
        if ($sufijo !== '') {
            $nombreVisible .= ' · ' . $sufijo;
        }
        $l[] = 'Productor: ' . $nombreVisible . (!empty($p['documento']) ? ' (' . self::limpio($p['documento']) . ')' : '');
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
                $detalle = self::detallePago($pago);
                $l[] = '• ' . self::fecha((string) $pago['fecha']) . ' ' . $tipo
                    . ($detalle !== '—' ? ' ' . $detalle : '') . ': ' . self::usd($pago['monto_usd']);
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
        if (($venta['estado'] ?? '') === 'anulada') {
            $l[] = '*ANULADA*';
            $motivo = trim((string) ($venta['motivo_anulacion'] ?? ''));
            if ($motivo !== '') {
                $l[] = 'Motivo: ' . self::limpio($motivo);
            }
        }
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
     * Barra de íconos para compartir. $telefono ya normalizado; vacío = el usuario elige el contacto.
     * $documento es el mismo contenido estructurado del impreso; la imagen PNG se arma en el navegador.
     *
     * @param array<string, mixed>|null $documento
     */
    public static function barra(string $texto, string $telefono = '', string $destinatario = '', string $titulo = '', ?array $documento = null): string
    {
        $wa = static fn (string $tel): string => 'https://wa.me/' . $tel . '?text=' . rawurlencode($texto);
        $etiquetaWa = $telefono !== '' && $destinatario !== ''
            ? 'Enviar por WhatsApp a ' . $destinatario
            : 'Enviar por WhatsApp';
        $archivo = trim((string) preg_replace('/[^A-Za-z0-9]+/', '_', iconv('UTF-8', 'ASCII//TRANSLIT', $titulo !== '' ? $titulo : 'documento') ?: 'documento'), '_');
        $m = marca();
        $marcaJson = json_encode([
            'nombre'    => $m['nombre_empresa'],
            'rif'       => $m['rif_documento'],
            'telefono'  => $m['telefono'],
            'direccion' => $m['direccion'],
            'sello'     => $m['ruta_sello'] !== '' ? asset_v($m['ruta_sello']) : '',
            'soporte'   => class_exists('Auth') && Auth::enSoporte(),
        ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR);
        $docJson = json_encode($documento ?? new stdClass(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR);
        ob_start();
        ?>
<div class="compartir-wa js-compartir no-print" id="compartir" data-titulo="<?= e($titulo) ?>"
     data-archivo="<?= e(($archivo !== '' ? $archivo : 'documento') . '_' . date('Y-m-d') . '.png') ?>" data-logo="<?= e(marca_logo_src()) ?>">
  <div class="compartir-wa-acciones">
    <a class="btn-wa js-wa" data-tel="<?= e($telefono) ?>" href="<?= e($wa($telefono)) ?>" target="_blank" rel="noopener noreferrer" title="<?= e($etiquetaWa) ?>" aria-label="<?= e($etiquetaWa) ?>">
      <i class="bi bi-whatsapp" aria-hidden="true"></i>
    </a>
    <?php if ($telefono !== ''): ?>
    <a class="btn-wa-sec js-wa" data-tel="" href="<?= e($wa('')) ?>" target="_blank" rel="noopener noreferrer" title="Elegir otro contacto" aria-label="Elegir otro contacto en WhatsApp">
      <i class="bi bi-person" aria-hidden="true"></i>
    </a>
    <?php endif; ?>
    <button type="button" class="btn-wa-sec js-wa-share" hidden title="Compartir" aria-label="Compartir con otra aplicación"><i class="bi bi-share" aria-hidden="true"></i></button>
    <button type="button" class="btn-wa-sec js-wa-copiar" title="Copiar texto" aria-label="Copiar el mensaje"><i class="bi bi-clipboard" aria-hidden="true"></i></button>
    <button type="button" class="btn-wa-sec js-img-accion" hidden title="Copiar imagen" aria-label="Copiar o compartir la imagen del documento"><i class="bi bi-image" aria-hidden="true"></i></button>
    <button type="button" class="btn-wa-sec js-img-ver" hidden title="Vista previa" aria-label="Ver la vista previa de la imagen" aria-expanded="false"><i class="bi bi-eye" aria-hidden="true"></i></button>
  </div>
  <span class="compartir-wa-estado js-wa-estado" role="status" aria-live="polite"></span>
  <details class="compartir-wa-vista">
    <summary>Ver o editar el mensaje antes de enviarlo</summary>
    <label class="visually-hidden" for="compartirTexto">Mensaje para WhatsApp</label>
    <textarea id="compartirTexto" class="js-wa-texto" rows="8" maxlength="4000"><?= e($texto) ?></textarea>
    <small>El texto viaja como mensaje. La imagen se genera en este dispositivo con el detalle del documento y no se guarda en el servidor.</small>
  </details>
  <div class="compartir-wa-preview js-img-preview" hidden></div>
  <script type="application/json" class="js-marca-json" nonce="<?= e(csp_nonce()) ?>"><?= $marcaJson ?></script>
  <script type="application/json" class="js-doc-json" nonce="<?= e(csp_nonce()) ?>"><?= $docJson ?></script>
</div>
<script src="<?= e(asset_v('js/compartir_imagen.js')) ?>" nonce="<?= e(csp_nonce()) ?>" defer></script>
<script src="<?= e(asset_v('js/compartir.js')) ?>" nonce="<?= e(csp_nonce()) ?>" defer></script>
        <?php
        return (string) ob_get_clean();
    }

    /**
     * Mismo detalle que la liquidación impresa (entregas, arrastre, abonos y neto).
     *
     * @param array<string, mixed> $doc
     * @return array<string, mixed>
     */
    public static function documentoLiquidacion(array $doc, string $desde, string $hasta, ?string $tasa, string $emitida): array
    {
        $p = $doc['productor'];
        $conTasa = $tasa !== null && (float) $tasa > 0;
        $saldo = (float) $doc['saldo_usd'];
        $arrastre = (float) ($doc['arrastre_usd'] ?? 0);
        $periodoArr = !empty($doc['arrastre_desde']) && !empty($doc['arrastre_hasta'])
            ? self::fecha((string) $doc['arrastre_desde']) . ' – ' . self::fecha((string) $doc['arrastre_hasta'])
            : '';
        $arrastreTexto = match (true) {
            $arrastre > 0 => '(+) Saldo pendiente a favor del productor',
            $arrastre < 0 => '(−) Saldo a favor de la empresa (deuda del productor)',
            default       => 'Saldo de semanas anteriores',
        };
        $tablas = [];
        $cols = ['#', 'Día', 'Fecha', 'Litros', 'Precio/L', 'Subtotal USD'];
        $alin = ['left', 'left', 'left', 'right', 'right', 'right'];
        if ($conTasa) {
            $cols[] = 'Subtotal Bs.';
            $alin[] = 'right';
        }
        $filas = [];
        foreach ($doc['entregas'] as $i => $e) {
            $d = new DateTimeImmutable((string) $e['fecha']);
            $fila = [
                (string) ($i + 1),
                self::DIAS[(int) $d->format('N')] ?? '',
                $d->format('d/m/Y'),
                num($e['litros'], 1),
                self::usd($e['precio_litro_usd'], 4),
                self::usd($e['subtotal_usd']),
            ];
            if ($conTasa) {
                $fila[] = 'Bs. ' . num((float) $e['subtotal_usd'] * (float) $tasa);
            }
            $filas[] = $fila;
        }
        if ($filas !== []) {
            $totales = ['', '', 'TOTALES', num($doc['litros'], 1) . ' L', '', self::usd($doc['facturado_usd'])];
            if ($conTasa) {
                $totales[] = 'Bs. ' . num((float) $doc['facturado_usd'] * (float) $tasa);
            }
            $tablas[] = self::tabla('Detalle de Entregas de Leche', $cols, $alin, $filas, $totales);
        }
        $pagos = $doc['pagos'] ?? [];
        if ($pagos !== []) {
            $pcols = ['#', 'Fecha', 'Tipo', 'Referencia', 'Monto USD'];
            $palin = ['left', 'left', 'left', 'left', 'right'];
            if ($conTasa) {
                $pcols[] = 'Monto Bs.';
                $palin[] = 'right';
            }
            $pfilas = [];
            foreach ($pagos as $i => $pago) {
                $tipo = PagoProductor::ETIQUETAS[(string) $pago['tipo']] ?? self::limpio($pago['tipo']);
                $fila = [
                    (string) ($i + 1),
                    self::fecha((string) $pago['fecha']),
                    $tipo,
                    self::detallePago($pago),
                    self::usd($pago['monto_usd']),
                ];
                if ($conTasa) {
                    $fila[] = 'Bs. ' . num((float) $pago['monto_usd'] * (float) $tasa);
                }
                $pfilas[] = $fila;
            }
            $ptot = ['', '', '', 'TOTAL PAGADO', self::usd($doc['pagado_usd'])];
            if ($conTasa) {
                $ptot[] = 'Bs. ' . num((float) $doc['pagado_usd'] * (float) $tasa);
            }
            $tablas[] = self::tabla('Detalle de Pagos y Deducciones', $pcols, $palin, $pfilas, $ptot);
        }
        $saldoEtiqueta = match (true) {
            $saldo > 0  => 'Neto a pagar al productor',
            $saldo < 0  => 'Saldo a favor de la empresa',
            default     => 'Liquidado',
        };
        $meta = ['Emitida: ' . self::fecha(substr($emitida, 0, 10))];
        if ($conTasa) {
            $meta[] = 'Tasa: 1 USD = Bs. ' . num($tasa);
        }
        return [
            'titulo'    => 'LIQUIDACIÓN',
            'subtitulo' => 'Productor #' . self::limpio($doc['numero'] ?? ''),
            'meta'      => $meta,
            'partes'    => [
                [
                    'etiqueta' => 'Productor',
                    'valor'    => self::limpio($p['nombre'] ?? '') . (($sufijoDoc = self::sufijoProductor($p)) !== '' ? ' · ' . $sufijoDoc : ''),
                    'lineas'   => self::lineasPersona($p),
                ],
                [
                    'etiqueta' => 'Período de liquidación',
                    'valor'    => self::fecha($desde) . ' — ' . self::fecha($hasta),
                    'lineas'   => [
                        'Total entregas: ' . count($doc['entregas']) . ' registros',
                        'Litros suministrados: ' . num($doc['litros'], 1) . ' L',
                        'Precio promedio: ' . ($doc['precio_promedio'] !== null ? self::usd($doc['precio_promedio'], 4) . '/L' : '—'),
                        'Saldo anterior: ' . ($arrastre > 0 ? '+' : '') . self::usd($arrastre) . ($periodoArr !== '' ? ' · ' . $periodoArr : ''),
                    ],
                ],
            ],
            'tablas'      => $tablas,
            'calculo'     => [
                ['etiqueta' => 'Producción del período (leche)', 'valor' => self::usd($doc['facturado_usd']), 'tono' => ''],
                [
                    'etiqueta' => $arrastreTexto . ($periodoArr !== '' ? "\nSemanas " . $periodoArr : ''),
                    'valor'    => ($arrastre > 0 ? '+' : '') . self::usd($arrastre),
                    'tono'     => $arrastre > 0 ? 'productor' : ($arrastre < 0 ? 'empresa' : ''),
                ],
                [
                    'etiqueta' => '(−) Abonos y mercancía del período',
                    'valor'    => ((float) $doc['pagado_usd'] > 0 ? '-' : '') . self::usd($doc['pagado_usd']),
                    'tono'     => 'pagado',
                ],
                [
                    'etiqueta' => $saldoEtiqueta,
                    'valor'    => self::usd($saldo),
                    'tono'     => $saldo > 0 ? 'total-deuda' : ($saldo < 0 ? 'total-empresa' : 'total-cero'),
                ],
            ],
            'formula'     => 'Neto = producción del período + saldo anterior − abonos y mercancía.',
            'equivalente' => ($conTasa && $saldo > 0) ? 'Equivalente: Bs. ' . num($saldo * (float) $tasa) . ' (tasa ' . num($tasa) . ')' : '',
            'pie'         => 'Documento generado por ' . APP_NAME . ' el ' . (new DateTimeImmutable($emitida))->format('d/m/Y H:i')
                . ' · Período ' . self::fecha($desde) . ' al ' . self::fecha($hasta),
        ];
    }

    /**
     * @param array<string, mixed> $factura
     * @param array<string, mixed> $cliente
     * @param list<array<string, mixed>> $renglones
     * @param list<array<string, mixed>> $pagos
     * @return array<string, mixed>
     */
    public static function documentoFactura(array $factura, array $cliente, array $renglones, array $pagos, string $observaciones = ''): array
    {
        $filas = [];
        foreach ($renglones as $r) {
            $filas[] = [
                num($r['cantidad']),
                self::usd($r['precio_unitario']),
                self::usd($r['subtotal']),
                self::limpio($r['descripcion'] ?? '') !== '' ? self::limpio($r['descripcion']) : 'Producto',
            ];
        }
        $tablas = [
            self::tabla(
                'Renglones',
                ['Cant.', 'Precio', 'Subtotal', 'Descripción'],
                ['right', 'right', 'right', 'left'],
                $filas !== [] ? $filas : [['—', '—', self::usd($factura['monto']), 'Monto capturado sin desglose de productos']],
                ['', 'Total', self::usd($factura['monto']), '']
            ),
        ];
        if ($pagos !== []) {
            $pfilas = [];
            foreach ($pagos as $p) {
                $pfilas[] = [
                    self::fecha((string) $p['fecha']),
                    self::limpio($p['metodo'] ?? ''),
                    self::limpio($p['referencia'] ?? '') !== '' ? self::limpio($p['referencia']) : '—',
                    self::usd($p['monto']),
                    ($p['estado'] ?? '') === 'anulado' ? 'Anulado' : 'Aplicado',
                ];
            }
            $tablas[] = self::tabla('Abonos aplicados', ['Fecha', 'Método', 'Referencia', 'Monto', 'Estado'], ['left', 'left', 'left', 'right', 'left'], $pfilas, null);
        }
        $lineas = self::lineasPersona($cliente);
        $dom = trim((string) (($factura['domicilio'] ?? '') !== '' ? $factura['domicilio'] : ($cliente['domicilio'] ?? '')));
        if ($dom !== '') {
            $lineas[] = 'Domicilio: ' . self::limpio($dom);
        }
        if ($observaciones !== '') {
            $lineas[] = 'Obs.: ' . self::limpio($observaciones);
        }
        return [
            'titulo'    => 'FACTURA',
            'subtitulo' => 'N° ' . self::limpio($factura['numero']),
            'meta'      => [
                'Emisión: ' . self::fecha((string) $factura['emision']),
                'Vence: ' . self::fecha((string) $factura['vence']),
                'Estado: ' . (self::ESTADOS_FACTURA[$factura['estado']] ?? self::limpio($factura['estado'])),
            ],
            'partes'    => [[
                'etiqueta' => 'Cliente',
                'valor'    => self::limpio($cliente['nombre'] ?? $factura['cliente'] ?? ''),
                'lineas'   => $lineas,
            ]],
            'tablas'    => $tablas,
            'calculo'   => array_values(array_filter([
                ['etiqueta' => 'Total facturado', 'valor' => self::usd($factura['monto']), 'tono' => ''],
                (float) $factura['pagado'] > 0 ? ['etiqueta' => 'Abonos / pagado', 'valor' => self::usd($factura['pagado']), 'tono' => 'pagado'] : null,
                (float) ($factura['credito'] ?? 0) > 0 ? ['etiqueta' => 'Saldo a favor aplicado', 'valor' => self::usd($factura['credito']), 'tono' => ''] : null,
                (float) $factura['devuelto'] > 0 ? ['etiqueta' => 'Devoluciones', 'valor' => self::usd($factura['devuelto']), 'tono' => 'empresa'] : null,
                [
                    'etiqueta' => 'Saldo pendiente',
                    'valor'    => self::usd($factura['saldo']),
                    'tono'     => (float) $factura['saldo'] > 0 ? 'total-deuda' : 'total-cero',
                ],
            ])),
            'formula'   => '',
            'equivalente' => '',
            'pie'       => 'Documento generado por ' . APP_NAME . ' el ' . date('d/m/Y H:i'),
        ];
    }

    /**
     * @param array<string, mixed> $cliente
     * @param list<array{fecha:string, descripcion:string, debito:string, credito:string, saldo:string}> $asientos
     * @return array<string, mixed>
     */
    public static function documentoEstadoCuenta(array $cliente, array $asientos, string $hoy): array
    {
        $saldo = $asientos !== [] ? $asientos[array_key_last($asientos)]['saldo'] : '0.00';
        $filas = [];
        foreach ($asientos as $a) {
            $filas[] = [
                self::fecha($a['fecha']),
                self::limpio($a['descripcion']),
                (float) $a['debito'] > 0 ? self::usd($a['debito']) : '—',
                (float) $a['credito'] > 0 ? self::usd($a['credito']) : '—',
                self::usd($a['saldo']),
            ];
        }
        return [
            'titulo'    => 'ESTADO DE CUENTA',
            'subtitulo' => 'Al ' . self::fecha($hoy),
            'meta'      => [(float) $cliente['credito'] > 0 ? 'Saldo a favor: ' . self::usd($cliente['credito']) : 'Sin saldo a favor'],
            'partes'    => [[
                'etiqueta' => 'Cliente',
                'valor'    => self::limpio($cliente['nombre']),
                'lineas'   => self::lineasPersona($cliente),
            ]],
            'tablas'    => [
                self::tabla(
                    'Movimientos',
                    ['Fecha', 'Descripción', 'Débito', 'Crédito', 'Saldo'],
                    ['left', 'left', 'right', 'right', 'right'],
                    $filas !== [] ? $filas : [['—', 'Sin movimientos', '—', '—', self::usd(0)]],
                    null
                ),
            ],
            'calculo'   => [[
                'etiqueta' => 'Saldo pendiente',
                'valor'    => self::usd($saldo),
                'tono'     => (float) $saldo > 0 ? 'total-deuda' : 'total-cero',
            ]],
            'formula'   => '',
            'equivalente' => '',
            'pie'       => 'Documento generado por ' . APP_NAME . ' el ' . date('d/m/Y H:i'),
        ];
    }

    /** @param list<array{nombre:string, precio_usd:float, precio_bs:?float}> $items
     * @return array<string, mixed>
     */
    public static function documentoListaPrecios(array $items, ?string $tasa, string $hoy): array
    {
        $filas = [];
        foreach ($items as $i => $it) {
            $filas[] = [
                (string) ($i + 1),
                self::limpio($it['nombre']),
                self::usd($it['precio_usd']),
                $it['precio_bs'] !== null ? 'Bs. ' . num($it['precio_bs']) : '—',
            ];
        }
        return [
            'titulo'    => 'LISTA DE PRECIOS',
            'subtitulo' => self::fecha($hoy),
            'meta'      => $tasa !== null ? ['Tasa: 1 USD = Bs. ' . num($tasa)] : [],
            'partes'    => [],
            'tablas'    => [
                self::tabla(
                    'Productos publicados',
                    ['#', 'Producto', 'Precio USD', 'Precio Bs.'],
                    ['left', 'left', 'right', 'right'],
                    $filas !== [] ? $filas : [['—', 'No hay productos con precio publicado', '—', '—']],
                    null
                ),
            ],
            'calculo'   => [],
            'formula'   => '',
            'equivalente' => '',
            'pie'       => 'Documento generado por ' . APP_NAME . ' el ' . date('d/m/Y H:i'),
        ];
    }

    /**
     * @param array<string, mixed> $venta
     * @return array<string, mixed>
     */
    public static function documentoTicket(array $venta, string $cliente, string $metodo): array
    {
        $filas = [];
        foreach ($venta['items'] ?? [] as $it) {
            $nombre = self::limpio($it['nombre'] ?? '');
            $uSec = isset($it['unidad_secundaria']) ? trim((string) $it['unidad_secundaria']) : '';
            $emp = (int) ($it['cantidad_secundaria'] ?? 0);
            if ($uSec !== '' && $emp > 0) {
                $extra = $emp . ' ' . self::limpio($uSec) . ' · Neto ' . num($it['cantidad'], 3) . ' kg';
                $nombre = $nombre . "\n" . $extra;
            }
            $filas[] = [
                num($it['cantidad'], 3),
                $nombre,
                self::usd($it['precio_unit_usd']),
                self::usd($it['subtotal_usd']),
            ];
        }
        return [
            'titulo'    => ($venta['estado'] ?? '') === 'anulada' ? 'FACTURA ANULADA' : 'FACTURA DE VENTA',
            'subtitulo' => self::limpio($venta['numero']),
            'meta'      => [
                (new DateTimeImmutable((string) $venta['fecha']))->format('d/m/Y H:i'),
                'Pago: ' . self::limpio($metodo),
                'Tasa: 1 USD = Bs. ' . num($venta['tasa_bs_por_usd'], 4),
            ],
            'partes'    => [[
                'etiqueta' => 'Cliente',
                'valor'    => self::limpio($cliente !== '' ? $cliente : 'CONSUMIDOR FINAL'),
                'lineas'   => ['Moneda de pago: ' . self::limpio((string) ($venta['moneda_pago'] ?? ''))],
            ]],
            'tablas'    => [
                self::tabla('Detalle', ['Cant.', 'Descripción', 'P.U.', 'Total'], ['right', 'left', 'right', 'right'], $filas !== [] ? $filas : [['—', 'Sin productos', '—', '—']], null),
            ],
            'calculo'   => [
                ['etiqueta' => 'Total USD', 'valor' => self::usd($venta['total_usd']), 'tono' => 'total-deuda'],
                ['etiqueta' => 'Total Bs.', 'valor' => 'Bs. ' . num($venta['total_bs']), 'tono' => ''],
            ],
            'formula'   => 'Gracias por su compra.',
            'equivalente' => '',
            'pie'       => 'Documento emitido por ' . APP_NAME . ' · Conserve este ticket',
        ];
    }

    /**
     * @param array<string, mixed> $pago
     * @param array<string, mixed> $transportista
     * @param list<array<string, mixed>> $fletes
     * @param list<array<string, mixed>> $adelantos
     * @param array<string, string> $tiposPago
     * @return array<string, mixed>
     */
    public static function documentoTransporte(array $pago, array $transportista, array $fletes, array $adelantos, string $bruto, string $pagado, string $neto, array $tiposPago, string $hoy): array
    {
        $placas = [];
        foreach ($transportista['vehiculos'] ?? [] as $v) {
            $placa = trim((string) ($v['placa'] ?? ''));
            if ($placa !== '') {
                $placas[] = $placa;
            }
        }
        $nVeh = count($transportista['vehiculos'] ?? []);
        $filas = [];
        foreach ($fletes as $f) {
            $dia = new DateTimeImmutable((string) $f['fecha']);
            $filas[] = [
                (self::DIAS[(int) $dia->format('N')] ?? '') . ' ' . $dia->format('d/m/Y'),
                self::limpio($f['nombre_zona'] ?? ''),
                num($f['litros_recolectados'] ?? 0, 1) . ' L',
                self::usd($f['costo_flete'] ?? 0),
            ];
        }
        $tablas = [
            self::tabla(
                'Detalle de rutas, días y fletes',
                ['Día', 'Ruta', 'Litros', 'Flete'],
                ['left', 'left', 'right', 'right'],
                $filas !== [] ? $filas : [['—', 'Sin rutas en este cierre', '—', '—']],
                null
            ),
        ];
        $afilas = [];
        foreach ($adelantos as $a) {
            $desc = trim((string) ($a['descripcion_mercancia'] ?? ''));
            $afilas[] = [
                self::fecha((string) $a['fecha']),
                $tiposPago[(string) $a['tipo']] ?? self::limpio($a['tipo']),
                $desc !== '' ? self::limpio($desc) : '—',
                self::usd($a['monto']),
            ];
        }
        $tablas[] = self::tabla(
            'Abonos y adelantos',
            ['Fecha', 'Tipo', 'Descripción', 'Monto'],
            ['left', 'left', 'left', 'right'],
            $afilas !== [] ? $afilas : [['—', '—', 'Sin pagos ni adelantos en esta semana', '—']],
            $afilas !== [] ? ['', '', 'TOTAL ABONOS', self::usd($pagado)] : null
        );
        $netoN = (float) $neto;
        return [
            'titulo'    => 'FACTURA DE FLETE',
            'subtitulo' => 'Cierre #' . (int) $pago['id'],
            'meta'      => [
                'Emitida: ' . self::fecha($hoy),
                'Estado: ' . (($pago['estado'] ?? '') === 'pagado' ? 'Pagado' : 'Pendiente'),
                'Litros recolectados: ' . num($pago['total_litros'] ?? 0, 1) . ' L',
            ],
            'partes'    => [
                [
                    'etiqueta' => 'Transportista',
                    'valor'    => self::limpio($transportista['nombre'] ?? ''),
                    'lineas'   => array_values(array_filter([
                        !empty($transportista['documento']) ? 'Documento: ' . self::limpio($transportista['documento']) : '',
                        !empty($transportista['telefono']) ? 'Tel: ' . self::limpio($transportista['telefono']) : '',
                        (($transportista['modalidad'] ?? 'individual') === 'cooperativa' ? 'Cooperativa' : 'Individual')
                            . ' · ' . $nVeh . ' vehículo' . ($nVeh === 1 ? '' : 's')
                            . ' · ' . ($placas !== [] ? implode(', ', $placas) : 'sin placa'),
                    ])),
                ],
                [
                    'etiqueta' => 'Período del cierre',
                    'valor'    => self::fecha((string) $pago['fecha_inicio']) . ' — ' . self::fecha((string) $pago['fecha_fin']),
                    'lineas'   => [],
                ],
            ],
            'tablas'    => $tablas,
            'calculo'   => [
                ['etiqueta' => 'Total bruto del flete', 'valor' => self::usd($bruto), 'tono' => ''],
                ['etiqueta' => 'Total de adelantos / pagos', 'valor' => '-' . self::usd($pagado), 'tono' => 'pagado'],
                [
                    'etiqueta' => 'Total neto a pagar',
                    'valor'    => self::usd($neto),
                    'tono'     => $netoN > 0 ? 'total-deuda' : 'total-cero',
                ],
            ],
            'formula'   => 'Neto = flete del período − adelantos y pagos.',
            'equivalente' => '',
            'pie'       => 'Documento generado por ' . APP_NAME . ' el ' . date('d/m/Y H:i'),
        ];
    }

    /** @param array<string, mixed> $pago
     * @param array<string, mixed> $transportista
     * @param list<array<string, mixed>> $fletes
     * @param list<array<string, mixed>> $adelantos
     * @param array<string, string> $tiposPago
     */
    public static function transporte(array $pago, array $transportista, array $fletes, array $adelantos, string $bruto, string $pagado, string $neto, array $tiposPago): string
    {
        $l = self::cabecera();
        $l[] = '*Factura de flete · Cierre #' . (int) $pago['id'] . '*';
        $l[] = 'Transportista: ' . self::limpio($transportista['nombre'] ?? '');
        $l[] = 'Período: ' . self::fecha((string) $pago['fecha_inicio']) . ' al ' . self::fecha((string) $pago['fecha_fin']);
        $l[] = 'Litros: *' . num($pago['total_litros'] ?? 0, 1) . ' L* · ' . count($fletes) . ' flete' . (count($fletes) === 1 ? '' : 's');
        $l[] = '';
        $l[] = '_Rutas y días_';
        foreach (array_slice($fletes, 0, self::MAX_RENGLONES) as $f) {
            $l[] = '• ' . self::fecha((string) $f['fecha']) . ' ' . self::limpio($f['nombre_zona'] ?? '') . ' — ' . self::usd($f['costo_flete'] ?? 0);
        }
        $l = array_merge($l, self::resto(count($fletes), 'flete', 'fletes'));
        if ($adelantos !== []) {
            $l[] = '';
            $l[] = '_Abonos_';
            foreach (array_slice($adelantos, 0, self::MAX_RENGLONES) as $a) {
                $tipo = $tiposPago[(string) $a['tipo']] ?? self::limpio($a['tipo']);
                $l[] = '• ' . self::fecha((string) $a['fecha']) . ' ' . $tipo . ': ' . self::usd($a['monto']);
            }
        }
        $l[] = '';
        $l[] = 'Bruto: ' . self::usd($bruto);
        $l[] = 'Adelantos: -' . self::usd($pagado);
        $l[] = '*Neto a pagar: ' . self::usd($neto) . '*';
        return self::cerrar($l);
    }

    /**
     * @param list<string> $columnas
     * @param list<string> $alineacion
     * @param list<list<string>> $filas
     * @param list<string>|null $totales
     * @return array<string, mixed>
     */
    private static function tabla(string $titulo, array $columnas, array $alineacion, array $filas, ?array $totales): array
    {
        return [
            'titulo'     => $titulo,
            'columnas'   => $columnas,
            'alineacion' => $alineacion,
            'filas'      => $filas,
            'totales'    => $totales,
        ];
    }

    /** @param array<string, mixed> $persona @return list<string> */
    private static function lineasPersona(array $persona): array
    {
        $out = [];
        $doc = trim((string) ($persona['documento'] ?? ''));
        $tel = trim((string) ($persona['telefono'] ?? ''));
        $dir = trim((string) ($persona['direccion'] ?? $persona['domicilio'] ?? ''));
        if ($doc !== '') {
            $out[] = 'C.I. / RIF: ' . self::limpio($doc);
        }
        if ($tel !== '') {
            $out[] = 'Tel: ' . self::limpio($tel);
        }
        if ($dir !== '') {
            $out[] = 'Dir: ' . self::limpio($dir);
        }
        return $out;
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

    /**
     * @param list<array<string, mixed>> $filas
     * @param array{estado:?string, semana:?string, tercero:?string, entrega:?string, q:string} $filtros
     * @param array<string, mixed>|null $grupo
     */
    public static function rendicionCobranzas(array $filas, array $filtros, ?array $grupo): string
    {
        $l = self::cabecera();
        $l[] = '*Rendición de cobranzas a terceros*';
        $l[] = 'Tercero: ' . self::limpio($filtros['tercero'] ?? 'Todos');
        $l[] = 'Semana: ' . ($filtros['semana'] !== null ? self::fecha((string) $filtros['semana']) : 'Todas');
        if ($grupo !== null && $grupo['entrega_id'] !== null && (float) ($grupo['por_entregar'] ?? 0) <= 0) {
            $l[] = 'Entrega: ' . self::fecha((string) $grupo['fecha_entrega'])
                . (($grupo['referencia'] ?? '') !== '' && $grupo['referencia'] !== null ? ' · Ref. ' . self::limpio($grupo['referencia']) : '');
        } else {
            $l[] = 'Entrega: Pendiente por entregar';
        }
        $l[] = '';
        $usd = 0.0;
        $pend = 0.0;
        foreach (array_slice($filas, 0, self::MAX_RENGLONES) as $f) {
            $l[] = '• ' . self::fecha((string) $f['fecha']) . ' ' . self::limpio($f['empleado']) . ' — ' . self::usd($f['monto_usd'])
                . ' (' . (CobranzaTercero::ESTADOS[$f['estado']] ?? self::limpio($f['estado'])) . ')';
            if ($f['estado'] === 'descontado') {
                $usd += (float) $f['monto_usd'];
            }
            if ($f['estado'] === 'pendiente') {
                $pend += (float) $f['monto_usd'];
            }
        }
        $l = array_merge($l, self::resto(count($filas), 'cobranza', 'cobranzas'));
        $l[] = '';
        $l[] = '*Total descontado: ' . self::usd($usd) . '*';
        if ($pend > 0) {
            $l[] = 'Pendiente de descontar: ' . self::usd($pend);
        }
        return self::cerrar($l);
    }

    /**
     * @param list<array<string, mixed>> $filas
     * @param array{estado:?string, semana:?string, tercero:?string, entrega:?string, q:string} $filtros
     * @param array<string, mixed>|null $grupo
     * @return array<string, mixed>
     */
    public static function documentoRendicion(array $filas, array $filtros, ?array $grupo, ?string $tasa): array
    {
        $entregado = $grupo !== null && $grupo['entrega_id'] !== null && (float) ($grupo['por_entregar'] ?? 1) <= 0;
        $lineasEntrega = $entregado
            ? array_values(array_filter([
                'Fecha: ' . self::fecha((string) $grupo['fecha_entrega']),
                'Método: ' . (CobranzaTercero::METODOS_ENTREGA[(string) ($grupo['metodo_pago'] ?? '')] ?? self::limpio($grupo['metodo_pago'] ?? '')),
                ($grupo['referencia'] ?? '') !== '' && $grupo['referencia'] !== null ? 'Ref. ' . self::limpio($grupo['referencia']) : '',
                ($grupo['observacion'] ?? '') !== '' && $grupo['observacion'] !== null ? self::limpio($grupo['observacion']) : '',
            ]))
            : ['Pendiente por entregar'];
        $cols = ['Fecha', 'Empleado', 'Concepto', 'USD', 'Cobro', 'Entrega'];
        $alin = ['left', 'left', 'left', 'right', 'left', 'left'];
        $tabla = [];
        $descontado = 0.0;
        $entregadoUsd = 0.0;
        foreach ($filas as $f) {
            if ($f['estado'] === 'anulado') {
                continue;
            }
            $ya = ($f['entrega_estado'] ?? '') === 'activa';
            $tabla[] = [
                self::fecha((string) $f['fecha']),
                self::limpio($f['empleado']),
                self::limpio($f['concepto']),
                self::usd($f['monto_usd']),
                CobranzaTercero::ESTADOS[$f['estado']] ?? self::limpio($f['estado']),
                $f['estado'] === 'descontado' ? ($ya ? 'Entregado' : 'Por entregar') : '—',
            ];
            if ($f['estado'] === 'descontado') {
                $descontado += (float) $f['monto_usd'];
                if ($ya) {
                    $entregadoUsd += (float) $f['monto_usd'];
                }
            }
        }
        $equivalente = $tasa !== null && (float) $tasa > 0 && $descontado > 0
            ? 'Equivalente: Bs. ' . num($descontado * (float) $tasa) . ' (tasa ' . num($tasa) . ')'
            : '';
        return [
            'titulo'    => 'RENDICIÓN',
            'subtitulo' => self::limpio($filtros['tercero'] ?? 'Todos los terceros'),
            'meta'      => [
                'Semana: ' . ($filtros['semana'] !== null ? self::fecha((string) $filtros['semana']) : 'Todas'),
                $entregado ? 'Entregado' : 'Pendiente por entregar',
            ],
            'partes'    => [[
                'etiqueta' => 'Estado de entrega al tercero',
                'valor'    => $entregado ? 'Entregado' : 'Pendiente por entregar',
                'lineas'   => $lineasEntrega,
            ]],
            'tablas'    => [self::tabla('Detalle por empleado', $cols, $alin, $tabla !== [] ? $tabla : [['—', 'Sin cobranzas', '—', '—', '—', '—']], null)],
            'calculo'   => [
                ['etiqueta' => 'Total a entregar', 'valor' => self::usd($descontado), 'tono' => ''],
                ['etiqueta' => 'Total entregado', 'valor' => self::usd($entregadoUsd), 'tono' => $entregadoUsd > 0 ? 'total-cero' : 'total-deuda'],
            ],
            'formula'   => '',
            'equivalente' => $equivalente,
            'pie'       => 'Rendición generada por ' . APP_NAME . ' el ' . date('d/m/Y H:i'),
        ];
    }

    /**
     * Referencia y observación juntas. Si solo hay una, esa. Si no hay ninguna, «—».
     * @param array<string, mixed> $pago
     */
    public static function detallePago(array $pago): string
    {
        $ref = self::limpio($pago['referencia'] ?? '');
        $desc = self::limpio($pago['descripcion'] ?? '');
        if ($ref !== '' && $desc !== '' && strcasecmp($ref, $desc) !== 0) {
            return 'Ref. ' . $ref . ' — ' . $desc;
        }
        if ($ref !== '') {
            return 'Ref. ' . $ref;
        }
        return $desc !== '' ? $desc : '—';
    }

    /**
     * Sufijo de finca de la 1.1.4. En producción 1.1.3 el método no existe y el nombre queda solo.
     * @param array<string, mixed> $p
     */
    private static function sufijoProductor(array $p): string
    {
        return method_exists(Productor::class, 'sufijoTexto') ? Productor::sufijoTexto($p) : '';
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
