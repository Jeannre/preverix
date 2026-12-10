<?php
// Conexión PDO. Las credenciales viven en app/config.php, que no se sube al repositorio.

// Día 6 · S6 (mensajes de error): en la web nunca se muestran rutas, consultas, trazas ni credenciales.
// El detalle va al registro de errores de PHP con un código de referencia; la pantalla solo ve ese código.
if (PHP_SAPI !== 'cli') {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    ini_set('zend.exception_ignore_args', '1');   // las trazas no guardan argumentos (p. ej. la contraseña de PDO)
    set_exception_handler('error_generico');
}

function error_generico(Throwable $e): void
{
    $ref = strtoupper(substr(sha1(uniqid('', true)), 0, 8));
    error_log("PREVERIX [$ref] " . get_class($e) . ': ' . $e->getMessage() . ' · ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
    }
    if (strpos($_SERVER['REQUEST_URI'] ?? '', '/api/') !== false) {
        if (!headers_sent()) header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Error interno.', 'referencia' => $ref]);
        return;
    }
    if (!headers_sent()) header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><title>PREVERIX · Error</title></head>'
       . '<body style="font-family:system-ui,sans-serif;max-width:40rem;margin:4rem auto;padding:0 1rem">'
       . '<h1>No se pudo completar la operación</h1><p>Ocurrió un error interno y no se guardó nada a medias. '
       . 'Intente de nuevo en unos minutos.</p><p>Referencia para soporte: <strong>' . $ref . '</strong></p>'
       . '<p><a href="index.php">Volver al inicio</a></p></body></html>';
}

// Abre una conexión PDO sin dejar escapar el usuario ni la contraseña en el mensaje o la traza.
function conectar_pdo(string $dsn, string $usuario, string $clave): PDO
{
    try {
        return new PDO($dsn, $usuario, $clave, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,   // sentencias preparadas reales
        ]);
    } catch (PDOException $e) {
        error_log('PREVERIX conexión: ' . $e->getMessage());
        throw new RuntimeException('No se pudo conectar con la base de datos.');
    }
}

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
    $pdo = conectar_pdo($dsn, $c['db_user'], $c['db_pass']);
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
    $pdo = conectar_pdo($dsn, $usuario, $c['db_lectura_pass'] ?? '');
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
