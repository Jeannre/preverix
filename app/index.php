<?php
require_once __DIR__ . '/lib/ui.php';
$exp = expediente_actual();
$org = $exp ? q1('SELECT * FROM organizacion WHERE id = ?', [(int)$exp['organizacion_id']]) : null;
$c = q1("SELECT
  (SELECT COUNT(*) FROM cargo) cargos,
  (SELECT COUNT(*) FROM cargo c WHERE NOT EXISTS (SELECT 1 FROM vinculo v WHERE v.cargo_id = c.id)) sin_titular,
  (SELECT COUNT(*) FROM persona) personas,
  (SELECT COUNT(*) FROM fuente) fuentes,
  (SELECT COUNT(*) FROM fuente WHERE es_oficial_cliente = 1) oficiales,
  (SELECT COUNT(*) FROM afirmacion WHERE es_historico = 0) afirmaciones,
  (SELECT COUNT(*) FROM afirmacion WHERE es_historico = 1) historicas,
  (SELECT COUNT(*) FROM afirmacion WHERE es_historico = 0 AND estado_evidencia = 'confirmado_cliente') confirmadas,
  (SELECT COUNT(*) FROM afirmacion WHERE es_historico = 0 AND estado_evidencia = 'sugerido_preverix') sugeridas");
encabezado('Inicio', 'inicio');
?>
<section class="portada">
  <div>
    <p class="antetitulo">Expediente vivo · <?= $exp ? h($exp['ruta_actual']) : '' ?></p>
    <h2><?= $org ? h($org['razon_social']) : 'Sin expediente' ?></h2>
    <p class="portada-texto"><?= $exp ? h($exp['oferta']) : '' ?></p>
    <p class="portada-objetivo"><?= $exp ? h($exp['objetivo']) : '' ?></p>
    <div class="portada-acciones">
      <a class="boton" href="directorio.php">Abrir el directorio</a>
      <a class="boton secundario" href="afirmacion.php">Registrar afirmación</a>
    </div>
  </div>
  <div class="cifras">
    <div class="cifra"><strong><?= (int)$c['afirmaciones'] ?></strong><span>afirmaciones vigentes</span></div>
    <div class="cifra"><strong><?= (int)$c['confirmadas'] ?></strong><span>confirmadas por el cliente</span></div>
    <div class="cifra"><strong><?= (int)$c['oficiales'] ?></strong><span>fuentes oficiales</span></div>
    <div class="cifra"><strong><?= (int)$c['historicas'] ?></strong><span>versiones históricas</span></div>
  </div>
</section>

<div class="tarjetas">
  <a class="tarjeta" href="expediente.php">
    <span class="icono"><svg viewBox="0 0 24 24"><path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg></span>
    <h3>Ficha de expediente</h3>
    <p>Cliente, país, oferta y objetivo, con las tres decisiones, la matriz 3 × 3 y el plan R01.</p>
    <span class="tarjeta-dato"><?= $exp ? h($exp['pais']) . ' · ' . h($exp['sector'] ?? '') : '—' ?></span>
  </a>
  <a class="tarjeta" href="directorio.php">
    <span class="icono"><svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 19c.8-3.4 3.4-5 6.5-5s5.7 1.6 6.5 5"/><circle cx="17" cy="9" r="2.5"/><path d="M16 14c2.6 0 4.6 1.3 5.5 4"/></svg></span>
    <h3>Directorio</h3>
    <p>Cargos y personas con filtros por familia, nivel, estado de evidencia y vigencia.</p>
    <span class="tarjeta-dato"><?= (int)$c['cargos'] ?> cargos · <?= (int)$c['personas'] ?> personas · <?= (int)$c['sin_titular'] ?> sin titular</span>
  </a>
  <a class="tarjeta" href="directorio.php#cargos">
    <span class="icono"><svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="6.5"/><path d="m16 16 5 5"/><path d="m8.5 11 2 2 3.5-4"/></svg></span>
    <h3>Detalle con evidencia</h3>
    <p>Cada atributo con su fuente, fecha del dato, fecha de consulta e historial de versiones.</p>
    <span class="tarjeta-dato">Desde el directorio, «Ver evidencia»</span>
  </a>
  <a class="tarjeta" href="afirmacion.php">
    <span class="icono"><svg viewBox="0 0 24 24"><path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.5 6.5 4 4"/></svg></span>
    <h3>Registrar o corregir afirmación</h3>
    <p>Sin fuente no se guarda. Una corrección crea una versión nueva y la anterior pasa a histórico.</p>
    <span class="tarjeta-dato"><?= (int)$c['fuentes'] ?> fuentes · <?= (int)$c['sugeridas'] ?> sugerencias por verificar</span>
  </a>
</div>
<?php pie();
