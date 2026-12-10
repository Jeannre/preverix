# PREVERIX · Día 6 · arma database/despliegue.sql para importar en el phpMyAdmin del hosting.
# En un hosting compartido la base ya existe con otro nombre (p. ej. if0_12345_preverix) y no se puede
# ejecutar CREATE DATABASE ni USE preverix: se quitan esas líneas de schema.sql y seed.sql.
# Uso, desde la raíz del repositorio:   .\database\generar_despliegue.ps1
$db = $PSScriptRoot
$salida = Join-Path $db 'despliegue.sql'
$lineas = @('-- PREVERIX · base DEMO para el despliegue (generado por database/generar_despliegue.ps1).',
            '-- Importar en phpMyAdmin con la base del hosting seleccionada. No contiene credenciales.', '')
foreach ($archivo in 'schema.sql', 'seed.sql') {
    $lineas += "-- ===== $archivo ====="
    $lineas += Get-Content (Join-Path $db $archivo) -Encoding UTF8 |
        Where-Object { $_ -notmatch '^\s*(CREATE DATABASE|DROP DATABASE|USE)\s' }
}
[IO.File]::WriteAllLines($salida, $lineas, (New-Object Text.UTF8Encoding $false))
Write-Host "Listo: $salida"
