<?php
// POST app/api/informe.php → guarda el resumen que redactó el nodo Gemini de n8n.
// Cuerpo JSON: {"expediente_id": 1, "total_vacios": 5, "resumen": "texto"}
// El resumen es un DATO: se valida (≤ 1000 caracteres), se guarda tal cual y nunca se ejecuta
// ni se interpreta como instrucción. Al mostrarlo se escapa (htmlspecialchars).
require_once __DIR__ . '/_comun.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder_json(405, ['ok' => false, 'error' => 'Use POST.']);
}
exigir_token();

$crudo = file_get_contents('php://input');
$d = json_decode($crudo ?: '', true);
if (!is_array($d)) {
    responder_json(400, ['ok' => false, 'error' => 'El cuerpo debe ser JSON.']);
}
$expId = (int)($d['expediente_id'] ?? 1);
$total = $d['total_vacios'] ?? null;
$resumen = is_string($d['resumen'] ?? null) ? $d['resumen'] : '';
// Se quitan caracteres de control (salvo saltos de línea) y espacios sobrantes.
$resumen = trim(preg_replace('/[^\P{C}\n]/u', '', $resumen) ?? '');

$error = null;
if ($resumen === '') {
    $error = ['INFORME_VACIO', 'El resumen está vacío.'];
} elseif (mb_strlen($resumen) > 1000) {
    $error = ['INFORME_DEMASIADO_LARGO', 'El resumen tiene ' . mb_strlen($resumen) . ' caracteres; el máximo es 1000.'];
} elseif (!is_int($total) || $total < 0) {
    $error = ['INFORME_TOTAL_INVALIDO', 'total_vacios debe ser un entero ≥ 0.'];
} elseif (!q1('SELECT id FROM expediente WHERE id = ?', [$expId])) {
    $error = ['EXPEDIENTE_INEXISTENTE', "No existe el expediente $expId."];
}
if ($error) {
    db()->prepare("INSERT INTO registro_rechazo (expediente_id, origen, codigo_error, datos_rechazados) VALUES (?, 'n8n', ?, ?)")
        ->execute([q1('SELECT id FROM expediente WHERE id = ?', [$expId]) ? $expId : null, $error[0], mb_substr((string)$crudo, 0, 5000)]);
    responder_json(422, ['ok' => false, 'codigo' => $error[0], 'error' => $error[1]]);
}

db()->prepare("INSERT INTO informe_auditoria (expediente_id, origen, total_vacios, resumen) VALUES (?, 'n8n', ?, ?)")
    ->execute([$expId, $total, $resumen]);
responder_json(201, ['ok' => true, 'informe_id' => (int)db()->lastInsertId(), 'caracteres' => mb_strlen($resumen),
                     'ver' => 'auditoria.php#informes']);
