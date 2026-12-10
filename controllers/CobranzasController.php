<?php
declare(strict_types=1);

/**
 * Deudas de empleados con terceros. No tocan el neto oficial ni la caja: al marcarse "descontado"
 * se retienen del pago en caja de la semana de nómina indicada.
 */
final class CobranzasController
{
    private CobranzaTercero $cobranzas;

    public function __construct()
    {
        $this->cobranzas = new CobranzaTercero(get_db());
    }

    /**
     * Acepta el monto en USD o en Bs (moneda=VES). En Bs: monto_usd = monto_bs / tasa BCV vigente del servidor,
     * redondeado a 2 decimales. Con descontar=1 queda descontada en el ciclo de nómina en curso, que es lo que
     * la resta del pago en caja (Nomina::cobranzasSemana).
     */
    public function store(): void
    {
        $errors = [];
        $empId = parse_int_range($_POST['empleado_id'] ?? null, 1, PHP_INT_MAX);
        $emp = $empId !== null ? (new Empleado(get_db()))->find($empId) : null;
        if ($emp === null || !$emp['activo']) {
            $errors['empleado_id'] = 'Selecciona un empleado activo.';
        }
        $acreedor = preg_replace('/\s+/u', ' ', post_string('acreedor', 100));
        if (mb_strlen($acreedor) < 2 || mb_strlen($acreedor) > 80) {
            $errors['acreedor'] = 'Indica el tercero acreedor (2 a 80 caracteres).';
        }
        $concepto = preg_replace('/\s+/u', ' ', post_string('concepto', 140));
        if (mb_strlen($concepto) < 2 || mb_strlen($concepto) > 120) {
            $errors['concepto'] = 'Indica el concepto (2 a 120 caracteres).';
        }
        $montoUsd = parse_monto($_POST['monto_usd'] ?? null, 2, 100000);
        $moneda = $montoUsd !== null ? 'USD' : ($_POST['moneda'] ?? 'USD');
        $moneda = is_string($moneda) && in_array($moneda, CobranzaTercero::MONEDAS, true) ? $moneda : 'USD';
        $campoMonto = $moneda === 'VES' ? 'monto_bs' : 'monto_usd';
        $monto = $moneda === 'USD' ? $montoUsd : parse_monto($_POST[$campoMonto] ?? null, 2, 1000000000);
        if ($monto === null) {
            $errors[$campoMonto] = 'Monto inválido: mayor que 0, hasta 2 decimales (ej. 3.431,52).';
        }
        $descontar = ($_POST['descontar'] ?? '') === '1';
        $fecha = parse_date($_POST['fecha'] ?? null);
        if ($fecha === null || $fecha > date('Y-m-d')) {
            $errors['fecha'] = 'Fecha inválida o futura.';
        }
        if ($errors) {
            form_fail($_POST + ['_form' => 'cobranza'], $errors, 'empleados', ['tab' => 'cobranzas']);
        }

        [$semana] = Nomina::periodo(date('Y-m-d'));
        $userId = current_user()['id'];
        try {
            [$data, $semanaAplicada] = Database::transaction(function () use ($empId, $acreedor, $concepto, $monto, $moneda, $fecha, $userId, $descontar, $semana): array {
                $tasa = $moneda === 'VES' ? TasaCambio::vigenteEn(get_db(), date('Y-m-d H:i:s')) : null;
                $data = ['empleado_id' => $empId, 'acreedor' => $acreedor, 'concepto' => $concepto, 'fecha' => $fecha]
                    + CobranzaTercero::normalizarMonto($monto, $moneda, $tasa['tasa'] ?? null);
                $abierta = in_array((new Nomina(get_db()))->estadoFila($empId, $semana), [null, 'borrador'], true);
                $semanaAplicada = $descontar && $abierta ? $semana : null;
                $id = $this->cobranzas->create($data, $userId, $semanaAplicada);
                audit_log('empleados', 'crear_cobranza', $data + ['semana_descuento' => $semanaAplicada], 'cobranzas_terceros', $id);
                return [$data, $semanaAplicada];
            });
        } catch (ValidationException $e) {
            form_fail($_POST + ['_form' => 'cobranza'], [$campoMonto => $e->errors['monto'] ?? implode(' ', $e->errors)], 'empleados', ['tab' => 'cobranzas']);
        }

        $detalle = $data['moneda_origen'] === 'VES'
            ? sprintf('Bs %s = $%s (tasa %s)', num($data['monto_origen']), num($data['monto_usd']), num($data['tasa_bs_por_usd']))
            : '$' . num($data['monto_usd']);
        if ($semanaAplicada !== null) {
            flash('success', sprintf('Cobranza registrada: %s. Se descuenta del pago en caja de la semana del %s.', $detalle, date('d/m/Y', strtotime($semanaAplicada))));
        } else {
            flash('success', "Cobranza registrada como pendiente: $detalle.");
            if ($descontar) {
                flash('warning', 'La nómina de esta semana está cerrada para el empleado: la cobranza quedó pendiente. Reabre la nómina para descontarla.');
            }
        }
        redirect('empleados', ['tab' => 'cobranzas']);
    }

    /**
     * pendiente ⇄ descontado; anulado es definitivo. "Descontado" se asigna a la semana de nómina
     * en curso (o a la enviada en semana). No se mueven cobranzas de semanas con nómina cerrada.
     */
    public function estado(): void
    {
        $id = parse_int_range($_POST['id'] ?? null, 1, PHP_INT_MAX);
        $estado = $_POST['estado'] ?? '';
        if ($id === null || !is_string($estado) || !isset(CobranzaTercero::ESTADOS[$estado])) {
            flash('error', 'Solicitud inválida.');
            redirect('empleados', ['tab' => 'cobranzas']);
        }
        if ($estado === 'anulado' && !has_permiso(current_user(), 'empleados', 'anular')) {
            render_forbidden();
            exit;
        }
        [$semana] = Nomina::periodo(parse_date($_POST['semana'] ?? null) ?? date('Y-m-d'));

        $userId = current_user()['id'];
        try {
            Database::transaction(function () use ($id, $estado, $semana, $userId): void {
                $actual = $this->cobranzas->findBloqueada($id);
                if ($actual === null) {
                    throw new ValidationException(['id' => 'La cobranza no existe.']);
                }
                if ($actual['estado'] === 'anulado') {
                    throw new ValidationException(['estado' => 'Una cobranza anulada no cambia de estado.']);
                }
                if ($actual['estado'] === $estado) {
                    return;
                }
                if ($actual['entrega_id'] !== null) {
                    throw new ValidationException(['estado' => 'Esta cobranza ya fue entregada al tercero. Anula esa entrega antes de cambiar su estado.']);
                }
                $nomina = new Nomina(get_db());
                $empId = (int) $actual['empleado_id'];
                $semanaAfectada = $estado === 'descontado' ? $semana : $actual['semana_descuento'];
                if ($semanaAfectada !== null && !in_array($nomina->estadoFila($empId, (string) $semanaAfectada), [null, 'borrador'], true)) {
                    throw new ValidationException(['estado' => sprintf(
                        'La nómina de la semana del %s está cerrada para este empleado. Reábrela para mover la cobranza.',
                        date('d/m/Y', strtotime((string) $semanaAfectada))
                    )]);
                }
                $this->cobranzas->cambiarEstado($id, $estado, $semana, $userId);
                audit_log('empleados', 'estado_cobranza', [
                    'antes'   => $actual['estado'],
                    'despues' => $estado,
                    'semana'  => $estado === 'descontado' ? $semana : null,
                ], 'cobranzas_terceros', $id);
            });
        } catch (ValidationException $e) {
            flash('error', implode(' ', $e->errors));
            redirect('empleados', ['tab' => 'cobranzas']);
        }
        $msg = 'Cobranza marcada como ' . mb_strtolower(CobranzaTercero::ESTADOS[$estado]);
        if ($estado === 'descontado') {
            $msg .= ' en el pago de la semana del ' . date('d/m/Y', strtotime($semana));
        }
        flash('success', $msg . '.');
        redirect('empleados', ['tab' => 'cobranzas']);
    }

    /** Liquida al tercero las cobranzas ya descontadas de una semana. No toca caja ni nómina. */
    public function entregar(): void
    {
        $tercero = preg_replace('/\s+/u', ' ', post_string('tercero', 80));
        $semana = parse_date($_POST['semana'] ?? null);
        $fecha = parse_date($_POST['fecha'] ?? null);
        $metodo = (string) ($_POST['metodo_pago'] ?? '');
        $referencia = trim(post_string('referencia', 60));
        $observacion = trim(post_string('observacion', 255));
        $volver = ['tab' => 'cobranzas', 'semana' => (string) $semana, 'tercero' => $tercero];
        $errors = [];
        if (mb_strlen($tercero) < 2) {
            $errors['tercero'] = 'Indica el tercero.';
        }
        if ($semana === null) {
            $errors['semana'] = 'Semana inválida.';
        }
        if ($fecha === null || $fecha > date('Y-m-d')) {
            $errors['fecha'] = 'Fecha de entrega inválida o futura.';
        }
        if (!isset(CobranzaTercero::METODOS_ENTREGA[$metodo])) {
            $errors['metodo_pago'] = 'Selecciona el método de pago.';
        }
        if (in_array($metodo, ['pago_movil', 'transferencia'], true) && $referencia === '') {
            $errors['referencia'] = 'La referencia es obligatoria para Transferencia y Pago Móvil.';
        }
        if ($errors) {
            flash('error', implode(' ', $errors));
            redirect('empleados', ['tab' => 'cobranzas']);
        }
        $userId = (int) current_user()['id'];
        $soporte = Auth::enSoporte() ? Auth::getAuditUserId() : null;
        try {
            $r = Database::transaction(function () use ($tercero, $semana, $fecha, $metodo, $referencia, $observacion, $userId, $soporte): array {
                $tasaRow = TasaCambio::vigenteEn(get_db(), $fecha . ' 23:59:59');
                $out = $this->cobranzas->entregar($tercero, $semana, $fecha, $metodo, $referencia, $observacion, $userId, $soporte, is_array($tasaRow) ? ($tasaRow['tasa'] ?? null) : null);
                audit_log('empleados', 'entregar_cobranza', [
                    'tercero' => $tercero,
                    'semana'  => $semana,
                    'fecha'   => $fecha,
                    'metodo'  => $metodo,
                    'referencia' => $referencia,
                    'monto_usd' => $out['monto_usd'],
                    'filas'   => $out['filas'],
                    'soporte_super_admin_id' => $soporte,
                ], 'cobranzas_terceros_entregas', $out['id']);
                return $out;
            });
        } catch (ValidationException $e) {
            flash('error', implode(' ', $e->errors));
            redirect('empleados', $volver);
        }
        flash('success', sprintf('Entrega registrada: $%s a %s por la semana del %s (%d cobranzas).', num($r['monto_usd']), $tercero, date('d/m/Y', strtotime($semana)), $r['filas']));
        redirect('empleados', $volver);
    }

    public function anularEntrega(): void
    {
        if (!has_permiso(current_user(), 'empleados', 'anular')) {
            render_forbidden();
            exit;
        }
        $id = parse_int_range($_POST['id'] ?? null, 1, PHP_INT_MAX);
        if ($id === null) {
            flash('error', 'Entrega inválida.');
            redirect('empleados', ['tab' => 'cobranzas']);
        }
        $userId = (int) current_user()['id'];
        $soporte = Auth::enSoporte() ? Auth::getAuditUserId() : null;
        try {
            $row = Database::transaction(function () use ($id, $userId, $soporte): array {
                $row = $this->cobranzas->anularEntrega($id, $userId);
                audit_log('empleados', 'anular_entrega_cobranza', [
                    'tercero' => $row['tercero'],
                    'semana'  => $row['semana_descuento'],
                    'monto_usd' => $row['monto_usd'],
                    'soporte_super_admin_id' => $soporte,
                ], 'cobranzas_terceros_entregas', $id);
                return $row;
            });
        } catch (ValidationException $e) {
            flash('error', implode(' ', $e->errors));
            redirect('empleados', ['tab' => 'cobranzas']);
        }
        flash('success', sprintf('Entrega anulada. Las cobranzas de %s (semana %s) volvieron a Por entregar.', $row['tercero'], date('d/m/Y', strtotime((string) $row['semana_descuento']))));
        redirect('empleados', ['tab' => 'cobranzas', 'semana' => (string) $row['semana_descuento'], 'tercero' => (string) $row['tercero']]);
    }

    public function pdf(): void
    {
        $f = self::filtrosGet();
        $filas = $this->cobranzas->listar($f);
        $totales = $this->cobranzas->totales();
        $entrega = null;
        if ($f['semana'] !== null && $f['tercero'] !== null) {
            foreach ($this->cobranzas->resumenSemanal() as $grupo) {
                if ((string) $grupo['semana_descuento'] === $f['semana'] && (string) $grupo['acreedor'] === $f['tercero']) {
                    $entrega = $grupo;
                    break;
                }
            }
        }
        header('Content-Disposition: inline; filename="rendicion_cobranzas.html"');
        view('rrhh_cobranzas_pdf', [
            'hoy'      => date('Y-m-d'),
            'empresa'  => marca()['nombre_empresa'],
            'filas'    => $filas,
            'totales'  => $totales,
            'filtros'  => $f,
            'entrega'  => $entrega,
            'tasa'     => ($tasaPdf = TasaCambio::vigenteEn(get_db(), date('Y-m-d H:i:s'))) !== null ? ($tasaPdf['tasa'] ?? null) : null,
        ]);
    }

    /** @return array{estado:?string, semana:?string, tercero:?string, entrega:?string, q:string} */
    public static function filtrosGet(): array
    {
        $estado = $_GET['estado'] ?? null;
        $entrega = $_GET['entrega'] ?? null;
        return [
            'estado'  => is_string($estado) && isset(CobranzaTercero::ESTADOS[$estado]) ? $estado : null,
            'semana'  => parse_date(is_string($_GET['semana'] ?? null) ? $_GET['semana'] : null),
            'tercero' => is_string($_GET['tercero'] ?? null) && trim($_GET['tercero']) !== '' ? trim($_GET['tercero']) : null,
            'entrega' => is_string($entrega) && in_array($entrega, ['por_entregar', 'entregado'], true) ? $entrega : null,
            'q'       => is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '',
        ];
    }
}
