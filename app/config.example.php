<?php
// Plantilla de configuración. NO contiene credenciales reales.
// Copie este archivo como app/config.php (que está en .gitignore) y complete sus datos.
return [
    'db_host' => '127.0.0.1',
    'db_port' => 3306,          // XAMPP usa 3306 por defecto
    'db_name' => 'preverix',
    'db_user' => 'preverix_app', // Día 6 (S4): usuario sin root, solo SELECT/INSERT/UPDATE (database/usuario_app.sql)
    'db_pass' => '',            // la clave que puso en database/usuario_app.sql
    // Día 5: usuario de SOLO LECTURA para el auditor y el agente (database/usuario_mcp.sql)
    'db_lectura_user' => 'preverix_mcp',
    'db_lectura_pass' => '',    // la misma clave que puso en mcp/.env
];
