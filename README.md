# PREVERIX · Jean Ramos Encalada

> «Mejor prever que corregir». Reto PREVERIX · Día 3: base de evidencias y aplicación núcleo · Inteligencia Artificial · UNDC 2026-II

## Autor

| Participante | Responsable de |
|---|---|
| Jean Ramos Encalada | Todo: especificación (Día 2), `database/`, `app/`, `tests/` y `docs/bitacora-dia3.md` (Día 3) |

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

Prueba de invariantes (opcional): `cmd /c "C:\xampp\mysql\bin\mysql.exe -uroot --force preverix < tests\invariantes.sql"`. Todas las sentencias deben fallar y el conteo de afirmaciones debe seguir en 26.

### Pantallas

| Pantalla | Archivo | Qué hace |
|---|---|---|
| P1 · Ficha de expediente | `app/expediente.php` | Crea y edita el expediente; valida cliente, país, oferta y objetivo. |
| P2 · Directorio | `app/directorio.php` | Cargos y personas con filtros por familia, nivel, estado de evidencia, vigencia y titularidad. |
| P3 · Detalle con evidencia | `app/detalle.php` | Afirmaciones por atributo, con fuente, fechas, título original y traducción, e historial de versiones. |
| P4 · Registrar o corregir afirmación | `app/afirmacion.php` | No guarda sin fuente; una corrección crea una versión nueva. |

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
| Esquema y datos semilla | [database/schema.sql](database/schema.sql) · [database/seed.sql](database/seed.sql) |

## Seguridad y datos

- Este repositorio **no contiene credenciales**: `.env` y `app/config.php` están en `.gitignore`; solo se versiona `app/config.example.php`.
- La organización es real y se documenta solo con fuentes oficiales; toda persona, cargo o fuente simulada usa el prefijo `DEMO-` y se muestra como «Simulado» (Ley N.° 29733). Ninguna persona real está en la base.
