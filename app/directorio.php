<?php
// Directorio: una fila por afirmación vigente (cargo, persona u organización),
// con filtros por familia, nivel, estado de evidencia, vigencia y situación.
// Muestra «Simulado», el estilo distinto de lo «Sugerido por PREVERIX» (INV-5),
// los cargos sin titular y las personas sin cargo (INV-3).
require_once __DIR__ . '/lib/ui.php';

$exp = expediente_actual();
$expId = (int)($exp['id'] ?? 0);
$orgId = (int)($exp['organizacion_id'] ?? 0);

$cortos = ['compras_bienes' => 'Compras de bienes', 'contratos' => 'Contratos', 'usuario_tecnico' => 'Usuario técnico',
           'gerencia' => 'Gerencia', 'jefatura' => 'Jefatura', 'profesional' => 'Profesional'];
$familias = array_map(fn($r) => ['codigo' => $r['codigo'], 'nombre_es' => $cortos[$r['codigo']] ?? $r['nombre_es']], q('SELECT codigo, nombre_es FROM familia_funcional ORDER BY codigo'));
$niveles  = array_map(fn($r) => ['codigo' => $r['codigo'], 'nombre_es' => $cortos[$r['codigo']] ?? $r['nombre_es']], q('SELECT codigo, nombre_es FROM nivel ORDER BY orden'));
$situaciones = ['sin_titular' => 'Cargos sin titular', 'sin_cargo' => 'Personas sin cargo', 'simulado' => 'Solo simulados', 'real' => 'Solo reales'];

// Filtros: solo valores de catálogo (lista blanca).
$f = [
    'familia'   => in_array($_GET['familia'] ?? '', array_column($familias, 'codigo'), true) ? $_GET['familia'] : '',
    'nivel'     => in_array($_GET['nivel'] ?? '', array_column($niveles, 'codigo'), true) ? $_GET['nivel'] : '',
    'estado'    => array_key_exists($_GET['estado'] ?? '', ESTADOS_EVIDENCIA) ? $_GET['estado'] : '',
    'vigencia'  => array_key_exists($_GET['vigencia'] ?? '', ESTADOS_VIGENCIA) ? $_GET['vigencia'] : '',
    'situacion' => array_key_exists($_GET['situacion'] ?? '', $situaciones) ? $_GET['situacion'] : '',
];
$hayFiltros = implode('', $f) !== '';

// ---- Registros (organización, cargos y personas) con lo necesario para filtrar y mostrar ----
$registros = [];

$org = $orgId ? q1('SELECT * FROM organizacion WHERE id = ?', [$orgId]) : null;
if ($org) {
    $registros['organizacion:' . $org['id']] = [
        'tipo' => 'organizacion', 'id' => (int)$org['id'], 'nombre' => $org['nombre_comercial'] ?: $org['razon_social'],
        'sub' => $org['dominio_oficial'], 'simulado' => false, 'relacion' => 'Organización', 'relacion_sub' => 'Real',
        'familias' => [], 'niveles' => [], 'sin_titular' => false, 'sin_cargo' => false,
    ];
}

$titulares = [];
foreach (q('SELECT v.cargo_id, p.codigo, p.nombre_mostrado FROM vinculo v JOIN persona p ON p.id = v.persona_id WHERE v.cargo_id IS NOT NULL') as $t) {
    $titulares[(int)$t['cargo_id']][] = $t['nombre_mostrado'];
}
foreach (q('SELECT c.*, fa.nombre_es AS familia, n.nombre_es AS nivel FROM cargo c
              LEFT JOIN familia_funcional fa ON fa.codigo = c.familia_codigo LEFT JOIN nivel n ON n.codigo = c.nivel_codigo
             WHERE c.organizacion_id = ?', [$orgId]) as $c) {
    $sinTitular = empty($titulares[(int)$c['id']]);
    $registros['cargo:' . $c['id']] = [
        'tipo' => 'cargo', 'id' => (int)$c['id'], 'nombre' => $c['titulo_original'],
        'sub' => $c['titulo_traduccion'] ? 'Traducción: ' . $c['titulo_traduccion'] : ($c['codigo'] ?: 'Cargo citado en fuente oficial'),
        'simulado' => (bool)$c['es_simulado'], 'idioma' => $c['idioma_titulo'],
        'relacion' => 'Cargo', 'relacion_sub' => ($cortos[$c['familia_codigo'] ?? ''] ?? $c['familia'] ?? 'familia pendiente') . ' · ' . ($cortos[$c['nivel_codigo'] ?? ''] ?? $c['nivel'] ?? 'nivel pendiente'),
        'familias' => [$c['familia_codigo']], 'niveles' => [$c['nivel_codigo']],
        'titular' => $sinTitular ? null : implode(', ', $titulares[(int)$c['id']]),
        'sin_titular' => $sinTitular, 'sin_cargo' => false,
    ];
}

$cargosDePersona = [];
foreach (q('SELECT v.persona_id, c.titulo_original, c.familia_codigo, c.nivel_codigo FROM vinculo v JOIN cargo c ON c.id = v.cargo_id') as $r) {
    $cargosDePersona[(int)$r['persona_id']][] = $r;
}
foreach (q('SELECT * FROM persona') as $p) {
    $cs = $cargosDePersona[(int)$p['id']] ?? [];
    $registros['persona:' . $p['id']] = [
        'tipo' => 'persona', 'id' => (int)$p['id'], 'nombre' => $p['nombre_mostrado'], 'sub' => $p['codigo'],
        'simulado' => (bool)$p['es_simulada'], 'relacion' => 'Persona',
        'relacion_sub' => $cs ? implode(', ', array_column($cs, 'titulo_original')) : null,
        'familias' => array_column($cs, 'familia_codigo'), 'niveles' => array_column($cs, 'nivel_codigo'),
        'sin_titular' => false, 'sin_cargo' => !$cs,
    ];
}

// Filtros que dependen del registro
$registros = array_filter($registros, function ($r) use ($f) {
    if ($f['familia'] !== '' && !in_array($f['familia'], $r['familias'], true)) return false;
    if ($f['nivel'] !== '' && !in_array($f['nivel'], $r['niveles'], true)) return false;
    if ($f['situacion'] === 'sin_titular' && !$r['sin_titular']) return false;
    if ($f['situacion'] === 'sin_cargo' && !$r['sin_cargo']) return false;
    if ($f['situacion'] === 'simulado' && !$r['simulado']) return false;
    if ($f['situacion'] === 'real' && $r['simulado']) return false;
    return true;
});

// ---- Afirmaciones (solo la versión vigente, salvo que se filtre «Histórico») ----
$sql = 'SELECT a.*, f.titulo_documento, f.codigo AS fuente_codigo, f.es_oficial_cliente, f.es_simulada AS fuente_simulada
          FROM afirmacion a JOIN fuente f ON f.id = a.fuente_id
         WHERE a.expediente_id = :exp AND a.sujeto_tipo IN (\'organizacion\', \'cargo\', \'persona\')';
$p = ['exp' => $expId];
if ($f['vigencia'] !== 'historico') { $sql .= ' AND a.es_historico = 0'; }
if ($f['estado'] !== '')   { $sql .= ' AND a.estado_evidencia = :estado'; $p['estado'] = $f['estado']; }
if ($f['vigencia'] !== '') { $sql .= ' AND a.estado_vigencia = :vigencia'; $p['vigencia'] = $f['vigencia']; }
$sql .= " ORDER BY FIELD(a.sujeto_tipo, 'organizacion', 'cargo', 'persona'), a.sujeto_id, a.atributo, a.version DESC";

$filas = [];
$conAfirmacion = [];
foreach (q($sql, $p) as $a) {
    $clave = $a['sujeto_tipo'] . ':' . $a['sujeto_id'];
    if (!isset($registros[$clave])) continue;
    $filas[] = ['r' => $registros[$clave], 'a' => $a];
    $conAfirmacion[$clave] = true;
}
// Un registro sin afirmaciones también aparece (un vacío no demuestra inexistencia),
// salvo que se esté filtrando por estado o vigencia.
if ($f['estado'] === '' && $f['vigencia'] === '') {
    foreach ($registros as $clave => $r) {
        if (!isset($conAfirmacion[$clave])) {
            $filas[] = ['r' => $r, 'a' => null];
        }
    }
}

$cuenta = ['cargos' => 0, 'personas' => 0];
foreach ($registros as $r) {
    if ($r['tipo'] === 'cargo') $cuenta['cargos']++;
    if ($r['tipo'] === 'persona') $cuenta['personas']++;
}

function opciones(array $items, string $sel, string $todos = 'Todos'): string
{
    $html = '<option value="">' . h($todos) . '</option>';
    foreach ($items as $k => $it) {
        $v = is_array($it) ? $it['codigo'] : $k;
        $t = is_array($it) ? $it['nombre_es'] : $it;
        $html .= '<option value="' . h($v) . '"' . ($v === $sel ? ' selected' : '') . '>' . h($t) . '</option>';
    }
    return $html;
}

// Nombres legibles de los atributos
function atributo_legible(string $a): string
{
    $mapa = ['nombre_legal' => 'Nombre legal', 'ubicacion_operacion' => 'Ubicación de la operación', 'canal_proveedores' => 'Canal de proveedores',
             'oficina_corporativa' => 'Oficina corporativa', 'sitio_oficial' => 'Sitio oficial', 'accionistas' => 'Accionistas',
             'inicio_produccion_comercial' => 'Inicio de producción', 'existe_cargo' => 'Existe el cargo', 'funcion' => 'Función',
             'experiencia' => 'Experiencia', 'idiomas' => 'Idiomas', 'especialidad' => 'Especialidad', 'situacion' => 'Situación',
             'posible_area' => 'Posible área', 'titulo' => 'Título', 'familia' => 'Familia', 'nivel' => 'Nivel', 'sede' => 'Sede',
             'vinculo' => 'Vínculo con el cargo', 'canal' => 'Canal'];
    return $mapa[$a] ?? ucfirst(str_replace('_', ' ', $a));
}

encabezado('Directorio', 'directorio');
?>
<form method="get" class="panel-filtros">
  <div class="campos-filtro">
    <label><span>Familia</span><select name="familia"><?= opciones($familias, $f['familia'], 'Todas') ?></select></label>
    <label><span>Nivel</span><select name="nivel"><?= opciones($niveles, $f['nivel']) ?></select></label>
    <label><span>Evidencia</span><select name="estado"><?= opciones(ESTADOS_EVIDENCIA, $f['estado']) ?></select></label>
    <label><span>Vigencia</span><select name="vigencia"><?= opciones(ESTADOS_VIGENCIA, $f['vigencia'], 'Todas') ?></select></label>
    <label><span>Situación</span><select name="situacion"><?= opciones($situaciones, $f['situacion']) ?></select></label>
  </div>
  <div class="acciones-filtro">
    <button class="boton" type="submit">Filtrar</button>
    <?php if ($hayFiltros): ?><a class="limpiar" href="directorio.php">Limpiar filtros</a><?php endif; ?>
  </div>
</form>

<div class="barra-resultados">
  <span><strong><?= count($filas) ?></strong> filas · <?= $cuenta['cargos'] ?> cargos · <?= $cuenta['personas'] ?> personas</span>
</div>

<div class="tabla-directorio">
  <table>
    <thead>
      <tr><th>Registro</th><th>Relación</th><th>Atributo y valor</th><th>Evidencia</th><th>Vigencia</th><th></th></tr>
    </thead>
    <tbody>
    <?php if (!$filas): ?>
      <tr><td colspan="6" class="vacio">Sin resultados con estos filtros. Un resultado vacío no demuestra inexistencia.</td></tr>
    <?php endif; ?>
    <?php foreach ($filas as ['r' => $r, 'a' => $a]):
        $sugerido = $a && $a['estado_evidencia'] === 'sugerido_preverix';
        $url = 'detalle.php?tipo=' . $r['tipo'] . '&id=' . $r['id'];
    ?>
      <tr class="<?= $sugerido ? 'fila-sugerida' : '' ?><?= $a && $a['es_historico'] ? ' fila-historica' : '' ?>">
        <td class="col-registro">
          <a href="<?= h($url) ?>"><?= h($r['nombre']) ?></a>
          <?php if (!empty($r['idioma']) && $r['idioma'] === 'en'): ?><span class="idioma">en</span><?php endif; ?>
          <?= etiqueta_simulado($r['simulado']) ?>
          <small><?= h($r['sub']) ?></small>
        </td>
        <td class="col-relacion">
          <?= h($r['relacion']) ?>
          <?php if ($r['tipo'] === 'cargo'): ?>
            <small><?= h($r['relacion_sub']) ?></small>
            <?= $r['sin_titular'] ? '<span class="sin-dato">Sin titular</span>' : '<small>Titular: ' . h($r['titular']) . '</small>' ?>
          <?php elseif ($r['tipo'] === 'persona'): ?>
            <?= $r['sin_cargo'] ? '<span class="sin-dato">Sin cargo conocido</span>' : '<small>' . h($r['relacion_sub']) . '</small>' ?>
          <?php endif; ?>
        </td>
        <?php if ($a): ?>
          <td class="col-valor">
            <span class="atributo"><?= h(atributo_legible($a['atributo'])) ?><?= $a['sujeto_tipo'] === 'organizacion' && $a['sujeto_texto'] ? ' · ' . h($a['sujeto_texto']) : '' ?></span>
            <?= h($a['valor']) ?>
            <?php if ($a['idioma'] === 'en'): ?><span class="idioma">en</span><?php if ($a['traduccion_es']): ?><small class="traduccion">Traducción: <?= h($a['traduccion_es']) ?></small><?php endif; endif; ?>
            <small class="fuente-fila">Fuente: <?= h(($a['fuente_codigo'] ? $a['fuente_codigo'] . ' · ' : '') . $a['titulo_documento']) ?><?= $a['es_oficial_cliente'] ? ' <span class="oficial">Oficial</span>' : '' ?></small>
          </td>
          <td><?= etiqueta_estado($a['estado_evidencia']) ?></td>
          <td><?= etiqueta_vigencia($a['estado_vigencia']) ?><?= (int)$a['version'] > 1 ? ' <span class="version">v' . (int)$a['version'] . '</span>' : '' ?></td>
        <?php else: ?>
          <td class="col-valor tenue" colspan="3">Sin afirmaciones registradas</td>
        <?php endif; ?>
        <td class="col-ir"><a href="<?= h($url) ?>" title="Ver evidencia" aria-label="Ver evidencia">→</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php pie();
