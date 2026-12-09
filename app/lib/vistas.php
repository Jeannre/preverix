<?php
// Piezas de interfaz del Día 5 que comparten auditoría, mapa, agente y reporte.
require_once __DIR__ . '/ui.php';
require_once __DIR__ . '/auditor.php';

// Mapa familia × nivel (D0, sección F). Cada celda muestra cargos y afirmaciones
// y se colorea con el estado que calculó el auditor (no con otro criterio).
function render_mapa(array $aud, bool $conEnlaces = true, int $celdaActiva = 0): string
{
    $familias = [];
    $niveles = [];
    foreach ($aud['celdas'] as $c) {
        $familias[$c['familia']] = explode(' × ', $c['celda'])[0];
        $niveles[$c['nivel']] = explode(' × ', $c['celda'])[1];
    }
    $porClave = [];
    foreach ($aud['celdas'] as $c) {
        $porClave[$c['familia'] . '|' . $c['nivel']] = $c;
    }
    $html = '<table class="mapa"><thead><tr><th class="mapa-esquina">Familia \\ Nivel</th>';
    foreach ($niveles as $n) {
        $html .= '<th>' . h($n) . '</th>';
    }
    $html .= '</tr></thead><tbody>';
    foreach ($familias as $fc => $fn) {
        $html .= '<tr><th scope="row">' . h($fn) . '</th>';
        foreach ($niveles as $nc => $_) {
            $c = $porClave[$fc . '|' . $nc] ?? null;
            if (!$c) {
                $html .= '<td class="celda-mapa">—</td>';
                continue;
            }
            $cont = '<span class="celda-estado">' . h($c['estado_texto']) . '</span>'
                  . '<span class="celda-cifras"><strong>' . $c['cargos'] . '</strong> cargo(s) · <strong>' . $c['afirmaciones'] . '</strong> afirmación(es)</span>';
            if ($c['cargos_simulados'] > 0) {
                $cont .= '<span class="celda-sim">' . $c['cargos_simulados'] . ' simulado(s)</span>';
            }
            if ($c['prioridad']) {
                $cont .= '<span class="celda-prio">Prioridad ' . h($c['prioridad']) . ($c['es_critica'] ? ' · crítica' : '') . '</span>';
            } elseif (!$c['aplica']) {
                $cont .= '<span class="celda-prio">' . h($c['motivo_no_aplica'] ?? '') . '</span>';
            }
            $clase = 'celda-mapa cm-' . $c['estado'] . ($celdaActiva === $c['celda_id'] ? ' activa' : '');
            $html .= $conEnlaces
                ? '<td class="' . $clase . '"><a href="mapa.php?celda=' . $c['celda_id'] . '#detalle-celda">' . $cont . '</a></td>'
                : '<td class="' . $clase . '"><div class="celda-in">' . $cont . '</div></td>';
        }
        $html .= '</tr>';
    }
    $html .= '</tbody></table>';
    $html .= '<p class="leyenda-mapa">';
    foreach (ESTADOS_CELDA as $k => $t) {
        $html .= '<span class="ley cm-' . $k . '">' . h($t) . '</span>';
    }
    $html .= '</p>';
    return $html;
}

function render_vacios(array $aud): string
{
    $html = '<p class="leyenda-cobertura">' . h($aud['leyenda']) . '</p>';
    if ($aud['total_vacios'] === 0) {
        return $html . '<div class="aviso aviso-info cierre-auditor"><strong>' . h($aud['mensaje_cierre']) . '</strong></div>';
    }
    $html .= '<table class="tabla tabla-vacios"><thead><tr><th>Celda</th><th>Estado</th><th>Motivo</th><th>Tarea correctiva</th></tr></thead><tbody>';
    foreach ($aud['vacios'] as $v) {
        $html .= '<tr><td><strong>' . h($v['celda']) . '</strong><br><small class="tenue">Prioridad ' . h($v['prioridad'] ?? '—')
               . ($v['cargos'] ? ' · ' . h(implode(', ', $v['cargos'])) : '') . '</small></td>'
               . '<td><span class="ley cm-' . h($v['estado']) . '">' . h(ESTADOS_CELDA[$v['estado']]) . '</span></td>'
               . '<td>' . h($v['motivo']) . '</td><td>' . h($v['tarea_correctiva']) . '</td></tr>';
    }
    return $html . '</tbody></table>';
}

// Tabla del plan R01 (propuesto o aceptado). Pertinencia y confianza en columnas separadas.
function render_plan(array $plan): string
{
    $html = '<table class="tabla tabla-plan"><thead><tr><th>#</th><th>Hito</th><th>Acción</th><th>Cargo o canal</th>'
          . '<th>Pertinencia</th><th>Confianza (estado de evidencia)</th><th>Citas</th></tr></thead><tbody>';
    foreach ($plan['plan_r01'] as $p) {
        $conf = $p['confianza'];
        $html .= '<tr' . (!empty($p['es_verificacion']) ? ' class="paso-verificacion"' : '') . '>'
               . '<td>' . (int)$p['paso'] . '</td>'
               . '<td>' . h(HITOS_R01[$p['hito'] ?? ''] ?? ($p['hito'] ?? '')) . '</td>'
               . '<td>' . h($p['accion'])
               . (!empty($p['es_verificacion']) ? ' <span class="etq-verif">Tarea de verificación</span>' : '')
               . (!empty($p['simulado']) ? ' ' . etiqueta_simulado(true) : '') . '</td>'
               . '<td>' . h($p['cargo_o_canal']) . '</td>'
               . '<td><span class="pert pert-' . h($p['pertinencia']) . '">' . h($p['pertinencia']) . '</span></td>'
               . '<td>' . (isset(ESTADOS_EVIDENCIA[$conf]) ? etiqueta_estado($conf) : h($conf)) . '</td>'
               . '<td><code>' . h(implode(', ', $p['afirmaciones_citadas'])) . '</code></td></tr>';
    }
    $html .= '</tbody></table>';
    if (!empty($plan['vacios_que_limitan_el_plan'])) {
        $html .= '<h3>Vacíos que limitan el plan</h3><ul class="lista-limites">';
        foreach ($plan['vacios_que_limitan_el_plan'] as $v) {
            $html .= '<li>' . h($v) . '</li>';
        }
        $html .= '</ul>';
    }
    $html .= '<div class="aviso aviso-info"><strong>' . h($plan['advertencia']) . '</strong></div>';
    return $html;
}

const HITOS_R01 = [
    'registro'             => 'Registro',
    'categoria'            => 'Categoría',
    'interlocutor'         => 'Interlocutor',
    'presentacion'         => 'Presentación',
    'evaluacion'           => 'Evaluación',
    'solicitud_cotizacion' => 'Solicitud de cotización',
];
