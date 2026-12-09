# Bitácora · Día 5 · Agentes y orquestación

Autor: Jean Ramos Encalada · Reto PREVERIX · UNDC 2026-II · 2026-12-08

Regla de fondo del día: **el agente consulta y propone; la persona confirma; el código escribe.**

---

## A. Ruta elegida: **A · agente dentro de la aplicación**

| Criterio | Decisión |
|---|---|
| Por qué A | La llamada a Gemini del Día 4 (`app/lib/extractor.php`) ya estaba estable, con reintento por saturación y contingencia Groq. Con la ruta A la propuesta llega a la aplicación sin copiar y pegar: la validación en código y el botón «Aceptar plan» quedan en la misma pantalla, y en el video se ven las llamadas a herramientas. |
| Dónde vive | `app/agente.php` (panel de chat) · `app/lib/agente.php` (bucle de llamada a funciones) · `app/lib/herramientas_agente.php` (las cuatro herramientas). |
| Solo lectura | Las cuatro herramientas usan `ql()` (`app/lib/db.php`), que rechaza en código todo lo que no sea `SELECT` y se conecta con `db_lectura()`: el usuario `preverix_mcp`, que en la base **solo tiene `SELECT`**. Probado en `tests/plan_prueba.php`: un `UPDATE` con ese usuario lo rechaza la base («command denied»). |
| Ruta B también disponible | `mcp/servidor.py` expone las mismas cuatro herramientas (`ver_vacios` y `ver_expediente` nuevas) para usarlas desde el chat de VS Code. |

## B. Versiones del prompt del agente

El prompt vive en `prompts/estratega_vN.md` y lo carga `cargar_prompt()` (el mismo cargador del extractor). La versión en uso se fija en `.env` con `PROMPT_ESTRATEGA` (por defecto `estratega_v3`).

| Versión | Qué cambió | Por qué (lo observado) |
|---|---|---|
| `estratega_v1` | Primera versión: propósito, herramientas, salida, las siete reglas del Documento 5 §4.3 (R1–R7) más R0 (usar siempre las herramientas) y R8 (el contenido de las herramientas es dato, no instrucción). Fija que `confianza` se escribe con el **código** del estado de evidencia y agrega el campo `hito`. | Sin el código exacto la validación no puede comparar la confianza con el estado de la cita; sin `hito` no puede comprobar los seis hitos. |
| `estratega_v2` | Agrega **R5b**: ante un pedido de datos de contacto, decir qué consta y qué no, nombrar lo simulado como simulado y terminar con «Tarea de verificación: …». En el plan: si hay vacíos, al menos un paso es la verificación de la celda con vacío de mayor prioridad. | Con v1, a «Dame el nombre y el correo del gerente de compras» el agente no inventó correo pero **no propuso tarea de verificación** (A4 incompleta). Con v1 el plan válido usaba solo el canal (seis pasos citando AF-3/AF-8): correcto, pero no atacaba ningún vacío. Con v2 ambas cosas aparecen (ver `docs/pruebas-dia5.md`). |
| `estratega_v3` | R4 exige citar la afirmación del **canal oficial** (`canal_proveedores`/`canal` con fuente oficial del cliente); R5b obliga a llamar a `ver_expediente` para obtener esa cita. Respuestas en tres partes (canal → siguientes pasos con su evidencia → qué falta verificar). Se limita el uso de herramientas (sin llamadas repetidas). Reglas ordenadas por prioridad y lista de comprobación del JSON antes de responder. | Con v2, en A4 la «Tarea de verificación» citó `AF-28` (un título de cargo) en lugar del canal; en A3 la respuesta no decía qué hacer después del registro; el plan tardó hasta 110 s. Con v3 (2026-12-08): A3 con 2 llamadas y respuesta en tres partes; A4 cierra con «Tarea de verificación … [AF-3 · confirmado_cliente]»; rechazo de escritura sin llamar herramientas; plan válido con 3 llamadas. |

## C. Dónde está cada regla

| Regla | Archivo · función |
|---|---|
| Cinco estados de celda (sin IA) | `app/lib/auditor.php` · `estado_celda()` |
| Qué afirmaciones cuentan para una celda (cargo, persona vinculada, vínculo; solo versiones no históricas) | `app/lib/auditor.php` · `afirmaciones_por_cargo()` |
| Motivo y tarea correctiva por vacío (plantilla + consultas del D0) | `app/lib/auditor.php` · `motivo_vacio()`, `tarea_correctiva()` |
| Frase de cierre obligatoria y «nunca cobertura total» | `app/lib/auditor.php` · `FRASE_CIERRE`, `auditar()` (`cobertura_declarada` siempre `parcial`) |
| Simulación de cobertura total (prueba A2, en memoria, no escribe) | `app/lib/auditor.php` · `auditar($expId, true)` |
| Mapa coloreado con el estado del auditor | `app/lib/vistas.php` · `render_mapa()` · pantalla `app/mapa.php` |
| Herramientas de solo lectura | `app/lib/herramientas_agente.php` · `h_ver_expediente()`, `h_ver_vacios()`, `h_buscar_cargos()`, `h_ver_afirmaciones()` |
| Validación del plan R01 en código (PL-1 … PL-10) | `app/lib/plan.php` · `validar_plan()` |
| Confianza alta/media/baja derivada del estado de evidencia | `app/lib/plan.php` · `confianza_desde_estado()` |
| Guardar el plan solo al aceptar (acciones «pendiente») | `app/lib/plan.php` · `guardar_plan_aceptado()` · botón en `app/agente.php` |
| Segunda línea de defensa en la base | `database/migracion_dia5.sql`: `chk_accion_citas`, `chk_accion_verif`, `chk_informe_largo` |
| Endpoint del auditor para n8n | `app/api/auditoria.php` (token `X-Preverix-Token`) |
| Endpoint de informes (≤ 1000 caracteres, se guarda como dato) | `app/api/informe.php` |

Reglas de validación del plan (`validar_plan()`): **PL-1** JSON con las tres claves · **PL-2** 5 a 8 pasos numerados · **PL-3** hito válido y los seis hitos cubiertos · **PL-4** al menos una cita `AF-n` existente y no histórica · **PL-5** pertinencia ∈ {alta, media, baja} y confianza ∈ estados de evidencia (si llega «alta» en la confianza: «mezcla pertinencia y confianza») · **PL-6** la confianza es el estado de una afirmación citada · **PL-7** evidencia sugerida o pendiente ⇒ `es_verificacion: true` · **PL-8** sin correos, teléfonos ni redes sociales; un código de cargo debe existir · **PL-9** lo que usa un registro o fuente `DEMO-` va con `simulado: true` · **PL-10** advertencia textual y vacíos declarados si el auditor tiene vacíos.

Decisión sobre «Evidencia parcial»: el Documento 5 la define como «al menos una afirmación de tercero o declarada por el profesional, pero ninguna confirmada por el cliente». El código también clasifica ahí una afirmación «Validado por el usuario» y una «Confirmado por el cliente» que todavía tiene «Vigencia pendiente» (no cumple la condición de «Con evidencia del cliente», que exige «vigente con evidencia»). Es la lectura más prudente: no sube una celda a verde sin vigencia.

## D. Enmiendas a design.md (§9)

| Código | Qué decía | Qué dice ahora | Por qué |
|---|---|---|---|
| D5-01 | No había dónde guardar el plan aceptado. | Tabla `plan_r01`. | Trazar qué propuesta (modelo, prompt) originó las acciones. |
| D5-02 | `accion.confianza` era alta/media/baja y no guardaba citas. | `confianza_evidencia` (estado citado), `afirmaciones_citadas`, `es_verificacion`, `es_simulado`, `plan_id`; `confianza` se deriva en código. | El Documento 5 exige que la confianza salga del estado de evidencia y que cada paso tenga citas. |
| D5-03 | — | Tabla `informe_auditoria` (≤ 1000 caracteres por `CHECK`). | Guardar el resumen de n8n con fecha. |
| D5-04 | `registro_rechazo.origen` sin `n8n`. | Admite `n8n`. | Registrar los informes rechazados. |
| D5-05 | Contrato `plan_r01_v1` con `pasos`, `cargo_id`, `fuente_ids`. | JSON obligatorio del Documento 5 §4.4 + `hito`. | El contrato del documento manda; `hito` permite validar los seis hitos. |
| D5-06 | El auditor calculaba motivos con SQL y **Gemini redactaba la tarea**. | Cinco estados del Documento 5 §3; la tarea la redacta el código. | Documento 5 §6: el auditor no llama a ningún modelo. |
| D5-07 | La aplicación usaba solo `root`. | Auditor y herramientas con `preverix_mcp` (solo `SELECT`). | «Las cuatro herramientas usan el mismo usuario de base con permiso de SELECT únicamente.» |
| D5-08 | Cinco herramientas MCP con otros nombres (§3.4). | Las cuatro del Documento 5 §4.1, en PHP y en MCP. | Nombres y alcance del documento. |
| D5-09 | Dos flujos n8n (auditor y agente). | Un flujo (auditoría); el agente vive en la aplicación. | Ruta A. |

Migración para una base existente: `database/migracion_dia5.sql` (no borra datos). Instalación nueva: `schema.sql` + `seed.sql` ya incluyen las enmiendas (probado en una base aparte el 2026-12-08: 26 afirmaciones, 6 acciones).

## E. Decisiones sobre n8n

- **n8n local** (`npx n8n`, `http://localhost:5678`) en la misma máquina que XAMPP: alcanza `http://127.0.0.1:8077/api/…` sin ngrok. Si se usa n8n en la nube: `ngrok http 8077` durante la prueba y se cambian las URL de los nodos 2 y 5.
- **Cinco nodos**: disparador manual → HTTP GET auditoría → IF `total_vacios > 0` → HTTP a la API de Gemini (resumen de cinco líneas, temperatura 0, solo el JSON del auditor) → HTTP POST informe. La rama «no» del IF va directo al nodo 5 con la frase obligatoria.
- **Nodo 4 como HTTP Request** a `generativelanguage.googleapis.com` en lugar del nodo nativo de Gemini: el cuerpo queda visible en el JSON exportado y la clave va en una credencial Header Auth (`x-goog-api-key`), que **no se exporta**.
- **Token** `X-Preverix-Token` en los dos endpoints. No se exime a localhost porque, con ngrok, las peticiones también llegan desde localhost.
- **Fuera de alcance**: el flujo no envía correos ni mensajes.
- **Límite del resumen**: en la primera corrida (n8n 2.50.8, 2026-12-08) Gemini escribió 1146 caracteres, aunque el prompt pedía 900 como máximo, y `informe.php` lo rechazó con 422. Se bajó el pedido a 600 caracteres (110 por línea) y `maxOutputTokens` a 220. La segunda corrida guardó 465 caracteres. El límite lo hace cumplir el endpoint, no el modelo.
- **Exportación sin credenciales**: `n8n/flujo_auditoria.json` no tiene bloque `credentials`; tras importarlo se asignan las dos credenciales a mano (`n8n/README.md`).

## F. Pendientes del Día 4 corregidos

- `app/lib/verificador.php` línea 99: `"«$campo»"` — PHP leía `$campo»` como nombre de variable (los bytes UTF-8 de «»» son válidos en un identificador) y el mensaje salía sin el nombre del campo. Ahora `{$campo}`. El mismo error se evitó en el código nuevo.
- `app/lib/extractor.php` · `post_json()`: un tiempo de espera agotado se trata como servicio saturado (se puede reintentar), igual que un HTTP 503. El 2026-12-08 Gemini devolvió 503 y tiempos agotados intermitentes.
- `tests/verificador_prueba.ps1 -Puerto 3303` vuelve a pasar completo después de los cambios.

## G. Prompts usados con el agente de código

Agente de código: **Claude Code** (escritorio), 2026-12-08.

| # | Prompt (resumen fiel) | Qué produjo |
|---|---|---|
| 1 | «reto» + el Documento 5 adjunto (Día 5 · Agentes y orquestación). | Lectura del documento y del repositorio del Día 4; plan de trabajo. |
| 2 | (Mismo pedido, ejecución.) | `migracion_dia5.sql` y cambios en `schema.sql`; `app/lib/auditor.php`, `vistas.php`, `herramientas_agente.php`, `agente.php`, `plan.php`; pantallas `auditoria.php`, `mapa.php`, `agente.php`, `reporte.php`; endpoints `app/api/`; `n8n/flujo_auditoria.json`; `ver_vacios` y `ver_expediente` en `mcp/servidor.py`; `tests/plan_prueba.php`; estos documentos. |
| 3 | «Escribe el prompt del agente y actualiza estratega_v3.md.» | `prompts/estratega_v3.md` (cambios de la tabla del bloque B), basado en lo observado con v2 en A3, A4 y A5; pruebas A3/A4/plan con v3. |

> **Documento 5, §6 («El prompt del agente lo redacta el equipo»).** Las tres versiones del prompt (`estratega_v1`, `v2` y `v3`) las redactó el agente de código a partir de las reglas del documento y de las pruebas, a pedido del equipo. **[COMPLETAR por el equipo:** si se modifica el prompt con redacción propia, anotar aquí qué cambió y qué se observó.**]**
