# PREVERIX · Día 6 · ejecuta la suite de PHPUnit (prueba final F1).
# Uso, desde la raíz del repositorio:
#   .\tests\ejecutar_pruebas.ps1
#   .\tests\ejecutar_pruebas.ps1 -Php C:\xampp\php\php.exe -Phar .\phpunit-9.6.phar
# PHPUnit 11 pide PHP 8.2 o más; con el PHP 8.0 de XAMPP use phpunit-9.6.phar.
# phpunit.phar no se sube al repositorio (.gitignore): descárguelo de https://phar.phpunit.de/
param(
    [string]$Php  = 'C:\php83\php.exe',
    [string]$Phar = ''
)
$raiz = Split-Path -Parent $PSScriptRoot
if ($Phar -eq '') {
    $Phar = @("$raiz\phpunit.phar", "$env:USERPROFILE\Downloads\phpunit-11.5.57.phar") | Where-Object { Test-Path $_ } | Select-Object -First 1
}
if (-not $Phar -or -not (Test-Path $Phar)) { Write-Error 'No encuentro phpunit.phar: póngalo en la raíz del repositorio o use -Phar.'; exit 1 }

# PHPUnit necesita mbstring; si el php.ini no la carga, se carga aquí.
$extDir = Join-Path (Split-Path -Parent $Php) 'ext'
& $Php -d "extension_dir=$extDir" -d extension=mbstring $Phar --configuration "$raiz\phpunit.xml" @args
exit $LASTEXITCODE
