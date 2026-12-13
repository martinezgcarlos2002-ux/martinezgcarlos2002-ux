<?php
declare(strict_types=1);

const RBAC_ACCIONES = ['ver', 'crear', 'editar', 'anular', 'ajustar', 'reabrir'];

/** Acciones que solo tienen sentido en un módulo. El resto vale en cualquiera. */
const RBAC_ACCION_MODULO = [
    'ajustar' => ['inventario'],
    'reabrir' => ['productores'],
];

/** @return array<string, array{label:string, p:string, icon:string, siempre?:bool, solo_admin?:bool, solo_maestro?:bool}> */
function modulos(): array
{
    static $modulos = null;
    return $modulos ??= require ADARA_ROOT . '/config/modulos.php';
}

function is_maestro(?array $user = null): bool
{
    $user ??= current_user();
    return $user !== null && ($user['rol'] ?? '') === 'maestro';
}

function is_admin(?array $user = null): bool
{
    $user ??= current_user();
    return $user !== null && in_array($user['rol'] ?? '', ['maestro', 'admin'], true);
}

function has_permiso(?array $user, string $modulo, string $accion = 'ver'): bool
{
    if ($user === null || !isset(modulos()[$modulo]) || !in_array($accion, RBAC_ACCIONES, true)) {
        return false;
    }

    $def = modulos()[$modulo];
    if (!empty($def['solo_maestro'])) {
        return ($user['rol'] ?? '') === 'maestro';
    }
    if (is_admin($user)) {
        return true;
    }
    if (!empty($def['solo_admin'])) {
        return false;
    }
    if (!empty($def['siempre']) && $accion === 'ver') {
        return true;
    }

    $acciones = $user['permisos'][$modulo] ?? [];
    return is_array($acciones) && in_array($accion, $acciones, true);
}

/**
 * Normaliza el JSON de permisos: descarta módulos y acciones desconocidos.
 * @return array<string, list<string>>
 */
function permisos_normalizar(mixed $raw): array
{
    if (is_string($raw)) {
        $raw = json_decode($raw, true);
    }
    if (!is_array($raw)) {
        return [];
    }

    $out = [];
    foreach ($raw as $modulo => $acciones) {
        if (!is_string($modulo) || !isset(modulos()[$modulo]) || !is_array($acciones)) {
            continue;
        }
        $validas = [];
        foreach (array_intersect(RBAC_ACCIONES, $acciones) as $accion) {
            $limitados = RBAC_ACCION_MODULO[$accion] ?? null;
            if ($limitados !== null && !in_array($modulo, $limitados, true)) {
                continue;
            }
            $validas[] = $accion;
        }
        if ($validas !== []) {
            $out[$modulo] = $validas;
        }
    }
    return $out;
}
