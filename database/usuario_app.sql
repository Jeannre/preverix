-- =====================================================================
-- PREVERIX · Día 6 · S4 · usuario de la APLICACIÓN (no root)
-- La aplicación solo necesita SELECT, INSERT y UPDATE: nunca borra (trg_afirmacion_no_borra)
-- ni cambia el esquema. Sin DELETE, DROP, ALTER, CREATE, GRANT ni privilegios globales.
--
-- 1. Cambie 'CAMBIE_ESTA_CLAVE' por una contraseña propia (NO la suba al repositorio:
--    va solo en app/config.php, que está en .gitignore).
-- 2. Ejecute como administrador de MySQL (en XAMPP o en el despliegue con ngrok):
--      cmd /c "C:\xampp\mysql\bin\mysql.exe -uroot -P3306 < database\usuario_app.sql"
-- 3. En app/config.php: db_user = preverix_app, db_pass = la clave del paso 1.
-- En un hosting gratuito no se crean usuarios: el panel entrega uno propio (no root)
-- con permisos solo sobre su base; se declara en docs/despliegue.md.
-- =====================================================================
CREATE USER IF NOT EXISTS 'preverix_app'@'localhost' IDENTIFIED BY 'CAMBIE_ESTA_CLAVE';
CREATE USER IF NOT EXISTS 'preverix_app'@'127.0.0.1' IDENTIFIED BY 'CAMBIE_ESTA_CLAVE';

REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'preverix_app'@'localhost';
REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'preverix_app'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE ON preverix.* TO 'preverix_app'@'localhost';
GRANT SELECT, INSERT, UPDATE ON preverix.* TO 'preverix_app'@'127.0.0.1';
FLUSH PRIVILEGES;

-- Comprobación: debe mostrar solo «GRANT USAGE» y «GRANT SELECT, INSERT, UPDATE ON `preverix`.*»
SHOW GRANTS FOR 'preverix_app'@'127.0.0.1';
