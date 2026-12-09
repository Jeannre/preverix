<?php
// Utilidades de los endpoints que llama n8n (Documento 5, §5).
require_once __DIR__ . '/../lib/env.php';
require_once __DIR__ . '/../lib/db.php';

function responder_json(int $codigo, array $datos): void
{
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

// Token compartido con n8n (N8N_TOKEN en .env). Se envía en la cabecera X-Preverix-Token.
// Con ngrok la petición llega desde localhost, por eso NO se exime a localhost.
function exigir_token(): void
{
    $esperado = env('N8N_TOKEN');
    if (!$esperado) {
        responder_json(500, ['ok' => false, 'error' => 'Configure N8N_TOKEN en el archivo .env.']);
    }
    $recibido = $_SERVER['HTTP_X_PREVERIX_TOKEN'] ?? '';
    if (!is_string($recibido) || !hash_equals($esperado, $recibido)) {
        responder_json(401, ['ok' => false, 'error' => 'Token ausente o incorrecto (cabecera X-Preverix-Token).']);
    }
}
