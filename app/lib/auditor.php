<?php
// =====================================================================
// Auditor de vacíos (Documento 5, §3) · contrato auditor_salida_v2 (design.md §9)
//
// Es CÓDIGO SIN IA: recorre las nueve celdas de la matriz familia × nivel,
// cuenta las afirmaciones vigentes de cada celda y su estado, y aplica las
// cinco reglas de estado_celda(). Ningún modelo decide si una celda está cubierta.
// Lee con la conexión de solo lectura (usuario preverix_mcp, solo SELECT).
// =====================================================================
require_once __DIR__ . '/db.php';

// Frase obligatoria y textual (Documento 5, §3, «Regla de cierre»).
const FRASE_CIERRE = 'Sin vacíos detectados en las fuentes registradas; esto no prueba que no existan otros cargos';
const LEYENDA_COBERTURA = 'Cobertura parcial: lo no encontrado no demuestra inexistencia';

const ESTADOS_CELDA = [
    'no_aplica'                 => 'No aplica',
    'sin_evidencia'             => 'Sin evidencia',
    'solo_sugerida'             => 'Solo sugerida',
    'evidencia_parcial'         => 'Evidencia parcial',
    'con_evidencia_cliente'     => 'Con evidencia del cliente',
];

// Estados que cuentan como vacío (Documento 5, §3).
const ESTADOS_CON_VACIO = ['sin_evidencia', 'solo_sugerida', 'evidencia_parcial'];

const EVIDENCIA_DEBIL   = ['sugerido_preverix', 'pendiente_conflicto'];
const EVIDENCIA_CLIENTE = ['confirmado_cliente', 'corroborado_independiente'];

// Código legible de una afirmación (lo citan el auditor, el agente y el plan).
function codigo_afirmacion(int $id): string
{
    return 'AF-' . $id;
}

// Código legible de un cargo: su código DEMO- o CARGO-<id> si es real sin código.
function codigo_cargo(array $c): string
{
    return $c['codigo'] ?: ('CARGO-' . (int)$c['id']);
}

/**
 * REGLA DEL AUDITOR · decide el estado de una celda solo con conteos.
 *   1. No aplica          → la celda se marcó como no aplicable.
 *   2. Sin evidencia      → ninguna afirmación vigente apunta a un cargo de la celda.
 *   3. Con evidencia del cliente → al menos una «Confirmado por el cliente» o
 *                           «Corroborado por fuentes independientes» con vigencia «vigente con evidencia».
 *   4. Solo sugerida      → TODAS están en «Sugerido por PREVERIX» o «Pendiente o en conflicto».
 *   5. Evidencia parcial  → hay al menos una de tercero, del profesional o del usuario
 *                           (o una del cliente aún sin vigencia), pero ninguna cumple la regla 3.
 * @param array $afs filas con estado_evidencia y estado_vigencia (solo versiones vigentes)
 */
function estado_celda(bool $aplica, array $afs): string
{
    if (!$aplica) {
        return 'no_aplica';
    }
    if (count($afs) === 0) {
        return 'sin_evidencia';
    }
    foreach ($afs as $a) {
        if (in_array($a['estado_evidencia'], EVIDENCIA_CLIENTE, true) && $a['estado_vigencia'] === 'vigente_con_evidencia') {
            return 'con_evidencia_cliente';
        }
    }
    $debiles = array_filter($afs, fn($a) => in_array($a['estado_evidencia'], EVIDENCIA_DEBIL, true));
    if (count($debiles) === count($afs)) {
        return 'solo_sugerida';
    }
    return 'evidencia_parcial';
}

// Afirmaciones vigentes (no históricas) que apuntan a cargos: directamente, a través
// de la persona vinculada al cargo o a través del vínculo.
function afirmaciones_por_cargo(int $expId): array
{
    $base = 'SELECT a.id, a.atributo, a.estado_evidencia, a.estado_vigencia, a.sujeto_tipo, c.id AS cargo_id,
                    c.familia_codigo, c.nivel_codigo
               FROM afirmacion a %s
              WHERE a.es_historico = 0 AND a.expediente_id = ?';
    return array_merge(
        ql(sprintf($base, "JOIN cargo c ON a.sujeto_tipo = 'cargo' AND c.id = a.sujeto_id"), [$expId]),
        ql(sprintf($base, "JOIN vinculo v ON a.sujeto_tipo = 'persona' AND v.persona_id = a.sujeto_id JOIN cargo c ON c.id = v.cargo_id"), [$expId]),
        ql(sprintf($base, "JOIN vinculo v ON a.sujeto_tipo = 'vinculo' AND v.id = a.sujeto_id JOIN cargo c ON c.id = v.cargo_id"), [$expId])
    );
}

// Tarea correctiva por vacío: plantilla en código + las consultas previstas en la matriz del D0.
function tarea_correctiva(array $celda, string $estado, array $codigos, string $dominio): string
{
    $donde = [
        'compras_bienes'  => "buscar en el portal de proveedores ($dominio/proveedores) el área de compras de bienes que evalúa homologaciones y registrarla como fuente oficial",
        'contratos'       => "preguntar por el canal oficial de proveedores ($dominio/proveedores) al representante de contratación qué área administra los contratos de suministro, y registrar la respuesta como fuente",
        'usuario_tecnico' => "buscar en publicaciones oficiales del cliente ($dominio: memoria anual, noticias, avisos de empleo oficiales) el área de mantenimiento de planta que especifica materiales",
    ][$celda['familia_codigo']] ?? "buscar en el sitio oficial ($dominio) un cargo de esta celda";

    $lista = $codigos ? ' (' . implode(', ', $codigos) . ')' : '';
    switch ($estado) {
        case 'sin_evidencia':
            $t = 'Identificar un cargo de ' . $celda['familia_nombre'] . ' · ' . $celda['nivel_nombre'] . ': ' . $donde . '.';
            break;
        case 'solo_sugerida':
            $t = 'Verificar con una fuente oficial lo que hoy solo es sugerencia o está en conflicto' . $lista . ': ' . $donde . '. Hasta entonces no se contacta a nadie de esta celda.';
            break;
        default:
            $t = 'Conseguir confirmación del cliente para lo que hoy solo reporta un tercero, el profesional o el usuario' . $lista . ': ' . $donde . '.';
    }
    $consultas = array_filter([
        $celda['consulta_es'] ? 'ES: ' . $celda['consulta_es'] : null,
        $celda['consulta_en'] ? 'EN: ' . $celda['consulta_en'] : null,
    ]);
    if ($consultas) {
        $t .= ' Consultas previstas en la matriz del D0 → ' . implode(' · ', $consultas) . '.';
    } elseif ((int)$celda['es_critica'] === 1) {
        $t .= ' La celda es crítica y le falta la consulta bilingüe del D0: agréguela en la matriz.';
    }
    return $t;
}

function motivo_vacio(string $estado, array $conteo, int $nCargos): string
{
    $n = array_sum($conteo);
    switch ($estado) {
        case 'sin_evidencia':
            return $nCargos
                ? "Hay $nCargos cargo(s) registrados en la celda, pero ninguna afirmación vigente apunta a ellos."
                : 'Ninguna afirmación vigente apunta a un cargo de esta familia y este nivel.';
        case 'solo_sugerida':
            return "Las $n afirmación(es) de la celda están en «Sugerido por PREVERIX» o «Pendiente o en conflicto»: no son evidencia.";
        default:
            $partes = [];
            foreach ($conteo as $estadoEv => $k) {
                $partes[] = $k . ' «' . (ESTADOS_EVIDENCIA_TXT[$estadoEv] ?? $estadoEv) . '»';
            }
            return 'Hay evidencia de tercero, del profesional o del usuario (' . implode(', ', $partes)
                 . '), pero ninguna «Confirmado por el cliente» o «Corroborado por fuentes independientes» vigente con evidencia.';
    }
}

const ESTADOS_EVIDENCIA_TXT = [
    'confirmado_cliente'        => 'Confirmado por el cliente',
    'declarado_profesional'     => 'Declarado por el profesional',
    'corroborado_independiente' => 'Corroborado por fuentes independientes',
    'reportado_tercero'         => 'Reportado por tercero',
    'sugerido_preverix'         => 'Sugerido por PREVERIX',
    'pendiente_conflicto'       => 'Pendiente o en conflicto',
    'validado_usuario'          => 'Validado por el usuario',
];

/**
 * Ejecuta el auditor. Devuelve el contrato auditor_salida_v2.
 * $simularCobertura (prueba A2): supone en memoria una afirmación «Confirmado por el
 * cliente» vigente en cada celda aplicable. NO escribe en la base.
 */
function auditar(int $expId, bool $simularCobertura = false): array
{
    $exp = ql('SELECT e.id, o.id AS org_id, o.razon_social, o.dominio_oficial
                 FROM expediente e JOIN organizacion o ON o.id = e.organizacion_id WHERE e.id = ?', [$expId]);
    if (!$exp) {
        throw new InvalidArgumentException("No existe el expediente $expId.");
    }
    $exp = $exp[0];

    $celdas = ql('SELECT m.*, f.nombre_es AS familia_nombre, n.nombre_es AS nivel_nombre, n.orden
                    FROM celda_matriz m
                    JOIN familia_funcional f ON f.codigo = m.familia_codigo
                    JOIN nivel n ON n.codigo = m.nivel_codigo
                   WHERE m.expediente_id = ?
                   ORDER BY FIELD(m.familia_codigo, "compras_bienes", "contratos", "usuario_tecnico"), n.orden', [$expId]);
    $cargos = ql('SELECT id, codigo, es_simulado, titulo_original, familia_codigo, nivel_codigo
                    FROM cargo WHERE organizacion_id = ?', [(int)$exp['org_id']]);
    $afs = afirmaciones_por_cargo($expId);
    return construir_auditoria($exp, $celdas, $cargos, $afs, $simularCobertura);
}

/**
 * Enmienda D6-02: el cálculo del auditor sin conexión a la base, para probarlo con PHPUnit.
 * Recibe las filas ya leídas (expediente, celdas de la matriz, cargos y afirmaciones vigentes)
 * y devuelve el contrato auditor_salida_v2. auditar() solo lee la base y llama aquí.
 */
function construir_auditoria(array $exp, array $celdas, array $cargos, array $afs, bool $simularCobertura = false): array
{
    $salidaCeldas = [];
    $vacios = [];
    foreach ($celdas as $c) {
        $enCelda = fn($x) => $x['familia_codigo'] === $c['familia_codigo'] && $x['nivel_codigo'] === $c['nivel_codigo'];
        $cargosCelda = array_values(array_filter($cargos, $enCelda));
        $afsCelda = array_values(array_filter($afs, $enCelda));
        if ($simularCobertura && (int)$c['aplica'] === 1) {
            $afsCelda[] = ['id' => 0, 'estado_evidencia' => 'confirmado_cliente', 'estado_vigencia' => 'vigente_con_evidencia'];
        }

        $estado = estado_celda((int)$c['aplica'] === 1, $afsCelda);
        $conteo = [];
        foreach ($afsCelda as $a) {
            $conteo[$a['estado_evidencia']] = ($conteo[$a['estado_evidencia']] ?? 0) + 1;
        }
        $codigosDebiles = [];
        $codigosNoCliente = [];
        foreach ($afsCelda as $a) {
            if (!$a['id']) {
                continue;
            }
            if (in_array($a['estado_evidencia'], EVIDENCIA_DEBIL, true)) {
                $codigosDebiles[] = codigo_afirmacion((int)$a['id']);
            } elseif (!in_array($a['estado_evidencia'], EVIDENCIA_CLIENTE, true) || $a['estado_vigencia'] !== 'vigente_con_evidencia') {
                $codigosNoCliente[] = codigo_afirmacion((int)$a['id']);
            }
        }
        $codigosCargos = array_map('codigo_cargo', $cargosCelda);
        $nombre = $c['familia_nombre'] . ' × ' . $c['nivel_nombre'];

        $salidaCeldas[] = [
            'celda_id'        => (int)$c['id'],
            'celda'           => $nombre,
            'familia'         => $c['familia_codigo'],
            'nivel'           => $c['nivel_codigo'],
            'aplica'          => (int)$c['aplica'] === 1,
            'motivo_no_aplica'=> $c['motivo_no_aplica'],
            'prioridad'       => $c['prioridad'],
            'es_critica'      => (int)$c['es_critica'] === 1,
            'estado'          => $estado,
            'estado_texto'    => ESTADOS_CELDA[$estado],
            'cargos'          => count($cargosCelda),
            'cargos_codigos'  => $codigosCargos,
            'cargos_simulados'=> count(array_filter($cargosCelda, fn($x) => (int)$x['es_simulado'] === 1)),
            'afirmaciones'    => count(array_filter($afsCelda, fn($a) => $a['id'])),
            'conteo_por_estado' => $conteo,
        ];

        if (in_array($estado, ESTADOS_CON_VACIO, true)) {
            $codigos = $estado === 'solo_sugerida' ? $codigosDebiles : ($estado === 'evidencia_parcial' ? $codigosNoCliente : []);
            $vacios[] = [
                'celda_id'         => (int)$c['id'],
                'celda'            => $nombre,
                'familia'          => $c['familia_codigo'],
                'nivel'            => $c['nivel_codigo'],
                'prioridad'        => $c['prioridad'],
                'estado'           => $estado,
                'motivo'           => motivo_vacio($estado, $conteo, count($cargosCelda)),
                'tarea_correctiva' => tarea_correctiva($c, $estado, $codigos, $exp['dominio_oficial']),
                'cargos'           => $codigosCargos,
                'afirmaciones_a_verificar' => $codigos,
            ];
        }
    }

    return [
        'contrato'            => 'auditor_salida_v2',
        'expediente_id'       => (int)$exp['id'],
        'cliente'             => $exp['razon_social'],
        'generado_en'         => date('c'),
        'simulacion'          => $simularCobertura,
        'cobertura_declarada' => 'parcial',          // nunca «total» (R-08)
        'leyenda'             => LEYENDA_COBERTURA,
        'total_vacios'        => count($vacios),
        'celdas'              => $salidaCeldas,
        'vacios'              => $vacios,
        'mensaje_cierre'      => count($vacios) === 0 ? FRASE_CIERRE : null,
    ];
}
