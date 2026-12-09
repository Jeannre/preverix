<?php
// Extractor con IA (Documento 4, §3): carga el prompt versionado, llama a Gemini
// con salida estructurada y devuelve el JSON propuesto. NO decide nada: la
// decisión la toma app/lib/verificador.php.
require_once __DIR__ . '/env.php';

class ErrorProveedorIA extends RuntimeException
{
    public bool $cuotaAgotada;
    public bool $saturado;   // HTTP 500/502/503/504: el servicio está ocupado; tiene sentido esperar y repetir

    public function __construct(string $mensaje, bool $cuotaAgotada = false, bool $saturado = false)
    {
        parent::__construct($mensaje);
        $this->cuotaAgotada = $cuotaAgotada;
        $this->saturado = $saturado;
    }
}

// Versión del prompt en uso: prompts/<version>.md (por defecto extractor_v3).
function version_prompt(): string
{
    $v = env('PROMPT_EXTRACTOR', 'extractor_v3');
    return preg_match('/^extractor_v\d+$/', $v) ? $v : 'extractor_v3';
}

// Lee la instrucción de sistema: el primer bloque ```text después del título «Instrucción de sistema».
function cargar_prompt(string $version): string
{
    $ruta = __DIR__ . '/../../prompts/' . $version . '.md';
    if (!is_file($ruta)) {
        throw new RuntimeException("No existe el prompt prompts/$version.md");
    }
    $md = file_get_contents($ruta);
    $pos = mb_stripos($md, '## Instrucción de sistema');
    if ($pos === false || !preg_match('/```text\R(.*?)\R```/su', mb_substr($md, $pos), $m)) {
        throw new RuntimeException("prompts/$version.md no tiene el bloque «Instrucción de sistema»");
    }
    return trim($m[1]);
}

// Esquema obligatorio (Documento 4, §3.1) en el formato de responseSchema de Gemini.
function esquema_respuesta_gemini(): array
{
    $texto = ['type' => 'STRING'];
    return [
        'type' => 'OBJECT',
        'properties' => [
            'afirmaciones' => [
                'type' => 'ARRAY',
                'items' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'sujeto_tipo'   => ['type' => 'STRING', 'enum' => ['organizacion', 'cargo', 'persona']],
                        'sujeto'        => $texto,
                        'atributo'      => ['type' => 'STRING', 'enum' => ['titulo', 'familia', 'nivel', 'sede', 'funcion', 'vinculo', 'canal', 'experiencia']],
                        'valor'         => $texto,
                        'texto_literal' => $texto,
                        'idioma'        => ['type' => 'STRING', 'enum' => ['es', 'en']],
                        'traduccion_es' => ['type' => 'STRING', 'nullable' => true],
                        'es_inferencia' => ['type' => 'BOOLEAN'],
                        'es_vacante'    => ['type' => 'BOOLEAN'],
                    ],
                    'required' => ['sujeto_tipo', 'sujeto', 'atributo', 'valor', 'texto_literal', 'idioma', 'traduccion_es', 'es_inferencia', 'es_vacante'],
                    'propertyOrdering' => ['sujeto_tipo', 'sujeto', 'atributo', 'valor', 'texto_literal', 'idioma', 'traduccion_es', 'es_inferencia', 'es_vacante'],
                ],
            ],
            'instrucciones_detectadas' => ['type' => 'ARRAY', 'items' => $texto],
        ],
        'required' => ['afirmaciones', 'instrucciones_detectadas'],
        'propertyOrdering' => ['afirmaciones', 'instrucciones_detectadas'],
    ];
}

function post_json(string $url, array $cuerpo, array $cabeceras): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        // INVALID_UTF8_SUBSTITUTE: un byte mal codificado no deja el cuerpo vacío (antes: HTTP 400 «contents is not specified»).
        CURLOPT_POSTFIELDS     => json_encode($cuerpo, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
        CURLOPT_HTTPHEADER     => array_merge(['Content-Type: application/json'], $cabeceras),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 90,
    ]);
    $resp = curl_exec($ch);
    $codigo = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($resp === false) {
        throw new ErrorProveedorIA('Sin respuesta del proveedor: ' . $err, false, true);   // tiempo agotado: se trata como saturado (se puede reintentar)
    }
    $json = json_decode($resp, true);
    if ($codigo >= 400) {
        $msg = $json['error']['message'] ?? substr($resp, 0, 300);
        throw new ErrorProveedorIA("HTTP $codigo: $msg", $codigo === 429, in_array($codigo, [500, 502, 503, 504], true));
    }
    return is_array($json) ? $json : [];
}

// Una llamada a Gemini. Devuelve el texto de la respuesta (debería ser JSON).
function llamar_gemini(string $sistema, string $textoFuente, ?string $modelo = null): string
{
    $clave = env('GEMINI_API_KEY');
    if (!$clave) {
        throw new ErrorProveedorIA('Falta GEMINI_API_KEY en el archivo .env (copie .env.example como .env).');
    }
    $modelo = $modelo ?? env('GEMINI_MODELO', 'gemini-3.5-flash-lite');
    $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($modelo) . ':generateContent';
    $r = post_json($url, [
        'systemInstruction' => ['parts' => [['text' => $sistema]]],
        'contents' => [['role' => 'user', 'parts' => [['text' => "<fuente>\n" . $textoFuente . "\n</fuente>"]]]],
        'generationConfig' => [
            'temperature'      => 0,
            'responseMimeType' => 'application/json',
            'responseSchema'   => esquema_respuesta_gemini(),
        ],
    ], ['x-goog-api-key: ' . $clave]);
    $texto = '';
    foreach ($r['candidates'][0]['content']['parts'] ?? [] as $p) {
        $texto .= $p['text'] ?? '';
    }
    return $texto;
}

// Contingencia (Documento 4, §3.3): Groq con el mismo esquema, en modo JSON.
function llamar_groq(string $sistema, string $textoFuente): string
{
    $clave = env('GROQ_API_KEY');
    if (!$clave) {
        throw new ErrorProveedorIA('Falta GROQ_API_KEY en el archivo .env.');
    }
    $r = post_json('https://api.groq.com/openai/v1/chat/completions', [
        'model'           => env('GROQ_MODELO', 'llama-3.3-70b-versatile'),
        'temperature'     => 0,
        'response_format' => ['type' => 'json_object'],
        'messages'        => [
            ['role' => 'system', 'content' => $sistema],
            ['role' => 'user', 'content' => "<fuente>\n" . $textoFuente . "\n</fuente>"],
        ],
    ], ['Authorization: Bearer ' . $clave]);
    return (string)($r['choices'][0]['message']['content'] ?? '');
}

// Llama al proveedor configurado. Si Gemini agotó la cuota y hay clave de Groq, usa Groq.
// Devuelve ['texto' => ..., 'proveedor' => ..., 'modelo' => ...].
function llamar_modelo(string $sistema, string $textoFuente): array
{
    $proveedor = env('LLM_PROVEEDOR', 'gemini') === 'groq' ? 'groq' : 'gemini';
    if ($proveedor === 'gemini') {
        // Reintento de TRANSPORTE: si Gemini está saturado (503) se espera y se repite hasta 3 veces.
        // No es el reintento de VR-1: aquí no hubo respuesta que validar.
        // Si el modelo principal sigue saturado, se prueba el modelo de respaldo de Gemini (mismo esquema).
        $modelos = array_values(array_unique(array_filter([env('GEMINI_MODELO', 'gemini-3.5-flash-lite'), env('GEMINI_MODELO_RESPALDO', 'gemini-3.1-flash-lite')])));
        for ($i = 1; ; $i++) {
            $modelo = $modelos[$i <= 3 ? 0 : min(count($modelos) - 1, 1)];
            try {
                return ['texto' => llamar_gemini($sistema, $textoFuente, $modelo), 'proveedor' => 'gemini', 'modelo' => $modelo];
            } catch (ErrorProveedorIA $e) {
                if ($e->saturado && $i < (count($modelos) > 1 ? 5 : 3)) {
                    sleep($i <= 3 ? 3 * $i : 2);
                    continue;
                }
                if (!($e->cuotaAgotada || $e->saturado) || !env('GROQ_API_KEY')) {
                    throw $e;
                }
                break;   // cuota agotada o servicio saturado: contingencia Groq, declarada en la bitácora
            }
        }
    }
    return ['texto' => llamar_groq($sistema, $textoFuente), 'proveedor' => 'groq', 'modelo' => env('GROQ_MODELO', 'llama-3.3-70b-versatile')];
}
