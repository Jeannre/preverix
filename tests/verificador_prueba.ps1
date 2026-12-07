# Crea la base de prueba preverix_prueba desde schema.sql + seed.sql y corre la prueba del verificador.
# No toca la base real «preverix». Uso, desde la raíz del repositorio:
#   .\tests\verificador_prueba.ps1            (puerto 3306)
#   .\tests\verificador_prueba.ps1 -Puerto 3303
param([int]$Puerto = 3306, [string]$Usuario = 'root')
$mysql = 'C:\xampp\mysql\bin\mysql.exe'
$php   = 'C:\xampp\php\php.exe'
$sql = (Get-Content database\schema.sql -Raw -Encoding UTF8) -replace '\bpreverix\b(?=;| CHARACTER)', 'preverix_prueba'
$sql += "`n" + ((Get-Content database\seed.sql -Raw -Encoding UTF8) -replace 'USE preverix;', 'USE preverix_prueba;')
$tmp = [IO.Path]::GetTempFileName()
[IO.File]::WriteAllText($tmp, $sql, (New-Object Text.UTF8Encoding $false))
cmd /c "`"$mysql`" -u$Usuario -h127.0.0.1 -P$Puerto --default-character-set=utf8mb4 < `"$tmp`""
Remove-Item $tmp
$env:PREVERIX_DB = 'preverix_prueba'
& $php tests\verificador_prueba.php
