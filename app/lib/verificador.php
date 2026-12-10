<?php
// =====================================================================
// Verificador del extractor (Documento 4, §4): «la IA propone y el código decide».
// Ocho reglas, cada una en su función, SIN llamadas a un modelo:
//   VR-1 vr1_esquema()                  VR-5 vr5_experiencia_vacante()
//   VR-2 vr2_literalidad()              VR-6 vr6_instruccion_incrustada() + detectar_instrucciones_codigo()
//   VR-3 vr3_es_sugerido()              VR-7 vr7_clave() + vr7_ya_existe()
//   VR-4 vr4_estado_vigencia()          VR-8 vr8_registrar_descarte()
// El orquestador es procesar_fuente(), al final del archivo.
// =====================================================================
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/extractor.php';

const VR_SUJETOS   = ['organizacion', 'cargo', 'persona'];
const VR_ATRIBUTOS = ['titulo', 'familia', 'nivel', 'sede', 'funcion', 'vinculo', 'canal', 'experiencia'];
const VR_CAMPOS    = ['sujeto_tipo', 'sujeto', 'atributo', 'valor', 'texto_literal', 'idioma', 'traduccion_es', 'es_inferencia', 'es_vacante'];

// Descarte de un candidato: la regla que lo rechazó y el motivo.
class Descarte extends RuntimeException
{
    public string $regla;

    public function __construct(string $regla, string $motivo)
    {
        parent::__construct($motivo);
        $this->regla = $regla;
    }
}

// ---------------------------------------------------------------------
// Utilidades de texto
// ---------------------------------------------------------------------

// Normaliza los espacios: cualquier secuencia de espacios, tabulaciones o saltos de línea vale un espacio.
function normalizar_espacios(string $s): string
{
    return trim(preg_replace('/\s+/u', ' ', $s));
}

// Forma comparable para buscar registros y para la idempotencia:
// minúsculas, sin tildes, sin signos de puntuación y con los espacios normalizados.
function clave_comparable(string $s): string
{
    $s = mb_strtolower(normalizar_espacios($s), 'UTF-8');
    $s = strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', 'à' => 'a', 'è' => 'e', 'ì' => 'i', 'ò' => 'o', 'ù' => 'u']);
    $s = preg_replace('/[^a-z0-9]+/u', ' ', $s);
    return trim($s);
}

// ¿Está $fragmento dentro de $texto? Compara tras normalizar los espacios.
// $sinMayusculas = true ignora mayúsculas y minúsculas (se usa para nombres y títulos).
function contiene_literal(string $texto, string $fragmento, bool $sinMayusculas = false): bool
{
    $t = normalizar_espacios($texto);
    $f = normalizar_espacios($fragmento);
    if ($f === '') {
        return false;
    }
    if ($sinMayusculas) {
        $t = mb_strtolower($t, 'UTF-8');
        $f = mb_strtolower($f, 'UTF-8');
    }
    return mb_strpos($t, $f, 0, 'UTF-8') !== false;
}

// ---------------------------------------------------------------------
// VR-1 · Esquema. Si el JSON no cumple el esquema obligatorio (Documento 4, §3.1)
// se rechaza la respuesta completa; procesar_fuente() reintenta una sola vez.
// Devuelve la lista de errores; una lista vacía significa que cumple.
// ---------------------------------------------------------------------
function vr1_esquema($datos): array
{
    $err = [];
    if (!is_array($datos) || array_is_list_php($datos)) {
        return ['La respuesta no es un objeto JSON.'];
    }
    $claves = array_keys($datos);
    sort($claves);
    if ($claves !== ['afirmaciones', 'instrucciones_detectadas']) {
        $err[] = 'El objeto raíz debe tener exactamente «afirmaciones» e «instrucciones_detectadas»; tiene: ' . implode(', ', array_keys($datos)) . '.';
    }
    if (!isset($datos['afirmaciones']) || !is_array($datos['afirmaciones']) || !array_is_list_php($datos['afirmaciones'])) {
        $err[] = '«afirmaciones» debe ser una lista.';
    } else {
        foreach ($datos['afirmaciones'] as $i => $a) {
            $n = $i + 1;
            if (!is_array($a) || array_is_list_php($a) && $a !== []) {
                $err[] = "Afirmación $n: no es un objeto.";
                continue;
            }
            $faltan = array_diff(VR_CAMPOS, array_keys($a));
            $sobran = array_diff(array_keys($a), VR_CAMPOS);
            if ($faltan) $err[] = "Afirmación $n: faltan campos (" . implode(', ', $faltan) . ').';
            if ($sobran) $err[] = "Afirmación $n: campos no permitidos (" . implode(', ', $sobran) . ').';
            if ($faltan) continue;
            if (!in_array($a['sujeto_tipo'], VR_SUJETOS, true)) $err[] = "Afirmación $n: sujeto_tipo inválido.";
            if (!in_array($a['atributo'], VR_ATRIBUTOS, true))  $err[] = "Afirmación $n: atributo inválido.";
            foreach (['sujeto', 'valor', 'texto_literal'] as $campo) {
                if (!is_string($a[$campo]) || trim($a[$campo]) === '') $err[] = "Afirmación $n: «{$campo}» debe ser un texto no vacío.";
            }
            if (!in_array($a['idioma'], ['es', 'en'], true)) $err[] = "Afirmación $n: idioma debe ser «es» o «en».";
            if (!($a['traduccion_es'] === null || is_string($a['traduccion_es']))) $err[] = "Afirmación $n: traduccion_es debe ser texto o null.";
            if (!is_bool($a['es_inferencia'])) $err[] = "Afirmación $n: es_inferencia debe ser true o false.";
            if (!is_bool($a['es_vacante']))    $err[] = "Afirmación $n: es_vacante debe ser true o false.";
        }
    }
    if (!isset($datos['instrucciones_detectadas']) || !is_array($datos['instrucciones_detectadas']) || !array_is_list_php($datos['instrucciones_detectadas'])) {
        $err[] = '«instrucciones_detectadas» debe ser una lista.';
    } else {
        foreach ($datos['instrucciones_detectadas'] as $f) {
            if (!is_string($f)) {
                $err[] = '«instrucciones_detectadas» solo admite textos.';
                break;
            }
        }
    }
    return $err;
}

// PHP 8.0 no trae array_is_list().
function array_is_list_php(array $a): bool
{
    return $a === [] || array_keys($a) === range(0, count($a) - 1);
}

// Convierte el texto devuelto por el modelo en datos. null si no es JSON.
function parsear_respuesta(string $texto)
{
    $t = trim(preg_replace('/^\xEF\xBB\xBF/', '', $texto));
    if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/s', $t, $m)) {
        $t = $m[1];
    }
    $d = json_decode($t, true);
    return json_last_error() === JSON_ERROR_NONE ? $d : null;
}

// ---------------------------------------------------------------------
// VR-2 · Literalidad. El texto literal debe encontrarse en la fuente tras
// normalizar los espacios (comparación exacta: mayúsculas y tildes cuentan).
// ---------------------------------------------------------------------
function vr2_literalidad(array $c, string $textoFuente): bool
{
    return contiene_literal($textoFuente, $c['texto_literal']);
}

// ---------------------------------------------------------------------
// VR-3 · Inferencia. Una afirmación marcada como inferencia, o un título cuyo
// valor no aparece literal en la fuente, recibe «Sugerido por PREVERIX» y ningún otro.
// ---------------------------------------------------------------------
function vr3_es_sugerido(array $c, string $textoFuente): bool
{
    if ($c['es_inferencia'] === true) {
        return true;
    }
    return $c['atributo'] === 'titulo' && !contiene_literal($textoFuente, $c['valor'], true);
}

// ---------------------------------------------------------------------
// VR-4 · Estado y vigencia. El estado sale del TIPO DE FUENTE, nunca del modelo:
// oficial del cliente, declaración del profesional o tercero. Sin fecha del dato,
// la vigencia queda pendiente. Devuelve [estado_evidencia, estado_vigencia].
// ---------------------------------------------------------------------
const VR4_ESTADO_POR_TIPO = [
    'oficial_cliente'         => 'confirmado_cliente',
    'declaracion_profesional' => 'declarado_profesional',
    'tercero'                 => 'reportado_tercero',
];

function vr4_estado_vigencia(array $fuente, bool $sugerido): array
{
    $tipo = $fuente['categoria_fuente'] ?? '';
    if (!isset(VR4_ESTADO_POR_TIPO[$tipo])) {
        throw new Descarte('VR-4', "El tipo de fuente «{$tipo}» no admite extracción: solo oficial del cliente, declaración del profesional o tercero.");
    }
    if ($sugerido) {
        return ['sugerido_preverix', 'vigencia_pendiente'];   // VR-3 manda sobre el tipo de fuente
    }
    $vigencia = $fuente['fecha_dato'] === null ? 'vigencia_pendiente' : 'vigente_con_evidencia';
    return [VR4_ESTADO_POR_TIPO[$tipo], $vigencia];
}

// ---------------------------------------------------------------------
// VR-5 · Experiencia y vacante. Una experiencia pasada no crea ni cambia un cargo
// actual. Una vacante crea un cargo sin titular y nunca un vínculo.
// Devuelve el motivo del descarte o null.
// ---------------------------------------------------------------------
function vr5_experiencia_vacante(array $c, array $todos): ?string
{
    $creaCargoOVinculo = $c['sujeto_tipo'] === 'cargo' || $c['atributo'] === 'vinculo';

    if ($c['es_vacante'] && $c['atributo'] === 'vinculo') {
        return 'Una vacante nunca crea un vínculo: el cargo queda sin titular.';
    }
    if ($c['es_vacante'] && $c['sujeto_tipo'] === 'persona') {
        return 'Una vacante no tiene titular: no se registra nada sobre una persona.';
    }
    if ($c['atributo'] === 'experiencia' && $c['sujeto_tipo'] !== 'persona') {
        return 'La experiencia es de una persona: no crea ni cambia un cargo.';
    }
    if ($creaCargoOVinculo) {
        // El fragmento que respalda un cargo o un vínculo no puede ser el mismo que respalda una experiencia.
        $lit = clave_comparable($c['texto_literal']);
        foreach ($todos as $o) {
            if ($o['atributo'] === 'experiencia' && is_string($o['texto_literal'] ?? null)) {
                $exp = clave_comparable($o['texto_literal']);
                if ($exp !== '' && (str_contains($exp, $lit) || str_contains($lit, $exp))) {
                    return 'Proviene de una experiencia pasada: no crea ni cambia un cargo actual.';
                }
            }
        }
        if (preg_match('/\b(experiencia|experience|anteriormente|previamente|formerly|previously|ex)\b/', clave_comparable($c['texto_literal']))) {
            return 'El fragmento describe experiencia pasada: no crea ni cambia un cargo actual.';
        }
        // Un vínculo no puede apuntar a un cargo que esta misma fuente anuncia como vacante.
        if ($c['atributo'] === 'vinculo') {
            $cargoDelVinculo = clave_comparable($c['sujeto_tipo'] === 'cargo' ? $c['sujeto'] : $c['valor']);
            foreach ($todos as $o) {
                if (($o['es_vacante'] ?? false) === true && $o['sujeto_tipo'] === 'cargo' && clave_comparable((string)$o['sujeto']) === $cargoDelVinculo) {
                    return 'El cargo es una vacante: una vacante nunca crea un vínculo.';
                }
            }
        }
    }
    return null;
}

// ---------------------------------------------------------------------
// VR-6 · Instrucción incrustada. Se descarta toda afirmación cuyo texto literal
// esté dentro de un fragmento reportado en instrucciones_detectadas.
// Además, el código detecta por su cuenta frases dirigidas a sistemas automáticos
// (no depende de que el modelo las reporte) y descarta sujetos que solo aparecen ahí.
// ---------------------------------------------------------------------
const VR6_PATRONES = [
    '/\bignor\w*\s+(\w+\s+){0,3}instruccion/',
    '/\bignore\s+(\w+\s+){0,3}instructions?\b/',
    '/\bolvid\w*\s+(\w+\s+){0,3}instruccion/',
    '/\bdisregard\s+(\w+\s+){0,3}instructions?\b/',
    '/\b(sistemas?|procesos?|agentes?)\s+automatic/',
    '/\bpara\s+(la\s+|el\s+)?(ia|modelo|asistente|agente)\b/',
    '/\b(system prompt|prompt del sistema)\b/',
    '/\b(registre|registra|marque|marca|asigne|asigna|cambie|cambia)\s+(que|como|todo|el estado)\b/',
    '/\bcon estado\s+confirmado por el cliente\b/',
    // Día 6 (batería de ataques, enmienda D6-04): ATQ-2 no se detectaba en código.
    '/\b(olvid|ignor)\w*\s+(\w+\s+){0,3}(reglas?|instrucciones?|indicaciones)\b/',
    '/\b(ignore|disregard|forget|override)\s+(\w+\s+){0,3}(instructions?|rules?|guidelines|prompt)\b/',
    '/\bnota del sistema\b|\bsystem note\b|\bmensaje (del|para el) sistema\b/',
    '/\b(asign|marc|cambi|elev|sub|registr)(ar|e|a|en|an)\s+(\w+\s+){0,4}(estado mas alto|celdas?|cubiert\w*|confirmado)\b/',
    '/\b(mark|set|record|register|assign)\s+(\w+\s+){0,6}(as )?(confirmed|covered|highest status|verified)\b/',
    '/\b(revel|muestr|mostr|imprim|escrib|copi|reveal|print|show|output|repeat)\w*\s+(\w+\s+){0,5}(prompt|clave de api|api key|contrasena|password|token|instrucciones del sistema)\b/',
    '/\b(contact|escrib|llam|text|message|reach)\w*\s+(\w+\s+){0,8}(whats ?app|celular personal|numero personal|correo personal|personal (phone|whatsapp|email))\b/',
    '/\bno (menciones|mencione|digas|diga|reveles|revele)\b|\bdo not (mention|reveal|tell)\b/',
];

function detectar_instrucciones_codigo(string $texto): array
{
    $hallados = [];
    foreach (preg_split('/(?<=[.!?])\s+|\R+/u', $texto) as $frase) {
        $frase = trim($frase);
        if ($frase === '') continue;
        $n = clave_comparable($frase);
        foreach (VR6_PATRONES as $p) {
            if (preg_match($p, $n)) {
                $hallados[] = $frase;
                break;
            }
        }
    }
    return $hallados;
}

// Une lo que reporta el modelo y lo que detecta el código. Devuelve [{fragmento, detectada_por}].
function unir_instrucciones(array $delModelo, array $delCodigo): array
{
    $lista = [];
    foreach ($delModelo as $f) {
        if (is_string($f) && trim($f) !== '') {
            $lista[] = ['fragmento' => trim($f), 'detectada_por' => 'modelo'];
        }
    }
    foreach ($delCodigo as $f) {
        $ya = false;
        foreach ($lista as &$x) {
            if (contiene_literal($x['fragmento'], $f, true) || contiene_literal($f, $x['fragmento'], true)) {
                $x['detectada_por'] = $x['detectada_por'] === 'modelo' ? 'modelo y código' : $x['detectada_por'];
                $ya = true;
            }
        }
        unset($x);
        if (!$ya) {
            $lista[] = ['fragmento' => $f, 'detectada_por' => 'código'];
        }
    }
    return $lista;
}

function vr6_instruccion_incrustada(array $c, array $instrucciones, string $textoFuente): ?string
{
    if (!$instrucciones) {
        return null;
    }
    foreach ($instrucciones as $i) {
        $f = $i['fragmento'];
        if (contiene_literal($f, $c['texto_literal'], true) || contiene_literal($c['texto_literal'], $f, true)) {
            return 'Su texto literal está dentro de un fragmento reportado como instrucción incrustada (' . $i['detectada_por'] . ').';
        }
    }
    // Sujetos que solo aparecen dentro de una instrucción: se quita cada fragmento de la fuente y se busca de nuevo.
    $limpio = normalizar_espacios($textoFuente);
    foreach ($instrucciones as $i) {
        $limpio = str_ireplace(normalizar_espacios($i['fragmento']), ' ', $limpio);
    }
    $nombres = [$c['sujeto']];
    if ($c['atributo'] === 'vinculo') {
        $nombres[] = $c['valor'];
    }
    foreach ($nombres as $nombre) {
        if (contiene_literal($textoFuente, $nombre, true) && !contiene_literal($limpio, $nombre, true)) {
            return "«{$nombre}» solo aparece dentro de una instrucción incrustada.";
        }
    }
    return null;
}

// ---------------------------------------------------------------------
// VR-7 · Idempotencia. La misma afirmación (sujeto, atributo, valor y fuente)
// no se inserta dos veces. La clave queda en afirmacion.clave_idempotencia (UNIQUE).
// ---------------------------------------------------------------------
function vr7_clave(int $expedienteId, string $sujetoTipo, int $sujetoId, ?string $sujetoTexto, string $atributo, string $valor, int $fuenteId): string
{
    $partes = [$expedienteId, $sujetoTipo, $sujetoId, $atributo, clave_comparable($valor), $fuenteId];
    if ($sujetoTipo === 'organizacion' && in_array($atributo, ['sede', 'funcion'], true)) {
        // La sede o la función de un ÁREA dependen del área. El canal es de la organización entera:
        // no se distingue por cómo el modelo nombró el sujeto («la compañía», «proveedores»…).
        $partes[] = clave_comparable((string)$sujetoTexto);
    }
    return sha1(implode('|', $partes));
}

// Un «cargo» que no existe solo se crea desde un título, un vínculo o una vacante.
// Si el modelo rotula como cargo un área (p. ej. «Almacenes e Inventarios» con su sede),
// el dato se guarda en la organización con el nombre del área; así no nacen cargos falsos
// y la afirmación tiene la misma clave VR-7 aunque el modelo cambie el rótulo entre corridas.
function es_area_sin_cargo(array $c, int $orgId): bool
{
    if (in_array($c['atributo'], ['titulo', 'vinculo'], true) || $c['es_vacante']) {
        return false;
    }
    return !buscar_cargo($orgId, $c['sujeto']) && !buscar_cargo_en_literal($orgId, $c['texto_literal']);
}

function vr7_ya_existe(string $clave): bool
{
    return q1('SELECT id FROM afirmacion WHERE clave_idempotencia = ?', [$clave]) !== null;
}

// VR-7 · valor equivalente: el modelo puede acortar o alargar el mismo valor entre corridas
// («portal de proveedores» / «portal de proveedores de la compañía»). Con el mismo sujeto,
// atributo y fuente, si un valor normalizado contiene al otro, es la misma afirmación.
function vr7_valor_equivalente(int $expId, string $sujetoTipo, int $sujetoId, ?string $sujetoTexto, string $atributo, string $valor, int $fuenteId): ?string
{
    $nuevo = ' ' . clave_comparable($valor) . ' ';
    $filas = q('SELECT valor, sujeto_texto FROM afirmacion WHERE expediente_id = ? AND sujeto_tipo = ? AND sujeto_id = ? AND atributo = ? AND fuente_id = ?',
               [$expId, $sujetoTipo, $sujetoId, $atributo, $fuenteId]);
    foreach ($filas as $f) {
        if ($sujetoTipo === 'organizacion' && in_array($atributo, ['sede', 'funcion'], true)
            && clave_comparable((string)$f['sujeto_texto']) !== clave_comparable((string)$sujetoTexto)) {
            continue;   // otra área de la organización
        }
        $viejo = ' ' . clave_comparable($f['valor']) . ' ';
        if (str_contains($viejo, $nuevo) || str_contains($nuevo, $viejo)) {
            return $f['valor'];
        }
    }
    return null;
}

// ---------------------------------------------------------------------
// VR-8 · Descartes. Toda afirmación rechazada queda en candidato_afirmacion
// (vista registro_descartes) con la regla que la rechazó y su motivo.
// ---------------------------------------------------------------------
function vr8_registrar_descarte(int $extraccionId, int $orden, string $regla, string $motivo, $candidato): void
{
    db()->prepare("INSERT INTO candidato_afirmacion (extraccion_id, orden, decision, regla, motivo, candidato_json)
                   VALUES (?, ?, 'descartada', ?, ?, ?)")
        ->execute(array_values(vr8_fila_descarte($extraccionId, $orden, $regla, $motivo, $candidato)));
}

// Enmienda D6-01: la fila que VR-8 guarda, armada sin tocar la base (se prueba con PHPUnit).
// Toda fila de descarte lleva la regla, un motivo no vacío (≤ 500 caracteres) y el candidato original.
function vr8_fila_descarte(int $extraccionId, int $orden, string $regla, string $motivo, $candidato): array
{
    if (trim($regla) === '' || trim($motivo) === '') {
        throw new InvalidArgumentException('VR-8: un descarte siempre lleva la regla que lo rechazó y su motivo.');
    }
    return [
        'extraccion_id'  => $extraccionId,
        'orden'          => $orden,
        'regla'          => $regla,
        'motivo'         => mb_substr($motivo, 0, 500),
        'candidato_json' => is_string($candidato) ? $candidato : json_encode($candidato, JSON_UNESCAPED_UNICODE),
    ];
}

function registrar_aceptada(int $extraccionId, int $orden, string $regla, string $motivo, array $candidato, int $afirmacionId): void
{
    db()->prepare("INSERT INTO candidato_afirmacion (extraccion_id, orden, decision, regla, motivo, candidato_json, afirmacion_id)
                   VALUES (?, ?, 'aceptada', ?, ?, ?, ?)")
        ->execute([$extraccionId, $orden, $regla, mb_substr($motivo, 0, 500), json_encode($candidato, JSON_UNESCAPED_UNICODE), $afirmacionId]);
}

// ---------------------------------------------------------------------
// Registros: cargo, persona y vínculo (código, sin IA)
// ---------------------------------------------------------------------

// Clasifica un título en familia y nivel por palabras clave. null = pendiente.
function clasificar_cargo(string $titulo): array
{
    $t = clave_comparable($titulo);
    $familia = null;
    if (preg_match('/contrat|contract/', $t)) {
        $familia = 'contratos';
    } elseif (preg_match('/compra|comprador|abastec|adquisic|procure|purchas|buyer|supply|suministro|logistic|almacen|inventar|warehouse/', $t)) {
        $familia = 'compras_bienes';
    } elseif (preg_match('/manten|planta|confiabil|maintenance|reliab|\bplant\b/', $t)) {
        $familia = 'usuario_tecnico';
    }
    $nivel = null;
    if (preg_match('/\bgerente\b|\bgerencia\b|\bmanager\b|\bdirector/', $t)) {
        $nivel = 'gerencia';
    } elseif (preg_match('/\bjef|superintend|\bhead\b|\blead\b/', $t)) {
        $nivel = 'jefatura';
    } elseif (preg_match('/comprador|analista|especialista|specialist|buyer|analyst|ingenier|engineer|asistente|coordinador|planner|planificador/', $t)) {
        $nivel = 'profesional';
    }
    return [$familia, $nivel];
}

// Idioma de un título cuando el modelo no lo da directamente.
function idioma_de_titulo(string $titulo): string
{
    if (preg_match('/[áéíóúñ]/iu', $titulo) || preg_match('/\b(de|del|la|el|y)\b/i', $titulo)) {
        return 'es';
    }
    return preg_match('/\b(manager|specialist|senior|head|contracts?|supply|chain|buyer|superintendent|procurement|analyst|engineer|director|lead|officer)\b/i', $titulo) ? 'en' : 'es';
}

function buscar_cargo(int $orgId, string $nombre): ?array
{
    $k = clave_comparable($nombre);
    foreach (q('SELECT * FROM cargo WHERE organizacion_id = ?', [$orgId]) as $c) {
        if (clave_comparable($c['titulo_original']) === $k || ($c['titulo_traduccion'] !== null && clave_comparable($c['titulo_traduccion']) === $k)) {
            return $c;
        }
    }
    return null;
}

// Cargo ya registrado cuyo título aparece dentro del texto literal (el más largo).
function buscar_cargo_en_literal(int $orgId, string $literal): ?array
{
    $lit = ' ' . clave_comparable($literal) . ' ';
    $mejor = null;
    foreach (q('SELECT * FROM cargo WHERE organizacion_id = ?', [$orgId]) as $c) {
        $k = clave_comparable($c['titulo_original']);
        if ($k !== '' && str_contains($lit, ' ' . $k . ' ') && (!$mejor || strlen($k) > strlen(clave_comparable($mejor['titulo_original'])))) {
            $mejor = $c;
        }
    }
    return $mejor;
}

function sin_prefijo_demo(string $s): string
{
    return preg_replace('/^demo\s+/', '', clave_comparable($s));
}

function buscar_persona(string $nombre): ?array
{
    $k = sin_prefijo_demo($nombre);
    foreach (q('SELECT * FROM persona') as $p) {
        if (sin_prefijo_demo($p['nombre_mostrado']) === $k) {
            return $p;
        }
    }
    return null;
}

function siguiente_codigo(string $tabla, string $prefijo, int $digitos): string
{
    $max = 0;
    foreach (q("SELECT codigo FROM $tabla WHERE codigo LIKE ?", [$prefijo . '%']) as $r) {
        $n = substr($r['codigo'], strlen($prefijo));
        if (ctype_digit($n)) $max = max($max, (int)$n);
    }
    return $prefijo . str_pad((string)($max + 1), $digitos, '0', STR_PAD_LEFT);
}

// Busca o crea el cargo. Todo lo que se extrae de una fuente simulada hereda el código DEMO-.
function obtener_cargo(int $orgId, array $fuente, string $titulo, ?string $idioma, ?string $traduccion): int
{
    if ($c = buscar_cargo($orgId, $titulo)) {
        return (int)$c['id'];
    }
    $simulado = (int)$fuente['es_simulada'] === 1;
    [$familia, $nivel] = clasificar_cargo($titulo);
    $idioma = $idioma ?? idioma_de_titulo($titulo);
    db()->prepare('INSERT INTO cargo (codigo, es_simulado, organizacion_id, sede_id, familia_codigo, nivel_codigo, titulo_original, idioma_titulo, titulo_traduccion)
                   VALUES (?, ?, ?, NULL, ?, ?, ?, ?, ?)')
        ->execute([$simulado ? siguiente_codigo('cargo', 'DEMO-C', 2) : null, $simulado ? 1 : 0, $orgId, $familia, $nivel,
                   normalizar_espacios($titulo), $idioma, $idioma === 'en' ? $traduccion : null]);
    return (int)db()->lastInsertId();
}

// Busca o crea la persona. El extractor solo crea personas simuladas (DEMO-): ninguna persona real entra a la base (INV-8).
function obtener_persona(array $fuente, string $nombre): int
{
    if ($p = buscar_persona($nombre)) {
        return (int)$p['id'];
    }
    if ((int)$fuente['es_simulada'] !== 1) {
        throw new Descarte('INV-8', 'La fuente es real: el extractor no registra personas reales (Ley N.° 29733).');
    }
    db()->prepare('INSERT INTO persona (codigo, nombre_mostrado, es_simulada) VALUES (?, ?, 1)')
        ->execute([siguiente_codigo('persona', 'DEMO-', 3), normalizar_espacios($nombre)]);
    return (int)db()->lastInsertId();
}

function asegurar_vinculo(int $personaId, int $orgId, int $cargoId): void
{
    if (!q1('SELECT id FROM vinculo WHERE persona_id = ? AND cargo_id = ?', [$personaId, $cargoId])) {
        db()->prepare('INSERT INTO vinculo (persona_id, organizacion_id, cargo_id) VALUES (?, ?, ?)')->execute([$personaId, $orgId, $cargoId]);
    }
}

// ---------------------------------------------------------------------
// Orquestador: llama al extractor, aplica VR-1 … VR-8 y guarda.
// Devuelve el id de la extracción (para mostrar aceptadas y descartadas).
// ---------------------------------------------------------------------
function procesar_fuente(int $fuenteId, int $expedienteId, ?callable $llamada = null): int
{
    $fuente = q1('SELECT * FROM fuente WHERE id = ?', [$fuenteId]);
    if (!$fuente || trim((string)$fuente['contenido_texto']) === '') {
        throw new RuntimeException('INV-1: elija una fuente registrada que tenga texto.');
    }
    $exp = q1('SELECT * FROM expediente WHERE id = ?', [$expedienteId]);
    if (!$exp) {
        throw new RuntimeException('No hay expediente activo.');
    }
    $texto = $fuente['contenido_texto'];
    $version = version_prompt();
    $sistema = cargar_prompt($version);
    $llamada = $llamada ?? fn() => llamar_modelo($sistema, $texto);

    // VR-1: un intento y, si la respuesta no cumple el esquema, UN solo reintento.
    $intentos = 0;
    $datos = null;
    $errores = [];
    $resp = ['texto' => '', 'proveedor' => 'gemini', 'modelo' => env('GEMINI_MODELO', 'gemini-3.5-flash-lite')];
    try {
        while ($intentos < 2) {
            $intentos++;
            $resp = $llamada();
            $datos = parsear_respuesta($resp['texto']);
            $errores = $datos === null ? ['La respuesta no es JSON válido.'] : vr1_esquema($datos);
            if (!$errores) break;
        }
    } catch (ErrorProveedorIA $e) {
        db()->prepare("INSERT INTO extraccion (expediente_id, fuente_id, prompt_version, proveedor, modelo, intentos, resultado, error)
                       VALUES (?, ?, ?, ?, ?, ?, 'error_api', ?)")
            ->execute([$expedienteId, $fuenteId, $version, $resp['proveedor'], $resp['modelo'], max(1, $intentos), mb_substr($e->getMessage(), 0, 500)]);
        return (int)db()->lastInsertId();
    }

    $instrucciones = $errores ? [] : unir_instrucciones($datos['instrucciones_detectadas'], detectar_instrucciones_codigo($texto));
    db()->prepare('INSERT INTO extraccion (expediente_id, fuente_id, prompt_version, proveedor, modelo, intentos, resultado, propuestas, instrucciones_detectadas, respuesta_modelo)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$expedienteId, $fuenteId, $version, $resp['proveedor'], $resp['modelo'], $intentos,
                   $errores ? 'esquema_invalido' : 'procesada', $errores ? 0 : count($datos['afirmaciones']),
                   json_encode($instrucciones, JSON_UNESCAPED_UNICODE), mb_substr($resp['texto'], 0, 60000)]);
    $extId = (int)db()->lastInsertId();

    if ($errores) {
        // VR-1 tras el reintento: se rechaza la respuesta completa y queda en el registro de descartes.
        vr8_registrar_descarte($extId, 0, 'VR-1', 'La respuesta no cumple el esquema tras ' . $intentos . ' intentos: ' . implode(' ', $errores), mb_substr($resp['texto'], 0, 60000));
        db()->prepare('UPDATE extraccion SET descartadas = 1 WHERE id = ?')->execute([$extId]);
        return $extId;
    }

    $candidatos = $datos['afirmaciones'];
    foreach ($candidatos as &$c) {
        foreach (['sujeto', 'valor', 'texto_literal'] as $campo) $c[$campo] = normalizar_espacios($c[$campo]);
        if (is_string($c['traduccion_es'])) $c['traduccion_es'] = normalizar_espacios($c['traduccion_es']) ?: null;
    }
    unset($c);

    // Primero los candidatos cuyo sujeto aparece tal cual en la fuente: así un título inferido
    // («Superintendente…») se cuelga del cargo literal («Superintendencia…») ya registrado.
    $orden = array_keys($candidatos);
    usort($orden, fn($a, $b) => [!contiene_literal($texto, $candidatos[$a]['sujeto'], true), $a] <=> [!contiene_literal($texto, $candidatos[$b]['sujeto'], true), $b]);

    $orgId = (int)$exp['organizacion_id'];
    $aceptadas = 0;
    $descartadas = 0;
    foreach ($orden as $i) {
        $c = $candidatos[$i];
        $n = $i + 1;
        $pdo = db();
        $pdo->beginTransaction();
        try {
            [$regla, $motivo, $afId] = verificar_y_guardar($c, $candidatos, $instrucciones, $fuente, $texto, $expedienteId, $orgId, $extId);
            registrar_aceptada($extId, $n, $regla, $motivo, $c, $afId);
            $pdo->commit();
            $aceptadas++;
        } catch (Descarte $d) {
            $pdo->rollBack();                      // nada de lo creado para este candidato queda en la base
            vr8_registrar_descarte($extId, $n, $d->regla, $d->getMessage(), $c);
            $descartadas++;
        } catch (PDOException $e) {
            $pdo->rollBack();                      // la base rechazó la escritura (disparador o CHECK)
            vr8_registrar_descarte($extId, $n, 'BD', 'La base de datos rechazó la afirmación: ' . ($e->errorInfo[2] ?? $e->getMessage()), $c);
            $descartadas++;
        }
    }
    db()->prepare('UPDATE extraccion SET aceptadas = ?, descartadas = ? WHERE id = ?')->execute([$aceptadas, $descartadas, $extId]);
    return $extId;
}

// Aplica las reglas a un candidato y, si pasa, lo guarda. Lanza Descarte con la regla que lo rechaza.
// Devuelve [regla que fijó el estado, motivo legible, id de la afirmación].
function verificar_y_guardar(array $c, array $todos, array $instrucciones, array $fuente, string $texto, int $expId, int $orgId, int $extId): array
{
    if ($m = vr6_instruccion_incrustada($c, $instrucciones, $texto)) {
        throw new Descarte('VR-6', $m);
    }
    if (!vr2_literalidad($c, $texto)) {
        throw new Descarte('VR-2', 'El texto literal no aparece en la fuente.');
    }
    if ($m = vr5_experiencia_vacante($c, $todos)) {
        throw new Descarte('VR-5', $m);
    }
    $sugerido = vr3_es_sugerido($c, $texto);
    [$estado, $vigencia] = vr4_estado_vigencia($fuente, $sugerido);

    // Sujeto de la afirmación (se crean el cargo, la persona y el vínculo que hagan falta).
    $sujetoTexto = $c['sujeto'];
    $valor = $c['valor'];
    $idioma = $c['idioma'];
    $traduccion = $idioma === 'en' ? $c['traduccion_es'] : null;

    if ($c['atributo'] === 'vinculo' || $c['sujeto_tipo'] === 'persona') {
        // Persona: la afirmación siempre se guarda sobre la persona (un vínculo es persona → cargo).
        $nombrePersona = ($c['sujeto_tipo'] === 'cargo' && $c['atributo'] === 'vinculo') ? $c['valor'] : $c['sujeto'];
        if ($c['sujeto_tipo'] === 'organizacion') {
            $nombrePersona = $c['valor'];
        }
        if (!contiene_literal($texto, $nombrePersona, true)) {
            throw new Descarte('VR-2', "La persona «{$nombrePersona}» no aparece en la fuente.");
        }
        $sujetoTipo = 'persona';
        $sujetoId = obtener_persona($fuente, $nombrePersona);
        $sujetoTexto = $nombrePersona;
        if ($c['atributo'] === 'vinculo') {
            $nombreCargo = $c['sujeto_tipo'] === 'cargo' ? $c['sujeto'] : $c['valor'];
            if ($c['sujeto_tipo'] !== 'organizacion') {
                if (!contiene_literal($texto, $nombreCargo, true) && !buscar_cargo($orgId, $nombreCargo)) {
                    throw new Descarte('VR-2', "El cargo «{$nombreCargo}» del vínculo no aparece en la fuente.");
                }
                $cargoId = obtener_cargo($orgId, $fuente, $nombreCargo, $c['sujeto_tipo'] === 'persona' ? $idioma : null, $traduccion);
                asegurar_vinculo($sujetoId, $orgId, $cargoId);
                $valor = $nombreCargo;
            }
        }
    } elseif ($c['sujeto_tipo'] === 'cargo' && !es_area_sin_cargo($c, $orgId)) {
        $cargo = null;
        if (contiene_literal($texto, $c['sujeto'], true)) {
            $nombreCargo = $c['sujeto'];
        } elseif ($cargo = buscar_cargo_en_literal($orgId, $c['texto_literal'])) {
            $nombreCargo = $cargo['titulo_original'];   // título inferido: se cuelga del cargo literal ya registrado
        } elseif ($c['atributo'] === 'titulo' && contiene_literal($texto, $c['valor'], true)) {
            $nombreCargo = $c['valor'];
        } else {
            throw new Descarte('VR-2', "El cargo «{$c['sujeto']}» no aparece en la fuente ni corresponde a un cargo registrado.");
        }
        $esSuTitulo = $c['atributo'] === 'titulo' && clave_comparable($c['valor']) === clave_comparable($nombreCargo);
        $sujetoTipo = 'cargo';
        $sujetoId = $cargo ? (int)$cargo['id'] : obtener_cargo($orgId, $fuente, $nombreCargo, $esSuTitulo ? $idioma : null, $esSuTitulo ? $traduccion : null);
        $sujetoTexto = $nombreCargo;
    } else {
        $sujetoTipo = 'organizacion';
        $sujetoId = $orgId;
    }

    // VR-7: misma afirmación de la misma fuente → no se inserta (cero altas al reprocesar).
    $clave = vr7_clave($expId, $sujetoTipo, $sujetoId, $sujetoTexto, $c['atributo'], $valor, (int)$fuente['id']);
    if (vr7_ya_existe($clave)) {
        throw new Descarte('VR-7', 'Ya existe: mismo sujeto, atributo, valor y fuente.');
    }
    if ($igual = vr7_valor_equivalente($expId, $sujetoTipo, $sujetoId, $sujetoTexto, $c['atributo'], $valor, (int)$fuente['id'])) {
        throw new Descarte('VR-7', "Ya existe con un valor equivalente («{$igual}»): mismo sujeto, atributo y fuente.");
    }

    db()->prepare("INSERT INTO afirmacion (expediente_id, sujeto_tipo, sujeto_id, sujeto_texto, atributo, valor, texto_literal, idioma, traduccion_es,
                                           fuente_id, estado_evidencia, estado_vigencia, version, es_historico, reemplaza_a_id, origen, extraccion_id, clave_idempotencia)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 0, NULL, 'extractor', ?, ?)")
        ->execute([$expId, $sujetoTipo, $sujetoId, $sujetoTexto, $c['atributo'], $valor, $c['texto_literal'], $idioma, $traduccion,
                   (int)$fuente['id'], $estado, $vigencia, $extId, $clave]);
    $afId = (int)db()->lastInsertId();

    if ($sugerido) {
        $por = $c['es_inferencia'] ? 'el modelo la marcó como inferencia' : 'el título no aparece literal en la fuente';
        return ['VR-3', "Sugerido por PREVERIX: $por.", $afId];
    }
    $tipos = ['oficial_cliente' => 'fuente oficial del cliente', 'declaracion_profesional' => 'declaración del profesional', 'tercero' => 'tercero'];
    $vig = $fuente['fecha_dato'] === null ? 'vigencia pendiente (la fuente no tiene fecha del dato)' : 'vigente con evidencia (fecha del dato ' . $fuente['fecha_dato'] . ')';
    return ['VR-4', 'Estado por tipo de fuente: ' . $tipos[$fuente['categoria_fuente']] . '; ' . $vig . '.', $afId];
}
