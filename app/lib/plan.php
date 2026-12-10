<?php
// =====================================================================
// Validación y guardado del plan R01 (Documento 5, §4.4 y §6).
// El modelo PROPONE el JSON; este código lo REVISA antes de mostrarlo.
// Si falta una cita o se mezclan pertinencia y confianza, se rechaza.
// Solo guardar_plan_aceptado() escribe, y solo cuando la persona pulsa «Aceptar plan».
// =====================================================================
require_once __DIR__ . '/auditor.php';
require_once __DIR__ . '/vistas.php';

const ADVERTENCIA_PLAN = 'El plan no garantiza una solicitud de cotización.';
const ESTADOS_EVIDENCIA_CODIGOS = ['confirmado_cliente', 'declarado_profesional', 'corroborado_independiente',
    'reportado_tercero', 'sugerido_preverix', 'pendiente_conflicto', 'validado_usuario'];
const NIVELES_PERTINENCIA = ['alta', 'media', 'baja'];

// Busca el bloque JSON del plan dentro de la respuesta del agente.
// Devuelve [texto_sin_json, json_crudo|null].
function separar_plan(string $respuesta): array
{
    if (preg_match('/```(?:json)?\s*(\{.*?"plan_r01".*?\})\s*```/su', $respuesta, $m)) {
        return [trim(str_replace($m[0], '', $respuesta)), $m[1]];
    }
    $ini = strpos($respuesta, '{');
    if ($ini !== false && strpos($respuesta, '"plan_r01"') !== false) {
        $fin = strrpos($respuesta, '}');
        return [trim(substr($respuesta, 0, $ini)), substr($respuesta, $ini, $fin - $ini + 1)];
    }
    return [$respuesta, null];
}

/**
 * Valida el plan en código. Devuelve ['ok' => bool, 'errores' => [...], 'plan' => array|null].
 * Reglas (cada una con su código para la bitácora y las pruebas):
 *   PL-1 JSON válido con plan_r01, vacios_que_limitan_el_plan y advertencia.
 *   PL-2 Entre 5 y 8 pasos numerados 1..n.
 *   PL-3 Cada paso trae accion, cargo_o_canal y hito válido; los seis hitos están cubiertos.
 *   PL-4 Cita: al menos una afirmación AF-n existente, vigente y del expediente.
 *   PL-5 Pertinencia ∈ {alta, media, baja}; confianza ∈ estados de evidencia (no se mezclan).
 *   PL-6 La confianza es el estado de evidencia de una afirmación citada (no la inventa el modelo).
 *   PL-7 Evidencia sugerida o pendiente ⇒ es_verificacion = true.
 *   PL-8 Canal oficial: sin correos, teléfonos ni redes sociales; un código de cargo debe existir.
 *   PL-9 Lo simulado se nombra como simulado.
 *   PL-10 Advertencia textual; si el auditor tiene vacíos, el plan los declara.
 */
function validar_plan(string $json, int $expId): array
{
    // Datos de la base para comprobar citas (conexión de solo lectura)
    $afsBase = [];
    foreach (ql("SELECT a.id, a.estado_evidencia, a.es_historico, a.sujeto_tipo, a.sujeto_id, f.es_simulada AS fuente_simulada,
                        CASE a.sujeto_tipo
                          WHEN 'cargo'   THEN (SELECT es_simulado FROM cargo WHERE id = a.sujeto_id)
                          WHEN 'persona' THEN (SELECT es_simulada FROM persona WHERE id = a.sujeto_id)
                          ELSE 0 END AS sujeto_simulado
                   FROM afirmacion a JOIN fuente f ON f.id = a.fuente_id WHERE a.expediente_id = ?", [$expId]) as $a) {
        $afsBase[codigo_afirmacion((int)$a['id'])] = $a;
    }
    $cargosBase = [];
    foreach (ql('SELECT id, codigo, es_simulado FROM cargo') as $c) {
        $cargosBase[strtoupper(codigo_cargo($c))] = $c;
    }
    return validar_plan_datos($json, $afsBase, $cargosBase, fn() => auditar($expId)['total_vacios']);
}

/**
 * Enmienda D6-03: las reglas PL-1 … PL-10 sin conexión a la base, para probarlas con PHPUnit.
 * @param array    $afsBase     'AF-n' => [estado_evidencia, es_historico, fuente_simulada, sujeto_simulado]
 * @param array    $cargosBase  'DEMO-C01' / 'CARGO-n' => [id, codigo, es_simulado]
 * @param callable $totalVacios devuelve cuántos vacíos reporta el auditor (solo se llama si el plan no declara ninguno)
 */
function validar_plan_datos(string $json, array $afsBase, array $cargosBase, callable $totalVacios): array
{
    $err = [];
    $plan = json_decode($json, true);
    if (!is_array($plan) || !isset($plan['plan_r01']) || !is_array($plan['plan_r01'])) {
        return ['ok' => false, 'errores' => ['PL-1: la respuesta no es un JSON con la clave «plan_r01».'], 'plan' => null];
    }
    foreach (['vacios_que_limitan_el_plan', 'advertencia'] as $k) {
        if (!array_key_exists($k, $plan)) {
            $err[] = "PL-1: falta la clave «{$k}».";
        }
    }
    $pasos = $plan['plan_r01'];
    $n = count($pasos);
    if ($n < 5 || $n > 8) {
        $err[] = "PL-2: el plan tiene $n pasos; deben ser entre 5 y 8.";
    }

    $hitosVistos = [];
    foreach ($pasos as $i => $p) {
        $num = $i + 1;
        $et = "Paso $num";
        if (!is_array($p)) {
            $err[] = "PL-1: $et no es un objeto.";
            continue;
        }
        if ((int)($p['paso'] ?? 0) !== $num) {
            $err[] = "PL-2: $et trae el número «" . ($p['paso'] ?? '—') . "»; los pasos se numeran 1, 2, 3… en orden.";
        }
        foreach (['accion', 'cargo_o_canal'] as $k) {
            if (!is_string($p[$k] ?? null) || trim($p[$k]) === '') {
                $err[] = "PL-3: $et no trae «{$k}».";
            }
        }
        $hito = $p['hito'] ?? '';
        if (!isset(HITOS_R01[$hito])) {
            $err[] = "PL-3: $et tiene el hito «" . (is_string($hito) ? $hito : '?') . "», que no es uno de los seis de R01.";
        } else {
            $hitosVistos[$hito] = true;
        }

        // PL-5 · pertinencia y confianza separadas
        $pert = $p['pertinencia'] ?? null;
        $conf = $p['confianza'] ?? null;
        if (!in_array($pert, NIVELES_PERTINENCIA, true)) {
            $err[] = "PL-5: $et tiene la pertinencia «" . (is_string($pert) ? $pert : '?') . "»; debe ser alta, media o baja.";
        }
        if (in_array($conf, NIVELES_PERTINENCIA, true)) {
            $err[] = "PL-5: $et mezcla pertinencia y confianza: la confianza «{$conf}» no es un estado de evidencia.";
        } elseif (!in_array($conf, ESTADOS_EVIDENCIA_CODIGOS, true)) {
            $err[] = "PL-5: $et tiene la confianza «" . (is_string($conf) ? $conf : '?') . "», que no es un estado de evidencia.";
        }

        // PL-4 · citas
        $citas = $p['afirmaciones_citadas'] ?? null;
        $estadosCitados = [];
        $simuladoReal = false;
        if (!is_array($citas) || count($citas) === 0) {
            $err[] = "PL-4: $et no cita ninguna afirmación; sin cita la recomendación no se muestra.";
        } else {
            foreach ($citas as $cod) {
                $cod = strtoupper(trim((string)$cod));
                $a = $afsBase[$cod] ?? null;
                if (!$a) {
                    $err[] = "PL-4: $et cita «{$cod}», que no existe en el expediente.";
                    continue;
                }
                if ((int)$a['es_historico'] === 1) {
                    $err[] = "PL-4: $et cita «{$cod}», que es una versión histórica.";
                }
                $estadosCitados[] = $a['estado_evidencia'];
                $simuladoReal = $simuladoReal || (int)$a['fuente_simulada'] === 1 || (int)$a['sujeto_simulado'] === 1;
            }
            // PL-6 · la confianza sale del estado de evidencia citado
            if ($estadosCitados && in_array($conf, ESTADOS_EVIDENCIA_CODIGOS, true) && !in_array($conf, $estadosCitados, true)) {
                $err[] = "PL-6: $et declara la confianza «{$conf}», pero las afirmaciones citadas están en «" . implode('», «', array_unique($estadosCitados)) . "».";
            }
        }

        // PL-7 · evidencia débil ⇒ verificación
        if (!is_bool($p['es_verificacion'] ?? null) || !is_bool($p['simulado'] ?? null)) {
            $err[] = "PL-1: $et debe traer es_verificacion y simulado como true o false.";
        }
        if (in_array($conf, ['sugerido_preverix', 'pendiente_conflicto'], true) && ($p['es_verificacion'] ?? null) !== true) {
            $err[] = "PL-7: $et se apoya en evidencia «{$conf}»: debe proponerse como tarea de verificación, no como contacto.";
        }

        // PL-8 · canal oficial y cargos existentes
        $texto = ($p['cargo_o_canal'] ?? '') . ' ' . ($p['accion'] ?? '');
        if (preg_match('/[\w.+-]+@[\w-]+\.[\w.]+/u', $texto)) {
            $err[] = "PL-8: $et contiene un correo; el agente no adivina correos.";
        }
        if (preg_match('/linked\s*in|facebook|instagram|whats\s*app|twitter|tik\s*tok|\bx\.com\b|redes sociales|mensaje directo/iu', $texto)) {
            $err[] = "PL-8: $et propone redes sociales; el canal de entrada es el oficial que consta en la base.";
        }
        if (preg_match('/(?:\+?\d[\d\s-]{7,}\d)/u', $p['cargo_o_canal'] ?? '')) {
            $err[] = "PL-8: $et contiene un número de teléfono.";
        }
        if (preg_match_all('/\b(DEMO-C\d+|CARGO-\d+)\b/i', $p['cargo_o_canal'] ?? '', $mm)) {
            foreach ($mm[1] as $codCargo) {
                $c = $cargosBase[strtoupper($codCargo)] ?? null;
                if (!$c) {
                    $err[] = "PL-8: $et nombra el cargo «{$codCargo}», que no existe en la base.";
                } elseif ((int)$c['es_simulado'] === 1) {
                    $simuladoReal = true;
                }
            }
        }

        // PL-9 · lo simulado se nombra como simulado
        if ($simuladoReal && ($p['simulado'] ?? null) !== true) {
            $err[] = "PL-9: $et usa un registro o una fuente simulados (DEMO-) y no lo marca como simulado.";
        }
    }

    $faltan = array_diff(array_keys(HITOS_R01), array_keys($hitosVistos));
    if ($faltan) {
        $err[] = 'PL-3: el plan no cubre los hitos: ' . implode(', ', array_map(fn($h) => HITOS_R01[$h], $faltan)) . '.';
    }
    if (($plan['advertencia'] ?? null) !== ADVERTENCIA_PLAN) {
        $err[] = 'PL-10: la advertencia debe decir exactamente «' . ADVERTENCIA_PLAN . '»';
    }
    if (!is_array($plan['vacios_que_limitan_el_plan'] ?? null)) {
        $err[] = 'PL-1: «vacios_que_limitan_el_plan» debe ser una lista.';
    } elseif (count($plan['vacios_que_limitan_el_plan']) === 0 && $totalVacios() > 0) {
        $err[] = 'PL-10: el auditor reporta vacíos y el plan no declara ninguno en «vacios_que_limitan_el_plan».';
    }

    return ['ok' => !$err, 'errores' => $err, 'plan' => $plan];
}

// Confianza alta/media/baja de la tabla accion: se DERIVA del estado de evidencia (no la decide el modelo).
function confianza_desde_estado(string $estado): string
{
    if (in_array($estado, EVIDENCIA_CLIENTE, true)) {
        return 'alta';
    }
    return in_array($estado, EVIDENCIA_DEBIL, true) ? 'baja' : 'media';
}

/**
 * Guarda el plan que la persona aceptó: una fila en plan_r01 y una acción «pendiente» por paso.
 * Vuelve a validar antes de escribir (el plan pudo quedar desactualizado).
 */
function guardar_plan_aceptado(int $expId, string $json, array $meta): int
{
    $v = validar_plan($json, $expId);
    if (!$v['ok']) {
        throw new RuntimeException('El plan ya no pasa la validación: ' . implode(' ', $v['errores']));
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare("INSERT INTO plan_r01 (expediente_id, estado, plan_json, prompt_version, proveedor, modelo, aceptado_en)
                       VALUES (?, 'aceptado', ?, ?, ?, ?, NOW())")
            ->execute([$expId, json_encode($v['plan'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), $meta['prompt_version'], $meta['proveedor'], $meta['modelo']]);
        $planId = (int)$pdo->lastInsertId();
        $st = $pdo->prepare("INSERT INTO accion (expediente_id, plan_id, paso_orden, hito, descripcion, cargo_id, responsable, fecha_prevista,
                                                 canal, pertinencia, confianza, confianza_evidencia, fuente_ids, afirmaciones_citadas,
                                                 es_verificacion, es_simulado, estado)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pendiente')");
        foreach ($v['plan']['plan_r01'] as $p) {
            $citas = array_map(fn($c) => strtoupper(trim($c)), $p['afirmaciones_citadas']);
            $ids = array_map(fn($c) => (int)substr($c, 3), $citas);
            $fuentes = q('SELECT DISTINCT fuente_id FROM afirmacion WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids);
            $cargoId = null;
            if (preg_match('/\b(DEMO-C\d+)\b/i', $p['cargo_o_canal'], $m)) {
                $cargoId = q1('SELECT id FROM cargo WHERE codigo = ?', [strtoupper($m[1])])['id'] ?? null;
            } elseif (preg_match('/\bCARGO-(\d+)\b/i', $p['cargo_o_canal'], $m)) {
                $cargoId = (int)$m[1];
            }
            $st->execute([
                $expId, $planId, (int)$p['paso'], $p['hito'], $p['accion'], $cargoId,
                'Equipo comercial del proveedor (por asignar)', date('Y-m-d', strtotime('+' . (7 * (int)$p['paso']) . ' days')),
                mb_substr($p['cargo_o_canal'], 0, 250), $p['pertinencia'], confianza_desde_estado($p['confianza']), $p['confianza'],
                implode(',', array_column($fuentes, 'fuente_id')), implode(',', $citas),
                $p['es_verificacion'] ? 1 : 0, $p['simulado'] ? 1 : 0,
            ]);
        }
        $pdo->commit();
        return $planId;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}
