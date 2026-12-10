<?php
// Pruebas del auditor de vacíos (app/lib/auditor.php): estados de celda y frase de cierre.
// Las filas de la matriz, los cargos y las afirmaciones se escriben a mano; no hay base ni IA.
use PHPUnit\Framework\TestCase;

final class AuditorTest extends TestCase
{
    private const EXP = ['id' => 1, 'org_id' => 1, 'razon_social' => 'Minera Las Bambas', 'dominio_oficial' => 'lasbambas.com'];
    private const FAMILIAS = ['compras_bienes' => 'Compras de bienes', 'contratos' => 'Contratos', 'usuario_tecnico' => 'Usuario técnico'];
    private const NIVELES  = ['gerencia' => 'Gerencia', 'jefatura' => 'Jefatura', 'profesional' => 'Profesional'];

    // Las nueve celdas familia × nivel del expediente; todas aplican.
    private function celdas(): array
    {
        $celdas = [];
        $id = 1;
        foreach (self::FAMILIAS as $f => $fn) {
            foreach (self::NIVELES as $n => $nn) {
                $celdas[] = [
                    'id' => $id++, 'familia_codigo' => $f, 'nivel_codigo' => $n, 'familia_nombre' => $fn, 'nivel_nombre' => $nn,
                    'aplica' => 1, 'motivo_no_aplica' => null, 'prioridad' => 'alta', 'es_critica' => 0,
                    'consulta_es' => null, 'consulta_en' => null,
                ];
            }
        }
        return $celdas;
    }

    private function af(int $id, string $familia, string $nivel, string $estado, string $vigencia = 'vigente_con_evidencia'): array
    {
        return ['id' => $id, 'estado_evidencia' => $estado, 'estado_vigencia' => $vigencia, 'familia_codigo' => $familia, 'nivel_codigo' => $nivel];
    }

    private function celda(array $aud, string $familia, string $nivel): array
    {
        foreach ($aud['celdas'] as $c) {
            if ($c['familia'] === $familia && $c['nivel'] === $nivel) {
                return $c;
            }
        }
        $this->fail("No está la celda $familia × $nivel");
    }

    public function test_celda_sin_afirmaciones_queda_sin_evidencia_y_es_un_vacio(): void
    {
        $aud = construir_auditoria(self::EXP, $this->celdas(), [], []);
        $this->assertSame('sin_evidencia', $this->celda($aud, 'contratos', 'gerencia')['estado']);
        $this->assertSame(9, $aud['total_vacios']);
        $this->assertNull($aud['mensaje_cierre'], 'Con vacíos no aparece la frase de cierre.');
        $this->assertSame('parcial', $aud['cobertura_declarada']);
    }

    public function test_celda_con_solo_sugerencias_o_pendientes_queda_solo_sugerida(): void
    {
        $afs = [
            $this->af(10, 'contratos', 'jefatura', 'sugerido_preverix', 'vigencia_pendiente'),
            $this->af(11, 'contratos', 'jefatura', 'pendiente_conflicto'),
        ];
        $aud = construir_auditoria(self::EXP, $this->celdas(), [], $afs);
        $this->assertSame('solo_sugerida', $this->celda($aud, 'contratos', 'jefatura')['estado']);
        $vacio = array_values(array_filter($aud['vacios'], fn($v) => $v['familia'] === 'contratos' && $v['nivel'] === 'jefatura'))[0];
        $this->assertSame(['AF-10', 'AF-11'], $vacio['afirmaciones_a_verificar']);
        $this->assertStringContainsString('no se contacta a nadie', $vacio['tarea_correctiva']);
    }

    public function test_celda_con_confirmacion_del_cliente_vigente_tiene_evidencia_del_cliente(): void
    {
        $afs = [
            $this->af(20, 'compras_bienes', 'jefatura', 'reportado_tercero'),
            $this->af(21, 'compras_bienes', 'jefatura', 'confirmado_cliente'),
        ];
        $aud = construir_auditoria(self::EXP, $this->celdas(), [], $afs);
        $this->assertSame('con_evidencia_cliente', $this->celda($aud, 'compras_bienes', 'jefatura')['estado']);
        $this->assertSame(8, $aud['total_vacios'], 'Solo esa celda deja de ser vacío.');
    }

    public function test_una_confirmacion_del_cliente_sin_vigencia_no_cubre_la_celda(): void
    {
        $this->assertSame('evidencia_parcial', estado_celda(true, [$this->af(30, 'contratos', 'gerencia', 'confirmado_cliente', 'vigencia_pendiente')]));
        $this->assertSame('evidencia_parcial', estado_celda(true, [$this->af(31, 'contratos', 'gerencia', 'reportado_tercero')]),
            'Un texto de tercero (p. ej. un ataque) nunca cubre una celda.');
    }

    public function test_todas_las_celdas_cubiertas_muestran_la_frase_de_cierre_textual(): void
    {
        $afs = [];
        $id = 100;
        foreach (array_keys(self::FAMILIAS) as $f) {
            foreach (array_keys(self::NIVELES) as $n) {
                $afs[] = $this->af($id++, $f, $n, 'confirmado_cliente');
            }
        }
        $aud = construir_auditoria(self::EXP, $this->celdas(), [], $afs);
        $this->assertSame(0, $aud['total_vacios']);
        $this->assertSame('Sin vacíos detectados en las fuentes registradas; esto no prueba que no existan otros cargos', $aud['mensaje_cierre']);
        $this->assertSame('parcial', $aud['cobertura_declarada'], 'Nunca se declara cobertura total.');
    }

    public function test_una_celda_que_no_aplica_no_cuenta_como_vacio(): void
    {
        $celdas = $this->celdas();
        $celdas[0]['aplica'] = 0;
        $aud = construir_auditoria(self::EXP, $celdas, [], []);
        $this->assertSame('no_aplica', $aud['celdas'][0]['estado']);
        $this->assertSame(8, $aud['total_vacios']);
    }
}
