<?php
declare(strict_types=1);

final class Productor
{
    public const TIPOS_LECHE = [
        'vaca'   => 'Vaca',
        'bufala' => 'Búfala',
        'cabra'  => 'Cabra',
        'oveja'  => 'Oveja',
        'otro'   => 'Otro',
    ];

    private const CAMPOS = [
        'nombre', 'documento', 'telefono', 'correo', 'direccion', 'precio_litro_usd', 'credito_dias',
        'dia_cierre', 'grupo_cierre', 'tolerancia_pago', 'titular_id', 'nombre_finca', 'tipo_leche', 'tipo_leche_otro',
    ];

    /** Días de gracia tras el fin del ciclo: el pago está atrasado cuando los días transcurridos los superan. */
    public const TOLERANCIAS = ['bajo' => 2, 'medio' => 5, 'alto' => 10];
    public const TOLERANCIA_DEFAULT = 'medio';

    /**
     * Suministrado y pagado se derivan de las tablas transaccionales: nunca se guardan totales duplicados.
     * pagado_usd suma una sola vez descuentos (mercancía, vale) y liquidación
     * (efectivo, pago móvil, transferencia, pm_trans histórico). El saldo de la cuenta es suministrado − pagado.
     */
    private const SQL_ABONOS = "a.tipo IN ('mercancia','vale','efectivo','pago_movil','transferencia','pm_trans')";
    private const SQL_TOTALES = '
        COALESCE((SELECT SUM(e.subtotal_usd) FROM productores_entregas e WHERE e.productor_id = p.id), 0) AS suministrado_usd,
        COALESCE((SELECT SUM(a.monto_usd) FROM productores_abonos a
                  WHERE a.productor_id = p.id AND a.anulado_en IS NULL AND ' . self::SQL_ABONOS . '), 0) AS pagado_usd';

    public function __construct(private PDO $db)
    {
    }

    /** Lista blanca de ordenamientos: la clave viene de GET, el valor es SQL fijo. */
    public const ORDENES = [
        'nombre' => 't.nombre ASC, t.id ASC',
        'id'     => 't.id ASC',
    ];

    /**
     * @param 'activos'|'inactivos'|'todos' $estado
     * @param key-of<self::ORDENES> $orden
     * @param int|null $diaCierre  1 = lunes … 7 = domingo; null = todos
     * @param int|null $id         si viene, ignora el texto y deja solo ese productor
     */
    public function listar(string $q, string $estado, string $orden = 'nombre', ?int $diaCierre = null, ?int $id = null): array
    {
        $where = [];
        $params = [];

        if ($id !== null) {
            $where[] = 'p.id = :id';
            $params['id'] = $id;
        } elseif ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $where[] = '(p.nombre LIKE :q1 OR p.documento LIKE :q2)';
            $params['q1'] = $like;
            $params['q2'] = $like;
        }
        if ($estado === 'activos') {
            $where[] = 'p.activo = 1';
        } elseif ($estado === 'inactivos') {
            $where[] = 'p.activo = 0';
        }
        if ($diaCierre !== null) {
            $where[] = 'p.dia_cierre = :dia_cierre';
            $params['dia_cierre'] = CierreSemanal::diaCierreValido($diaCierre);
        }

        $sql = 'SELECT t.*, t.suministrado_usd - t.pagado_usd AS saldo_usd,
                       CASE
                           WHEN t.saldo_desde_cierre IS NULL OR t.saldo_desde_cierre > t.ultima_entrega THEN t.primera_entrega
                           ELSE t.saldo_desde_cierre
                       END AS saldo_desde,
                       t.ultima_entrega AS saldo_hasta
                FROM (
                    SELECT p.id, p.nombre, p.documento, p.telefono, p.correo, p.direccion,
                           p.precio_litro_usd, p.credito_dias, p.dia_cierre, p.grupo_cierre, p.tolerancia_pago, p.activo,
                           p.titular_id, p.nombre_finca, p.tipo_leche, p.tipo_leche_otro,
                           (SELECT COUNT(*) FROM productores h WHERE h.titular_id = p.titular_id) AS cuentas_titular,
                           (SELECT MIN(e.fecha) FROM productores_entregas e WHERE e.productor_id = p.id) AS primera_entrega,
                           (SELECT MAX(e.fecha) FROM productores_entregas e WHERE e.productor_id = p.id) AS ultima_entrega,
                           (SELECT DATE_ADD(c.semana_fin, INTERVAL 1 DAY)
                            FROM productores_cierres c
                            WHERE c.productor_id = p.id AND c.estado <> \'anulada\' AND c.saldo_usd <= c.pagado_usd
                            ORDER BY c.semana_inicio DESC
                            LIMIT 1) AS saldo_desde_cierre,
                           ' . self::SQL_TOTALES . '
                    FROM productores p'
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . ') t ORDER BY ' . (self::ORDENES[$orden] ?? self::ORDENES['nombre']);

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Indicadores históricos. El precio promedio es ponderado por litros (inversión / litros).
     * @return array{productores_activos:int, productores_total:int, litros:string, precio_promedio:?string, suministrado_usd:string, pagado_usd:string, saldo_usd:string, saldo_desde:?string, saldo_hasta:?string}
     */
    public function kpis(): array
    {
        $row = $this->db->query(
            'SELECT (SELECT COUNT(*) FROM productores WHERE activo = 1) AS productores_activos,
                    (SELECT COUNT(*) FROM productores) AS productores_total,
                    e.litros, e.suministrado_usd,
                    ROUND(e.suministrado_usd / NULLIF(e.litros, 0), 4) AS precio_promedio,
                    (SELECT COALESCE(SUM(monto_usd), 0) FROM productores_abonos a
                     WHERE a.anulado_en IS NULL AND ' . self::SQL_ABONOS . ') AS pagado_usd
             FROM (SELECT COALESCE(SUM(litros), 0) AS litros, COALESCE(SUM(subtotal_usd), 0) AS suministrado_usd
                   FROM productores_entregas) e'
        )->fetch();
        $periodo = $this->periodoSaldoPendiente();

        return [
            'productores_activos' => (int) $row['productores_activos'],
            'productores_total'   => (int) $row['productores_total'],
            'litros'              => (string) $row['litros'],
            'precio_promedio'     => $row['precio_promedio'] === null ? null : (string) $row['precio_promedio'],
            'suministrado_usd'    => (string) $row['suministrado_usd'],
            'pagado_usd'          => (string) $row['pagado_usd'],
            'saldo_usd'           => Caja::desdeCentavos(Caja::aCentavos($row['suministrado_usd']) - Caja::aCentavos($row['pagado_usd'])),
            'saldo_desde'         => $periodo['desde'],
            'saldo_hasta'         => $periodo['hasta'],
        ];
    }

    /**
     * Rango de fechas que todavía no está saldado: desde el día siguiente al último
     * ciclo pagado por completo (o la primera entrega, si nunca se saldó) hasta la última entrega.
     * Solo entran productores con saldo a favor de la empresa.
     * @return array{desde:?string, hasta:?string}
     */
    public function periodoSaldoPendiente(): array
    {
        $row = $this->db->query(
            'SELECT MIN(CASE
                        WHEN pagado.siguiente IS NULL OR pagado.siguiente > e.ultima THEN e.primera
                        ELSE pagado.siguiente
                    END) AS desde,
                    MAX(e.ultima) AS hasta
             FROM (
                 SELECT productor_id, MIN(fecha) AS primera, MAX(fecha) AS ultima, SUM(subtotal_usd) AS suministrado
                 FROM productores_entregas
                 GROUP BY productor_id
             ) e
             LEFT JOIN (
                 SELECT c.productor_id, DATE_ADD(c.semana_fin, INTERVAL 1 DAY) AS siguiente
                 FROM productores_cierres c
                 JOIN (
                     SELECT productor_id, MAX(semana_inicio) AS semana_inicio
                     FROM productores_cierres
                     WHERE estado <> \'anulada\' AND saldo_usd <= pagado_usd
                     GROUP BY productor_id
                 ) u ON u.productor_id = c.productor_id AND u.semana_inicio = c.semana_inicio
             ) pagado ON pagado.productor_id = e.productor_id
             WHERE e.suministrado > (
                 SELECT COALESCE(SUM(a.monto_usd), 0) FROM productores_abonos a
                 WHERE a.productor_id = e.productor_id AND a.anulado_en IS NULL AND ' . self::SQL_ABONOS . '
             )'
        )->fetch();

        return [
            'desde' => $row['desde'] !== null && $row['desde'] !== false ? (string) $row['desde'] : null,
            'hasta' => $row['hasta'] !== null && $row['hasta'] !== false ? (string) $row['hasta'] : null,
        ];
    }

    /** @return array{litros:string, suministrado_usd:string, pagado_usd:string, saldo_usd:string} */
    public function cuenta(int $id): array
    {
        $stmt = $this->db->prepare(
            'SELECT COALESCE((SELECT SUM(e.litros) FROM productores_entregas e WHERE e.productor_id = p.id), 0) AS litros,
                    ' . self::SQL_TOTALES . '
             FROM productores p WHERE p.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return [
            'litros'           => (string) $row['litros'],
            'suministrado_usd' => (string) $row['suministrado_usd'],
            'pagado_usd'       => (string) $row['pagado_usd'],
            'saldo_usd'        => Caja::desdeCentavos(Caja::aCentavos($row['suministrado_usd']) - Caja::aCentavos($row['pagado_usd'])),
        ];
    }

    public function find(int $id, bool $forUpdate = false): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM productores WHERE id = :id' . ($forUpdate ? ' FOR UPDATE' : ''));
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** @return list<array{id:int, nombre:string}> */
    public function catalogoNombres(): array
    {
        return $this->db
            ->query('SELECT id, nombre FROM productores ORDER BY nombre ASC, id ASC')
            ->fetchAll();
    }

    /** @return list<string> etiquetas distintas de grupo_cierre */
    public function gruposCierre(): array
    {
        $rows = $this->db->query(
            "SELECT DISTINCT grupo_cierre FROM productores
             WHERE grupo_cierre IS NOT NULL AND TRIM(grupo_cierre) <> ''
             ORDER BY grupo_cierre"
        )->fetchAll(PDO::FETCH_COLUMN);
        return array_map('strval', $rows);
    }

    /** @return list<array{id:int, nombre:string, documento:?string, precio_litro_usd:string, dia_cierre:int}> */
    public function activos(): array
    {
        return $this->db
            ->query('SELECT p.id, p.nombre, p.documento, p.precio_litro_usd, p.dia_cierre, p.titular_id, p.nombre_finca, p.tipo_leche, p.tipo_leche_otro,
                            (SELECT COUNT(*) FROM productores h WHERE h.titular_id = p.titular_id) AS cuentas_titular
                     FROM productores p WHERE p.activo = 1 ORDER BY p.nombre ASC, p.id ASC')
            ->fetchAll();
    }

    /**
     * Precio vigente y día de cierre bloqueando la fila, para congelar el precio en la entrega
     * y ubicar su ciclo dentro de la misma transacción.
     * @return array{precio_litro_usd:string, dia_cierre:int}|null
     */
    public function paraEntrega(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT precio_litro_usd, dia_cierre FROM productores WHERE id = :id AND activo = 1 FOR UPDATE');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : [
            'precio_litro_usd' => (string) $row['precio_litro_usd'],
            'dia_cierre'       => CierreSemanal::diaCierreValido($row['dia_cierre']),
        ];
    }

    public function create(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO productores (titular_id, nombre, nombre_finca, tipo_leche, tipo_leche_otro, documento, telefono, correo, direccion, precio_litro_usd, credito_dias, dia_cierre, grupo_cierre, tolerancia_pago)
             VALUES (:titular_id, :nombre, :nombre_finca, :tipo_leche, :tipo_leche_otro, :documento, :telefono, :correo, :direccion, :precio_litro_usd, :credito_dias, :dia_cierre, :grupo_cierre, :tolerancia_pago)'
        );
        $stmt->execute(array_intersect_key($data, array_flip(self::CAMPOS)));
        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, array $data): void
    {
        $stmt = $this->db->prepare(
            'UPDATE productores
             SET titular_id = :titular_id, nombre = :nombre, nombre_finca = :nombre_finca, tipo_leche = :tipo_leche, tipo_leche_otro = :tipo_leche_otro,
                 documento = :documento, telefono = :telefono, correo = :correo,
                 direccion = :direccion, precio_litro_usd = :precio_litro_usd, credito_dias = :credito_dias,
                 dia_cierre = :dia_cierre, grupo_cierre = :grupo_cierre, tolerancia_pago = :tolerancia_pago, activo = :activo
             WHERE id = :id'
        );
        $stmt->execute(array_intersect_key($data, array_flip([...self::CAMPOS, 'activo'])) + ['id' => $id]);
    }

    public function registrarPrecio(int $productorId, ?string $anterior, string $nuevo, string $motivo, int $usuarioId): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO productores_precios (productor_id, precio_anterior_usd, precio_nuevo_usd, motivo, usuario_id)
             VALUES (:productor_id, :anterior, :nuevo, :motivo, :usuario_id)'
        );
        $stmt->execute([
            'productor_id' => $productorId,
            'anterior'     => $anterior,
            'nuevo'        => $nuevo,
            'motivo'       => $motivo,
            'usuario_id'   => $usuarioId,
        ]);
    }

    /** Entregas, pagos (incluso anulados) o cierres: cualquiera obliga a conservar el registro. */
    public function tieneHistorial(int $id): bool
    {
        $stmt = $this->db->prepare(
            'SELECT EXISTS(SELECT 1 FROM productores_entregas WHERE productor_id = :id1)
                 OR EXISTS(SELECT 1 FROM productores_abonos   WHERE productor_id = :id2)
                 OR EXISTS(SELECT 1 FROM productores_cierres  WHERE productor_id = :id3)'
        );
        $stmt->execute(['id1' => $id, 'id2' => $id, 'id3' => $id]);
        return (bool) $stmt->fetchColumn();
    }

    public function archivar(int $id): void
    {
        $this->db->prepare('UPDATE productores SET activo = 0 WHERE id = :id')->execute(['id' => $id]);
    }

    /** Solo para productores sin historial operativo: su bitácora de precios es la del alta. */
    public function eliminarSinHistorial(int $id): void
    {
        $this->db->prepare('DELETE FROM productores_precios WHERE productor_id = :id')->execute(['id' => $id]);
        $this->db->prepare('DELETE FROM productores WHERE id = :id')->execute(['id' => $id]);
    }

    /** @return list<array{texto:string, tono:string}> */
    public static function etiquetaPartes(array $p): array
    {
        $finca = trim((string) ($p['nombre_finca'] ?? ''));
        $tipo = (string) ($p['tipo_leche'] ?? 'vaca');
        $otro = trim((string) ($p['tipo_leche_otro'] ?? ''));
        $cuentas = (int) ($p['cuentas_titular'] ?? 1);
        if ($finca === '' && $tipo === 'vaca' && $cuentas <= 1) {
            return [];
        }
        $partes = [];
        if ($finca !== '') {
            $partes[] = ['texto' => 'Finca ' . $finca, 'tono' => 'finca', 'clase' => 'finca'];
        }
        if ($tipo !== 'vaca' || $cuentas > 1) {
            $texto = $tipo === 'otro' && $otro !== '' ? $otro : (self::TIPOS_LECHE[$tipo] ?? 'Vaca');
            $partes[] = ['texto' => $texto, 'tono' => $tipo === 'vaca' ? 'finca' : 'leche', 'clase' => 'leche'];
        }
        return $partes;
    }

    /** @return array{texto:string, clase:string} */
    public static function etiquetaTipo(array $p): array
    {
        $tipo = (string) ($p['tipo_leche'] ?? 'vaca');
        $otro = trim((string) ($p['tipo_leche_otro'] ?? ''));
        return [
            'texto' => $tipo === 'otro' && $otro !== '' ? $otro : (self::TIPOS_LECHE[$tipo] ?? 'Vaca'),
            'clase' => match ($tipo) {
                'bufala' => 'badge-leche-bufala',
                'cabra', 'oveja' => 'badge-leche-ambar',
                'otro' => 'badge-leche-otro',
                default => 'badge-leche',
            },
        ];
    }

    public static function sufijoTexto(array $p): string
    {
        $textos = array_map(static fn (array $parte): string => $parte['texto'], self::etiquetaPartes($p));
        return implode(' · ', $textos);
    }

    public function titularPorDocumento(?string $documento): ?int
    {
        if ($documento === null || $documento === '') {
            return null;
        }
        $stmt = $this->db->prepare('SELECT id FROM productores_titulares WHERE documento = :documento LIMIT 1');
        $stmt->execute(['documento' => $documento]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    public function crearTitular(string $nombre, ?string $documento, ?string $telefono): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO productores_titulares (nombre, documento, telefono) VALUES (:nombre, :documento, :telefono)'
        );
        $stmt->execute(['nombre' => $nombre, 'documento' => $documento, 'telefono' => $telefono]);
        return (int) $this->db->lastInsertId();
    }

    public function actualizarTitular(int $id, string $nombre, ?string $documento, ?string $telefono): void
    {
        $stmt = $this->db->prepare(
            'UPDATE productores_titulares SET nombre = :nombre, documento = :documento, telefono = :telefono WHERE id = :id'
        );
        $stmt->execute(['nombre' => $nombre, 'documento' => $documento, 'telefono' => $telefono, 'id' => $id]);
    }

    public function cuentasDeTitular(int $titularId): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM productores WHERE titular_id = :id');
        $stmt->execute(['id' => $titularId]);
        return (int) $stmt->fetchColumn();
    }

    /** @return list<array<string, mixed>> */
    public function hermanas(int $id, ?int $titularId): array
    {
        if ($titularId === null || $titularId < 1) {
            return [];
        }
        $stmt = $this->db->prepare(
            'SELECT p.id, p.nombre, p.nombre_finca, p.tipo_leche, p.tipo_leche_otro, p.precio_litro_usd, p.titular_id,
                    (SELECT COUNT(*) FROM productores h WHERE h.titular_id = p.titular_id) AS cuentas_titular,
                    COALESCE((SELECT SUM(e.subtotal_usd) FROM productores_entregas e WHERE e.productor_id = p.id), 0)
                    - COALESCE((SELECT SUM(a.monto_usd) FROM productores_abonos a WHERE a.productor_id = p.id AND a.anulado_en IS NULL), 0) AS saldo_usd
             FROM productores p
             WHERE p.titular_id = :titular AND p.id <> :id
             ORDER BY p.nombre ASC, p.id ASC'
        );
        $stmt->execute(['titular' => $titularId, 'id' => $id]);
        return $stmt->fetchAll();
    }
}
