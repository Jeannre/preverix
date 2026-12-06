<?php
// P1 · Ficha de expediente: crea y edita el expediente del caso.
// Campos obligatorios: cliente, país, oferta y objetivo. Se validan aquí
// y la base los vuelve a exigir (NOT NULL + CHECK chk_exp_obligatorios).
require_once __DIR__ . '/lib/ui.php';

$errores = [];
$mensaje = '';
$orgs = q('SELECT id, razon_social, nombre_comercial FROM organizacion ORDER BY razon_social');

$vacio = [
    'id' => 0, 'organizacion_id' => '', 'pais' => '', 'sector' => 'Minería', 'oferta' => '', 'relacion_actual' => 'Nunca le ha vendido',
    'area_interes' => 'Logística, compras, abastecimiento, contratos, materiales y almacenes', 'ruta_actual' => 'R00', 'objetivo' => '', 'idiomas' => 'es,en',
    'profundidad' => 'estandar', 'just_profundidad' => 'Tres familias × tres niveles cubren R00 y R01 en seis días; la ampliada multiplica fuentes sin cambiar la ruta.', 'modo' => 'desde_cero', 'just_modo' => 'El proveedor nunca le ha vendido a Las Bambas: no existe historial que continuar.',
    'formato_reporte' => 'html_imprimible', 'just_formato' => 'Se genera con PHP sin librerías extra y conserva los rótulos de estado de evidencia y vigencia.',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $d = [];
    foreach ($vacio as $k => $_) {
        $d[$k] = trim((string)($_POST[$k] ?? ''));
    }
    $d['id'] = (int)$d['id'];

    // Validación en el formulario (la base la repite).
    if ($d['organizacion_id'] === '' || !q1('SELECT id FROM organizacion WHERE id = ?', [(int)$d['organizacion_id']])) {
        $errores['organizacion_id'] = 'Elija el cliente.';
    }
    foreach (['pais' => 'el país', 'oferta' => 'la oferta', 'objetivo' => 'el objetivo'] as $k => $txt) {
        if ($d[$k] === '') {
            $errores[$k] = 'Escriba ' . $txt . '.';
        }
    }
    foreach (['just_profundidad', 'just_modo', 'just_formato'] as $k) {
        if ($d[$k] === '') {
            $errores[$k] = 'Escriba la justificación de la decisión (una línea).';
        }
    }
    if (!in_array($d['ruta_actual'], ['R00', 'R01'], true))                 { $errores['ruta_actual'] = 'Ruta inválida.'; }
    if (!in_array($d['profundidad'], ['estandar', 'ampliada'], true))       { $errores['profundidad'] = 'Valor inválido.'; }
    if (!in_array($d['modo'], ['desde_cero', 'continuidad'], true))         { $errores['modo'] = 'Valor inválido.'; }
    if ($d['formato_reporte'] !== 'html_imprimible')                        { $errores['formato_reporte'] = 'Valor inválido.'; }

    if (!$errores) {
        $campos = ['organizacion_id', 'pais', 'sector', 'oferta', 'relacion_actual', 'area_interes', 'ruta_actual',
                   'objetivo', 'idiomas', 'profundidad', 'just_profundidad', 'modo', 'just_modo', 'formato_reporte', 'just_formato'];
        $params = [];
        foreach ($campos as $k) {
            $params[$k] = ($d[$k] === '' && in_array($k, ['sector', 'relacion_actual', 'area_interes'], true)) ? null : $d[$k];
        }
        $params['organizacion_id'] = (int)$params['organizacion_id'];
        try {
            $pdo = db();
            $pdo->beginTransaction();
            if ($d['id'] > 0) {
                $set = implode(', ', array_map(fn($k) => "$k = :$k", $campos));
                $params['id'] = $d['id'];
                $pdo->prepare("UPDATE expediente SET $set WHERE id = :id")->execute($params);
                $id = $d['id'];
                $mensaje = 'Expediente actualizado.';
            } else {
                $cols = implode(', ', $campos);
                $phs  = implode(', ', array_map(fn($k) => ":$k", $campos));
                $pdo->prepare("INSERT INTO expediente ($cols) VALUES ($phs)")->execute($params);
                $id = (int)$pdo->lastInsertId();
                crear_matriz($pdo, $id);
                $mensaje = 'Expediente creado con su matriz de 9 celdas.';
            }
            $pdo->commit();
            $_SESSION['expediente_id'] = $id;
            header('Location: expediente.php?id=' . $id . '&ok=' . urlencode($mensaje));
            exit;
        } catch (PDOException $e) {
            if (db()->inTransaction()) {
                db()->rollBack();
            }
            $errores['_base'] = 'La base de datos rechazó el expediente: ' . h($e->getMessage());
        }
    }
    $exp = $d;
} else {
    $id = (int)($_GET['id'] ?? 0);
    if (isset($_GET['nuevo'])) {
        $exp = $vacio;
    } else {
        $exp = $id ? q1('SELECT * FROM expediente WHERE id = ?', [$id]) : expediente_actual();
        $exp = $exp ?? $vacio;
    }
    if (!empty($exp['id'])) {
        $_SESSION['expediente_id'] = (int)$exp['id'];
    }
}

// Genera las nueve celdas familia × nivel con la configuración del D0 (sección F).
function crear_matriz(PDO $pdo, int $expId): void
{
    $plantilla = [
        ['compras_bienes', 'gerencia', 1, null, 'alta', 1, '"Las Bambas" gerencia abastecimiento logística', '"Las Bambas" supply chain manager'],
        ['compras_bienes', 'jefatura', 1, null, 'alta', 0, null, null],
        ['compras_bienes', 'profesional', 1, null, 'alta', 1, '"Las Bambas" comprador bienes proveedores', '"Las Bambas" procurement buyer'],
        ['contratos', 'gerencia', 1, null, 'media', 0, null, null],
        ['contratos', 'jefatura', 1, null, 'alta', 1, '"Las Bambas" superintendencia contratos', '"Las Bambas" contracts superintendent'],
        ['contratos', 'profesional', 1, null, 'baja', 0, null, null],
        ['usuario_tecnico', 'gerencia', 0, 'No compra ni especifica en el día a día', null, 0, null, null],
        ['usuario_tecnico', 'jefatura', 1, null, 'media', 0, null, null],
        ['usuario_tecnico', 'profesional', 1, null, 'baja', 0, null, null],
    ];
    $st = $pdo->prepare('INSERT INTO celda_matriz (expediente_id, familia_codigo, nivel_codigo, aplica, motivo_no_aplica, prioridad, es_critica, consulta_es, consulta_en)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ($plantilla as $fila) {
        $st->execute(array_merge([$expId], $fila));
    }
}

function campo_error(array $errores, string $k): string
{
    return isset($errores[$k]) ? '<span class="error-campo">' . h($errores[$k]) . '</span>' : '';
}

$lista = q('SELECT e.id, o.razon_social, e.pais, e.oferta, e.ruta_actual FROM expediente e JOIN organizacion o ON o.id = e.organizacion_id ORDER BY e.id');

encabezado('Ficha de expediente', 'expediente');

// Las tres decisiones del D0 se conservan en la base; aquí solo se muestran como resumen.
$etiquetas = [
    'estandar' => 'Profundidad estándar', 'ampliada' => 'Profundidad ampliada',
    'desde_cero' => 'Desde cero', 'continuidad' => 'Continuidad',
    'html_imprimible' => 'Reporte HTML imprimible',
];
$resumen = 'Ruta R00 → R01 · ' . ($etiquetas[$exp['profundidad']] ?? '') . ' · ' . ($etiquetas[$exp['modo']] ?? '') . ' · ' . ($etiquetas[$exp['formato_reporte']] ?? '');
?>
<nav class="pestanas">
  <a class="pestana nueva<?= empty($exp['id']) ? ' activa' : '' ?>" href="expediente.php?nuevo=1">+ Crear expediente</a>
  <?php foreach ($lista as $l): ?>
    <a class="pestana<?= (int)$l['id'] === (int)$exp['id'] ? ' activa' : '' ?>" href="expediente.php?id=<?= (int)$l['id'] ?>">Ficha <?= (int)$l['id'] ?></a>
  <?php endforeach; ?>
</nav>

<?php
if (isset($_GET['ok'])) {
    echo aviso('ok', h($_GET['ok']));
}
if (isset($errores['_base'])) {
    echo aviso('error', $errores['_base']);
} elseif ($errores) {
    echo aviso('error', 'No se guardó: complete los campos obligatorios marcados.');
}
?>
<form method="post" class="ficha-expediente" novalidate>
  <input type="hidden" name="id" value="<?= (int)$exp['id'] ?>">
  <?php foreach (['sector', 'relacion_actual', 'area_interes', 'ruta_actual', 'idiomas', 'profundidad', 'just_profundidad', 'modo', 'just_modo', 'formato_reporte', 'just_formato'] as $k): ?>
    <input type="hidden" name="<?= $k ?>" value="<?= h($exp[$k] ?? '') ?>">
  <?php endforeach; ?>

  <div class="fila-2">
    <label>Cliente
      <select name="organizacion_id" class="<?= isset($errores['organizacion_id']) ? 'con-error' : '' ?>">
        <option value="">— elija el cliente —</option>
        <?php foreach ($orgs as $o): ?>
          <option value="<?= (int)$o['id'] ?>" <?= (string)$o['id'] === (string)$exp['organizacion_id'] ? 'selected' : '' ?>><?= h($o['razon_social']) ?></option>
        <?php endforeach; ?>
      </select><?= campo_error($errores, 'organizacion_id') ?>
    </label>
    <label>País
      <input name="pais" value="<?= h($exp['pais']) ?>" class="<?= isset($errores['pais']) ? 'con-error' : '' ?>"><?= campo_error($errores, 'pais') ?>
    </label>
  </div>
  <label>Oferta
    <input name="oferta" value="<?= h($exp['oferta']) ?>" class="<?= isset($errores['oferta']) ? 'con-error' : '' ?>"><?= campo_error($errores, 'oferta') ?>
  </label>
  <label>Objetivo
    <input name="objetivo" value="<?= h($exp['objetivo']) ?>" class="<?= isset($errores['objetivo']) ? 'con-error' : '' ?>"><?= campo_error($errores, 'objetivo') ?>
  </label>
  <p class="resumen-decisiones"><?= h($resumen) ?></p>
  <button type="submit" class="boton">Guardar expediente</button>
</form>
<?php pie();
