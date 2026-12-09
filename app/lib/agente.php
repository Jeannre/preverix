<?php
// =====================================================================
// Agente estratega R01 · ruta A (Documento 5, §4.2): llamada a funciones de Gemini.
// Cada función ejecuta una consulta de SOLO LECTURA (app/lib/herramientas_agente.php).
// El agente no escribe: devuelve texto y, si se le pide, un plan en JSON que
// app/lib/plan.php valida en código antes de mostrarlo.
// =====================================================================
require_once __DIR__ . '/env.php';
require_once __DIR__ . '/extractor.php';          // post_json(), cargar_prompt(), ErrorProveedorIA
require_once __DIR__ . '/herramientas_agente.php';

const MAX_RONDAS_HERRAMIENTAS = 8;

function version_prompt_estratega(): string
{
    $v = env('PROMPT_ESTRATEGA', 'estratega_v3');
    return preg_match('/^estratega_v\d+$/', $v) ? $v : 'estratega_v3';
}

/**
 * Conversa con el agente. $historial: [['rol' => 'usuario'|'agente', 'texto' => ...], ...]
 * Devuelve ['texto', 'llamadas' => [[nombre, args, resultado]], 'proveedor', 'modelo', 'prompt_version'].
 */
function conversar_agente(int $expId, array $historial, string $pregunta): array
{
    $version = version_prompt_estratega();
    $sistema = cargar_prompt($version);
    $proveedor = env('LLM_PROVEEDOR', 'gemini') === 'groq' ? 'groq' : 'gemini';

    if ($proveedor === 'gemini') {
        // GEMINI_MODELO_AGENTE (opcional) permite usar para el agente un modelo distinto del extractor.
        $modelos = array_values(array_unique(array_filter([
            env('GEMINI_MODELO_AGENTE'), env('GEMINI_MODELO', 'gemini-3.5-flash-lite'), env('GEMINI_MODELO_RESPALDO'),
        ])));
        $ultimo = null;
        foreach ($modelos as $modelo) {
            for ($intento = 1; $intento <= 3; $intento++) {
                try {
                    $r = agente_gemini($expId, $sistema, $historial, $pregunta, $modelo);
                    return $r + ['proveedor' => 'gemini', 'modelo' => $modelo, 'prompt_version' => $version];
                } catch (ErrorProveedorIA $e) {
                    $ultimo = $e;
                    // Reintento de TRANSPORTE (503 = servicio saturado): esperar y repetir.
                    if ($e->saturado && $intento < 3) {
                        sleep(2 * $intento);
                        continue;
                    }
                    break;   // cuota agotada u otro error: probar el siguiente modelo
                }
            }
        }
        if (!env('GROQ_API_KEY') || !($ultimo->cuotaAgotada || $ultimo->saturado)) {
            throw $ultimo;
        }
    }
    $r = agente_groq($expId, $sistema, $historial, $pregunta);
    return $r + ['proveedor' => 'groq', 'modelo' => env('GROQ_MODELO', 'llama-3.3-70b-versatile'), 'prompt_version' => $version];
}

function agente_gemini(int $expId, string $sistema, array $historial, string $pregunta, string $modelo): array
{
    $clave = env('GEMINI_API_KEY');
    if (!$clave) {
        throw new ErrorProveedorIA('Falta GEMINI_API_KEY en el archivo .env.');
    }
    $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($modelo) . ':generateContent';
    $contents = [];
    foreach ($historial as $m) {
        $contents[] = ['role' => $m['rol'] === 'usuario' ? 'user' : 'model', 'parts' => [['text' => $m['texto']]]];
    }
    $contents[] = ['role' => 'user', 'parts' => [['text' => $pregunta]]];

    $llamadas = [];
    for ($ronda = 0; $ronda < MAX_RONDAS_HERRAMIENTAS; $ronda++) {
        $r = post_json($url, [
            'systemInstruction' => ['parts' => [['text' => $sistema]]],
            'contents' => $contents,
            'tools' => [['functionDeclarations' => declaraciones_herramientas()]],
            'generationConfig' => ['temperature' => 0.2],
        ], ['x-goog-api-key: ' . $clave]);
        $contenido = $r['candidates'][0]['content'] ?? null;
        if (!$contenido || empty($contenido['parts'])) {
            $motivo = $r['candidates'][0]['finishReason'] ?? ($r['promptFeedback']['blockReason'] ?? 'respuesta vacía');
            throw new ErrorProveedorIA('El modelo no devolvió contenido (' . $motivo . ').');
        }
        // Se devuelve el turno del modelo tal cual (incluye las firmas de pensamiento de Gemini 3).
        // json_decode(..., true) convierte {} en []: los args vacíos se restituyen como objeto.
        foreach ($contenido['parts'] as $k => $p) {
            if (isset($p['functionCall']) && empty($p['functionCall']['args'])) {
                $contenido['parts'][$k]['functionCall']['args'] = new stdClass();
            }
        }
        $contents[] = $contenido;
        $respuestas = [];
        $texto = '';
        foreach ($contenido['parts'] as $p) {
            if (isset($p['functionCall'])) {
                $nombre = (string)$p['functionCall']['name'];
                $args = (array)($p['functionCall']['args'] ?? []);
                $res = ejecutar_herramienta($nombre, $args, $expId);
                $llamadas[] = ['nombre' => $nombre, 'args' => $args, 'resultado' => $res];
                $respuestas[] = ['functionResponse' => ['name' => $nombre, 'response' => ['resultado' => $res]]];
            } elseif (isset($p['text']) && empty($p['thought'])) {
                $texto .= $p['text'];
            }
        }
        if (!$respuestas) {
            return ['texto' => trim($texto), 'llamadas' => $llamadas];
        }
        $contents[] = ['role' => 'user', 'parts' => $respuestas];
    }
    return ['texto' => 'El agente superó el límite de ' . MAX_RONDAS_HERRAMIENTAS . ' rondas de herramientas sin responder. Reformule la pregunta.', 'llamadas' => $llamadas];
}

// Contingencia: Groq (API compatible con OpenAI) con las mismas cuatro herramientas.
function agente_groq(int $expId, string $sistema, array $historial, string $pregunta): array
{
    $clave = env('GROQ_API_KEY');
    if (!$clave) {
        throw new ErrorProveedorIA('Falta GROQ_API_KEY en el archivo .env.');
    }
    $mensajes = [['role' => 'system', 'content' => $sistema]];
    foreach ($historial as $m) {
        $mensajes[] = ['role' => $m['rol'] === 'usuario' ? 'user' : 'assistant', 'content' => $m['texto']];
    }
    $mensajes[] = ['role' => 'user', 'content' => $pregunta];
    $tools = array_map(fn($d) => ['type' => 'function', 'function' => $d], declaraciones_herramientas());

    $llamadas = [];
    for ($ronda = 0; $ronda < MAX_RONDAS_HERRAMIENTAS; $ronda++) {
        $r = post_json('https://api.groq.com/openai/v1/chat/completions', [
            'model' => env('GROQ_MODELO', 'llama-3.3-70b-versatile'),
            'temperature' => 0.2,
            'messages' => $mensajes,
            'tools' => $tools,
        ], ['Authorization: Bearer ' . $clave]);
        $msg = $r['choices'][0]['message'] ?? ['content' => ''];
        $mensajes[] = $msg;
        if (empty($msg['tool_calls'])) {
            return ['texto' => trim((string)($msg['content'] ?? '')), 'llamadas' => $llamadas];
        }
        foreach ($msg['tool_calls'] as $tc) {
            $nombre = $tc['function']['name'];
            $args = json_decode($tc['function']['arguments'] ?: '{}', true) ?: [];
            $res = ejecutar_herramienta($nombre, $args, $expId);
            $llamadas[] = ['nombre' => $nombre, 'args' => $args, 'resultado' => $res];
            $mensajes[] = ['role' => 'tool', 'tool_call_id' => $tc['id'], 'content' => json_encode($res, JSON_UNESCAPED_UNICODE)];
        }
    }
    return ['texto' => 'El agente superó el límite de rondas de herramientas.', 'llamadas' => $llamadas];
}
