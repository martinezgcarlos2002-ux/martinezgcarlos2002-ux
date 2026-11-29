<?php
declare(strict_types=1);

/**
 * Pago unificado a un productor con varias semanas pendientes: un solo monto se reparte en
 * cascada (FIFO) desde la semana cerrada más antigua con deuda hasta la más reciente. Lo que
 * sobra va a la semana activa como adelanto, igual que un pago normal a la semana en curso.
 *
 * Cada semana arrastra su pendiente a la siguiente (CierreSemanal::recalcular), así que la deuda
 * total es el pendiente de la última semana. El tope acumulado que puede recibir una semana es el
 * menor pendiente desde ella hacia adelante: si una semana posterior ya recibió un abono grande,
 * la deuda vieja quedó cubierta y no se vuelve a pagar.
 *
 * Toda la aritmética es en centavos. pages/partials/pago_unificado_modal.php repite el mismo
 * reparto en JavaScript para la vista previa; el servidor lo recalcula y compara la firma.
 */
final class PagoUnificadoProductor
{
    private Productor $productores;
    private CierreSemanal $cierres;
    private PagoProductor $pagos;
    private Caja $caja;

    public function __construct(private PDO $db)
    {
        $this->productores = new Productor($db);
        $this->cierres = new CierreSemanal($db);
        $this->pagos = new PagoProductor($db);
        $this->caja = new Caja($db);
    }

    /**
     * Semanas que pueden recibir pago, en orden cronológico. Incluye las terminadas sin cerrar
     * (se cierran solas al registrar). pendiente y tope en centavos; tope > 0 siempre.
     *
     * @return list<array{inicio:string, fin:string, cierre_id:?int, sin_cierre:bool, pendiente:int, tope:int}>
     */
    public function semanasPendientes(int $productorId): array
    {
        $cadena = $this->cadena($productorId);
        $tope = PHP_INT_MAX;
        for ($i = count($cadena) - 1; $i >= 0; $i--) {
            $tope = min($tope, $cadena[$i]['pendiente']);
            $cadena[$i]['tope'] = $tope;
        }
        return array_values(array_filter($cadena, static fn (array $s): bool => $s['tope'] > 0));
    }

    /**
     * Reparto FIFO de $centavos sobre semanasPendientes().
     *
     * @param list<array{inicio:string, tope:int}> $semanas
     * @return array{aplicaciones: array<string, int>, sobrante: int, firma: string}
     */
    public static function distribuir(array $semanas, int $centavos): array
    {
        $acumulado = 0;
        $aplicaciones = [];
        foreach ($semanas as $s) {
            $objetivo = min($centavos, max($acumulado, $s['tope']));
            if ($objetivo > $acumulado) {
                $aplicaciones[$s['inicio']] = $objetivo - $acumulado;
                $acumulado = $objetivo;
            }
        }
        $sobrante = $centavos - $acumulado;
        $partes = [];
        foreach ($aplicaciones as $semana => $c) {
            $partes[] = $semana . ':' . $c;
        }
        $partes[] = 'activa:' . $sobrante;
        return ['aplicaciones' => $aplicaciones, 'sobrante' => $sobrante, 'firma' => implode('|', $partes)];
    }

    /** Semana en curso del productor (destino del sobrante). @return array{inicio:string, fin:string} */
    public function semanaActiva(int $productorId): array
    {
        $inicio = CierreSemanal::semanaDe(date('Y-m-d'), $this->cierres->diaCierreDe($productorId));
        return ['inicio' => $inicio, 'fin' => CierreSemanal::finDe($inicio)];
    }

    /**
     * Corre dentro de Database::transaction(). Orden de bloqueo igual al pago normal: productor → caja → cierres.
     *
     * @param array{productor_id:int, tipo:string, moneda:string, monto:string, fecha:string, referencia:?string, descripcion:?string, firma:string} $p
     * @return array{monto_usd:string, semanas:int, sobrante_usd:string, abonos:list<int>, cuenta:?string}
     */
    public function registrar(array $p, int $userId): array
    {
        $productor = $this->productores->find($p['productor_id'], true);
        if ($productor === null) {
            throw new ValidationException(['productor_id' => 'El productor no existe.']);
        }

        $cerradas = [];
        foreach ($this->cierres->pendientesDeCierre(date('Y-m-d'), $p['productor_id']) as $pendiente) {
            $cerradas[$pendiente['semana_inicio']] = $this->cierres->cerrar(
                $p['productor_id'],
                $pendiente['semana_inicio'],
                $userId,
                'Cierre automático al registrar pago unificado'
            );
        }
        if ($cerradas !== []) {
            audit_log('productores', 'cerrar_semanas', ['productor_id' => $p['productor_id'], 'cierres' => $cerradas, 'origen' => 'pago_unificado'], 'productores_cierres');
        }

        $mueveCaja = PagoProductor::mueveCaja($p['tipo']);
        $momento = $p['fecha'] === date('Y-m-d') ? date('Y-m-d H:i:s') : $p['fecha'] . ' 23:59:59';
        $tasa = null;
        if ($mueveCaja || $p['moneda'] === 'VES') {
            $tasa = TasaCambio::vigenteEn($this->db, $momento);
            if ($tasa === null) {
                throw new ValidationException(['fecha' => 'No hay tasa de cambio vigente para esa fecha. Registra la tasa BCV antes de pagar.']);
            }
        }
        $totalUsd = $p['moneda'] === 'USD'
            ? Caja::aCentavos($p['monto'])
            : Caja::aCentavos(round((float) $p['monto'] / (float) $tasa['tasa'], 2));
        if ($totalUsd <= 0) {
            throw new ValidationException(['monto' => 'El monto equivale a menos de $0,01.']);
        }

        $semanas = $this->semanasPendientes($p['productor_id']);
        $plan = self::distribuir($semanas, $totalUsd);
        if (!hash_equals($plan['firma'], $p['firma'])) {
            throw new ValidationException(['monto' => 'Los saldos del productor cambiaron mientras revisabas el desglose. Ábrelo de nuevo y confirma el reparto actualizado.']);
        }

        $cuenta = $mueveCaja ? Caja::cuentaParaPago($p['tipo']) : null;
        if ($cuenta !== null) {
            $this->caja->verificarFondos($cuenta, $p['moneda'], $p['monto']);
        }

        $cierrePorSemana = array_column($semanas, 'cierre_id', 'inicio');
        $activa = $this->semanaActiva($p['productor_id']);
        $tramos = [];
        foreach ($plan['aplicaciones'] as $semana => $centavos) {
            $tramos[] = ['semana' => $semana, 'centavos' => $centavos, 'cierre_id' => $cierrePorSemana[$semana] ?? null];
        }
        if ($plan['sobrante'] > 0) {
            $tramos[] = ['semana' => $activa['inicio'], 'centavos' => $plan['sobrante'], 'cierre_id' => null];
        }

        $lote = 'PU-' . date('ymdHis') . '-' . $p['productor_id'];
        $montosMoneda = self::montosEnMoneda($tramos, $p['moneda'], $p['monto'], $tasa['tasa'] ?? null);
        $abonos = [];
        $movimientos = [];
        $n = count($tramos);
        foreach ($tramos as $i => $t) {
            $sufijo = sprintf('Pago unificado %s (%d/%d)', $lote, $i + 1, $n);
            $abonoId = $this->pagos->create([
                'productor_id'    => $p['productor_id'],
                'fecha'           => $p['fecha'],
                'semana_inicio'   => $t['semana'],
                'tipo'            => $p['tipo'],
                'moneda'          => $p['moneda'],
                'monto'           => $montosMoneda[$i],
                'tasa_bs_por_usd' => $p['moneda'] === 'VES' ? $tasa['tasa'] : null,
                'monto_usd'       => Caja::desdeCentavos($t['centavos']),
                'referencia'      => $p['referencia'],
                'descripcion'     => mb_substr(($p['descripcion'] !== null ? $p['descripcion'] . ' · ' : '') . $sufijo, 0, 255),
                'cierre_id'       => $t['cierre_id'],
                'registrado_por'  => $userId,
            ]);
            $abonos[] = $abonoId;
            if ($cuenta !== null) {
                $movimientos[] = $this->caja->egresoPagoProductor([
                    'fecha'           => $momento,
                    'cuenta'          => $cuenta,
                    'moneda'          => $p['moneda'],
                    'monto'           => $montosMoneda[$i],
                    'tasa_bs_por_usd' => $tasa['tasa'],
                    'monto_usd'       => Caja::desdeCentavos($t['centavos']),
                    'concepto'        => sprintf(
                        'Pago productor %s - %s%s - semana %s - %s',
                        $productor['nombre'],
                        PagoProductor::TIPOS[$p['tipo']],
                        $p['referencia'] !== null ? ' ref. ' . $p['referencia'] : '',
                        $t['semana'],
                        $sufijo
                    ),
                    'cierre_id'       => $t['cierre_id'],
                    'abono_id'        => $abonoId,
                    'registrado_por'  => $userId,
                ]);
            }
        }

        $this->cierres->recalcular($p['productor_id']);

        audit_log('productores', 'pago_unificado', [
            'productor_id'       => $p['productor_id'],
            'lote'               => $lote,
            'tipo'               => $p['tipo'],
            'moneda'             => $p['moneda'],
            'monto'              => $p['monto'],
            'monto_usd'          => Caja::desdeCentavos($totalUsd),
            'tasa_bs_por_usd'    => $tasa['tasa'] ?? null,
            'fecha'              => $p['fecha'],
            'referencia'         => $p['referencia'],
            'reparto'            => array_map(static fn (array $t): array => ['semana' => $t['semana'], 'monto_usd' => Caja::desdeCentavos($t['centavos'])], $tramos),
            'sobrante_usd'       => Caja::desdeCentavos($plan['sobrante']),
            'deuda_antes_usd'    => Caja::desdeCentavos($semanas === [] ? 0 : max(0, end($semanas)['pendiente'])),
            'abonos'             => $abonos,
            'caja_movimientos'   => $movimientos,
            'cuenta'             => $cuenta,
        ], 'productores_abonos', $abonos[0]);

        return [
            'monto_usd'    => Caja::desdeCentavos($totalUsd),
            'semanas'      => count($plan['aplicaciones']),
            'sobrante_usd' => Caja::desdeCentavos($plan['sobrante']),
            'abonos'       => $abonos,
            'cuenta'       => $cuenta,
        ];
    }

    /**
     * Misma cadena que CierreSemanal::recalcular(): pendiente = bruto + arrastre - descuentos - liquidación.
     * Las semanas terminadas sin cierre se simulan con sus entregas libres.
     *
     * @return list<array{inicio:string, fin:string, cierre_id:?int, sin_cierre:bool, pendiente:int}>
     */
    private function cadena(int $productorId): array
    {
        $stmt = $this->db->prepare(
            "SELECT id, semana_inicio, bruto_usd
             FROM productores_cierres
             WHERE productor_id = :productor_id AND estado <> 'anulada'"
        );
        $stmt->execute(['productor_id' => $productorId]);
        $semanas = [];
        foreach ($stmt->fetchAll() as $c) {
            $semanas[(string) $c['semana_inicio']] = ['cierre_id' => (int) $c['id'], 'bruto' => Caja::aCentavos($c['bruto_usd'])];
        }
        foreach ($this->cierres->pendientesDeCierre(date('Y-m-d'), $productorId) as $pendiente) {
            $semana = $pendiente['semana_inicio'];
            $semanas[$semana] ??= [
                'cierre_id' => null,
                'bruto'     => Caja::aCentavos($this->cierres->consolidar($productorId, $semana)['bruto_usd']),
            ];
        }
        ksort($semanas);

        $pagos = $this->pagos->totalesPorSemana($productorId);
        $out = [];
        $arrastre = 0;
        foreach ($semanas as $inicio => $s) {
            $descuentos = Caja::aCentavos($pagos[$inicio]['mercancia_usd'] ?? 0);
            $liquidacion = Caja::aCentavos($pagos[$inicio]['dinero_usd'] ?? 0);
            $pendiente = $s['bruto'] + $arrastre - $descuentos - $liquidacion;
            $out[] = [
                'inicio'     => (string) $inicio,
                'fin'        => CierreSemanal::finDe((string) $inicio),
                'cierre_id'  => $s['cierre_id'],
                'sin_cierre' => $s['cierre_id'] === null,
                'pendiente'  => $pendiente,
            ];
            $arrastre = $pendiente;
        }
        return $out;
    }

    /**
     * Monto de cada tramo en la moneda del pago. En bolívares el último tramo absorbe el redondeo
     * para que la suma sea exactamente lo que se entregó.
     *
     * @param list<array{centavos:int}> $tramos
     * @return list<string>
     */
    private static function montosEnMoneda(array $tramos, string $moneda, string $monto, ?string $tasa): array
    {
        if ($moneda === 'USD') {
            return array_map(static fn (array $t): string => Caja::desdeCentavos($t['centavos']), $tramos);
        }
        $total = Caja::aCentavos($monto);
        $out = [];
        $usado = 0;
        $ultimo = count($tramos) - 1;
        foreach ($tramos as $i => $t) {
            $c = $i === $ultimo ? $total - $usado : (int) round($t['centavos'] * (float) $tasa);
            $usado += $c;
            $out[] = Caja::desdeCentavos(max(1, $c));
        }
        return $out;
    }
}
