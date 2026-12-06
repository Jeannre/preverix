<?php
// Validación de afirmaciones y servicio de versionado.
// Primera línea de defensa de los invariantes; la base de datos es la segunda (ADR-001).
require_once __DIR__ . '/db.php';

class RechazoAfirmacion extends RuntimeException
{
    public string $codigo;

    public function __construct(string $codigo, string $mensaje)
    {
        parent::__construct($mensaje);
        $this->codigo = $codigo;
    }
}

// R-01: cada intento rechazado queda registrado con su código y los datos enviados.
function registrar_rechazo(?int $expedienteId, string $codigo, array $datos): void
{
    $st = db()->prepare('INSERT INTO registro_rechazo (expediente_id, origen, codigo_error, datos_rechazados) VALUES (?, ?, ?, ?)');
    $st->execute([$expedienteId, 'manual', $codigo, json_encode($datos, JSON_UNESCAPED_UNICODE)]);
}

// Valida una afirmación antes de escribirla. Lanza RechazoAfirmacion si incumple un invariante.
function validar_afirmacion(array $d): array
{
    // INV-1: sin fuente existente no se guarda.
    $fuenteId = (int)($d['fuente_id'] ?? 0);
    $fuente = $fuenteId > 0 ? q1('SELECT * FROM fuente WHERE id = ?', [$fuenteId]) : null;
    if (!$fuente) {
        throw new RechazoAfirmacion('AFIRMACION_SIN_FUENTE', 'INV-1: una afirmación sin fuente no se guarda. Elija una fuente registrada.');
    }

    // El sujeto debe existir; se averigua si es simulado.
    $tipo = $d['sujeto_tipo'] ?? '';
    $sid = (int)($d['sujeto_id'] ?? 0);
    $tablas = ['organizacion' => 'SELECT 0 AS sim FROM organizacion WHERE id = ?',
               'cargo'        => 'SELECT es_simulado AS sim FROM cargo WHERE id = ?',
               'persona'      => 'SELECT es_simulada AS sim FROM persona WHERE id = ?'];
    if (!isset($tablas[$tipo]) || !($suj = q1($tablas[$tipo], [$sid]))) {
        throw new RechazoAfirmacion('SUJETO_INEXISTENTE', 'Elija el cargo, la persona o la organización de la afirmación.');
    }

    if (trim($d['atributo'] ?? '') === '' || trim($d['valor'] ?? '') === '') {
        throw new RechazoAfirmacion('DATOS_INCOMPLETOS', 'El atributo y el valor son obligatorios.');
    }

    // INV-5: exactamente uno de los siete estados y uno de los dos estados de vigencia permitidos al registrar.
    $estados = ['confirmado_cliente', 'declarado_profesional', 'corroborado_independiente', 'reportado_tercero',
                'sugerido_preverix', 'pendiente_conflicto', 'validado_usuario'];
    if (!in_array($d['estado_evidencia'] ?? '', $estados, true)) {
        throw new RechazoAfirmacion('ESTADO_INVALIDO', 'INV-5: elija uno de los siete estados de evidencia.');
    }
    if (!in_array($d['estado_vigencia'] ?? '', ['vigente_con_evidencia', 'vigencia_pendiente'], true)) {
        throw new RechazoAfirmacion('VIGENCIA_INVALIDA', 'INV-5: elija la vigencia. «Histórico» solo lo asigna una corrección.');
    }

    // Regla 3.3 / INV-8: un dato sobre un registro simulado nunca se atribuye a una fuente real.
    if ((int)$suj['sim'] === 1 && (int)$fuente['es_simulada'] === 0) {
        throw new RechazoAfirmacion('SIMULADO_CON_FUENTE_REAL', 'INV-8: un dato sobre un registro simulado (DEMO-) debe apuntar a una fuente simulada.');
    }

    // «Confirmado por el cliente» exige una fuente oficial del cliente.
    if ($d['estado_evidencia'] === 'confirmado_cliente' && (int)$fuente['es_oficial_cliente'] !== 1) {
        throw new RechazoAfirmacion('CONFIRMADO_SIN_FUENTE_OFICIAL', '«Confirmado por el cliente» exige una fuente oficial del cliente.');
    }

    // R-05: «Corroborado» exige una segunda fuente con origen editorial distinto.
    $adicional = null;
    if ((int)($d['fuente_adicional_id'] ?? 0) > 0) {
        $adicional = q1('SELECT * FROM fuente WHERE id = ?', [(int)$d['fuente_adicional_id']]);
    }
    if ($d['estado_evidencia'] === 'corroborado_independiente'
        && (!$adicional || $adicional['id'] == $fuente['id'] || $adicional['origen_editorial'] === $fuente['origen_editorial'])) {
        throw new RechazoAfirmacion('CORROBORACION_INSUFICIENTE', 'R-05: «Corroborado» exige una segunda fuente con origen editorial distinto.');
    }

    return ['fuente' => $fuente, 'adicional' => $adicional];
}

// Inserta una afirmación nueva (versión 1).
function crear_afirmacion(int $expedienteId, array $d): int
{
    $v = validar_afirmacion($d);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('INSERT INTO afirmacion (expediente_id, sujeto_tipo, sujeto_id, atributo, valor, texto_literal, fuente_id,
                                                     estado_evidencia, estado_vigencia, version, es_historico, reemplaza_a_id, origen)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 0, NULL, \'manual\')');
        $st->execute([$expedienteId, $d['sujeto_tipo'], (int)$d['sujeto_id'], trim($d['atributo']), trim($d['valor']),
                      trim($d['texto_literal'] ?? '') ?: null, (int)$d['fuente_id'], $d['estado_evidencia'], $d['estado_vigencia']]);
        $id = (int)$pdo->lastInsertId();
        if ($v['adicional']) {
            $pdo->prepare('INSERT INTO afirmacion_fuente_adicional (afirmacion_id, fuente_id) VALUES (?, ?)')->execute([$id, (int)$v['adicional']['id']]);
        }
        $pdo->commit();
        return $id;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

// INV-6 · ServicioVersionado::corregir: nunca UPDATE del valor.
// (1) marca la versión anterior como histórica (único UPDATE permitido por el disparador);
// (2) inserta la versión nueva con version + 1 y reemplaza_a_id. Todo en una transacción.
function corregir_afirmacion(int $anteriorId, array $d): int
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT * FROM afirmacion WHERE id = ? FOR UPDATE');
        $st->execute([$anteriorId]);
        $ant = $st->fetch();
        if (!$ant || (int)$ant['es_historico'] === 1) {
            throw new RechazoAfirmacion('VERSION_NO_VIGENTE', 'Solo se corrige la versión vigente de una afirmación.');
        }
        // El sujeto y el atributo se conservan: la corrección es del mismo dato.
        $d['sujeto_tipo'] = $ant['sujeto_tipo'];
        $d['sujeto_id'] = $ant['sujeto_id'];
        $d['atributo'] = $ant['atributo'];
        $v = validar_afirmacion($d);

        if (trim($d['valor']) === $ant['valor'] && (int)$d['fuente_id'] === (int)$ant['fuente_id']
            && $d['estado_evidencia'] === $ant['estado_evidencia'] && $d['estado_vigencia'] === $ant['estado_vigencia']) {
            throw new RechazoAfirmacion('SIN_CAMBIOS', 'La corrección no cambia nada respecto de la versión vigente.');
        }

        $pdo->prepare("UPDATE afirmacion SET es_historico = 1, estado_vigencia = 'historico' WHERE id = ? AND es_historico = 0")
            ->execute([$anteriorId]);

        $ins = $pdo->prepare('INSERT INTO afirmacion (expediente_id, sujeto_tipo, sujeto_id, atributo, valor, texto_literal, fuente_id,
                                                      estado_evidencia, estado_vigencia, version, es_historico, reemplaza_a_id, origen)
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, \'manual\')');
        $ins->execute([(int)$ant['expediente_id'], $ant['sujeto_tipo'], (int)$ant['sujeto_id'], $ant['atributo'], trim($d['valor']),
                       trim($d['texto_literal'] ?? '') ?: null, (int)$d['fuente_id'], $d['estado_evidencia'], $d['estado_vigencia'],
                       (int)$ant['version'] + 1, $anteriorId]);
        $id = (int)$pdo->lastInsertId();
        if ($v['adicional']) {
            $pdo->prepare('INSERT INTO afirmacion_fuente_adicional (afirmacion_id, fuente_id) VALUES (?, ?)')->execute([$id, (int)$v['adicional']['id']]);
        }
        $pdo->commit();
        return $id;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}
