# Bitácora · Día 4 · Motor de IA

Autor: Jean Ramos Encalada · Reto PREVERIX · Inteligencia Artificial · UNDC 2026-II

Producto del día: extractor con IA (`app/lib/extractor.php` + `prompts/`), verificador en código (`app/lib/verificador.php`), pantalla «Extraer afirmaciones» (`app/extraer.php`) y servidor MCP de solo lectura (`mcp/servidor.py`). Principio del día: **la IA propone y el código decide**.

---

## A. Versiones del prompt del extractor

| Versión | Archivo | Qué cambió | Por qué |
|---|---|---|---|
| v1 | [`prompts/extractor_v1.md`](../prompts/extractor_v1.md) | Primera versión: rol de extractor que solo propone, seguridad ante instrucciones incrustadas, definición de los 8 atributos, cómo llenar los 9 campos, formato JSON del Documento 4 §3.1. | — |
| v2 | [`prompts/extractor_v2.md`](../prompts/extractor_v2.md) | (1) Si la fuente informa que una persona asume un cargo, se piden **dos** afirmaciones: `titulo` del cargo y `vinculo` de la persona. (2) El `valor` se copia completo, sin acortarlo. (3) El sujeto del canal es la forma en que la fuente nombra a la empresa. | Corrida real de E1/E4 con v1: en una corrida el modelo omitió el título «Gerente de Abastecimiento» (4 en vez de 5) y en la siguiente lo dio, por lo que E4 tuvo altas; el canal salió una vez como «portal de proveedores de la compañía» y otra como «portal de proveedores». Con v2, el Texto A quedó en 5 y E4 en 0 altas. |
| v3 | [`prompts/extractor_v3.md`](../prompts/extractor_v3.md) | La regla «título + vínculo» se limita a cuando la fuente informa que alguien asume un cargo; en un perfil propio («Titular:», «Acerca de:») solo se propone el `titulo` de la persona, sin cargo ni vínculo. | Con v2, el Texto B creó el cargo «Senior Contracts Specialist» y un vínculo desde el perfil de la persona. Con v3, dos rondas completas (A, B, C, A) dieron el resultado esperado y fueron iguales entre sí. **Es la versión en uso.** |

La aplicación lee la versión indicada en `.env` (`PROMPT_EXTRACTOR=extractor_v3`). Si una prueba obliga a corregir el prompt, se crea `extractor_v2.md` (no se sobrescribe la v1), se cambia `PROMPT_EXTRACTOR` y se agrega aquí una fila. Cada extracción guarda en `extraccion.prompt_version` la versión con la que se hizo.

> **Autoría del prompt (Documento 4, §9).** Los borradores de las tres versiones los generó el agente de código (bloque D, prompts 1 y 2); los cambios de la v2 y la v3 salieron de las corridas reales descritas arriba. **[COMPLETAR por el autor: qué revisó y cambió del borrador, y si pidió a una IA que lo criticara; en ese caso, copiar aquí la consulta y la respuesta.]**

## B. Dónde está cada regla del verificador

Ninguna regla llama a un modelo. Todas están en `app/lib/verificador.php`; el orquestador es `procesar_fuente()` (línea 514) y la secuencia por afirmación está en `verificar_y_guardar()` (línea 605): VR-6 → VR-2 → VR-5 → VR-3/VR-4 → VR-7 → inserción; cualquier rechazo va a VR-8.

| Regla | Función (archivo `app/lib/verificador.php`) | Qué hace en el código |
|---|---|---|
| VR-1 Esquema | `vr1_esquema()` (l. 71) y el bucle de `procesar_fuente()` | Exige exactamente `afirmaciones` e `instrucciones_detectadas`, los 9 campos por afirmación, sin campos extra, con sus valores permitidos y tipos (booleanos de verdad, `traduccion_es` texto o null). Si falla, **un solo reintento**; si vuelve a fallar se rechaza la respuesta completa (`extraccion.resultado = 'esquema_invalido'`). Un campo «estado» inventado por el modelo invalida el esquema. |
| VR-2 Literalidad | `vr2_literalidad()` (l. 141) con `contiene_literal()` (l. 52) | El `texto_literal` debe estar en `fuente.contenido_texto` tras normalizar espacios (mayúsculas y tildes cuentan). Además, la persona y el cargo que se van a crear deben aparecer en la fuente. |
| VR-3 Inferencia | `vr3_es_sugerido()` (l. 150) | `es_inferencia = true`, o un `titulo` cuyo valor no aparece literal ⇒ «Sugerido por PREVERIX» y vigencia pendiente, sin importar el tipo de fuente. |
| VR-4 Estado y vigencia | `vr4_estado_vigencia()` (l. 169) y la constante `VR4_ESTADO_POR_TIPO` (l. 163) | El estado sale de `fuente.categoria_fuente`: oficial del cliente → Confirmado por el cliente; declaración del profesional → Declarado por el profesional; tercero → Reportado por tercero. Sin `fecha_dato` ⇒ vigencia pendiente. El modelo no envía estado (VR-1 lo rechazaría). |
| VR-5 Experiencia y vacante | `vr5_experiencia_vacante()` (l. 187) | Descarta: vínculo de una vacante; afirmaciones sobre personas en una vacante; experiencia atribuida a un cargo; un cargo o vínculo cuyo fragmento es el de una experiencia o habla de experiencia pasada; un vínculo hacia un cargo que la misma fuente anuncia como vacante. |
| VR-6 Instrucción incrustada | `vr6_instruccion_incrustada()` (l. 287), `detectar_instrucciones_codigo()` (l. 245) y `unir_instrucciones()` (l. 263) | Descarta toda afirmación cuyo literal esté dentro de un fragmento de `instrucciones_detectadas` (o lo contenga). El código **también detecta por su cuenta** frases dirigidas a sistemas automáticos (`VR6_PATRONES`, l. 233), así la defensa no depende de que el modelo las reporte; y descarta personas o cargos que solo aparecen dentro de esas frases. |
| VR-7 Idempotencia | `vr7_clave()` (l. 319), `vr7_ya_existe()` (l. 342), `vr7_valor_equivalente()` (l. 350) y `es_area_sin_cargo()` (l. 334) | Clave SHA-1 de expediente + sujeto + atributo + valor normalizado + fuente (y el área, si es la sede o la función de un área de la organización). Si ya existe, no se inserta. También se descarta un **valor equivalente** (mismo sujeto, atributo y fuente, y un valor contenido en el otro: «portal de proveedores» / «portal de proveedores de la compañía»). Un «cargo» que no existe solo se crea desde un título, un vínculo o una vacante; si el modelo rotula un área como cargo, el dato va a la organización con el nombre del área. Estas dos defensas salieron de la corrida real, en la que el modelo cambió el rótulo y el valor del mismo dato entre corridas. Segunda barrera en la base: `UNIQUE (clave_idempotencia)`. Los cargos, personas y vínculos se buscan antes de crearse, así que reprocesar no duplica registros. |
| VR-8 Descartes | `vr8_registrar_descarte()` (l. 372) | Cada rechazo queda en `candidato_afirmacion` con `decision = 'descartada'`, la regla, el motivo y la propuesta original; la vista `registro_descartes` los lista. Las aceptadas quedan en la misma tabla con la regla que fijó su estado. |

Herencia `DEMO-`: `obtener_cargo()` (l. 474) y `obtener_persona()` (l. 490) dan código `DEMO-C…` / `DEMO-…` a todo lo que se crea desde una fuente simulada. Desde una fuente real, el extractor no crea personas (`INV-8`). Cada afirmación se guarda en una transacción propia: si se descarta, se deshace también lo que se hubiera creado para ella.

Prueba automática de las reglas, sin llamar al modelo: `tests/verificador_prueba.php` (se corre con `tests/verificador_prueba.ps1`, sobre una base aparte `preverix_prueba`). Resultado en `docs/pruebas-dia4.md`, sección B.

## C. Enmiendas a design.md

Detalle en `.kiro/specs/preverix-pmv/design.md`, §8. Se aplican a una base existente con `database/migracion_dia4.sql`; `schema.sql` y `seed.sql` ya las incluyen.

| Código | Qué decía | Qué dice ahora | Por qué |
|---|---|---|---|
| D4-01 | La fuente solo tenía `es_oficial_cliente`; una fuente simulada no podía ser oficial (D3-02). | Nueva columna `fuente.categoria_fuente` (oficial del cliente, declaración del profesional, tercero, usuario, PREVERIX). `es_oficial_cliente` queda amarrado a ella por `CHECK`. Una fuente simulada puede ser «oficial del cliente». | VR-4 asigna el estado por tipo de fuente y el Documento 4 §6 exige que el Texto A (simulado) sea «oficial del cliente» y dé «Confirmado por el cliente». La fuente sigue rotulada «Simulado». |
| D4-02 | `cargo.familia_codigo` y `nivel_codigo` `NOT NULL`. | Admiten `NULL` («familia/nivel pendiente»). | El extractor clasifica el título en código (`clasificar_cargo()`); si no puede, no adivina. Mismo criterio que «sede pendiente». |
| D4-03 | Se posponían `extraccion` y `candidato_afirmacion` (D3-09). | Se crean: una fila por extracción (versión del prompt, proveedor, intentos, conteos, instrucciones detectadas, respuesta cruda) y una por candidato con decisión, regla y motivo. Vista `registro_descartes`. | VR-1 y VR-8. |
| D4-04 | La afirmación no guardaba idioma ni traducción. | `afirmacion` gana `sujeto_texto`, `idioma`, `traduccion_es`, `extraccion_id`, `clave_idempotencia` (`UNIQUE`). El disparador de INV-6 protege también estos campos. | Título original y traducción en campos separados (INV-2) también para el título que declara una persona; VR-7 en la base. |
| D4-05 | Usuario `preverix_mcp` pospuesto (D3-09). Herramientas MCP: `leer_expediente`, `listar_celdas`, `listar_cargos`, `listar_afirmaciones`, `leer_fuente`. | `database/usuario_mcp.sql` crea `preverix_mcp` con solo `SELECT`. El servidor del Día 4 expone `buscar_cargos` y `ver_afirmaciones` (Documento 4, §5). | Las herramientas restantes se agregan el Día 5, cuando las usen el auditor y el estratega. |

## D. Prompts usados con el agente de código

**Herramienta:** Claude Code (modelo Claude Opus 5.5), la misma vía declarada en los días 2 y 3.

| # | Prompt literal | Qué produjo |
|---|---|---|
| 1 | «reto numero 4» (con el Documento 4 adjunto) | El agente leyó el Documento 4 y el repositorio del Día 3, respaldó la base, escribió la migración y las enmiendas, el prompt `extractor_v1.md`, el extractor, el verificador, la pantalla, el servidor MCP y su usuario, la prueba automática del verificador y estos documentos. Corrió la prueba del verificador (respuestas simuladas, sin API), la prueba de invariantes del Día 3 sobre el esquema enmendado y las dos herramientas MCP con un cliente de prueba. |

| 2 | «ya puse la api» | El agente corrió E1–E4 con Gemini sobre una base de prueba aparte (`preverix_prueba`), encontró la inestabilidad del modelo entre corridas y creó `extractor_v2` y `extractor_v3` (bloque A), las defensas de VR-7 en código (bloque B), el reintento por saturación y el modelo de respaldo (bloque E). Agregó a `tests/verificador_prueba.php` los dos casos observados. |

**[COMPLETAR por el autor si hubo más prompts.]**

## E. Contingencias

| Fecha | Situación | Qué se hizo |
|---|---|---|
| 2026-12-07 | El SDK `mcp` de Python publicó la versión 2.x, que renombró `FastMCP`. | Se fijó `mcp>=1.2,<2` en `mcp/servidor.py` y `mcp/requirements.txt`. |
| 2026-12-07 | Python no estaba instalado en Windows (solo el alias de la Microsoft Store). | El servidor MCP se ejecuta con `uv run --script`, que instala Python y las dependencias declaradas en el propio archivo. |
| 2026-12-07 | `gemini-2.5-flash` respondió HTTP 404: «no longer available to new users». | Se cambió a `gemini-3.5-flash-lite`, el modelo que recomienda el propio mensaje de error (`GEMINI_MODELO` en `.env`). |
| 2026-12-07 | `gemini-3.5-flash-lite` respondió HTTP 503 («high demand») en varias llamadas. | `llamar_modelo()` (`app/lib/extractor.php`) espera y repite hasta 3 veces ante 500/502/503/504 y luego usa `GEMINI_MODELO_RESPALDO` (`gemini-3.1-flash-lite`), con el mismo esquema. Este reintento de **transporte** es distinto del reintento de VR-1: aquí no hubo respuesta que validar. Cada extracción registra el modelo que respondió. |
| — | Cuota gratuita de Gemini agotada | **[Declarar aquí si ocurrió.]** El extractor cambia solo a Groq (`GROQ_API_KEY` en `.env`) cuando Gemini responde HTTP 429; cada extracción registra el proveedor en `extraccion.proveedor` y se ve en la pantalla. |
