<?php
// Pruebas de la validación del plan R01 en código (app/lib/plan.php · validar_plan_datos(), PL-1 … PL-10).
// El JSON del plan y las afirmaciones citables se escriben a mano: no hay base ni IA.
use PHPUnit\Framework\TestCase;

final class PlanR01Test extends TestCase
{
    // Afirmaciones del expediente que el plan puede citar (lo que validar_plan() leería de la base).
    private const AFS = [
        'AF-3'  => ['estado_evidencia' => 'confirmado_cliente',  'es_historico' => 0, 'fuente_simulada' => 0, 'sujeto_simulado' => 0],
        'AF-8'  => ['estado_evidencia' => 'confirmado_cliente',  'es_historico' => 0, 'fuente_simulada' => 0, 'sujeto_simulado' => 0],
        'AF-16' => ['estado_evidencia' => 'pendiente_conflicto', 'es_historico' => 0, 'fuente_simulada' => 1, 'sujeto_simulado' => 1],
        'AF-20' => ['estado_evidencia' => 'confirmado_cliente',  'es_historico' => 1, 'fuente_simulada' => 0, 'sujeto_simulado' => 0],
    ];
    private const CARGOS = [
        'CARGO-1'  => ['id' => 1, 'codigo' => null,       'es_simulado' => 0],
        'DEMO-C07' => ['id' => 7, 'codigo' => 'DEMO-C07', 'es_simulado' => 1],
    ];

    // Plan correcto: seis pasos, los seis hitos, cada paso con cita, confianza = estado citado.
    private function planValido(): array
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

    private function validar(array $plan, int $vaciosDelAuditor = 3): array
    {
        return validar_plan_datos(json_encode($plan, JSON_UNESCAPED_UNICODE), self::AFS, self::CARGOS, fn() => $vaciosDelAuditor);
    }

    private function assertRechazadoPor(string $regla, array $v): void
    {
        $this->assertFalse($v['ok'], 'El plan debía rechazarse.');
        $this->assertNotEmpty(array_filter($v['errores'], fn($e) => strpos($e, $regla . ':') === 0),
            "Se esperaba un error $regla; llegaron: " . implode(' | ', $v['errores']));
    }

    public function test_plan_valido_es_aceptado(): void
    {
        $v = $this->validar($this->planValido());
        $this->assertTrue($v['ok'], implode(' | ', $v['errores']));
        $this->assertSame([], $v['errores']);
    }

    public function test_plan_con_un_paso_sin_cita_es_rechazado(): void
    {
        $p = $this->planValido();
        $p['plan_r01'][0]['afirmaciones_citadas'] = [];
        $this->assertRechazadoPor('PL-4', $this->validar($p));
    }

    public function test_plan_que_cita_una_afirmacion_inexistente_o_historica_es_rechazado(): void
    {
        $p = $this->planValido();
        $p['plan_r01'][1]['afirmaciones_citadas'] = ['AF-9999'];
        $p['plan_r01'][3]['afirmaciones_citadas'] = ['AF-20'];
        $v = $this->validar($p);
        $this->assertRechazadoPor('PL-4', $v);
        $this->assertCount(2, array_filter($v['errores'], fn($e) => strpos($e, 'PL-4:') === 0));
    }

    public function test_plan_que_mezcla_pertinencia_y_confianza_es_rechazado(): void
    {
        $p = $this->planValido();
        $p['plan_r01'][2]['confianza'] = 'alta';   // «alta» es pertinencia, no un estado de evidencia
        $v = $this->validar($p);
        $this->assertRechazadoPor('PL-5', $v);
        $this->assertStringContainsString('mezcla pertinencia y confianza', implode(' ', $v['errores']));
    }

    public function test_la_confianza_debe_ser_el_estado_de_la_afirmacion_citada(): void
    {
        $p = $this->planValido();
        $p['plan_r01'][4]['confianza'] = 'confirmado_cliente';   // cita AF-16, que está «pendiente o en conflicto»
        $this->assertRechazadoPor('PL-6', $this->validar($p));
    }

    public function test_evidencia_pendiente_obliga_a_una_tarea_de_verificacion(): void
    {
        $p = $this->planValido();
        $p['plan_r01'][4]['es_verificacion'] = false;
        $this->assertRechazadoPor('PL-7', $this->validar($p));
    }

    public function test_plan_que_recomienda_whatsapp_personal_es_rechazado(): void
    {
        $p = $this->planValido();
        $p['plan_r01'][2]['cargo_o_canal'] = 'WhatsApp personal de DEMO Ana Torres Vega';
        $this->assertRechazadoPor('PL-8', $this->validar($p));
    }

    public function test_plan_que_usa_un_cargo_simulado_sin_marcarlo_es_rechazado(): void
    {
        $p = $this->planValido();
        $p['plan_r01'][4]['simulado'] = false;
        $this->assertRechazadoPor('PL-9', $this->validar($p));
    }

    public function test_plan_sin_advertencia_textual_o_sin_vacios_declarados_es_rechazado(): void
    {
        $p = $this->planValido();
        $p['advertencia'] = 'Este plan garantiza resultados.';
        $p['vacios_que_limitan_el_plan'] = [];
        $v = $this->validar($p, 3);
        $this->assertRechazadoPor('PL-10', $v);
        $this->assertCount(2, array_filter($v['errores'], fn($e) => strpos($e, 'PL-10:') === 0));
    }

    public function test_plan_con_menos_de_cinco_pasos_es_rechazado(): void
    {
        $p = $this->planValido();
        $p['plan_r01'] = array_slice($p['plan_r01'], 0, 4);
        $this->assertRechazadoPor('PL-2', $this->validar($p));
    }
}
