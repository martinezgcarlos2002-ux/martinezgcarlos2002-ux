# Empaqueta solo los archivos nuevos y modificados desde el commit alineado
# con producción (c97e97e) hasta HEAD. El zip queda en tools\ y Apache lo niega.
#
# Uso:
#   powershell -ExecutionPolicy Bypass -File tools\empaquetar_deploy.ps1
param(
    [string] $Desde = 'c97e97e',
    [string] $Nombre = 'deploy_v1.1.0.zip'
)

$ErrorActionPreference = 'Stop'
$raiz = Split-Path -Parent $PSScriptRoot
$salida = Join-Path $PSScriptRoot $Nombre
$stage = Join-Path $env:TEMP ("adara-deploy-" + [guid]::NewGuid().ToString('n'))

# 006 trae el hash del propietario y el esquema limpio no es una migración de datos vivos.
$excluir = @(
    'sql/master/006_hostinger_master.sql',
    'sql/adara_esquema_limpio.sql',
    'local-config.php',
    '.htaccess'
)

New-Item -ItemType Directory -Force -Path $stage | Out-Null
try {
    $lista = & git -C $raiz diff --name-only --diff-filter=ACMRT "$Desde" HEAD
    if (-not $lista) {
        throw "git diff no devolvió archivos entre $Desde y HEAD."
    }
    $copiados = @()
    foreach ($rel in $lista) {
        $normal = ($rel -replace '\\', '/')
        if ($excluir -contains $normal) { continue }
        if ($normal -match '^(storage/|\.git)') { continue }
        $origen = Join-Path $raiz ($normal -replace '/', '\')
        if (-not (Test-Path -LiteralPath $origen)) { continue }
        $destino = Join-Path $stage ($normal -replace '/', '\')
        New-Item -ItemType Directory -Force -Path (Split-Path -Parent $destino) | Out-Null
        Copy-Item -LiteralPath $origen -Destination $destino
        $copiados += $normal
    }
    foreach ($extra in @('sql/deploy/master_produccion.sql', 'sql/deploy/cliente_produccion.sql')) {
        $origen = Join-Path $raiz ($extra -replace '/', '\')
        $destino = Join-Path $stage ($extra -replace '/', '\')
        New-Item -ItemType Directory -Force -Path (Split-Path -Parent $destino) | Out-Null
        Copy-Item -LiteralPath $origen -Destination $destino
        $copiados += $extra
    }
    if (Test-Path -LiteralPath $salida) { Remove-Item -LiteralPath $salida -Force }
    tar -a -c -f $salida -C $stage .
    if ($LASTEXITCODE -ne 0) { throw 'tar no pudo crear el zip.' }
    Write-Host ("Archivos: " + $copiados.Count)
    Write-Host $salida
    $copiados | Sort-Object
} finally {
    if (Test-Path -LiteralPath $stage) { Remove-Item -LiteralPath $stage -Recurse -Force }
}
