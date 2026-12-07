# Servidor MCP de solo lectura · PREVERIX

Expone la base de evidencias a los agentes (Día 5) sin permitirles escribir (ADR-002).

| Herramienta | Recibe | Devuelve |
|---|---|---|
| `buscar_cargos` | `familia` (`compras_bienes`, `contratos`, `usuario_tecnico`, o su nombre), `nivel` (`gerencia`, `jefatura`, `profesional`), `solo_sin_titular` (true/false) | Cargos con título original, idioma, traducción, familia, nivel, sede, titulares y estado de evidencia. |
| `ver_afirmaciones` | `codigo` de un cargo (`DEMO-C11`, o `CARGO-1` si no tiene código) o de una persona (`DEMO-009`) | Sus afirmaciones con estado, vigencia, versión, fuente (código, título, tipo) y fechas del dato, de consulta y de registro. |

No hay ninguna herramienta que escriba. Además, `consultar()` solo acepta `SELECT`, y el usuario de la base solo tiene permiso `SELECT`: aunque el código intentara escribir, MySQL lo rechazaría.

## Puesta en marcha

1. **Usuario de solo lectura.** Edite `database/usuario_mcp.sql`, cambie `CAMBIE_ESTA_CLAVE` por una clave propia y ejecútelo como root (ajuste el puerto):
   ```powershell
   cmd /c "C:\xampp\mysql\bin\mysql.exe -uroot -P3306 < database\usuario_mcp.sql"
   ```
   Después devuelva el archivo a `CAMBIE_ESTA_CLAVE`: la clave real no se sube.
2. **Credenciales.** Copie `mcp/.env.example` como `mcp/.env` (está en `.gitignore`) y complete `MCP_DB_PASS` y `MCP_DB_PORT`.
3. **uv.** El servidor declara sus dependencias en el propio archivo (`mcp<2`, `pymysql`); `uv` instala Python y las dependencias la primera vez. Si no lo tiene: `powershell -c "irm https://astral.sh/uv/install.ps1 | iex"`.
   Alternativa sin uv: `python -m venv .venv`, `.venv\Scripts\pip install -r mcp\requirements.txt` y en `.vscode/mcp.json` use `"command": "${workspaceFolder}/.venv/Scripts/python.exe", "args": ["${workspaceFolder}/mcp/servidor.py"]`.
4. **VS Code.** Abra la carpeta del repositorio. `.vscode/mcp.json` ya registra el servidor `preverix` (lee `mcp/.env`). En la vista de servidores MCP (o desde el propio `mcp.json`) pulse **Start**, abra el chat en modo **Agent** y active las herramientas de `preverix`.

## Prueba E5

1. En el chat de VS Code: *«¿Qué cargos de la familia contratos no tienen titular?»*. Debe verse la llamada a `buscar_cargos` con `familia: "contratos"` y `solo_sin_titular: true`, y su respuesta.
2. En una terminal, desde la raíz del repositorio:
   ```powershell
   uv run --script mcp/prueba_insert.py
   ```
   Muestra los permisos del usuario (solo `SELECT`) y el `INSERT` rechazado con el error 1142 (*INSERT command denied*). También se puede probar a mano:
   ```powershell
   cmd /c "C:\xampp\mysql\bin\mysql.exe -upreverix_mcp -p -P3306 preverix -e ""INSERT INTO persona (codigo, nombre_mostrado) VALUES ('DEMO-999','x')"""
   ```
