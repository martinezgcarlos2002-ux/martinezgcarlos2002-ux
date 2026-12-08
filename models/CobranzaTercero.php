<?php
declare(strict_types=1);

/**
 * Deudas de empleados con terceros (bodegas externas). Siempre se guardan en USD; si llegan en Bs
 * se conservan el monto y la tasa de origen. Nunca se restan del neto oficial: solo del pago en caja
 * de la semana indicada en semana_descuento.
 */
final class CobranzaTercero
{
    public const ESTADOS = ['pendiente' => 'Pendiente', 'descontado' => 'Descontado', 'anulado' => 'Anulado'];
    public const MONEDAS = ['USD', 'VES'];
    public const METODOS_ENTREGA = [
        'efectivo'      => 'Efectivo',
        'pago_movil'    => 'Pago móvil',
        'transferencia' => 'Transferencia',
        'otro'          => 'Otro',
    ];

    public function __construct(private PDO $db)
    {
    }

    /**
     * @param array{estado?:?string, semana?:?string, tercero?:?string, entrega?:?string, q?:?string} $f
     * @return list<array<string, mixed>>
     */
    public function listar(array $f = []): array
    {
        $sql = "SELECT c.id, c.empleado_id, CONCAT(e.nombres, ' ', e.apellidos) AS empleado, e.cedula,
                       c.acreedor, c.concepto, c.monto_usd, c.moneda_origen, c.monto_origen, c.tasa_bs_por_usd,
                       c.fecha, c.estado, c.semana_descuento, c.descontado_en, c.entrega_id,
                       en.fecha_entrega, en.referencia AS entrega_referencia, en.metodo_pago AS entrega_metodo,
                       en.observacion AS entrega_observacion, en.estado AS entrega_estado
                FROM cobranzas_terceros c
                JOIN empleados e ON e.id = c.empleado_id
                LEFT JOIN cobranzas_terceros_entregas en ON en.id = c.entrega_id AND en.estado = 'activa'";
        [$where, $params] = $this->filtros($f);
        $stmt = $this->db->prepare($sql . $where . " ORDER BY c.semana_descuento DESC, c.acreedor, e.apellidos, e.nombres, c.id DESC LIMIT 500");
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** @return array{pendiente:string, descontado:string, cobrado_historico:string, por_cobrar:string, por_entregar:string, entregado:string} */
    public function totales(): array
    {
        $row = $this->db->query(
            "SELECT
                COALESCE(SUM(CASE WHEN estado = 'pendiente' THEN monto_usd ELSE 0 END), 0) AS pendiente,
                COALESCE(SUM(CASE WHEN estado = 'descontado' THEN monto_usd ELSE 0 END), 0) AS descontado,
                COALESCE(SUM(CASE WHEN estado = 'descontado' AND entrega_id IS NULL THEN monto_usd ELSE 0 END), 0) AS por_entregar,
                COALESCE(SUM(CASE WHEN estado = 'descontado' AND entrega_id IS NOT NULL THEN monto_usd ELSE 0 END), 0) AS entregado
             FROM cobranzas_terceros
             WHERE estado <> 'anulado'"
        )->fetch();
        return [
            'pendiente'         => (string) $row['pendiente'],
            'descontado'        => (string) $row['descontado'],
            'cobrado_historico' => (string) $row['descontado'],
            'por_cobrar'        => (string) $row['pendiente'],
            'por_entregar'      => (string) $row['por_entregar'],
            'entregado'         => (string) $row['entregado'],
        ];
    }

    /**
     * Una fila por semana de descuento y tercero.
     * @return list<array<string, mixed>>
     */
    public function resumenSemanal(): array
    {
        return $this->db->query(
            "SELECT c.semana_descuento, c.acreedor,
                    COUNT(*) AS registros,
                    COUNT(DISTINCT c.empleado_id) AS empleados,
                    COALESCE(SUM(CASE WHEN c.estado = 'pendiente' THEN c.monto_usd ELSE 0 END), 0) AS pendiente,
                    COALESCE(SUM(CASE WHEN c.estado = 'descontado' THEN c.monto_usd ELSE 0 END), 0) AS descontado,
                    COALESCE(SUM(CASE WHEN c.estado = 'descontado' AND c.moneda_origen = 'VES' THEN c.monto_origen ELSE 0 END), 0) AS descontado_bs,
                    COALESCE(SUM(CASE WHEN c.estado = 'descontado' AND c.entrega_id IS NULL THEN c.monto_usd ELSE 0 END), 0) AS por_entregar,
                    en.id AS entrega_id, en.fecha_entrega, en.referencia, en.metodo_pago, en.observacion, en.monto_usd AS entrega_usd
             FROM cobranzas_terceros c
             LEFT JOIN cobranzas_terceros_entregas en
               ON en.id = (
                    SELECT MAX(e2.id) FROM cobranzas_terceros_entregas e2
                    WHERE e2.tercero = c.acreedor AND e2.semana_descuento = c.semana_descuento AND e2.estado = 'activa'
               )
             WHERE c.estado <> 'anulado' AND c.semana_descuento IS NOT NULL
             GROUP BY c.semana_descuento, c.acreedor, en.id, en.fecha_entrega, en.referencia, en.metodo_pago, en.observacion, en.monto_usd
             ORDER BY c.semana_descuento DESC, c.acreedor"
        )->fetchAll();
    }

    /** @return list<string> */
    public function terceros(): array
    {
        return $this->db->query(
            "SELECT DISTINCT acreedor FROM cobranzas_terceros WHERE estado <> 'anulado' ORDER BY acreedor"
        )->fetchAll(PDO::FETCH_COLUMN);
    }

    /** @return list<string> */
    public function semanas(): array
    {
        return $this->db->query(
            "SELECT DISTINCT semana_descuento FROM cobranzas_terceros
             WHERE semana_descuento IS NOT NULL AND estado <> 'anulado'
             ORDER BY semana_descuento DESC"
        )->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * Liquida todas las cobranzas descontadas y aún no entregadas de esa semana y tercero.
     * No escribe en caja ni en la nómina.
     * @return array{id:int, monto_usd:string, monto_bs:?string, filas:int}
     */
    public function entregar(string $tercero, string $semana, string $fecha, string $metodo, string $referencia, string $observacion, int $userId, ?int $soporteId, ?string $tasa): array
    {
        $filas = $this->db->prepare(
            "SELECT id, monto_usd FROM cobranzas_terceros
             WHERE acreedor = :tercero AND semana_descuento = :semana AND estado = 'descontado' AND entrega_id IS NULL
             FOR UPDATE"
        );
        $filas->execute(['tercero' => $tercero, 'semana' => $semana]);
        $rows = $filas->fetchAll();
        if ($rows === []) {
            throw new ValidationException(['entrega' => 'No hay cobranzas descontadas pendientes de entregar en esa semana.']);
        }
        $centavos = 0;
        foreach ($rows as $row) {
            $centavos += Caja::aCentavos($row['monto_usd']);
        }
        $usd = Caja::desdeCentavos($centavos);
        $bs = null;
        if ($tasa !== null && (float) $tasa > 0) {
            $bs = number_format(round((float) $usd * (float) $tasa, 2), 2, '.', '');
        }
        $ins = $this->db->prepare(
            'INSERT INTO cobranzas_terceros_entregas
                (tercero, semana_descuento, fecha_entrega, monto_usd, monto_bs, tasa_bcv, metodo_pago, referencia, observacion, registrado_por, soporte_super_admin_id)
             VALUES
                (:tercero, :semana, :fecha, :usd, :bs, :tasa, :metodo, :referencia, :observacion, :usuario, :soporte)'
        );
        $ins->execute([
            'tercero'     => $tercero,
            'semana'      => $semana,
            'fecha'       => $fecha,
            'usd'         => $usd,
            'bs'          => $bs,
            'tasa'        => $tasa,
            'metodo'      => $metodo,
            'referencia'  => $referencia !== '' ? $referencia : null,
            'observacion' => $observacion !== '' ? $observacion : null,
            'usuario'     => $userId,
            'soporte'     => $soporteId,
        ]);
        $id = (int) $this->db->lastInsertId();
        $upd = $this->db->prepare(
            "UPDATE cobranzas_terceros SET entrega_id = :entrega
             WHERE acreedor = :tercero AND semana_descuento = :semana AND estado = 'descontado' AND entrega_id IS NULL"
        );
        $upd->execute(['entrega' => $id, 'tercero' => $tercero, 'semana' => $semana]);
        return ['id' => $id, 'monto_usd' => $usd, 'monto_bs' => $bs, 'filas' => count($rows)];
    }

    public function anularEntrega(int $id, int $userId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM cobranzas_terceros_entregas WHERE id = :id FOR UPDATE');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        if ($row === false) {
            throw new ValidationException(['id' => 'Esa entrega no existe.']);
        }
        if ($row['estado'] !== 'activa') {
            throw new ValidationException(['id' => 'Esa entrega ya está anulada.']);
        }
        $this->db->prepare(
            "UPDATE cobranzas_terceros_entregas SET estado = 'anulada', anulado_en = NOW() WHERE id = :id"
        )->execute(['id' => $id]);
        $this->db->prepare(
            'UPDATE cobranzas_terceros SET entrega_id = NULL, actualizado_por = :usuario WHERE entrega_id = :id'
        )->execute(['id' => $id, 'usuario' => $userId]);
        return $row;
    }

    /** @param array{estado?:?string, semana?:?string, tercero?:?string, entrega?:?string, q?:?string} $f
     * @return array{0:string, 1:array<string, string>}
     */
    private function filtros(array $f): array
    {
        $where = [];
        $params = [];
        if (($f['estado'] ?? null) !== null && $f['estado'] !== '') {
            $where[] = 'c.estado = :estado';
            $params['estado'] = (string) $f['estado'];
        }
        if (($f['semana'] ?? null) !== null && $f['semana'] !== '') {
            $where[] = 'c.semana_descuento = :semana';
            $params['semana'] = (string) $f['semana'];
        }
        if (($f['tercero'] ?? null) !== null && $f['tercero'] !== '') {
            $where[] = 'c.acreedor = :tercero';
            $params['tercero'] = (string) $f['tercero'];
        }
        $entrega = (string) ($f['entrega'] ?? '');
        if ($entrega === 'por_entregar') {
            $where[] = "c.estado = 'descontado' AND c.entrega_id IS NULL";
        } elseif ($entrega === 'entregado') {
            $where[] = "en.estado = 'activa'";
        }
        $q = trim((string) ($f['q'] ?? ''));
        if ($q !== '') {
            $where[] = "(CONCAT(e.nombres, ' ', e.apellidos) LIKE :q OR e.cedula LIKE :q)";
            $params['q'] = '%' . $q . '%';
        }
        return [$where === [] ? '' : ' WHERE ' . implode(' AND ', $where), $params];
    }

    /**
     * @return list<array{empleado:string, cedula:string, original:string, descontado:string, pendiente:string}>
     */
    public function reportePorEmpleado(): array
    {
        return $this->db->query(
            "SELECT CONCAT(e.nombres, ' ', e.apellidos) AS empleado, e.cedula,
                    COALESCE(SUM(c.monto_usd), 0) AS original,
                    COALESCE(SUM(CASE WHEN c.estado = 'descontado' THEN c.monto_usd ELSE 0 END), 0) AS descontado,
                    COALESCE(SUM(CASE WHEN c.estado = 'pendiente' THEN c.monto_usd ELSE 0 END), 0) AS pendiente
             FROM cobranzas_terceros c
             JOIN empleados e ON e.id = c.empleado_id
             WHERE c.estado <> 'anulado'
             GROUP BY e.id, e.nombres, e.apellidos, e.cedula
             ORDER BY e.apellidos, e.nombres"
        )->fetchAll();
    }

    /**
     * Convierte a USD con la tasa recibida cuando la moneda es VES.
     * @return array{monto_usd:string, monto_origen:string, moneda_origen:string, tasa_bs_por_usd:?string}
     */
    public static function normalizarMonto(string $monto, string $moneda, ?string $tasa): array
    {
        if ($moneda === 'USD') {
            return ['monto_usd' => $monto, 'monto_origen' => $monto, 'moneda_origen' => 'USD', 'tasa_bs_por_usd' => null];
        }
        if ($tasa === null || (float) $tasa <= 0) {
            throw new ValidationException(['monto' => 'No hay tasa BCV registrada para convertir bolívares. Actualízala en Finanzas.']);
        }
        $usd = number_format(round((float) $monto / (float) $tasa, 2), 2, '.', '');
        if (Caja::aCentavos($usd) <= 0) {
            throw new ValidationException(['monto' => 'El monto en bolívares equivale a menos de $0,01.']);
        }
        return ['monto_usd' => $usd, 'monto_origen' => $monto, 'moneda_origen' => 'VES', 'tasa_bs_por_usd' => $tasa];
    }

    /**
     * $semanaDescuento != null registra la cobranza ya descontada en ese ciclo de nómina.
     * @param array{empleado_id:int, acreedor:string, concepto:string, monto_usd:string, monto_origen:string, moneda_origen:string, tasa_bs_por_usd:?string, fecha:string} $d
     */
    public function create(array $d, int $userId, ?string $semanaDescuento = null): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO cobranzas_terceros
                 (empleado_id, acreedor, concepto, monto_usd, moneda_origen, monto_origen, tasa_bs_por_usd, fecha,
                  estado, semana_descuento, descontado_en, registrado_por)
             VALUES
                 (:empleado_id, :acreedor, :concepto, :monto_usd, :moneda_origen, :monto_origen, :tasa_bs_por_usd, :fecha,
                  :estado, :semana, :descontado_en, :usuario)'
        );
        $stmt->execute($d + [
            'estado'        => $semanaDescuento !== null ? 'descontado' : 'pendiente',
            'semana'        => $semanaDescuento,
            'descontado_en' => $semanaDescuento !== null ? date('Y-m-d H:i:s') : null,
            'usuario'       => $userId,
        ]);
        return (int) $this->db->lastInsertId();
    }

    /** @return array<string, mixed>|null */
    public function findBloqueada(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM cobranzas_terceros WHERE id = :id FOR UPDATE');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** $semana solo aplica a 'descontado': es el inicio del ciclo de nómina donde se retiene. */
    public function cambiarEstado(int $id, string $estado, ?string $semana, int $userId): void
    {
        $descontado = $estado === 'descontado';
        $stmt = $this->db->prepare(
            'UPDATE cobranzas_terceros
             SET estado = :estado, semana_descuento = :semana, descontado_en = :descontado_en, actualizado_por = :usuario
             WHERE id = :id'
        );
        $stmt->execute([
            'estado'        => $estado,
            'semana'        => $descontado ? $semana : null,
            'descontado_en' => $descontado ? date('Y-m-d H:i:s') : null,
            'usuario'       => $userId,
            'id'            => $id,
        ]);
    }
}
