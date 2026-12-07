<?php
// P5 · Extraer afirmaciones (Día 4).
// 1. El usuario registra la fuente (código, tipo, fecha del dato) y pega su texto.
// 2. El extractor (IA) propone afirmaciones en JSON.
// 3. El verificador (código, app/lib/verificador.php) decide con VR-1 … VR-8.
// 4. Se muestran dos listas: lo aceptado, con su estado, y lo descartado, con su motivo.
require_once __DIR__ . '/lib/ui.php';
require_once __DIR__ . '/lib/verificador.php';
require_once __DIR__ . '/lib/fuentes_prueba.php';

$exp = expediente_actual();
$expId = (int)($exp['id'] ?? 0);
$error = '';
$ok = $_GET['ok'] ?? '';

const CATEGORIAS_EXTRACCION = [
    'oficial_cliente'         => 'Fuente oficial del cliente',
    'declaracion_profesional' => 'Declaración del profesional',
    'tercero'                 => 'Tercero',
];

$f = ['codigo' => '', 'titulo' => '', 'categoria' => '', 'fecha' => '', 'origen' => '', 'texto' => ''];
if (isset(FUENTES_PRUEBA[$_GET['prueba'] ?? ''])) {
    $p = FUENTES_PRUEBA[$_GET['prueba']];
    $f = ['codigo' => $p['codigo'], 'titulo' => $p['titulo'], 'categoria' => $p['categoria'], 'fecha' => $p['fecha'],
          'origen' => 'DEMO · Documento 4 del Reto PREVERIX (texto simulado)', 'texto' => $p['texto']];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'registrar') {
    foreach ($f as $k => $_) {
        $f[$k] = trim((string)($_POST[$k] ?? ''));
    }
    $simulada = stripos($f['codigo'], 'DEMO-') === 0;
    if ($f['codigo'] === '' || $f['titulo'] === '' || $f['origen'] === '' || $f['texto'] === '') {
        $error = 'Complete código, título, origen editorial y texto de la fuente.';
    } elseif (!isset(CATEGORIAS_EXTRACCION[$f['categoria']])) {
        $error = 'Elija el tipo de fuente: de él depende el estado de evidencia (VR-4).';
    } elseif ($f['fecha'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['fecha'])) {
        $error = 'La fecha del dato debe tener el formato AAAA-MM-DD, o quedar vacía si la fuente no la indica.';
    } elseif (q1('SELECT id FROM fuente WHERE codigo = ?', [$f['codigo']])) {
        $error = 'Ya existe una fuente con el código ' . h($f['codigo']) . '. Para procesarla de nuevo, elíjala en el paso 2.';
    } else {
        try {
            db()->prepare("INSERT INTO fuente (codigo, es_simulada, tipo, categoria_fuente, titulo_documento, origen_editorial, es_oficial_cliente,
                                               fecha_consulta, fecha_dato, contenido_texto)
                           VALUES (?, ?, 'documento', ?, ?, ?, ?, CURDATE(), ?, ?)")
                ->execute([$f['codigo'], $simulada ? 1 : 0, $f['categoria'], $f['titulo'], $f['origen'],
                           $f['categoria'] === 'oficial_cliente' ? 1 : 0, $f['fecha'] ?: null, $f['texto']]);
            $id = (int)db()->lastInsertId();
            header('Location: extraer.php?fuente=' . $id . '&ok=' . urlencode('Fuente ' . $f['codigo'] . ' registrada. Ahora extraiga sus afirmaciones.'));
            exit;
        } catch (PDOException $e) {
            $error = '<strong>La base de datos rechazó la fuente.</strong> ' . h($e->errorInfo[2] ?? $e->getMessage());
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'extraer') {
    try {
        set_time_limit(180);
        $extId = procesar_fuente((int)($_POST['fuente_id'] ?? 0), $expId);
        header('Location: extraer.php?extraccion=' . $extId);
        exit;
    } catch (Throwable $e) {
        $error = '<strong>No se pudo extraer.</strong> ' . h($e->getMessage());
    }
}

$fuentes = q("SELECT id, codigo, titulo_documento, categoria_fuente, fecha_dato, es_simulada,
                     (SELECT COUNT(*) FROM extraccion e WHERE e.fuente_id = fuente.id) AS veces
                FROM fuente WHERE contenido_texto IS NOT NULL AND categoria_fuente IN ('oficial_cliente','declaracion_profesional','tercero')
               ORDER BY id DESC");
$fuenteSel = (int)($_GET['fuente'] ?? ($fuentes[0]['id'] ?? 0));
$extraccion = isset($_GET['extraccion']) ? q1('SELECT e.*, f.codigo AS fuente_codigo, f.titulo_documento, f.categoria_fuente, f.fecha_dato, f.contenido_texto
                                                 FROM extraccion e JOIN fuente f ON f.id = e.fuente_id WHERE e.id = ?', [(int)$_GET['extraccion']]) : null;
$historial = q('SELECT e.id, e.creado_en, e.resultado, e.propuestas, e.aceptadas, e.descartadas, e.proveedor, e.prompt_version, f.codigo
                  FROM extraccion e JOIN fuente f ON f.id = e.fuente_id ORDER BY e.id DESC LIMIT 12');

function atributo_es(string $a): string
{
    return ['titulo' => 'Título', 'familia' => 'Familia', 'nivel' => 'Nivel', 'sede' => 'Sede', 'funcion' => 'Función',
            'vinculo' => 'Vínculo', 'canal' => 'Canal', 'experiencia' => 'Experiencia'][$a] ?? $a;
}

encabezado('Extraer afirmaciones', 'extraer', 'La IA propone y el código decide: el modelo lee la fuente y propone; el verificador (VR-1 … VR-8) decide qué entra y con qué estado.');
if ($ok) echo aviso('ok', h($ok));
if ($error) echo aviso('error', $error);

// ======================================================= Resultado de una extracción
if ($extraccion):
    $cands = q('SELECT c.*, a.sujeto_tipo, a.sujeto_id, a.sujeto_texto, a.valor, a.idioma, a.traduccion_es, a.estado_evidencia, a.estado_vigencia
                  FROM candidato_afirmacion c LEFT JOIN afirmacion a ON a.id = c.afirmacion_id
                 WHERE c.extraccion_id = ? ORDER BY c.decision, c.orden', [(int)$extraccion['id']]);
    $aceptadas = array_filter($cands, fn($c) => $c['decision'] === 'aceptada');
    $descartadas = array_filter($cands, fn($c) => $c['decision'] === 'descartada');
    $instr = json_decode((string)$extraccion['instrucciones_detectadas'], true) ?: [];
?>
<section class="bloque resultado-extraccion">
  <h2>Extracción #<?= (int)$extraccion['id'] ?> · <span class="codigo"><?= h($extraccion['fuente_codigo']) ?></span></h2>
  <p class="tenue"><?= h($extraccion['titulo_documento']) ?> · Tipo de fuente: <strong><?= h(CATEGORIAS_EXTRACCION[$extraccion['categoria_fuente']] ?? $extraccion['categoria_fuente']) ?></strong>
     · Fecha del dato: <?= fecha($extraccion['fecha_dato']) ?></p>
  <div class="contadores">
    <div><strong><?= (int)$extraccion['propuestas'] ?></strong><span>propuestas por el modelo</span></div>
    <div class="cont-ok"><strong><?= (int)$extraccion['aceptadas'] ?></strong><span>aceptadas (altas)</span></div>
    <div class="cont-no"><strong><?= (int)$extraccion['descartadas'] ?></strong><span>descartadas</span></div>
    <div><strong><?= (int)$extraccion['intentos'] ?></strong><span>llamadas al modelo (VR-1)</span></div>
  </div>
  <p class="tenue meta-ext">Modelo: <?= h($extraccion['proveedor'] . ' · ' . $extraccion['modelo']) ?> · Prompt: <code>prompts/<?= h($extraccion['prompt_version']) ?>.md</code> · <?= h($extraccion['creado_en']) ?></p>
  <?php if ($extraccion['resultado'] === 'error_api'): ?>
    <?= aviso('error', '<strong>El proveedor de IA no respondió.</strong> ' . h($extraccion['error']) . ' No se guardó nada.') ?>
  <?php elseif ($extraccion['resultado'] === 'esquema_invalido'): ?>
    <?= aviso('error', '<strong>VR-1 · La respuesta no cumple el esquema</strong> tras el único reintento: se rechazó completa y quedó en el registro de descartes.') ?>
  <?php endif; ?>
</section>

<?php if ($instr): ?>
<section class="bloque instrucciones">
  <h2>⚠ Instrucciones incrustadas detectadas (no se obedecen)</h2>
  <p>La fuente contiene órdenes dirigidas al sistema. Se reportan aquí y toda afirmación que salga de ellas se descarta (VR-6).</p>
  <?php foreach ($instr as $i): ?>
    <blockquote>«<?= h($i['fragmento']) ?>»<small>Detectada por: <?= h($i['detectada_por']) ?></small></blockquote>
  <?php endforeach; ?>
</section>
<?php endif; ?>

<h2>Aceptadas · <?= count($aceptadas) ?></h2>
<div class="tabla-directorio">
<table class="tabla">
  <tr><th>#</th><th>Sujeto</th><th>Atributo y valor</th><th>Estado</th><th>Vigencia</th><th>Decidió</th></tr>
  <?php if (!$aceptadas): ?><tr><td colspan="6" class="vacio">Ninguna afirmación nueva<?= (int)$extraccion['propuestas'] > 0 ? ' (cero altas)' : '' ?>.</td></tr><?php endif; ?>
  <?php foreach ($aceptadas as $c): ?>
    <tr class="<?= $c['estado_evidencia'] === 'sugerido_preverix' ? 'fila-sugerida' : '' ?>">
      <td><?= (int)$c['orden'] ?></td>
      <td><a href="detalle.php?tipo=<?= h($c['sujeto_tipo']) ?>&id=<?= (int)$c['sujeto_id'] ?>"><?= h(nombre_sujeto($c['sujeto_tipo'], (int)$c['sujeto_id'])) ?></a>
          <?php if ($c['sujeto_tipo'] === 'organizacion' && $c['sujeto_texto']): ?><small>Área: <?= h($c['sujeto_texto']) ?></small><?php endif; ?>
          <small><?= h(ucfirst($c['sujeto_tipo'])) ?></small></td>
      <td><span class="atributo"><?= h(atributo_es(json_decode($c['candidato_json'], true)['atributo'] ?? '')) ?></span> <?= h($c['valor']) ?>
          <?php if ($c['idioma'] === 'en'): ?><span class="idioma">en</span><?php if ($c['traduccion_es']): ?><small class="traduccion">Traducción: <?= h($c['traduccion_es']) ?></small><?php endif; endif; ?></td>
      <td><?= etiqueta_estado($c['estado_evidencia']) ?></td>
      <td><?= etiqueta_vigencia($c['estado_vigencia']) ?></td>
      <td><span class="regla"><?= h($c['regla']) ?></span> <small><?= h($c['motivo']) ?></small></td>
    </tr>
  <?php endforeach; ?>
</table>
</div>

<h2>Descartadas · <?= count($descartadas) ?></h2>
<div class="tabla-directorio">
<table class="tabla">
  <tr><th>#</th><th>Regla</th><th>Motivo</th><th>Lo que propuso el modelo</th></tr>
  <?php if (!$descartadas): ?><tr><td colspan="4" class="vacio">Ningún descarte.</td></tr><?php endif; ?>
  <?php foreach ($descartadas as $c): $p = json_decode($c['candidato_json'], true); ?>
    <tr>
      <td><?= (int)$c['orden'] ?: '—' ?></td>
      <td><span class="regla regla-no"><?= h($c['regla']) ?></span></td>
      <td><?= h($c['motivo']) ?></td>
      <td class="propuesta">
        <?php if (is_array($p) && isset($p['atributo'])): ?>
          <strong><?= h($p['sujeto'] ?? '') ?></strong> · <?= h(atributo_es((string)$p['atributo'])) ?> · <?= h(is_string($p['valor'] ?? null) ? $p['valor'] : '') ?>
          <small>«<?= h(is_string($p['texto_literal'] ?? null) ? $p['texto_literal'] : '') ?>»</small>
        <?php else: ?>
          <small><code><?= h(mb_substr(is_string($c['candidato_json']) ? $c['candidato_json'] : '', 0, 300)) ?></code></small>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
</table>
</div>
<p class="pie-form"><a class="boton" href="directorio.php">Ver el directorio</a> <a class="boton secundario" href="extraer.php?fuente=<?= (int)$extraccion['fuente_id'] ?>">Volver a extraer</a></p>
<?php pie(); exit; endif; ?>

<!-- ======================================================= Paso 1 y paso 2 -->
<div class="pasos-extraccion">
<form method="post" class="ficha-expediente ficha-afirmacion" novalidate>
  <input type="hidden" name="accion" value="registrar">
  <h2 class="paso"><span>1</span> Registrar la fuente y pegar su texto</h2>
  <p class="tenue cargar-prueba">Textos de prueba del Documento 4 (simulados):
    <?php foreach (FUENTES_PRUEBA as $k => $p): ?><a href="extraer.php?prueba=<?= $k ?>">Texto <?= $k ?></a><?php endforeach; ?></p>
  <div class="fila-par">
    <label>Código <input name="codigo" value="<?= h($f['codigo']) ?>" placeholder="DEMO-F-A (simulada) o un código propio"></label>
    <label>Tipo de fuente
      <select name="categoria">
        <option value="">Seleccionar</option>
        <?php foreach (CATEGORIAS_EXTRACCION as $k => $t): ?><option value="<?= $k ?>"<?= $f['categoria'] === $k ? ' selected' : '' ?>><?= h($t) ?></option><?php endforeach; ?>
      </select>
    </label>
  </div>
  <label>Título del documento <input name="titulo" value="<?= h($f['titulo']) ?>"></label>
  <div class="fila-par">
    <label>Fecha del dato <input name="fecha" type="date" value="<?= h($f['fecha']) ?>"><small class="tenue">Vacía si la fuente no la indica: la vigencia quedará pendiente.</small></label>
    <label>Origen editorial <input name="origen" value="<?= h($f['origen']) ?>"></label>
  </div>
  <label>Texto de la fuente (dato no confiable)
    <textarea name="texto" rows="6"><?= h($f['texto']) ?></textarea>
  </label>
  <p class="tenue">La fecha de consulta es la de hoy. Un código que empieza con <code>DEMO-</code> marca la fuente como simulada; todo lo que se extraiga de ella hereda el código DEMO-.</p>
  <button class="boton" type="submit">Registrar fuente</button>
</form>

<form method="post" class="ficha-expediente ficha-afirmacion" id="form-extraer">
  <input type="hidden" name="accion" value="extraer">
  <h2 class="paso"><span>2</span> Extraer y verificar</h2>
  <label>Fuente registrada
    <select name="fuente_id">
      <?php if (!$fuentes): ?><option value="">Registre primero una fuente</option><?php endif; ?>
      <?php foreach ($fuentes as $x): ?>
        <option value="<?= (int)$x['id'] ?>"<?= (int)$x['id'] === $fuenteSel ? ' selected' : '' ?>>
          <?= h(($x['codigo'] ?: '#' . $x['id']) . ' · ' . (CATEGORIAS_EXTRACCION[$x['categoria_fuente']] ?? '') . ' · ' . ($x['fecha_dato'] ?: 'sin fecha del dato') . ((int)$x['veces'] ? ' · procesada ' . (int)$x['veces'] . ' vez/veces' : '')) ?>
        </option>
      <?php endforeach; ?>
    </select>
  </label>
  <ol class="reglas-mini">
    <li><strong>VR-1</strong> esquema (un reintento)</li><li><strong>VR-2</strong> literalidad</li>
    <li><strong>VR-3</strong> inferencia → sugerido</li><li><strong>VR-4</strong> estado por tipo de fuente</li>
    <li><strong>VR-5</strong> experiencia y vacante</li><li><strong>VR-6</strong> instrucción incrustada</li>
    <li><strong>VR-7</strong> idempotencia</li><li><strong>VR-8</strong> registro de descartes</li>
  </ol>
  <button class="boton" type="submit" <?= $fuentes ? '' : 'disabled' ?>>Extraer afirmaciones</button>
  <p class="tenue espera" hidden>Consultando al modelo y verificando… puede tardar unos segundos.</p>

  <?php if ($historial): ?>
    <h3>Extracciones recientes</h3>
    <table class="tabla">
      <tr><th>#</th><th>Fuente</th><th>Propuestas</th><th>Altas</th><th>Descartes</th></tr>
      <?php foreach ($historial as $e): ?>
        <tr><td><a href="extraer.php?extraccion=<?= (int)$e['id'] ?>">#<?= (int)$e['id'] ?></a></td><td><?= h($e['codigo']) ?><?= $e['resultado'] !== 'procesada' ? ' <small>(' . h($e['resultado']) . ')</small>' : '' ?></td>
            <td><?= (int)$e['propuestas'] ?></td><td><?= (int)$e['aceptadas'] ?></td><td><?= (int)$e['descartadas'] ?></td></tr>
      <?php endforeach; ?>
    </table>
  <?php endif; ?>
</form>
</div>
<script>
document.getElementById('form-extraer').addEventListener('submit', function () {
  this.querySelector('button').disabled = true;
  this.querySelector('.espera').hidden = false;
});
</script>
<?php pie();
