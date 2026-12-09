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

// Día 5 · Conexión de SOLO LECTURA (usuario preverix_mcp, solo SELECT; database/usuario_mcp.sql).
// La usan el auditor y las cuatro herramientas del agente estratega: aunque el
// modelo pidiera escribir, la base lo rechazaría (ADR-002, Documento 5 §4.1).
function db_lectura(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }
    $c = require __DIR__ . '/../config.php';
    if (in_array(PHP_SAPI, ['cli', 'cli-server'], true) && getenv('PREVERIX_DB')) {
        $c['db_name'] = getenv('PREVERIX_DB');
    }
    $usuario = $c['db_lectura_user'] ?? '';
    if ($usuario === '' || strtolower($usuario) === 'root') {
        throw new RuntimeException('Configure db_lectura_user / db_lectura_pass en app/config.php con el usuario preverix_mcp (solo SELECT).');
    }
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['db_host'], $c['db_port'], $c['db_name']);
    $pdo = new PDO($dsn, $usuario, $c['db_lectura_pass'] ?? '', [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    return $pdo;
}

// Consulta de lectura: solo admite SELECT y usa la conexión de solo lectura.
function ql(string $sql, array $params = []): array
{
    if (!preg_match('/^\s*SELECT\b/i', $sql)) {
        throw new RuntimeException('Las herramientas del agente solo leen (SELECT).');
    }
    $st = db_lectura()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}
