<?php
// Conexión PDO. Las credenciales viven en app/config.php, que no se sube al repositorio.
function db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }
    $ruta = __DIR__ . '/../config.php';
    if (!is_file($ruta)) {
        http_response_code(500);
        exit('Falta app/config.php: copie app/config.example.php como app/config.php y complete sus datos.');
    }
    $c = require $ruta;
    // Las pruebas automáticas (tests/verificador_prueba.php) usan una base aparte.
    if (in_array(PHP_SAPI, ['cli', 'cli-server'], true) && getenv('PREVERIX_DB')) {
        $c['db_name'] = getenv('PREVERIX_DB');
    }
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['db_host'], $c['db_port'], $c['db_name']);
    $pdo = new PDO($dsn, $c['db_user'], $c['db_pass'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,   // sentencias preparadas reales
    ]);
    return $pdo;
}

// Atajo: ejecuta una consulta preparada y devuelve todas las filas.
function q(string $sql, array $params = []): array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

function q1(string $sql, array $params = []): ?array
{
    $filas = q($sql, $params);
    return $filas[0] ?? null;
}
