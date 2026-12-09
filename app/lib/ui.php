<?php
require_once __DIR__ . '/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

const ESTADOS_EVIDENCIA = [
    'confirmado_cliente'        => 'Confirmado por el cliente',
    'declarado_profesional'     => 'Declarado por el profesional',
    'corroborado_independiente' => 'Corroborado por fuentes independientes',
    'reportado_tercero'         => 'Reportado por tercero',
    'sugerido_preverix'         => 'Sugerido por PREVERIX',
    'pendiente_conflicto'       => 'Pendiente o en conflicto',
    'validado_usuario'          => 'Validado por el usuario',
];

const ESTADOS_VIGENCIA = [
    'vigente_con_evidencia' => 'Vigente con evidencia',
    'vigencia_pendiente'    => 'Vigencia pendiente',
    'historico'             => 'Histórico',
];

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

// Expediente activo: el elegido en P1 o, si no hay, el primero.
function expediente_actual(): ?array
{
    $id = (int)($_SESSION['expediente_id'] ?? 0);
    $e = $id ? q1('SELECT * FROM expediente WHERE id = ?', [$id]) : null;
    return $e ?? q1('SELECT * FROM expediente ORDER BY id LIMIT 1');
}

// INV-5: el estado se muestra como TEXTO; lo sugerido tiene un estilo propio
// (cursiva, borde discontinuo y la leyenda «no es un hecho»).
function etiqueta_estado(string $estado): string
{
    $texto = ESTADOS_EVIDENCIA[$estado] ?? $estado;
    if ($estado === 'sugerido_preverix') {
        $texto .= ' · no es un hecho';
    }
    return '<span class="estado est-' . h($estado) . '">' . h($texto) . '</span>';
}

function etiqueta_vigencia(string $v): string
{
    return '<span class="vigencia vig-' . h($v) . '">' . h(ESTADOS_VIGENCIA[$v] ?? $v) . '</span>';
}

// INV-8 / regla 3.3: todo registro DEMO- se rotula «Simulado».
function etiqueta_simulado(bool $simulado): string
{
    return $simulado ? '<span class="simulado" title="Registro ficticio con código DEMO-">Simulado</span>' : '';
}

function fecha($f): string
{
    return $f ? h($f) : '<em class="tenue">no indicada</em>';
}

// Logotipo: un escudo con marca de verificación (evidencia comprobada).
function logo_svg(): string
{
    return '<svg class="logo" viewBox="0 0 32 32" aria-hidden="true"><path d="M16 2 4 7v8c0 7.5 5.1 13.4 12 15 6.9-1.6 12-7.5 12-15V7L16 2z" fill="currentColor" opacity=".18"/>'
         . '<path d="M16 2 4 7v8c0 7.5 5.1 13.4 12 15 6.9-1.6 12-7.5 12-15V7L16 2z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>'
         . '<path d="m10.5 16 4 4 7-8" fill="none" stroke="#f0b43c" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg>';
}

function encabezado(string $titulo, string $activa, string $subtitulo = ''): void
{
    $paginas = [
        'inicio'     => ['index.php', 'Inicio'],
        'expediente' => ['expediente.php', 'Expediente'],
        'directorio' => ['directorio.php', 'Directorio'],
        'afirmacion' => ['afirmacion.php', 'Registrar'],
        'extraer'    => ['extraer.php', 'Extraer'],
        'auditoria'  => ['auditoria.php', 'Auditoría'],
        'mapa'       => ['mapa.php', 'Mapa'],
        'agente'     => ['agente.php', 'Agente R01'],
        'reporte'    => ['reporte.php', 'Reporte R01'],
    ];
    echo '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . h($titulo) . ' · PREVERIX</title>';
    echo '<link rel="stylesheet" href="assets/estilos.css"></head><body>';
    echo '<header class="barra"><div class="barra-interior">';
    echo '<a class="marca" href="index.php">' . logo_svg() . '<span>PREVERIX<small>Base de evidencias</small></span></a><nav>';
    foreach ($paginas as $clave => [$url, $txt]) {
        echo '<a href="' . $url . '"' . ($clave === $activa ? ' class="activa"' : '') . '>' . h($txt) . '</a>';
    }
    echo '</nav>';
    echo '</div></header><main>';
    echo '<div class="cabecera-pagina"><h1>' . h($titulo) . '</h1>';
    if ($subtitulo !== '') {
        echo '<p class="subtitulo">' . h($subtitulo) . '</p>';
    }
    echo '</div>';
}

function pie(): void
{
    echo '</main><footer><div class="pie-interior"><span><strong>PREVERIX</strong> · «Mejor prever que corregir»</span>'
       . '<span>Organización real documentada con fuentes oficiales · Todo registro con código DEMO- es simulado</span></div></footer></body></html>';
}

function aviso(string $tipo, string $msg): string
{
    return '<div class="aviso aviso-' . h($tipo) . '">' . $msg . '</div>';
}

// Nombre legible del sujeto de una afirmación.
function nombre_sujeto(string $tipo, int $id): string
{
    switch ($tipo) {
        case 'organizacion':
            $r = q1('SELECT razon_social AS n FROM organizacion WHERE id = ?', [$id]);
            break;
        case 'cargo':
            $r = q1("SELECT CONCAT(COALESCE(CONCAT(codigo,' · '),''), titulo_original) AS n FROM cargo WHERE id = ?", [$id]);
            break;
        case 'persona':
            $r = q1("SELECT CONCAT(codigo,' · ',nombre_mostrado) AS n FROM persona WHERE id = ?", [$id]);
            break;
        case 'sede':
            $r = q1('SELECT nombre AS n FROM sede WHERE id = ?', [$id]);
            break;
        default:
            $r = ['n' => 'Vínculo #' . $id];
    }
    return $r['n'] ?? ('#' . $id);
}
