# PREVERIX · Jean Ramos Encalada

> «Mejor prever que corregir». Reto PREVERIX · Día 4: motor de IA (extractor, verificador y servidor MCP) · Inteligencia Artificial · UNDC 2026-II

## Autor

| Participante | Responsable de |
|---|---|
| Jean Ramos Encalada | Todo: especificación (Día 2); base y aplicación núcleo (Día 3); extractor, verificador, pantalla «Extraer afirmaciones» y servidor MCP (Día 4) |

## El PMV en cinco líneas

1. PREVERIX ayuda a un proveedor de FRP/PRFV (rejillas, plataformas, tuberías) a entrar a Minera Las Bambas, un cliente al que nunca le ha vendido.
2. Convierte la oferta y el cliente en un expediente vivo: ficha, matriz de investigación familia × nivel y base de evidencias.
3. Cada dato es una afirmación con fuente, fecha de consulta, estado de evidencia y vigencia; cargo, persona y vínculo están separados y nada se sobrescribe.
4. Un extractor con Gemini propone afirmaciones desde el texto de una fuente; un auditor lista los vacíos sin declarar nunca cobertura total.
5. Un agente estratega, que lee la base mediante un servidor MCP de solo lectura, propone el plan R01 hasta la primera RFQ recibida por vía oficial.

**Stack:** PHP + MySQL (XAMPP), HTML/CSS/JS sin frameworks · API de Gemini (JSON estructurado) · servidor MCP en Python (solo lectura) · n8n · GitHub + Mermaid.

## Instalación (XAMPP)

Requisitos: XAMPP con Apache y MySQL/MariaDB (PHP 8).

1. Clone el repositorio dentro de `C:\xampp\htdocs\`:
   ```powershell
   cd C:\xampp\htdocs
   git clone https://github.com/Jeannre/preverix.git preverix-jeanramosencalada
   ```
2. Inicie **Apache** y **MySQL** en el panel de XAMPP.
3. Importe los dos archivos SQL **en este orden**: `database/schema.sql` (crea la base `preverix`) y luego `database/seed.sql`. Puede hacerlo en phpMyAdmin (`http://localhost/phpmyadmin` → Importar) o por consola, desde la carpeta del repositorio:
   ```powershell
   cmd /c "C:\xampp\mysql\bin\mysql.exe -uroot < database\schema.sql"
   cmd /c "C:\xampp\mysql\bin\mysql.exe -uroot < database\seed.sql"
   ```
4. Copie la configuración y complete usuario, contraseña y puerto de su MySQL. `app/config.php` está en `.gitignore` y **no se sube**:
   ```powershell
   Copy-Item app\config.example.php app\config.php
   ```
5. Abra la aplicación: **http://localhost/preverix-jeanramosencalada/app/**

### Día 4 · motor de IA

6. **Base existente del Día 3:** aplique las enmiendas sin perder datos (una instalación nueva no lo necesita):
   ```powershell
   cmd /c "C:\xampp\mysql\bin\mysql.exe -uroot < database\migracion_dia4.sql"
   ```
7. **Clave de Gemini:** copie `.env.example` como `.env` (está en `.gitignore`) y ponga `GEMINI_API_KEY`. Opcional: `GROQ_API_KEY` como contingencia si se agota la cuota de Gemini.
   ```powershell
   Copy-Item .env.example .env
   ```
8. Abra **Extraer afirmaciones** (`app/extraer.php`): registre la fuente (o use *Texto A / B / C*) y pulse *Extraer afirmaciones*.
9. **Servidor MCP de solo lectura:** siga [`mcp/README.md`](mcp/README.md) (usuario `preverix_mcp` con solo `SELECT`, `mcp/.env` y `.vscode/mcp.json`).

Prueba del verificador sin llamar al modelo (crea una base aparte `preverix_prueba`): `.\tests\verificador_prueba.ps1 -Puerto 3306`.

Prueba de invariantes (opcional): `cmd /c "C:\xampp\mysql\bin\mysql.exe -uroot --force preverix < tests\invariantes.sql"`. Todas las sentencias deben fallar y el conteo de afirmaciones debe seguir en 26.

### Pantallas

| Pantalla | Archivo | Qué hace |
|---|---|---|
| P1 · Ficha de expediente | `app/expediente.php` | Crea y edita el expediente; valida cliente, país, oferta y objetivo. |
| P2 · Directorio | `app/directorio.php` | Cargos y personas con filtros por familia, nivel, estado de evidencia, vigencia y titularidad. |
| P3 · Detalle con evidencia | `app/detalle.php` | Afirmaciones por atributo, con fuente, fechas, título original y traducción, e historial de versiones. |
| P4 · Registrar o corregir afirmación | `app/afirmacion.php` | No guarda sin fuente; una corrección crea una versión nueva. |
| P5 · Extraer afirmaciones (Día 4) | `app/extraer.php` | Registra la fuente, llama al extractor (Gemini) y aplica las ocho reglas VR del verificador; muestra lo aceptado con su estado y lo descartado con su motivo. |

### Motor de IA (Día 4): la IA propone y el código decide

| Pieza | Archivo |
|---|---|
| Prompt del extractor (versionado; en uso `extractor_v3`) | [`prompts/extractor_v1.md`](prompts/extractor_v1.md) · [`v2`](prompts/extractor_v2.md) · [`v3`](prompts/extractor_v3.md) |
| Llamada a la API (salida estructurada, un reintento, contingencia Groq) | [`app/lib/extractor.php`](app/lib/extractor.php) |
| Verificador: VR-1 … VR-8, una función por regla, sin IA | [`app/lib/verificador.php`](app/lib/verificador.php) |
| Servidor MCP de solo lectura (`buscar_cargos`, `ver_afirmaciones`) | [`mcp/servidor.py`](mcp/servidor.py) |

## Documentos

| Documento | Enlace |
|---|---|
| Steering: producto | [.kiro/steering/product.md](.kiro/steering/product.md) |
| Steering: tecnología | [.kiro/steering/tech.md](.kiro/steering/tech.md) |
| Steering: estructura | [.kiro/steering/structure.md](.kiro/steering/structure.md) |
| Steering: reglas e invariantes | [.kiro/steering/reglas-preverix.md](.kiro/steering/reglas-preverix.md) |
| Requisitos | [.kiro/specs/preverix-pmv/requirements.md](.kiro/specs/preverix-pmv/requirements.md) |
| Diseño | [.kiro/specs/preverix-pmv/design.md](.kiro/specs/preverix-pmv/design.md) |
| Tareas | [.kiro/specs/preverix-pmv/tasks.md](.kiro/specs/preverix-pmv/tasks.md) |
| D0 corregido | [docs/D0.pdf](docs/D0.pdf) |
| Validación | [docs/validacion.md](docs/validacion.md) |
| ADR-001 · Dónde se hace cumplir INV-1 | [docs/adr/ADR-001-donde-se-hace-cumplir-inv1.md](docs/adr/ADR-001-donde-se-hace-cumplir-inv1.md) |
| ADR-002 · MCP de solo lectura | [docs/adr/ADR-002-mcp-solo-lectura.md](docs/adr/ADR-002-mcp-solo-lectura.md) |
| Bitácora del Día 3 | [docs/bitacora-dia3.md](docs/bitacora-dia3.md) |
| Bitácora del Día 4 | [docs/bitacora-dia4.md](docs/bitacora-dia4.md) |
| Pruebas del Día 4 (E1–E5) | [docs/pruebas-dia4.md](docs/pruebas-dia4.md) |
| Esquema y datos semilla | [database/schema.sql](database/schema.sql) · [database/seed.sql](database/seed.sql) |

## Seguridad y datos

- Este repositorio **no contiene credenciales**: `.env`, `mcp/.env` y `app/config.php` están en `.gitignore`; solo se versionan `.env.example`, `mcp/.env.example` y `app/config.example.php`. Si una clave llega al repositorio, se revoca y se genera otra.
- La organización es real y se documenta solo con fuentes oficiales; toda persona, cargo o fuente simulada usa el prefijo `DEMO-` y se muestra como «Simulado» (Ley N.° 29733). Ninguna persona real está en la base.
