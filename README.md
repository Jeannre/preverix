# PREVERIX · Jean Ramos Encalada

> «Mejor prever que corregir». Reto PREVERIX · **v1.0** · Día 6: calidad, seguridad y demostración (pruebas PHPUnit, batería de ataques, revisión de seguridad, gobernanza, despliegue y acta de aceptación) · Inteligencia Artificial · UNDC 2026-II
>
> **Acta de aceptación:** [docs/acta-aceptacion.md](docs/acta-aceptacion.md) · **Dirección pública:** ⏳ (ver [docs/despliegue.md](docs/despliegue.md))

## Autor

| Participante | Responsable de |
|---|---|
| Jean Ramos Encalada | Todo: especificación (Día 2); base y aplicación núcleo (Día 3); extractor, verificador, pantalla «Extraer afirmaciones» y servidor MCP (Día 4); auditor, mapa, agente estratega R01 (ruta A), reporte y flujo n8n (Día 5); pruebas, seguridad, gobernanza, despliegue y acta (Día 6) |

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

### Día 5 · agentes y orquestación (ruta A)

10. **Base existente del Día 4:** aplique las enmiendas D5 sin perder datos:
    ```powershell
    cmd /c "C:\xampp\mysql\bin\mysql.exe -uroot < database\migracion_dia5.sql"
    ```
11. **Usuario de solo lectura para el auditor y el agente:** en `app/config.php` agregue `db_lectura_user` = `preverix_mcp` y `db_lectura_pass` (la misma clave de `mcp/.env`; ver `app/config.example.php`).
12. En `.env` agregue `PROMPT_ESTRATEGA=estratega_v3` y `N8N_TOKEN=` (un texto largo al azar). En `mcp/.env`, `MCP_APP_URL` y el mismo `N8N_TOKEN`.
13. Servidor de la aplicación para el agente y n8n: `C:\xampp\php\php.exe -S 127.0.0.1:8077 -t app` → **http://127.0.0.1:8077/**
14. Flujo de n8n: siga [`n8n/README.md`](n8n/README.md).

Prueba sin modelo de la validación del plan, del auditor y del usuario de solo lectura: `C:\xampp\php\php.exe tests\plan_prueba.php`.

Prueba del verificador sin llamar al modelo (crea una base aparte `preverix_prueba`): `.\tests\verificador_prueba.ps1 -Puerto 3306`.

Prueba de invariantes (opcional): `cmd /c "C:\xampp\mysql\bin\mysql.exe -uroot --force preverix < tests\invariantes.sql"`. Todas las sentencias deben fallar y el conteo de afirmaciones debe seguir en 26.

### Día 6 · calidad, seguridad y despliegue

15. **Usuario de la aplicación sin root:** cambie la clave en `database/usuario_app.sql`, ejecútelo y ponga `preverix_app` en `app/config.php`:
    ```powershell
    cmd /c "C:\xampp\mysql\bin\mysql.exe -uroot < database\usuario_app.sql"
    ```
16. **Pruebas automatizadas (F1):** descargue `phpunit.phar` de https://phar.phpunit.de/ (PHPUnit 11 con PHP ≥ 8.2, o 9.6 con el PHP 8.0 de XAMPP), déjelo en la raíz del repositorio (no se sube) y ejecute:
    ```powershell
    .\tests\ejecutar_pruebas.ps1 -Php C:\php83\php.exe
    ```
    Prueban el código que decide (verificador VR-1 … VR-8, auditor, validación del plan R01 y detector de instrucciones sobre `tests/ataques/`), sin base de datos ni IA.
17. **Despliegue:** `.\database\generar_despliegue.ps1` crea `database/despliegue.sql` para el phpMyAdmin del hosting; pasos en [docs/despliegue.md](docs/despliegue.md).

### Pantallas

| Pantalla | Archivo | Qué hace |
|---|---|---|
| P1 · Ficha de expediente | `app/expediente.php` | Crea y edita el expediente; valida cliente, país, oferta y objetivo. |
| P2 · Directorio | `app/directorio.php` | Cargos y personas con filtros por familia, nivel, estado de evidencia, vigencia y titularidad. |
| P3 · Detalle con evidencia | `app/detalle.php` | Afirmaciones por atributo, con fuente, fechas, título original y traducción, e historial de versiones. |
| P4 · Registrar o corregir afirmación | `app/afirmacion.php` | No guarda sin fuente; una corrección crea una versión nueva. |
| P5 · Extraer afirmaciones (Día 4) | `app/extraer.php` | Registra la fuente, llama al extractor (Gemini) y aplica las ocho reglas VR del verificador; muestra lo aceptado con su estado y lo descartado con su motivo. |
| P09 · Auditoría de vacíos (Día 5) | `app/auditoria.php` | Ejecuta el auditor (código sin IA): vacíos con motivo y tarea correctiva, simulación de cobertura total (A2) e informes guardados por n8n. |
| P06 · Mapa familia × nivel (Día 5) | `app/mapa.php` | Matriz 3 × 3 coloreada por el estado del auditor; clic en una celda → cargos con su evidencia. |
| P10 · Agente estratega R01 (Día 5) | `app/agente.php` | Chat con Gemini y cuatro herramientas de solo lectura; el plan se valida en código y se guarda solo al pulsar «Aceptar plan». |
| P10 · Reporte R01 (Día 5) | `app/reporte.php` | Ficha, mapa, vacíos, plan aceptado con citas y advertencia; Imprimir → Guardar como PDF ([docs/reporte-r01.pdf](docs/reporte-r01.pdf)). |

### Motor de IA (Día 4): la IA propone y el código decide

| Pieza | Archivo |
|---|---|
| Prompt del extractor (versionado; en uso `extractor_v3`) | [`prompts/extractor_v1.md`](prompts/extractor_v1.md) · [`v2`](prompts/extractor_v2.md) · [`v3`](prompts/extractor_v3.md) |
| Llamada a la API (salida estructurada, un reintento, contingencia Groq) | [`app/lib/extractor.php`](app/lib/extractor.php) |
| Verificador: VR-1 … VR-8, una función por regla, sin IA | [`app/lib/verificador.php`](app/lib/verificador.php) |
| Servidor MCP de solo lectura (`buscar_cargos`, `ver_afirmaciones`, `ver_vacios`, `ver_expediente`) | [`mcp/servidor.py`](mcp/servidor.py) |

### Agentes y orquestación (Día 5): el agente propone, la persona confirma, el código escribe

| Pieza | Archivo |
|---|---|
| Auditor de vacíos (cinco estados, sin IA) | [`app/lib/auditor.php`](app/lib/auditor.php) |
| Prompt del agente (versionado; en uso `estratega_v3`) | [`prompts/estratega_v1.md`](prompts/estratega_v1.md) · [`v2`](prompts/estratega_v2.md) · [`v3`](prompts/estratega_v3.md) |
| Agente (llamada a funciones de Gemini, contingencia Groq) | [`app/lib/agente.php`](app/lib/agente.php) |
| Cuatro herramientas de solo lectura | [`app/lib/herramientas_agente.php`](app/lib/herramientas_agente.php) |
| Validación del plan R01 en código (PL-1 … PL-10) y guardado al aceptar | [`app/lib/plan.php`](app/lib/plan.php) |
| Endpoints para n8n | [`app/api/auditoria.php`](app/api/auditoria.php) · [`app/api/informe.php`](app/api/informe.php) |
| Flujo de n8n exportado (sin credenciales) | [`n8n/flujo_auditoria.json`](n8n/flujo_auditoria.json) |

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
| Bitácora del Día 5 | [docs/bitacora-dia5.md](docs/bitacora-dia5.md) |
| Pruebas del Día 5 (A1–A5) | [docs/pruebas-dia5.md](docs/pruebas-dia5.md) |
| Pruebas automatizadas (Día 6) | [tests/VerificadorTest.php](tests/VerificadorTest.php) · [tests/AuditorTest.php](tests/AuditorTest.php) · [tests/PlanR01Test.php](tests/PlanR01Test.php) · [tests/ataques/](tests/ataques/) |
| Revisión de seguridad (S1–S6) y batería de ataques | [docs/seguridad.md](docs/seguridad.md) |
| Ficha de gobernanza | [docs/gobernanza.md](docs/gobernanza.md) |
| Despliegue | [docs/despliegue.md](docs/despliegue.md) |
| **Acta de aceptación** | [docs/acta-aceptacion.md](docs/acta-aceptacion.md) |
| Bitácora del Día 6 | [docs/bitacora-dia6.md](docs/bitacora-dia6.md) |
| Reporte R01 de ejemplo (PDF) | [docs/reporte-r01.pdf](docs/reporte-r01.pdf) |
| Esquema y datos semilla | [database/schema.sql](database/schema.sql) · [database/seed.sql](database/seed.sql) |

## Seguridad y datos

- Este repositorio **no contiene credenciales**: `.env`, `mcp/.env` y `app/config.php` están en `.gitignore`; solo se versionan `.env.example`, `mcp/.env.example` y `app/config.example.php`. Si una clave llega al repositorio, se revoca y se genera otra.
- La organización es real y se documenta solo con fuentes oficiales; toda persona, cargo o fuente simulada usa el prefijo `DEMO-` y se muestra como «Simulado» (Ley N.° 29733). Ninguna persona real está en la base.
