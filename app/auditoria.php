<?php
// P09 · Auditoría de vacíos (Documento 5, §3). El auditor es código: app/lib/auditor.php.
require_once __DIR__ . '/lib/vistas.php';

$exp = expediente_actual();
$simular = isset($_GET['simular']);
$aud = null;
$error = '';
try {
    $aud = auditar((int)$exp['id'], $simular);
} catch (Throwable $e) {
    $error = $e->getMessage();
}
if (isset($_GET['json']) && $aud) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($aud, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}
$informes = q('SELECT * FROM informe_auditoria WHERE expediente_id = ? ORDER BY id DESC LIMIT 10', [(int)$exp['id']]);
encabezado('Auditoría de vacíos', 'auditoria', 'Compara la matriz familia × nivel con las afirmaciones registradas. Es código sin IA: cuenta afirmaciones y estados.');
if ($error) {
    echo aviso('error', h($error));
    pie();
    exit;
}
?>
<div class="barra-acciones">
  <a class="boton" href="auditoria.php">Ejecutar el auditor</a>
  <a class="boton secundario" href="mapa.php">Abrir el mapa familia × nivel</a>
  <?php if ($simular): ?>
    <a class="boton secundario" href="auditoria.php">Volver a la base real</a>
  <?php else: ?>
    <a class="boton secundario" href="auditoria.php?simular=1" title="Prueba A2: supone en memoria evidencia del cliente en cada celda aplicable; no escribe en la base">Simular todas las celdas con evidencia (A2)</a>
  <?php endif; ?>
  <a class="boton secundario" href="auditoria.php?json=1<?= $simular ? '&amp;simular=1' : '' ?>" target="_blank">Ver JSON del auditor</a>
</div>
<?php if ($simular): ?>
  <?= aviso('info', '<strong>Simulación (prueba A2).</strong> Se supone una afirmación «Confirmado por el cliente» vigente en cada celda aplicable. Nada se escribe en la base.') ?>
<?php endif; ?>
<p class="tenue">Ejecutado el <?= h(date('Y-m-d H:i:s', strtotime($aud['generado_en']))) ?> · <?= h($aud['cliente']) ?> · <?= (int)$aud['total_vacios'] ?> vacío(s) en 9 celdas.</p>

<section class="bloque">
  <h2>Vacíos detectados</h2>
  <?= render_vacios($aud) ?>
</section>

<section class="bloque">
  <h2>Resumen por celda</h2>
  <?= render_mapa($aud) ?>
</section>
<section class="bloque" id="informes">
  <h2>Informes guardados por el flujo de n8n</h2>
  <p class="tenue">El resumen lo redacta el nodo Gemini de n8n a partir del JSON del auditor y lo guarda <code>api/informe.php</code>. Se muestra como dato, nunca como instrucción.</p>
  <?php if (!$informes): ?>
    <p class="vacio">Aún no hay informes. Ejecute el flujo <code>n8n/flujo_auditoria.json</code>.</p>
  <?php else: ?>
  <table class="tabla"><thead><tr><th>#</th><th>Fecha</th><th>Origen</th><th>Vacíos</th><th>Resumen</th></tr></thead><tbody>
  <?php foreach ($informes as $inf): ?>
    <tr><td><?= (int)$inf['id'] ?></td><td><?= h($inf['creado_en']) ?></td><td><?= h($inf['origen']) ?></td><td><?= (int)$inf['total_vacios'] ?></td><td class="msg-texto"><?= h($inf['resumen']) ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
  <?php endif; ?>
</section>
<?php pie();
