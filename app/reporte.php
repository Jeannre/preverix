<?php
// P10b · Reporte R01 (Documento 5, §4.5): una sola página imprimible con la ficha, el mapa,
// los vacíos, el plan aceptado con sus citas y la advertencia.
// Se exporta a PDF desde el navegador: Imprimir → Guardar como PDF (docs/reporte-r01.pdf).
require_once __DIR__ . '/lib/plan.php';

$exp = expediente_actual();
$expId = (int)$exp['id'];
$org = q1('SELECT * FROM organizacion WHERE id = ?', [(int)$exp['organizacion_id']]);
$aud = auditar($expId);
$plan = q1("SELECT * FROM plan_r01 WHERE expediente_id = ? AND estado = 'aceptado' ORDER BY id DESC LIMIT 1", [$expId]);
$acciones = $plan ? q('SELECT a.*, c.codigo AS cargo_codigo FROM accion a LEFT JOIN cargo c ON c.id = a.cargo_id
                        WHERE a.plan_id = ? ORDER BY a.paso_orden', [(int)$plan['id']]) : [];
$planJson = $plan ? json_decode($plan['plan_json'], true) : null;

// Las citas del plan, con su estado y su fuente (para que el lector pueda comprobarlas)
$citas = [];
foreach ($acciones as $a) {
    foreach (array_filter(explode(',', (string)$a['afirmaciones_citadas'])) as $c) {
        $citas[$c] = true;
    }
}
$detalleCitas = [];
if ($citas) {
    $ids = array_map(fn($c) => (int)substr($c, 3), array_keys($citas));
    $detalleCitas = q('SELECT a.id, a.sujeto_tipo, a.sujeto_id, a.atributo, a.valor, a.estado_evidencia, a.estado_vigencia,
                              f.titulo_documento, f.url, f.codigo AS fuente_codigo, f.es_simulada, f.fecha_consulta
                         FROM afirmacion a JOIN fuente f ON f.id = a.fuente_id
                        WHERE a.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY a.id', $ids);
}

encabezado('Reporte R01', 'reporte', 'Ficha, mapa, vacíos y plan aceptado en una sola página imprimible.');
?>
<div class="barra-acciones no-imprimir">
  <button class="boton" onclick="window.print()">Imprimir → Guardar como PDF</button>
  <a class="boton secundario" href="agente.php">Volver al agente</a>
</div>

<article class="reporte">
  <p class="tenue">Generado el <?= h(date('Y-m-d H:i')) ?> · PREVERIX · Expediente <?= $expId ?></p>

  <section class="bloque">
    <h2>1. Ficha del expediente</h2>
    <table class="tabla ficha-campos">
      <tr><th>Cliente</th><td><?= h($org['razon_social']) ?> (<?= h($org['dominio_oficial']) ?>)</td></tr>
      <tr><th>País · sector</th><td><?= h($exp['pais']) ?> · <?= h($exp['sector'] ?? '') ?></td></tr>
      <tr><th>Oferta</th><td><?= h($exp['oferta']) ?></td></tr>
      <tr><th>Relación actual</th><td><?= h($exp['relacion_actual'] ?? '') ?></td></tr>
      <tr><th>Ruta · objetivo</th><td><?= h($exp['ruta_actual']) ?> → R01 · <?= h($exp['objetivo']) ?></td></tr>
    </table>
  </section>

  <section class="bloque">
    <h2>2. Mapa familia × nivel</h2>
    <?= render_mapa($aud, false) ?>
  </section>

  <section class="bloque">
    <h2>3. Vacíos (auditor, código sin IA)</h2>
    <?= render_vacios($aud) ?>
  </section>

  <section class="bloque">
    <h2>4. Plan R01 aceptado</h2>
    <?php if (!$plan): ?>
      <p class="vacio">No hay un plan aceptado. Pídalo en «Agente R01» y acéptelo.</p>
    <?php else: ?>
      <p class="tenue">Plan #<?= (int)$plan['id'] ?> · propuesto por el agente (<?= h($plan['proveedor'] . ' · ' . $plan['modelo'] . ' · ' . $plan['prompt_version']) ?>), validado en código y aceptado por la persona el <?= h($plan['aceptado_en']) ?>.</p>
      <table class="tabla tabla-plan">
        <thead><tr><th>#</th><th>Hito</th><th>Acción</th><th>Cargo o canal</th><th>Pertinencia</th><th>Confianza (estado de evidencia)</th><th>Citas</th><th>Estado</th></tr></thead>
        <tbody>
        <?php foreach ($acciones as $a): ?>
          <tr<?= $a['es_verificacion'] ? ' class="paso-verificacion"' : '' ?>>
            <td><?= (int)$a['paso_orden'] ?></td>
            <td><?= h(HITOS_R01[$a['hito']] ?? $a['hito']) ?></td>
            <td><?= h($a['descripcion']) ?><?= $a['es_verificacion'] ? ' <span class="etq-verif">Tarea de verificación</span>' : '' ?> <?= etiqueta_simulado((bool)$a['es_simulado']) ?></td>
            <td><?= h($a['canal']) ?></td>
            <td><span class="pert pert-<?= h($a['pertinencia']) ?>"><?= h($a['pertinencia']) ?></span></td>
            <td><?= etiqueta_estado($a['confianza_evidencia']) ?></td>
            <td><code><?= h($a['afirmaciones_citadas']) ?></code></td>
            <td><?= h($a['estado']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php if (!empty($planJson['vacios_que_limitan_el_plan'])): ?>
        <h3>Vacíos que limitan el plan</h3>
        <ul class="lista-limites"><?php foreach ($planJson['vacios_que_limitan_el_plan'] as $v): ?><li><?= h($v) ?></li><?php endforeach; ?></ul>
      <?php endif; ?>

      <h3>Afirmaciones citadas</h3>
      <table class="tabla">
        <thead><tr><th>Código</th><th>Sujeto · atributo</th><th>Valor</th><th>Estado · vigencia</th><th>Fuente</th></tr></thead>
        <tbody>
        <?php foreach ($detalleCitas as $c): ?>
          <tr>
            <td><code><?= h(codigo_afirmacion((int)$c['id'])) ?></code></td>
            <td><?= h(nombre_sujeto($c['sujeto_tipo'], (int)$c['sujeto_id'])) ?> · <?= h($c['atributo']) ?></td>
            <td><?= h(mb_strimwidth($c['valor'], 0, 140, '…')) ?></td>
            <td><?= etiqueta_estado($c['estado_evidencia']) ?> <?= etiqueta_vigencia($c['estado_vigencia']) ?></td>
            <td><?= h($c['titulo_documento']) ?> <?= etiqueta_simulado((bool)$c['es_simulada']) ?><br><small class="tenue"><?= h($c['url'] ?? '') ?> · consultada <?= h($c['fecha_consulta']) ?></small></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </section>

  <div class="aviso aviso-info"><strong><?= h(ADVERTENCIA_PLAN) ?></strong> <?= h(LEYENDA_COBERTURA) ?>. Todo registro con código DEMO- es simulado.</div>
</article>
<?php pie();
