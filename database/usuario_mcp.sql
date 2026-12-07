-- =====================================================================
-- PREVERIX · Usuario de la base para el servidor MCP (D4-05, ADR-002)
-- Solo SELECT sobre la base preverix. No se usa root.
--
-- 1. Cambie 'CAMBIE_ESTA_CLAVE' por una contraseña propia (NO la suba al repositorio:
--    guárdela solo en mcp/.env, que está en .gitignore).
-- 2. Ejecute como administrador de MySQL:
--      cmd /c "C:\xampp\mysql\bin\mysql.exe -uroot -P3306 < database\usuario_mcp.sql"
-- =====================================================================
CREATE USER IF NOT EXISTS 'preverix_mcp'@'localhost' IDENTIFIED BY 'CAMBIE_ESTA_CLAVE';
CREATE USER IF NOT EXISTS 'preverix_mcp'@'127.0.0.1' IDENTIFIED BY 'CAMBIE_ESTA_CLAVE';

-- Ningún privilegio global; solo lectura sobre la base preverix.
REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'preverix_mcp'@'localhost';
REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'preverix_mcp'@'127.0.0.1';
GRANT SELECT ON preverix.* TO 'preverix_mcp'@'localhost';
GRANT SELECT ON preverix.* TO 'preverix_mcp'@'127.0.0.1';
FLUSH PRIVILEGES;

-- Comprobación: debe mostrar solo «GRANT USAGE» y «GRANT SELECT ON `preverix`.*»
SHOW GRANTS FOR 'preverix_mcp'@'127.0.0.1';
