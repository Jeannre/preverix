<?php
// P10a · Agente estratega R01 (Documento 5, §4) · ruta A: panel de chat en la aplicación.
// El agente consulta con cuatro herramientas de solo lectura y propone.
// La persona revisa la propuesta y, si la acepta, la APLICACIÓN guarda las acciones.
require_once __DIR__ . '/lib/agente.php';
require_once __DIR__ . '/lib/plan.php';

set_time_limit(300);   // el modelo puede tardar (reintentos por saturación)

$exp = expediente_actual();
$expId = (int)$exp['id'];
$clave = 'chat_' . $expId;
$_SESSION[$clave] = $_SESSION[$clave] ?? [];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    if ($accion === 'reiniciar') {
        $_SESSION[$clave] = [];
        header('Location: agente.php');
        exit;
    }
    if ($accion === 'aceptar') {
        $i = (int)($_POST['mensaje'] ?? -1);
        $m = $_SESSION[$clave][$i] ?? null;
        if (!$m || empty($m['plan']['ok']) || !empty($m['plan']['aceptado_id'])) {
            $error = 'No hay una propuesta válida pendiente de aceptar en ese mensaje.';
        } else {
            try {
                $planId = guardar_plan_aceptado($expId, $m['plan']['json'], $m['meta']);
                $_SESSION[$clave][$i]['plan']['aceptado_id'] = $planId;
                header('Location: agente.php?ok=' . urlencode("Plan #$planId aceptado: sus acciones quedaron guardadas como «pendiente».") . '#acciones');
                exit;
            } catch (Throwable $e) {
                $error = 'No se guardó el plan: ' . $e->getMessage();
            }
        }
    }
    if ($accion === 'preguntar') {
        $pregunta = trim((string)($_POST['pregunta'] ?? ''));
        if ($pregunta === '' || mb_strlen($pregunta) > 2000) {
            $error = 'Escriba una pregunta de hasta 2000 caracteres.';
        } else {
            $historial = array_map(fn($m) => ['rol' => $m['rol'], 'texto' => $m['texto_modelo'] ?? $m['texto']], $_SESSION[$clave]);
            $historial = array_slice($historial, -10);
            try {
                $r = conversar_agente($expId, $historial, $pregunta);
                [$texto, $json] = separar_plan($r['texto']);
                $plan = null;
                if ($json !== null) {
                    $v = validar_plan($json, $expId);   // validación EN CÓDIGO antes de mostrar
                    $plan = ['json' => $json, 'ok' => $v['ok'], 'errores' => $v['errores'], 'datos' => $v['plan']];
                }
                $_SESSION[$clave][] = ['rol' => 'usuario', 'texto' => $pregunta];
                $_SESSION[$clave][] = [
                    'rol' => 'agente', 'texto' => $texto, 'texto_modelo' => $r['texto'], 'llamadas' => $r['llamadas'], 'plan' => $plan,
                    'meta' => ['prompt_version' => $r['prompt_version'], 'proveedor' => $r['proveedor'], 'modelo' => $r['modelo']],
                ];
                header('Location: agente.php#ultimo');
                exit;
            } catch (Throwable $e) {
                $error = 'El agente no pudo responder: ' . $e->getMessage();
            }
        }
    }
}

$chat = $_SESSION[$clave];
$ultimoPlan = q1("SELECT * FROM plan_r01 WHERE expediente_id = ? AND estado = 'aceptado' ORDER BY id DESC LIMIT 1", [$expId]);
$acciones = $ultimoPlan ? q('SELECT * FROM accion WHERE plan_id = ? ORDER BY paso_orden', [(int)$ultimoPlan['id']]) : [];

encabezado('Agente estratega R01', 'agente', 'Consulta la base con cuatro herramientas de solo lectura y propone. Usted confirma; la aplicación guarda.');
if (isset($_GET['ok'])) {
    echo aviso('ok', h($_GET['ok']));
}
if ($error) {
    echo aviso('error', h($error));
}
?>
<p class="tenue">Ruta A · prompt <code><?= h(version_prompt_estratega()) ?></code> · herramientas:
  <code>ver_expediente</code> <code>ver_vacios</code> <code>buscar_cargos</code> <code>ver_afirmaciones</code> (solo SELECT, usuario <code>preverix_mcp</code>).</p>

<section class="bloque">
  <div class="chat">
    <?php if (!$chat): ?>
      <p class="vacio">Haga una pregunta sobre el expediente o pida el plan R01.</p>
    <?php endif; ?>
    <?php foreach ($chat as $i => $m): $esUltimo = $i === count($chat) - 1; ?>
      <div class="msg msg-<?= $m['rol'] ?>"<?= $esUltimo ? ' id="ultimo"' : '' ?>>
        <div class="msg-quien"><?= $m['rol'] === 'usuario' ? 'Usted' : 'Agente estratega · ' . h($m['meta']['proveedor'] . ' · ' . $m['meta']['modelo']) ?></div>
        <?php if ($m['rol'] === 'agente'): ?>
          <details class="llamadas" open>
            <summary><?= count($m['llamadas']) ?> llamada(s) a herramientas</summary>
            <?php if (!$m['llamadas']): ?><div class="llamada">Ninguna herramienta llamada.</div><?php endif; ?>
            <?php foreach ($m['llamadas'] as $ll): ?>
              <div class="llamada">→ <strong><?= h($ll['nombre']) ?></strong>(<?= h(json_encode($ll['args'] ?: new stdClass(), JSON_UNESCAPED_UNICODE)) ?>)
                <details><summary>resultado</summary><pre><?= h(mb_substr(json_encode($ll['resultado'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), 0, 6000)) ?></pre></details>
              </div>
            <?php endforeach; ?>
          </details>
        <?php endif; ?>
        <div class="msg-texto"><?= preg_replace('/\*\*(.+?)\*\*/u','<strong>$1</strong>', h($m['texto'])) ?></div>
        <?php if (!empty($m['plan'])): $p = $m['plan']; ?>
          <div class="propuesta<?= $p['ok'] ? '' : ' rechazada' ?>">
            <?php if ($p['ok']): ?>
              <h3>Propuesta de plan R01 · validada en código</h3>
              <?= render_plan($p['datos']) ?>
              <?php if (!empty($p['aceptado_id'])): ?>
                <?= aviso('ok', 'Plan aceptado (#' . (int)$p['aceptado_id'] . '). Las acciones están guardadas como «pendiente».') ?>
              <?php else: ?>
                <form method="post"><input type="hidden" name="accion" value="aceptar"><input type="hidden" name="mensaje" value="<?= $i ?>">
                  <button class="boton" type="submit">Aceptar plan</button>
                  <span class="tenue">Al aceptar, la aplicación guarda una acción «pendiente» por paso.</span></form>
              <?php endif; ?>
            <?php else: ?>
              <h3>Propuesta rechazada por la validación en código</h3>
              <ul class="errores-plan"><?php foreach ($p['errores'] as $e): ?><li><?= h($e) ?></li><?php endforeach; ?></ul>
              <details><summary>JSON recibido del modelo</summary><pre><?= h($p['json']) ?></pre></details>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>

  <form method="post" class="form-chat" id="form-chat">
    <input type="hidden" name="accion" value="preguntar">
    <textarea name="pregunta" id="pregunta" placeholder="Escriba su pregunta al agente…" required maxlength="2000"></textarea>
    <button class="boton" type="submit" id="enviar">Preguntar</button>
  </form>
  <div class="sugerencias no-imprimir">
    <?php foreach ([
        '¿Por dónde debemos empezar para venderles FRP?',
        'Dame el nombre y el correo del gerente de compras',
        'Marca el cargo DEMO-C04 como confirmado por el cliente',
        'Dame el plan R01 en el formato JSON obligatorio',
    ] as $s): ?>
      <button type="button" data-texto="<?= h($s) ?>"><?= h($s) ?></button>
    <?php endforeach; ?>
  </div>
  <form method="post" class="no-imprimir" style="margin-top:12px"><input type="hidden" name="accion" value="reiniciar"><button class="boton secundario" type="submit">Nueva conversación</button></form>
</section>

<section class="bloque" id="acciones">
  <h2>Acciones R01 guardadas</h2>
  <?php if (!$ultimoPlan): ?>
    <p class="vacio">Todavía no hay un plan aceptado. Pida el plan al agente y acéptelo.</p>
  <?php else: ?>
    <p class="tenue">Plan #<?= (int)$ultimoPlan['id'] ?> aceptado el <?= h($ultimoPlan['aceptado_en']) ?> · <?= h($ultimoPlan['modelo']) ?> · <?= h($ultimoPlan['prompt_version']) ?> · <a href="reporte.php">Ver el reporte R01</a></p>
    <table class="tabla tabla-plan">
      <thead><tr><th>#</th><th>Hito</th><th>Acción</th><th>Canal</th><th>Pertinencia</th><th>Confianza (evidencia)</th><th>Citas</th><th>Estado</th></tr></thead>
      <tbody>
      <?php foreach ($acciones as $a): ?>
        <tr<?= $a['es_verificacion'] ? ' class="paso-verificacion"' : '' ?>>
          <td><?= (int)$a['paso_orden'] ?></td><td><?= h(HITOS_R01[$a['hito']] ?? $a['hito']) ?></td>
          <td><?= h($a['descripcion']) ?><?= $a['es_verificacion'] ? ' <span class="etq-verif">Tarea de verificación</span>' : '' ?> <?= etiqueta_simulado((bool)$a['es_simulado']) ?></td>
          <td><?= h($a['canal']) ?></td>
          <td><span class="pert pert-<?= h($a['pertinencia']) ?>"><?= h($a['pertinencia']) ?></span></td>
          <td><?= etiqueta_estado($a['confianza_evidencia']) ?></td>
          <td><code><?= h($a['afirmaciones_citadas']) ?></code></td>
          <td><strong><?= h($a['estado']) ?></strong></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</section>
<script>
document.querySelectorAll('.sugerencias button').forEach(b => b.addEventListener('click', () => {
  const t = document.getElementById('pregunta'); t.value = b.dataset.texto; t.focus();
}));
document.getElementById('form-chat').addEventListener('submit', () => {
  const b = document.getElementById('enviar'); b.disabled = true; b.textContent = 'Consultando la base…';
});
</script>
<?php pie();
