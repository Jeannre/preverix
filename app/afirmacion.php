<?php
// P4 · Registrar o corregir afirmación.
// No permite guardar sin fuente (INV-1). Una corrección crea una versión nueva
// y deja la anterior como histórica (INV-6).
require_once __DIR__ . '/lib/ui.php';
require_once __DIR__ . '/lib/afirmaciones.php';

$exp = expediente_actual();
$expId = (int)($exp['id'] ?? 0);
$corregirId = (int)($_GET['corregir'] ?? $_POST['corregir'] ?? 0);
$anterior = $corregirId ? q1('SELECT * FROM afirmacion WHERE id = ?', [$corregirId]) : null;
$error = '';

$d = [
    'sujeto' => $_GET['sujeto'] ?? '', 'atributo' => '', 'valor' => '', 'texto_literal' => '',
    'fuente_id' => '', 'fuente_adicional_id' => '', 'estado_evidencia' => '', 'estado_vigencia' => '',
];
if ($anterior) {
    $d = array_merge($d, [
        'sujeto' => $anterior['sujeto_tipo'] . ':' . $anterior['sujeto_id'], 'atributo' => $anterior['atributo'],
        'valor' => $anterior['valor'], 'texto_literal' => $anterior['texto_literal'] ?? '', 'fuente_id' => $anterior['fuente_id'],
        'estado_evidencia' => $anterior['estado_evidencia'], 'estado_vigencia' => $anterior['estado_vigencia'],
    ]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($d as $k => $_) {
        if (isset($_POST[$k])) {
            $d[$k] = trim((string)$_POST[$k]);
        }
    }
    [$tipo, $sid] = array_pad(explode(':', $d['sujeto'], 2), 2, '');
    $datos = $d + ['sujeto_tipo' => $tipo, 'sujeto_id' => (int)$sid];
    try {
        if ($anterior) {
            $nuevoId = corregir_afirmacion($corregirId, $datos);
            $msg = 'Corrección guardada: la versión ' . ((int)$anterior['version'] + 1) . ' queda vigente y la versión ' . (int)$anterior['version'] . ' pasa a histórica.';
        } else {
            $nuevoId = crear_afirmacion($expId, $datos);
            $msg = 'Afirmación registrada con su fuente.';
        }
        $n = q1('SELECT sujeto_tipo, sujeto_id FROM afirmacion WHERE id = ?', [$nuevoId]);
        $destino = in_array($n['sujeto_tipo'], ['organizacion', 'cargo', 'persona'], true)
            ? 'detalle.php?tipo=' . $n['sujeto_tipo'] . '&id=' . (int)$n['sujeto_id'] . '&ok=' . urlencode($msg)
            : 'directorio.php';
        header('Location: ' . $destino);
        exit;
    } catch (RechazoAfirmacion $e) {
        registrar_rechazo($expId ?: null, $e->codigo, $datos);
        $error = '<strong>No se guardó (' . h($e->codigo) . ').</strong> ' . h($e->getMessage()) . ' El directorio no cambia.';
    } catch (PDOException $e) {
        // Segunda línea de defensa: la base rechazó la operación.
        registrar_rechazo($expId ?: null, 'RECHAZO_BASE_DATOS', $datos + ['error' => $e->getMessage()]);
        $error = '<strong>La base de datos rechazó la operación.</strong> ' . h($e->getMessage());
    }
}

// Opciones del formulario
$org = $exp ? q1('SELECT id, razon_social FROM organizacion WHERE id = ?', [(int)$exp['organizacion_id']]) : null;
$cargos = q('SELECT id, codigo, titulo_original, es_simulado FROM cargo ORDER BY id');
$personas = q('SELECT id, codigo, nombre_mostrado FROM persona ORDER BY codigo');
$fuentes = q('SELECT id, codigo, titulo_documento, es_simulada, es_oficial_cliente, origen_editorial, fecha_consulta FROM fuente ORDER BY es_simulada, id');
$rechazos = q1('SELECT COUNT(*) n FROM registro_rechazo')['n'];

function sel($a, $b): string
{
    return (string)$a === (string)$b ? ' selected' : '';
}

encabezado($anterior ? 'Corregir afirmación' : 'Registrar afirmación', 'afirmacion');

if ($corregirId && !$anterior) {
    echo aviso('error', 'La afirmación a corregir no existe.');
}
if ($anterior && (int)$anterior['es_historico'] === 1) {
    echo aviso('error', 'Esta versión ya es histórica: corrija la versión vigente desde el detalle con evidencia.');
}
if ($error) {
    echo aviso('error', $error);
}
?>
<form method="post" class="ficha-expediente ficha-afirmacion" novalidate>
  <?php if ($anterior): ?>
    <input type="hidden" name="corregir" value="<?= (int)$anterior['id'] ?>">
    <input type="hidden" name="sujeto" value="<?= h($d['sujeto']) ?>">
    <div class="nota-correccion">
      <span class="version">v<?= (int)$anterior['version'] ?> → v<?= (int)$anterior['version'] + 1 ?></span>
      Al guardar se crea una versión nueva; la actual («<?= h($anterior['valor']) ?>») pasa a histórica.
    </div>
  <?php endif; ?>

  <div class="fila-par">
    <label>Sujeto
      <select name="sujeto" <?= $anterior ? 'disabled' : '' ?>>
        <option value="">Seleccionar registro</option>
        <?php if ($org): ?><optgroup label="Organización"><option value="organizacion:<?= (int)$org['id'] ?>"<?= sel('organizacion:' . $org['id'], $d['sujeto']) ?>><?= h($org['razon_social']) ?></option></optgroup><?php endif; ?>
        <optgroup label="Cargos">
          <?php foreach ($cargos as $c): ?><option value="cargo:<?= (int)$c['id'] ?>"<?= sel('cargo:' . $c['id'], $d['sujeto']) ?>><?= h($c['titulo_original']) ?><?= $c['es_simulado'] ? ' · Simulado' : '' ?></option><?php endforeach; ?>
        </optgroup>
        <optgroup label="Personas">
          <?php foreach ($personas as $p): ?><option value="persona:<?= (int)$p['id'] ?>"<?= sel('persona:' . $p['id'], $d['sujeto']) ?>><?= h($p['nombre_mostrado']) ?> · Simulado</option><?php endforeach; ?>
        </optgroup>
      </select>
    </label>
    <label>Atributo
      <input name="atributo" value="<?= h($d['atributo']) ?>" placeholder="Ej.: funcion, existe_cargo" <?= $anterior ? 'readonly' : '' ?>>
    </label>
  </div>

  <label class="medio">Valor
    <input name="valor" value="<?= h($d['valor']) ?>" placeholder="Lo que afirma la fuente">
  </label>

  <label>Fragmento literal de la fuente
    <input name="texto_literal" value="<?= h($d['texto_literal']) ?>" placeholder="Texto copiado tal cual de la fuente (opcional)">
  </label>

  <label>Fuente
    <select name="fuente_id">
      <option value="">Seleccionar fuente</option>
      <?php foreach ($fuentes as $f): ?>
        <option value="<?= (int)$f['id'] ?>"<?= sel($f['id'], $d['fuente_id']) ?>><?= h($f['titulo_documento']) ?><?= $f['es_oficial_cliente'] ? ' · Oficial' : '' ?><?= $f['es_simulada'] ? ' · Simulada' : '' ?></option>
      <?php endforeach; ?>
    </select>
  </label>

  <div class="fila-par">
    <label>Evidencia
      <select name="estado_evidencia">
        <option value="">Seleccionar</option>
        <?php foreach (ESTADOS_EVIDENCIA as $k => $t): ?><option value="<?= $k ?>"<?= sel($k, $d['estado_evidencia']) ?>><?= h($t) ?></option><?php endforeach; ?>
      </select>
    </label>
    <label>Vigencia
      <select name="estado_vigencia">
        <option value="">Seleccionar</option>
        <option value="vigente_con_evidencia"<?= sel('vigente_con_evidencia', $d['estado_vigencia']) ?>>Vigente con evidencia</option>
        <option value="vigencia_pendiente"<?= sel('vigencia_pendiente', $d['estado_vigencia']) ?>>Vigencia pendiente</option>
      </select>
    </label>
  </div>

  <details class="mas-opciones"<?= $d['fuente_adicional_id'] !== '' ? ' open' : '' ?>>
    <summary>Segunda fuente (solo para «Corroborado por fuentes independientes»)</summary>
    <select name="fuente_adicional_id">
      <option value="">Ninguna</option>
      <?php foreach ($fuentes as $f): ?>
        <option value="<?= (int)$f['id'] ?>"<?= sel($f['id'], $d['fuente_adicional_id']) ?>><?= h($f['titulo_documento'] . ' — ' . $f['origen_editorial']) ?></option>
      <?php endforeach; ?>
    </select>
  </details>

  <div class="pie-form">
    <button class="boton" type="submit"><?= $anterior ? 'Guardar corrección' : 'Guardar afirmación' ?></button>
    <span class="tenue">Intentos rechazados registrados: <?= (int)$rechazos ?></span>
  </div>
</form>
<?php pie();
