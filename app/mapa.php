<?php
// P06 · Mapa familia × nivel (Documento 5, §3.1). El color de cada celda es el estado del auditor.
require_once __DIR__ . '/lib/vistas.php';

$exp = expediente_actual();
$aud = auditar((int)$exp['id']);
$celdaId = (int)($_GET['celda'] ?? 0);
$celda = null;
foreach ($aud['celdas'] as $c) {
    if ($c['celda_id'] === $celdaId) {
        $celda = $c;
    }
}

encabezado('Mapa familia × nivel', 'mapa', 'Matriz 3 × 3 de la sección F del D0, coloreada por el estado que calcula el auditor. Haga clic en una celda para ver sus cargos.');
?>
<div class="barra-acciones">
  <a class="boton secundario" href="auditoria.php">Ver la lista de vacíos</a>
</div>
<section class="bloque">
  <?= render_mapa($aud, true, $celdaId) ?>
  <p class="leyenda-cobertura"><?= h($aud['leyenda']) ?></p>
</section>

<?php if ($celda):
    $cargos = q("SELECT c.*, s.nombre AS sede,
                        (SELECT GROUP_CONCAT(CONCAT(p.codigo, ' · ', p.nombre_mostrado) SEPARATOR '; ')
                           FROM vinculo v JOIN persona p ON p.id = v.persona_id WHERE v.cargo_id = c.id) AS titulares
                   FROM cargo c LEFT JOIN sede s ON s.id = c.sede_id
                  WHERE c.organizacion_id = ? AND c.familia_codigo = ? AND c.nivel_codigo = ? ORDER BY c.id",
                [(int)$exp['organizacion_id'], $celda['familia'], $celda['nivel']]);
?>
<section class="bloque" id="detalle-celda">
  <h2><?= h($celda['celda']) ?> · <span class="ley cm-<?= h($celda['estado']) ?>"><?= h($celda['estado_texto']) ?></span></h2>
  <?php if (!$cargos): ?>
    <p class="vacio">Sin cargos registrados en esta celda. Esto no demuestra que no existan.</p>
  <?php else: ?>
  <table class="tabla">
    <thead><tr><th>Cargo</th><th>Titulares</th><th>Evidencia (versiones vigentes)</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($cargos as $cg):
        $afs = q("SELECT a.id, a.atributo, a.estado_evidencia, a.estado_vigencia FROM afirmacion a
                   WHERE a.es_historico = 0 AND ((a.sujeto_tipo = 'cargo' AND a.sujeto_id = ?)
                      OR (a.sujeto_tipo = 'persona' AND a.sujeto_id IN (SELECT persona_id FROM vinculo WHERE cargo_id = ?)))
                   ORDER BY a.id", [(int)$cg['id'], (int)$cg['id']]); ?>
      <tr>
        <td><span class="codigo"><?= h(codigo_cargo($cg)) ?></span> <?= etiqueta_simulado((bool)$cg['es_simulado']) ?><br>
            <strong class="titulo-original"><?= h($cg['titulo_original']) ?></strong> <span class="idioma"><?= h($cg['idioma_titulo']) ?></span>
            <?php if ($cg['titulo_traduccion']): ?><br><small class="traduccion">Traducción: <?= h($cg['titulo_traduccion']) ?></small><?php endif; ?></td>
        <td><?= $cg['titulares'] ? h($cg['titulares']) : '<span class="sin-dato">Sin titular conocido</span>' ?></td>
        <td><?php if (!$afs): ?><span class="sin-dato">Sin afirmaciones</span><?php endif; ?>
            <?php foreach ($afs as $a): ?>
              <div class="fila-af"><code><?= h(codigo_afirmacion((int)$a['id'])) ?></code> <?= h($a['atributo']) ?> · <?= etiqueta_estado($a['estado_evidencia']) ?> <?= etiqueta_vigencia($a['estado_vigencia']) ?></div>
            <?php endforeach; ?></td>
        <td><a class="enlace-detalle" href="detalle.php?tipo=cargo&amp;id=<?= (int)$cg['id'] ?>">Ver evidencia</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</section>
<?php endif;
pie();
