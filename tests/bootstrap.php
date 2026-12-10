<?php
// Arranque de PHPUnit (Día 6). Carga el código que DECIDE: verificador, auditor y validación del plan.
// Las pruebas no se conectan a la base ni llaman a Gemini: reciben JSON y filas escritas a mano.
mb_internal_encoding('UTF-8');
date_default_timezone_set('America/Lima');

require_once __DIR__ . '/../app/lib/verificador.php';
require_once __DIR__ . '/../app/lib/plan.php';
