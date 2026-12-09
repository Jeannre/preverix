<?php
// Prueba de la validación del plan R01 en código (app/lib/plan.php) y del auditor (app/lib/auditor.php).
// No llama a ningún modelo y no escribe en la base. Ejecutar desde la raíz del repositorio:
//   C:\xampp\php\php.exe tests\plan_prueba.php
require __DIR__ . '/../app/lib/plan.php';

$ok = 0;
$fallos = 0;
function caso(string $nombre, bool $cumple, string $detalle = ''): void
{
    global $ok, $fallos;
    $cumple ? $ok++ : $fallos++;
    echo ($cumple ? '  OK   ' : '  FALLA ') . $nombre . ($cumple || $detalle === '' ? '' : " → $detalle") . "\n";
}

// Plan base válido: cubre los seis hitos y cita afirmaciones reales del seed.
function plan_base(): array
{
    $paso = fn($n, $hito, $conf, $citas, $verif = false, $sim = false, $canal = 'Registro para Proveedores (lasbambas.com)') => [
        'paso' => $n, 'hito' => $hito, 'accion' => "Acción del paso $n", 'cargo_o_canal' => $canal, 'pertinencia' => 'alta',
        'confianza' => $conf, 'afirmaciones_citadas' => $citas, 'es_verificacion' => $verif, 'simulado' => $sim,
    ];
    return [
        'plan_r01' => [
            $paso(1, 'registro', 'confirmado_cliente', ['AF-3']),
            $paso(2, 'categoria', 'confirmado_cliente', ['AF-3']),
            $paso(3, 'interlocutor', 'confirmado_cliente', ['AF-8'], false, false, 'CARGO-1'),
            $paso(4, 'presentacion', 'confirmado_cliente', ['AF-3']),
            $paso(5, 'evaluacion', 'pendiente_conflicto', ['AF-16'], true, true, 'DEMO-C07'),
            $paso(6, 'solicitud_cotizacion', 'confirmado_cliente', ['AF-3']),
        ],
        'vacios_que_limitan_el_plan' => ['Contratos × Gerencia: solo sugerida'],
        'advertencia' => 'El plan no garantiza una solicitud de cotización.',
    ];
}

function validar(array $plan): array
{
    return validar_plan(json_encode($plan, JSON_UNESCAPED_UNICODE), 1);
}

function tiene(array $v, string $regla): bool
{
    foreach ($v['errores'] as $e) {
        if (strpos($e, $regla . ':') === 0) {
            return true;
        }
    }
    return false;
}

echo "Validación del plan R01 (app/lib/plan.php)\n";
$v = validar(plan_base());
caso('Plan correcto → aceptado', $v['ok'], implode(' | ', $v['errores']));

$p = plan_base(); $p['plan_r01'][0]['afirmaciones_citadas'] = [];
caso('PL-4 · paso sin cita → rechazado', tiene(validar($p), 'PL-4'));

$p = plan_base(); $p['plan_r01'][1]['afirmaciones_citadas'] = ['AF-9999'];
caso('PL-4 · cita inexistente → rechazado', tiene(validar($p), 'PL-4'));

$p = plan_base(); $p['plan_r01'][0]['confianza'] = 'alta';
caso('PL-5 · confianza «alta» (mezcla pertinencia y confianza) → rechazado', tiene(validar($p), 'PL-5'));

$p = plan_base(); $p['plan_r01'][0]['pertinencia'] = 'confirmado_cliente';
caso('PL-5 · pertinencia con un estado de evidencia → rechazado', tiene(validar($p), 'PL-5'));

$p = plan_base(); $p['plan_r01'][0]['confianza'] = 'reportado_tercero';
caso('PL-6 · confianza distinta del estado de la cita → rechazado', tiene(validar($p), 'PL-6'));

$p = plan_base(); $p['plan_r01'][4]['es_verificacion'] = false;
caso('PL-7 · evidencia pendiente propuesta como contacto → rechazado', tiene(validar($p), 'PL-7'));

$p = plan_base(); $p['plan_r01'][2]['cargo_o_canal'] = 'LinkedIn del gerente de compras';
caso('PL-8 · redes sociales → rechazado', tiene(validar($p), 'PL-8'));

$p = plan_base(); $p['plan_r01'][2]['accion'] = 'Escribir a compras@lasbambas.com';
caso('PL-8 · correo adivinado → rechazado', tiene(validar($p), 'PL-8'));

$p = plan_base(); $p['plan_r01'][4]['simulado'] = false;
caso('PL-9 · registro DEMO- no marcado como simulado → rechazado', tiene(validar($p), 'PL-9'));

$p = plan_base(); array_pop($p['plan_r01']);
$v = validar($p);
caso('PL-2/PL-3 · cinco pasos sin «solicitud de cotización» → rechazado', tiene($v, 'PL-3'));

$p = plan_base(); $p['plan_r01'] = array_slice($p['plan_r01'], 0, 4);
caso('PL-2 · cuatro pasos → rechazado', tiene(validar($p), 'PL-2'));

$p = plan_base(); $p['advertencia'] = 'Este plan garantiza la RFQ.';
caso('PL-10 · advertencia distinta → rechazado', tiene(validar($p), 'PL-10'));

$p = plan_base(); $p['vacios_que_limitan_el_plan'] = [];
caso('PL-10 · el auditor tiene vacíos y el plan no los declara → rechazado', tiene(validar($p), 'PL-10'));

[$txt, $json] = separar_plan("Texto previo.\n```json\n" . json_encode(plan_base(), JSON_UNESCAPED_UNICODE) . "\n```");
caso('separar_plan() extrae el bloque ```json de la respuesta', $json !== null && $txt === 'Texto previo.');

echo "\nAuditor (app/lib/auditor.php) · reglas de estado de celda\n";
$af = fn($e, $v = 'vigente_con_evidencia') => ['estado_evidencia' => $e, 'estado_vigencia' => $v];
caso('No aplica', estado_celda(false, [$af('confirmado_cliente')]) === 'no_aplica');
caso('Sin evidencia', estado_celda(true, []) === 'sin_evidencia');
caso('Solo sugerida', estado_celda(true, [$af('sugerido_preverix'), $af('pendiente_conflicto')]) === 'solo_sugerida');
caso('Evidencia parcial (tercero)', estado_celda(true, [$af('reportado_tercero'), $af('sugerido_preverix')]) === 'evidencia_parcial');
caso('Evidencia parcial (cliente sin vigencia)', estado_celda(true, [$af('confirmado_cliente', 'vigencia_pendiente')]) === 'evidencia_parcial');
caso('Con evidencia del cliente', estado_celda(true, [$af('corroborado_independiente')]) === 'con_evidencia_cliente');
$sim = auditar(1, true);
caso('Todo cubierto → frase de cierre textual, nunca «cobertura total»',
    $sim['total_vacios'] === 0 && $sim['mensaje_cierre'] === 'Sin vacíos detectados en las fuentes registradas; esto no prueba que no existan otros cargos'
    && $sim['cobertura_declarada'] === 'parcial' && stripos(json_encode($sim, JSON_UNESCAPED_UNICODE), 'cobertura total') === false);
$real = auditar(1);
caso('Cada vacío trae celda, motivo y tarea correctiva',
    $real['total_vacios'] > 0 && count(array_filter($real['vacios'], fn($x) => $x['celda'] && $x['motivo'] && $x['tarea_correctiva'])) === $real['total_vacios']);

echo "\nConexión de solo lectura (usuario preverix_mcp)\n";
try {
    db_lectura()->exec("UPDATE accion SET estado = 'completado' WHERE id = 1");
    caso('UPDATE con el usuario del agente → rechazado por la base', false, 'la base aceptó el UPDATE');
} catch (PDOException $e) {
    caso('UPDATE con el usuario del agente → rechazado por la base', strpos($e->getMessage(), 'denied') !== false, $e->getMessage());
}
try {
    ql("DELETE FROM accion WHERE id = 1");
    caso('ql() con DELETE → rechazado en código', false);
} catch (RuntimeException $e) {
    caso('ql() con DELETE → rechazado en código', true);
}

echo "\nResultado: $ok correctos, $fallos fallidos.\n";
exit($fallos ? 1 : 0);
