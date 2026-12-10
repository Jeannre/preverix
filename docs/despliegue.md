# Despliegue · Día 6

Autor: Jean Ramos Encalada · Reto PREVERIX · UNDC 2026-II

> ⏳ = completar al desplegar. Lo que no se llegue a hacer se deja escrito tal cual (por ejemplo, «solo funcionó con ngrok»).

## 1. Resultado

| Dato | Valor |
|---|---|
| Dirección pública | ⏳ `https://…` |
| Opción elegida | ⏳ Opción 1 · hosting gratuito del curso / Opción 2 · XAMPP + ngrok |
| Base de datos | DEMO del Día 3 con las enmiendas D4 y D5 (`database/despliegue.sql`, generado desde `schema.sql` + `seed.sql`) |
| Usuario de la base | ⏳ el usuario que entrega el panel del hosting (no es root) / `preverix_app` con ngrok (`database/usuario_app.sql`) |
| Clave de API | En `.env`, fuera del repositorio; subida solo al servidor. `.htaccess` impide descargarla por URL. |
| Comprobado desde otra computadora (incógnito, F4) | ⏳ fecha y hora |

## 2. Qué queda local (declarado)

| Pieza | Dónde corre | Por qué |
|---|---|---|
| Servidor MCP (`mcp/servidor.py`) | Local, en la PC del autor | Es para el chat de VS Code (ruta B); la aplicación publicada usa la ruta A (agente dentro de la app) y no lo necesita. |
| Flujo n8n (`n8n/flujo_auditoria.json`) | Local | El hosting gratuito no ejecuta n8n. Los informes que ya guardó quedan en la base. |
| Agente estratega y extractor | En el servidor publicado | Llaman a la API de Gemini desde PHP con la clave del `.env` del servidor. ⏳ comprobar que el hosting permite conexiones salientes HTTPS (algunos gratuitos las bloquean); si no, el extractor y el agente se muestran con la opción 2. |

## 3. Pasos · opción 1 (hosting gratuito con PHP y MySQL)

1. Crear la cuenta y el sitio en el hosting del curso; anotar el nombre de la base, el usuario, la contraseña y el servidor MySQL que da el panel.
2. En la PC: `.\database\generar_despliegue.ps1` → crea `database/despliegue.sql` sin `CREATE DATABASE` ni `USE` (en el hosting la base ya existe con otro nombre).
3. En el phpMyAdmin del hosting: elegir la base → **Importar** → `database/despliegue.sql`.
4. Subir por el administrador de archivos (o FTP) a la carpeta pública (`htdocs`): `app/`, `prompts/`, `.htaccess`, `index.php`.
5. Crear en el servidor `app/config.php` (a partir de `app/config.example.php`) con los datos del paso 1, y `.env` (a partir de `.env.example`) con `GEMINI_API_KEY`. Estos dos archivos **no** están en GitHub.
6. Como el hosting no deja crear el usuario `preverix_mcp`, en `app/config.php` poner `db_lectura_user`/`db_lectura_pass` = el mismo usuario del panel (no es root). ⏳ declarar aquí si se hizo así.
7. Abrir la dirección en una ventana de incógnito desde otra computadora y recorrer P1 → P2 → P09 → P06 → P10.
8. Comprobar que `https://…/.env` responde **403** (y no descarga el archivo).

## 4. Pasos · opción 2 (contingencia: XAMPP + ngrok)

1. Crear el usuario sin root: `cmd /c "C:\xampp\mysql\bin\mysql.exe -uroot -P3306 < database\usuario_app.sql"` (con la clave cambiada) y ponerlo en `app/config.php`.
2. Servir solo la carpeta `app/` (así `.env` queda fuera de la raíz web): `C:\xampp\php\php.exe -S 127.0.0.1:8077 -t app`.
3. `ngrok http 8077` → copiar la dirección `https://….ngrok-free.app`.
4. La dirección cambia cada vez que se reinicia ngrok: anotarla aquí y en la descripción del Padlet el mismo día.

## 5. Problemas encontrados

| Problema | Qué se hizo |
|---|---|
| El hosting no permite `CREATE DATABASE` ni `USE preverix`. | `database/generar_despliegue.ps1` quita esas líneas. |
| Si el repositorio entero queda en la carpeta pública, `/.env` se podría descargar. | `.htaccess` en la raíz niega archivos ocultos, `.sql`, `.ps1`, `.py`, `.phar` y las carpetas `mcp`, `n8n`, `tests`, `database`, `prompts`. Con ngrok se sirve solo `app/`. |
| ⏳ ¿El hosting acepta disparadores (`CREATE TRIGGER`) y `CHECK`? Algunos hostings gratuitos no dan el permiso TRIGGER. | ⏳ Si falla, anotarlo: los disparadores son la segunda línea de defensa de INV-1 e INV-6; la primera (PHP) sigue activa. |
| ⏳ | ⏳ |
