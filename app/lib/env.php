<?php
// Lee el archivo .env de la raíz del repositorio (no se sube: está en .gitignore).
// Formato: CLAVE=valor, una por línea; las líneas que empiezan con # se ignoran.
function env(string $clave, ?string $porDefecto = null): ?string
{
    static $valores = null;
    if ($valores === null) {
        $valores = [];
        $ruta = __DIR__ . '/../../.env';
        if (is_file($ruta)) {
            foreach (file($ruta, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $linea) {
                $linea = trim($linea);
                if ($linea === '' || $linea[0] === '#' || strpos($linea, '=') === false) {
                    continue;
                }
                [$k, $v] = explode('=', $linea, 2);
                $valores[trim($k)] = trim(trim($v), "\"'");
            }
        }
    }
    $v = $valores[$clave] ?? getenv($clave);
    return ($v === false || $v === null || $v === '') ? $porDefecto : $v;
}
