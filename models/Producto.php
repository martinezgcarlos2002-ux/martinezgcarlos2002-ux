<?php
declare(strict_types=1);

final class Producto
{
    public const UNIDADES = ['kg', 'unidad', 'litro'];
    public const UOM = [
        'KG'  => 'Kilogramos (KG)',
        'LTS' => 'Litros (LTS)',
        'UND' => 'Unidades (UND)',
    ];
    public const UOM_A_UNIDAD = ['KG' => 'kg', 'LTS' => 'litro', 'UND' => 'unidad'];
    public const UNIDAD_A_UOM = ['kg' => 'KG', 'litro' => 'LTS', 'unidad' => 'UND'];
    public const UNIDADES_SECUNDARIAS = ['Tobos' => 'Tobos', 'Piezas' => 'Piezas', 'Potes' => 'Potes'];
    /** Tara plástica por empaque (kg). Tobos fija 1 kg; Potes 0.3/0.4/0.6; Piezas sin tara. */
    public const TARA_FIJA = ['Tobos' => '1.000', 'Piezas' => '0.000'];
    public const TARA_VARIABLE = ['Potes' => ['0.300', '0.400', '0.600']];

    public static function uom(string $codigo): string
    {
        $c = strtoupper($codigo);
        return isset(self::UOM[$c]) ? $c : 'KG';
    }

    public static function unidadSecundaria(?string $valor): ?string
    {
        $v = trim((string) $valor);
        return isset(self::UNIDADES_SECUNDARIAS[$v]) ? $v : null;
    }

    /** @return 'fija'|'variable'|'ninguna' */
    public static function taraModo(?string $unidadSecundaria): string
    {
        $sec = self::unidadSecundaria($unidadSecundaria);
        if ($sec === 'Potes') {
            return 'variable';
        }
        if ($sec === 'Tobos') {
            return 'fija';
        }
        return 'ninguna';
    }

    /** @return list<string> */
    public static function taraOpciones(?string $unidadSecundaria): array
    {
        $sec = self::unidadSecundaria($unidadSecundaria);
        if ($sec !== null && isset(self::TARA_VARIABLE[$sec])) {
            return self::TARA_VARIABLE[$sec];
        }
        if ($sec !== null && isset(self::TARA_FIJA[$sec])) {
            return [self::TARA_FIJA[$sec]];
        }
        return ['0.000'];
    }

    public static function taraUnitaria(?string $unidadSecundaria, mixed $elegida = null): string
    {
        $ops = self::taraOpciones($unidadSecundaria);
        if ($elegida === null || $elegida === '') {
            return $ops[0];
        }
        $miles = is_string($elegida) || is_int($elegida) || is_float($elegida)
            ? self::aMilesimas(is_string($elegida) ? $elegida : number_format((float) $elegida, 3, '.', ''))
            : -1;
        foreach ($ops as $op) {
            if (self::aMilesimas($op) === $miles) {
                return $op;
            }
        }
        return $ops[0];
    }

    /**
     * Tobos de Guayanés: 3 piezas por tobo completo. Las sueltas (1 o 2) viajan en un tobo vacío.
     * @return array{piezas:int, tobos_fisicos:int, cantidad:string, empaques:int, peso_bruto:string, tara_unitaria:string, tara_total:string}|null
     */
    public static function calculoTobos(int $completos, int $sueltas, string $bruto): ?array
    {
        if ($completos < 0 || $sueltas < 0 || $sueltas > 2) {
            return null;
        }
        $piezas = $completos * 3 + $sueltas;
        if ($piezas < 1) {
            return null;
        }
        $fisicos = $completos + ($sueltas > 0 ? 1 : 0);
        $taraU = self::TARA_FIJA['Tobos'];
        $neto = self::pesoNeto($bruto, $fisicos, $taraU);
        if ($neto === null) {
            return null;
        }
        return [
            'piezas'         => $piezas,
            'tobos_fisicos'  => $fisicos,
            'cantidad'       => $neto,
            'empaques'       => $piezas,
            'peso_bruto'     => $bruto,
            'tara_unitaria'  => $taraU,
            'tara_total'     => self::taraTotal($fisicos, $taraU),
        ];
    }

    /** Venta por kilo. Cero tobos en la balanza cobra el bruto (pieza suelta, sin tara). */
    public static function netoVentaTobos(int $empaques, string $bruto): ?array
    {
        if ($empaques < 0) {
            return null;
        }
        $taraU = $empaques >= 1 ? self::TARA_FIJA['Tobos'] : '0.000';
        $neto = self::pesoNeto($bruto, $empaques, $taraU);
        if ($neto === null) {
            return null;
        }
        return [
            'cantidad'      => $neto,
            'tara_unitaria' => $taraU,
            'tara_total'    => self::taraTotal($empaques, $taraU),
        ];
    }

    /** 32 pzas (10 tobos + 2). Con resto 0: 30 pzas (10 tobos). */
    public static function textoPiezasTobos(int $piezas): string
    {
        if ($piezas <= 0) {
            return '0 pzas';
        }
        $completos = intdiv($piezas, 3);
        $sueltas = $piezas % 3;
        if ($sueltas > 0) {
            return $piezas . ' pzas (' . $completos . ' tobos + ' . $sueltas . ')';
        }
        return $piezas . ' pzas (' . $completos . ' tobos)';
    }

    public static function taraTotal(int $empaques, string $taraUnitaria): string
    {
        return self::desdeMilesimas(max(0, $empaques) * self::aMilesimas($taraUnitaria));
    }

    /** Peso neto facturable. Null si el bruto no cubre la tara. */
    public static function pesoNeto(string $bruto, int $empaques, string $taraUnitaria): ?string
    {
        $neto = self::aMilesimas($bruto) - max(0, $empaques) * self::aMilesimas($taraUnitaria);
        return $neto > 0 ? self::desdeMilesimas($neto) : null;
    }

    /** Texto de inventario: solo queso neto, p. ej. «102,5 KG». */
    public static function formatoStock(array $p): string
    {
        $uom = self::uom((string) ($p['unidad_medida'] ?? ($p['unidad'] ?? 'KG')));
        $qty = (string) ($p['stock'] ?? '0');
        $milesimas = self::aMilesimas($qty);
        $abs = abs($milesimas);
        $entero = intdiv($abs, 1000);
        $frac = $abs % 1000;
        $num = ($milesimas < 0 ? '-' : '') . ($frac === 0
            ? (string) $entero
            : rtrim(rtrim(sprintf('%d.%03d', $entero, $frac), '0'), '.'));
        $num = str_replace('.', ',', $num);
        return $num . ' ' . $uom;
    }

    public function __construct(private PDO $db)
    {
    }

    public function listar(string $q): array
    {
        $sql = 'SELECT id, codigo, nombre, unidad, unidad_medida, unidad_secundaria, precio_usd, stock, stock_secundario, umbral_alerta, activo
                FROM productos
                WHERE activo = 1';
        $params = [];

        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $sql .= ' AND (nombre LIKE :q1 OR codigo LIKE :q2)';
            $params = ['q1' => $like, 'q2' => $like];
        }

        $stmt = $this->db->prepare($sql . ' ORDER BY nombre');
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** @return list<array{id:int, nombre:string, unidad:string, precio_usd:string, stock:string}> */
    public function disponiblesParaVenta(): array
    {
        return $this->db
            ->query('SELECT id, nombre, unidad, unidad_medida, unidad_secundaria, precio_usd, stock, stock_secundario FROM productos WHERE activo = 1 AND stock > 0 ORDER BY nombre')
            ->fetchAll();
    }

    public function create(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO productos (codigo, nombre, unidad, unidad_medida, unidad_secundaria, precio_usd, umbral_alerta)
             VALUES (:codigo, :nombre, :unidad, :unidad_medida, :unidad_secundaria, :precio_usd, :umbral_alerta)'
        );
        $stmt->execute([
            'codigo'             => $data['codigo'],
            'nombre'             => $data['nombre'],
            'unidad'             => $data['unidad'],
            'unidad_medida'      => $data['unidad_medida'] ?? (self::UNIDAD_A_UOM[$data['unidad']] ?? 'KG'),
            'unidad_secundaria'  => self::unidadSecundaria($data['unidad_secundaria'] ?? null),
            'precio_usd'         => $data['precio_usd'],
            'umbral_alerta'      => $data['umbral_alerta'],
        ]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * Bloquea (FOR UPDATE) productos activos en orden de id: ventas, producción y ajustes
     * toman los candados en el mismo orden y así no se provocan deadlocks.
     * @param list<int> $ids
     * @return array<int, array{id:int, nombre:string, precio_usd:string, stock:string, unidad_secundaria:?string, stock_secundario:int|string}>
     */
    public function bloquearActivos(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        sort($ids);

        $marcas = [];
        $params = [];
        foreach (array_values($ids) as $i => $id) {
            $marcas[] = ':id' . $i;
            $params['id' . $i] = $id;
        }

        $stmt = $this->db->prepare(
            'SELECT id, nombre, precio_usd, stock, unidad_secundaria, stock_secundario
             FROM productos
             WHERE activo = 1 AND id IN (' . implode(', ', $marcas) . ')
             ORDER BY id
             FOR UPDATE'
        );
        $stmt->execute($params);

        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(int) $row['id']] = $row;
        }
        return $out;
    }

    /** Incluye productos archivados: eliminar necesita verlos. */
    public function bloquear(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT id, codigo, nombre, unidad, unidad_secundaria, precio_usd, stock, stock_secundario, activo FROM productos WHERE id = :id FOR UPDATE');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** Sin guarda en el WHERE a propósito: ck_productos_stock (stock >= 0) es la última barrera en la BD. */
    public function descontarStock(int $productoId, string $cantidad): void
    {
        $this->sumarStockGlobal($productoId, '-' . $cantidad);
    }

    /** Delta con signo sobre productos.stock. */
    public function sumarStockGlobal(int $productoId, string $delta): void
    {
        $stmt = $this->db->prepare('UPDATE productos SET stock = stock + :delta WHERE id = :id AND activo = 1');
        $stmt->execute(['delta' => $delta, 'id' => $productoId]);
        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException(sprintf('No se pudo ajustar el stock global del producto #%d.', $productoId));
        }
    }

    public function sumarStockSecundario(int $productoId, int $delta): void
    {
        if ($delta === 0) {
            return;
        }
        $stmt = $this->db->prepare('UPDATE productos SET stock_secundario = stock_secundario + :delta WHERE id = :id AND activo = 1');
        $stmt->execute(['delta' => $delta, 'id' => $productoId]);
        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException(sprintf('No se pudo ajustar el stock de empaques del producto #%d.', $productoId));
        }
    }

    /** Kardex: toma stock_final del producto ya descontado, en la misma transacción. */
    public function registrarKardexVenta(int $productoId, string $cantidad, int $ventaId, int $usuarioId): void
    {
        $this->registrarKardex([
            'producto_id' => $productoId,
            'tipo'        => 'venta',
            'cantidad'    => '-' . $cantidad,
            'venta_id'    => $ventaId,
            'usuario_id'  => $usuarioId,
        ]);
    }

    /**
     * @param array{producto_id:int, tipo:string, cantidad:string, usuario_id:int, almacen_id?:?int,
     *              venta_id?:?int, produccion_diaria_id?:?int, motivo?:?string} $mov
     */
    public function registrarKardex(array $mov): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO inventario_movimientos
                 (producto_id, almacen_id, tipo, cantidad, stock_final, venta_id, produccion_diaria_id, motivo, usuario_id)
             SELECT id, :almacen_id, :tipo, :cantidad, stock, :venta_id, :produccion_diaria_id, :motivo, :usuario_id
             FROM productos WHERE id = :id'
        );
        $stmt->execute([
            'almacen_id'           => $mov['almacen_id'] ?? null,
            'tipo'                 => $mov['tipo'],
            'cantidad'             => $mov['cantidad'],
            'venta_id'             => $mov['venta_id'] ?? null,
            'produccion_diaria_id' => $mov['produccion_diaria_id'] ?? null,
            'motivo'               => $mov['motivo'] ?? null,
            'usuario_id'           => $mov['usuario_id'],
            'id'                   => $mov['producto_id'],
        ]);
        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException(sprintf('No se pudo registrar el kardex del producto #%d.', $mov['producto_id']));
        }
        return (int) $this->db->lastInsertId();
    }

    /** Con historial el producto se archiva: las FK RESTRICT protegen ventas, kardex y producción. */
    public function tieneHistorial(int $id): bool
    {
        $stmt = $this->db->prepare(
            'SELECT EXISTS (SELECT 1 FROM venta_items WHERE producto_id = :a)
                 OR EXISTS (SELECT 1 FROM inventario_movimientos WHERE producto_id = :b)
                 OR EXISTS (SELECT 1 FROM producciones WHERE producto_id = :c)
                 OR EXISTS (SELECT 1 FROM produccion_diaria WHERE producto_id = :d)
                 OR EXISTS (SELECT 1 FROM lotes WHERE producto_id = :e)'
        );
        $stmt->execute(['a' => $id, 'b' => $id, 'c' => $id, 'd' => $id, 'e' => $id]);
        return (bool) $stmt->fetchColumn();
    }

    public function archivar(int $id): void
    {
        $stmt = $this->db->prepare('UPDATE productos SET activo = 0 WHERE id = :id AND activo = 1');
        $stmt->execute(['id' => $id]);
        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException(sprintf('No se pudo archivar el producto #%d.', $id));
        }
    }

    public function eliminar(int $id): void
    {
        $this->db->prepare('DELETE FROM inventario_almacenes WHERE producto_id = :id')->execute(['id' => $id]);
        $this->db->prepare('DELETE FROM formulas_produccion WHERE producto_id = :id')->execute(['id' => $id]);
        $stmt = $this->db->prepare('DELETE FROM productos WHERE id = :id');
        $stmt->execute(['id' => $id]);
        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException(sprintf('No se pudo eliminar el producto #%d.', $id));
        }
    }

    /** MySQL 8 lanza 3819 y MariaDB 4025 cuando se viola un CHECK. */
    public static function violaCheck(PDOException $e, string ...$constraints): bool
    {
        if (!in_array($e->errorInfo[1] ?? null, [3819, 4025], true)) {
            return false;
        }
        $mensaje = (string) ($e->errorInfo[2] ?? '');
        foreach ($constraints as $nombre) {
            if (str_contains($mensaje, $nombre)) {
                return true;
            }
        }
        return false;
    }

    public static function violaStockNoNegativo(PDOException $e): bool
    {
        return self::violaCheck($e, 'ck_productos_stock', 'ck_inv_alm_stock');
    }

    /** Cantidades DECIMAL(12,3) como enteros de milésimas: comparar y sumar stock sin pasar por float. */
    public static function aMilesimas(string $decimal): int
    {
        $negativo = str_starts_with($decimal, '-');
        [$entero, $fraccion] = explode('.', ltrim($decimal, '-') . '.');
        $valor = (int) $entero * 1000 + (int) str_pad(substr($fraccion, 0, 3), 3, '0');
        return $negativo ? -$valor : $valor;
    }

    public static function desdeMilesimas(int $milesimas): string
    {
        $abs = abs($milesimas);
        return ($milesimas < 0 ? '-' : '') . sprintf('%d.%03d', intdiv($abs, 1000), $abs % 1000);
    }
}
