<?php
// P3 · Detalle con evidencia: afirmaciones de un cargo, persona u organización,
// atributo por atributo, con su fuente (enlace, fecha del dato, fecha de consulta),
// título original y traducción por separado (INV-2) e historial de versiones (INV-6).
require_once __DIR__ . '/lib/ui.php';

$tipo = in_array($_GET['tipo'] ?? '', ['organizacion', 'cargo', 'persona'], true) ? $_GET['tipo'] : 'cargo';
$id = (int)($_GET['id'] ?? 0);
$exp = expediente_actual();

if ($tipo === 'cargo') {
    $ent = q1('SELECT c.*, fa.nombre_es AS familia, fa.nombre_en AS familia_en, n.nombre_es AS nivel, s.nombre AS sede
                 FROM cargo c LEFT JOIN familia_funcional fa ON fa.codigo = c.familia_codigo
                 LEFT JOIN nivel n ON n.codigo = c.nivel_codigo LEFT JOIN sede s ON s.id = c.sede_id WHERE c.id = ?', [$id]);
} elseif ($tipo === 'persona') {
    $ent = q1('SELECT * FROM persona WHERE id = ?', [$id]);
} else {
    $ent = q1('SELECT * FROM organizacion WHERE id = ?', [$id]);
}

encabezado('Detalle con evidencia', 'directorio', 'Cada dato con su fuente, sus dos fechas y su historial de versiones.');
if (!$ent) {
    echo aviso('error', 'No existe el registro solicitado.');
    pie();
    exit;
}
if (isset($_GET['ok'])) {
    echo aviso('ok', h($_GET['ok']));
}

// Todas las versiones (vigentes e históricas) de las afirmaciones del sujeto.
$todas = q('SELECT a.*, f.codigo AS fuente_codigo, f.titulo_documento, f.url, f.autor, f.seccion, f.origen_editorial,
                   f.es_oficial_cliente, f.es_simulada AS fuente_simulada, f.fecha_dato, f.fecha_consulta, f.tipo AS fuente_tipo
              FROM afirmacion a JOIN fuente f ON f.id = a.fuente_id
             WHERE a.sujeto_tipo = ? AND a.sujeto_id = ? AND a.expediente_id = ?
             ORDER BY a.atributo, a.version DESC', [$tipo, $id, (int)($exp['id'] ?? 0)]);
$porId = [];
foreach ($todas as $a) {
    $porId[(int)$a['id']] = $a;
}
$adicionales = [];
if ($porId) {
    $marcas = implode(',', array_fill(0, count($porId), '?'));
    foreach (q("SELECT afa.afirmacion_id, f.* FROM afirmacion_fuente_adicional afa JOIN fuente f ON f.id = afa.fuente_id WHERE afa.afirmacion_id IN ($marcas)", array_keys($porId)) as $r) {
        $adicionales[(int)$r['afirmacion_id']][] = $r;
    }
}
// Cadenas de versiones: desde la versión vigente hacia atrás por reemplaza_a_id.
$cadenas = [];
foreach ($todas as $a) {
    if ((int)$a['es_historico'] === 0) {
        $cadena = [$a];
        $ant = $a['reemplaza_a_id'];
        while ($ant && isset($porId[(int)$ant])) {
            $cadena[] = $porId[(int)$ant];
            $ant = $porId[(int)$ant]['reemplaza_a_id'];
        }
        $cadenas[$a['atributo']][] = $cadena;
    }
}

function bloque_fuente(array $a): string
{
    $html = '<div class="fuente">';
    $html .= '<strong>Fuente:</strong> ';
    if ($a['url']) {
        $html .= '<a href="' . h($a['url']) . '" target="_blank" rel="noopener noreferrer">' . h($a['titulo_documento']) . '</a> <span class="tenue">(' . h($a['url']) . ')</span>';
    } else {
        $html .= h($a['titulo_documento']) . ' <span class="tenue">(sin enlace: ' . h($a['fuente_tipo']) . ')</span>';
    }
    if ($a['fuente_codigo']) {
        $html .= ' <span class="codigo">' . h($a['fuente_codigo']) . '</span>';
    }
    $html .= ($a['es_oficial_cliente'] ? ' <span class="oficial">Oficial del cliente</span>' : '') . etiqueta_simulado((bool)$a['fuente_simulada']);
    $html .= '<br>Autor: ' . h($a['autor'] ?? '—') . ' · Sección: ' . h($a['seccion'] ?? '—') . ' · Origen editorial: ' . h($a['origen_editorial']);
    $html .= '<br><span class="fechas">Fecha del dato: ' . fecha($a['fecha_dato']) . ' · Fecha de consulta: ' . fecha($a['fecha_consulta']) . '</span>';
    $html .= '</div>';
    return $html;
}
?>
<section class="bloque ficha">
<?php if ($tipo === 'cargo'): ?>
  <h2>Cargo <?= etiqueta_simulado((bool)$ent['es_simulado']) ?> <?php if ($ent['codigo']): ?><span class="codigo"><?= h($ent['codigo']) ?></span><?php endif; ?></h2>
  <table class="tabla ficha-campos">
    <tr><th>Título original</th><td class="titulo-original"><?= h($ent['titulo_original']) ?></td></tr>
    <tr><th>Idioma del título</th><td><?= $ent['idioma_titulo'] === 'en' ? 'Inglés (en)' : 'Español (es)' ?></td></tr>
    <tr><th>Traducción</th><td><?= $ent['titulo_traduccion'] !== null ? h($ent['titulo_traduccion']) : '<em class="tenue">sin traducción (no hace falta o no registrada)</em>' ?></td></tr>
    <tr><th>Familia · nivel</th><td><?= $ent['familia'] ? h($ent['familia']) : '<em>familia pendiente</em>' ?> · <?= $ent['nivel'] ? h($ent['nivel']) : '<em>nivel pendiente</em>' ?></td></tr>
    <tr><th>Sede</th><td><?= $ent['sede'] ? h($ent['sede']) : '<em>sede pendiente</em>' ?></td></tr>
    <tr><th>Titular (vía vínculo)</th><td>
      <?php $tit = q('SELECT p.id, p.codigo, p.nombre_mostrado, p.es_simulada, v.fecha_inicio FROM vinculo v JOIN persona p ON p.id = v.persona_id WHERE v.cargo_id = ?', [$id]);
      if (!$tit): ?><span class="sin-dato">Sin titular conocido</span>
      <?php else: foreach ($tit as $t): ?>
        <a href="detalle.php?tipo=persona&id=<?= (int)$t['id'] ?>"><?= h($t['codigo'] . ' · ' . $t['nombre_mostrado']) ?></a> <?= etiqueta_simulado((bool)$t['es_simulada']) ?> <span class="tenue">desde <?= fecha($t['fecha_inicio']) ?></span><br>
      <?php endforeach; endif; ?>
    </td></tr>
  </table>
<?php elseif ($tipo === 'persona'): ?>
  <h2><?= h($ent['nombre_mostrado']) ?> <?= etiqueta_simulado((bool)$ent['es_simulada']) ?> <span class="codigo"><?= h($ent['codigo']) ?></span></h2>
  <table class="tabla ficha-campos">
    <tr><th>Código</th><td><?= h($ent['codigo']) ?></td></tr>
    <tr><th>Cargo (vía vínculo)</th><td>
      <?php $vs = q('SELECT v.*, c.titulo_original, c.id AS cid FROM vinculo v LEFT JOIN cargo c ON c.id = v.cargo_id WHERE v.persona_id = ?', [$id]);
      foreach ($vs as $v): ?>
        <?= $v['cid'] ? '<a href="detalle.php?tipo=cargo&id=' . (int)$v['cid'] . '">' . h($v['titulo_original']) . '</a>' : '<span class="sin-dato">Sin cargo conocido</span>' ?>
        <span class="tenue">(vínculo #<?= (int)$v['id'] ?>, inicio <?= fecha($v['fecha_inicio']) ?>, fin <?= fecha($v['fecha_fin']) ?>)</span><br>
      <?php endforeach; ?>
    </td></tr>
  </table>
<?php else: ?>
  <h2><?= h($ent['razon_social']) ?> <span class="oficial">Real</span></h2>
  <table class="tabla ficha-campos">
    <tr><th>Razón social</th><td><?= h($ent['razon_social']) ?></td></tr>
    <tr><th>Nombre comercial</th><td><?= h($ent['nombre_comercial']) ?></td></tr>
    <tr><th>Dominio oficial</th><td><?= h($ent['dominio_oficial']) ?></td></tr>
    <tr><th>Alias</th><td><?php foreach (q('SELECT alias, idioma FROM organizacion_alias WHERE organizacion_id = ? ORDER BY idioma DESC', [$id]) as $al) echo h($al['alias']) . ' <span class="idioma">' . h($al['idioma']) . '</span> '; ?></td></tr>
  </table>
<?php endif; ?>
  <a class="boton" href="afirmacion.php?sujeto=<?= h($tipo . ':' . $id) ?>">+ Registrar afirmación sobre este registro</a>
</section>

<h2>Afirmaciones, atributo por atributo</h2>
<?php if (!$cadenas): ?>
  <p class="tenue">Sin afirmaciones registradas. Un resultado vacío no demuestra inexistencia.</p>
<?php endif; ?>
<?php foreach ($cadenas as $atributo => $lista): ?>
  <section class="bloque">
    <h3 class="atributo-titulo"><?= h($atributo) ?></h3>
    <?php foreach ($lista as $cadena): $act = $cadena[0]; ?>
      <div class="<?= $act['estado_evidencia'] === 'sugerido_preverix' ? 'af af-sugerido' : 'af af-hecho' ?> af-detalle">
        <p><?php if ($act['sujeto_texto'] && $tipo === 'organizacion'): ?><span class="tenue"><?= h($act['sujeto_texto']) ?> · </span><?php endif; ?><span class="valor"><?= h($act['valor']) ?></span>
           <?php if ($act['idioma'] === 'en'): ?><span class="idioma">en</span><?php if ($act['traduccion_es']): ?> <span class="traduccion">Traducción: <?= h($act['traduccion_es']) ?></span><?php endif; endif; ?>
           <?php if ($act['origen'] === 'extractor'): ?> <a class="tenue" href="extraer.php?extraccion=<?= (int)$act['extraccion_id'] ?>">extractor · extracción #<?= (int)$act['extraccion_id'] ?></a><?php endif; ?></p>
        <p><?= etiqueta_estado($act['estado_evidencia']) ?> <?= etiqueta_vigencia($act['estado_vigencia']) ?>
           <span class="version">versión <?= (int)$act['version'] ?> · vigente</span></p>
        <?php if ($act['texto_literal']): ?><blockquote>«<?= h($act['texto_literal']) ?>»</blockquote><?php endif; ?>
        <?= bloque_fuente($act) ?>
        <?php foreach ($adicionales[(int)$act['id']] ?? [] as $ad): ?>
          <div class="fuente adicional">Corroborada también por: <?= h(($ad['codigo'] ? $ad['codigo'] . ' · ' : '') . $ad['titulo_documento']) ?> <?= etiqueta_simulado((bool)$ad['es_simulada']) ?> · origen editorial: <?= h($ad['origen_editorial']) ?></div>
        <?php endforeach; ?>
        <a class="boton secundario" href="afirmacion.php?corregir=<?= (int)$act['id'] ?>">Corregir (crea versión <?= (int)$act['version'] + 1 ?>)</a>
      </div>
      <?php if (count($cadena) > 1): ?>
        <details open class="historial"><summary>Historial de versiones (<?= count($cadena) ?>)</summary>
          <table class="tabla">
            <tr><th>Versión</th><th>Valor</th><th>Estado</th><th>Vigencia</th><th>Fuente</th><th>Registrada</th></tr>
            <?php foreach ($cadena as $v): ?>
              <tr class="<?= $v['es_historico'] ? 'fila-historica' : '' ?>">
                <td>v<?= (int)$v['version'] ?> <?= $v['es_historico'] ? '<strong>(histórica)</strong>' : '<strong>(vigente)</strong>' ?></td>
                <td><?= h($v['valor']) ?></td><td><?= etiqueta_estado($v['estado_evidencia']) ?></td>
                <td><?= etiqueta_vigencia($v['estado_vigencia']) ?></td>
                <td><?= h(($v['fuente_codigo'] ? $v['fuente_codigo'] . ' · ' : '') . $v['titulo_documento']) ?></td>
                <td><?= h($v['creado_en']) ?></td>
              </tr>
            <?php endforeach; ?>
          </table>
        </details>
      <?php endif; ?>
    <?php endforeach; ?>
  </section>
<?php endforeach;
pie();
