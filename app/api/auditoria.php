<?php
// GET app/api/auditoria.php?expediente_id=1 → JSON del auditor (contrato auditor_salida_v2).
// Nodo 2 del flujo de n8n. Solo lee: el auditor usa la conexión de solo lectura.
require_once __DIR__ . '/_comun.php';
require_once __DIR__ . '/../lib/auditor.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    responder_json(405, ['ok' => false, 'error' => 'Use GET.']);
}
exigir_token();
$expId = (int)($_GET['expediente_id'] ?? 1);
try {
    responder_json(200, auditar($expId));
} catch (InvalidArgumentException $e) {
    responder_json(404, ['ok' => false, 'error' => $e->getMessage()]);
} catch (Throwable $e) {
    responder_json(500, ['ok' => false, 'error' => 'El auditor no pudo ejecutarse: ' . $e->getMessage()]);
}
