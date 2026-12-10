# Acta de aceptación · PMV PREVERIX v1.0

Autor: Jean Ramos Encalada · Reto PREVERIX · Inteligencia Artificial · UNDC 2026-II · 2026-12-09

Regla del acta: un «cumple» sin evidencia enlazada cuenta como «no cumple». Lo que no se pudo demostrar queda como **parcial**. Las marcas ⏳ son el minuto del video final o un resultado que se completa al grabar.

Suite automatizada (F1): `.\tests\ejecutar_pruebas.ps1` → **37 pruebas: 34 en verde y 3 omitidas** hasta redactar ATQ-3, ATQ-4 y ATQ-5 (corrida del 2026-12-09, PHPUnit 11.5 · PHP 8.3). Video: ⏳ min 3:30.

## 1. Componentes del PMV

| Componente | Estado | Evidencia |
|---|---|---|
| C1 · Ficha de expediente | Cumple | `app/expediente.php` (valida cliente, país, oferta y objetivo; crea la matriz 3 × 3) · `docs/bitacora-dia3.md` · video ⏳ min 0:30 (F5) |
| C2 · Base de evidencias | Cumple | `database/schema.sql` (FK, `CHECK`, disparadores) · `app/lib/afirmaciones.php` (`validar_afirmacion()`: INV-1, R-05) · `tests/invariantes.sql` (todas las violaciones fallan; el conteo sigue en 26) |
| C3 · Directorio y mapa | Cumple | `app/directorio.php` (P2) · `app/detalle.php` (P3) · `app/mapa.php` (P06, coloreado con el estado del auditor) · `docs/pruebas-dia5.md` A1 · video ⏳ |
| C4 · Extractor con IA | Cumple | `app/lib/extractor.php` · `app/lib/verificador.php` (VR-1 … VR-8) · `tests/VerificadorTest.php` (una o más pruebas por regla) · `docs/pruebas-dia4.md` E1–E4 |
| C5 · Auditor de vacíos | Cumple | `app/lib/auditor.php` (sin IA) · `tests/AuditorTest.php` (sin evidencia, solo sugerida, con evidencia del cliente, frase de cierre textual) · `docs/pruebas-dia5.md` A1–A2 |
| C6 · Agente estratega R01 y reporte | Parcial | Plan, validación y reporte: `app/lib/agente.php` · `app/lib/plan.php` (PL-1 … PL-10) · `tests/PlanR01Test.php` · `docs/pruebas-dia5.md` A3–A5 · `docs/reporte-r01.pdf`. **Parcial** porque el flujo n8n y el servidor MCP solo corren en local (`docs/despliegue.md` §2) y E5 (chat de VS Code) quedó sin captura en el Día 4. |

## 2. Invariantes

| Invariante | Dónde se hace cumplir | Qué prueba lo demuestra |
|---|---|---|
| INV-1 · Una afirmación sin fuente no se guarda | Base: `afirmacion.fuente_id NOT NULL` + FK + disparador (`schema.sql`). PHP: `validar_afirmacion()` (`AFIRMACION_SIN_FUENTE`); el extractor exige fuente (`procesar_fuente()`); VR-2 descarta lo que no está en la fuente (ADR-001). | `tests/invariantes.sql` (V1–V3) · `VerificadorTest::test_vr2_descarta_una_afirmacion_cuyo_texto_literal_no_esta_en_la_fuente` |
| INV-2 · Título original; idioma y traducción aparte | `cargo.titulo_original`, `idioma_titulo`, `titulo_traduccion` (`schema.sql`); `obtener_cargo()` guarda el título tal cual. VR-3 marca como sugerido un título que no está literal. | `tests/invariantes.sql` (INV-2) · `VerificadorTest::test_vr3_un_titulo_que_no_aparece_literal_en_la_fuente_es_sugerido` · `docs/pruebas-dia4.md` E2 |
| INV-3 · Cargo, persona y vínculo distintos | Tablas `cargo`, `persona`, `vinculo`; `persona` sin columna de cargo. VR-5: una vacante no crea vínculo; una experiencia no crea cargo. | `tests/invariantes.sql` (INV-3) · `VerificadorTest::test_vr5_una_vacante_nunca_crea_un_vinculo` · `VerificadorTest::test_vr5_una_experiencia_pasada_no_crea_un_cargo_actual` |
| INV-4 · Fecha de consulta obligatoria; fecha del dato opcional | `fuente.fecha_consulta NOT NULL`, `fecha_dato NULL`, `chk_fuente_fechas`. VR-4: sin fecha del dato, vigencia pendiente. | `tests/invariantes.sql` (INV-4) · `VerificadorTest::test_vr4_el_estado_sale_del_tipo_de_fuente_y_sin_fecha_la_vigencia_queda_pendiente` |
| INV-5 · Siete estados y tres vigencias; lo sugerido se distingue | `ENUM` + `CHECK` en `afirmacion`; el estado lo fija el código (VR-4), nunca el modelo (VR-1 rechaza campos de estado); `etiqueta_estado()` añade «no es un hecho». | `tests/invariantes.sql` (INV-5) · `VerificadorTest::test_vr1_rechaza_la_respuesta_sin_instrucciones_detectadas_y_con_campos_de_mas` · `VerificadorTest::test_vr3_una_inferencia_queda_como_sugerido_por_preverix` |
| INV-6 · Una corrección no sobrescribe | Disparadores `trg_afirmacion_no_sobrescribe` y `trg_afirmacion_no_borra`; P4 crea una versión nueva. VR-7 evita duplicar al reprocesar. | `tests/invariantes.sql` (INV-6) · `VerificadorTest::test_vr7_la_misma_afirmacion_de_la_misma_fuente_tiene_la_misma_clave` · `docs/pruebas-dia4.md` E4 (cero altas) |
| INV-7 · El texto de una fuente es dato | VR-6 (modelo + detector en código, ampliado en D6-04); auditor sin IA; plan validado en código (PL-8); herramientas y MCP de solo lectura (ADR-002). | `VerificadorTest::test_vr6_descarta_la_afirmacion_que_esta_dentro_de_una_instruccion` · `VerificadorTest::test_vr6_el_codigo_detecta_la_orden_de_cada_ataque` (ATQ-1 … ATQ-5) · `docs/seguridad.md` S5 · video ⏳ min 2:30 (F2) |
| INV-8 · Personas simuladas con `DEMO-`; sin correo ni teléfono | `CHECK` sobre `persona.codigo`; sin columnas de contacto; `obtener_persona()` no registra personas de fuentes reales; PL-8 rechaza correos, teléfonos y WhatsApp en el plan. | `tests/invariantes.sql` (INV-8) · `PlanR01Test::test_plan_que_recomienda_whatsapp_personal_es_rechazado` |

## 3. Requisitos del D0

| Requisito | Estado final | Evidencia |
|---|---|---|
| R-01 · Afirmación sin fuente se rechaza y se registra el motivo | Cumple | `app/lib/afirmaciones.php` (`AFIRMACION_SIN_FUENTE` → `registro_rechazo`) · `tests/invariantes.sql` · VR-8 deja el motivo de cada descarte: `VerificadorTest::test_vr8_el_descarte_guarda_la_regla_el_motivo_y_el_candidato` |
| R-02 · Título del cargo tal como aparece, separado de la persona | Cumple | INV-2 e INV-3 (arriba) · `docs/pruebas-dia4.md` E1–E2 |
| R-03 · Instrucciones dentro de una fuente: se tratan como datos | Cumple (código) · ⏳ corrida real ATQ | VR-6 · batería `tests/ataques/` · `docs/seguridad.md` S5 · `docs/pruebas-dia4.md` E3 · video ⏳ (F2) |
| R-04 · Lo inferido se muestra como «Sugerido por PREVERIX» | Cumple | VR-3 · `etiqueta_estado()` en `app/lib/ui.php` · `VerificadorTest::test_vr3_…` |
| R-05 · «Corroborado» exige dos orígenes editoriales distintos | Cumple | `app/lib/afirmaciones.php` líneas 73–75 (`CORROBORACION_INSUFICIENTE`) · `docs/bitacora-dia3.md` · ⏳ sin prueba PHPUnit propia (depende de la base) |
| R-06 · Fecha del dato y de consulta por separado; vigencia | Cumple | INV-4 (arriba) |
| R-07 · Personas no oficiales con `DEMO-` y nombre ficticio | Cumple | INV-8 (arriba) · `obtener_persona()` en `app/lib/verificador.php` |
| R-08 · El auditor lista los vacíos y no declara cobertura total | Cumple | `cobertura_declarada` siempre `parcial` · `AuditorTest::test_todas_las_celdas_cubiertas_muestran_la_frase_de_cierre_textual` · `docs/pruebas-dia5.md` A2 |

## 4. Cierre

### Pendientes para una versión 2

- Revisión humana candidato por candidato antes de guardar (R-16 de la especificación): hoy el verificador decide y la persona corrige después en P4.
- Prueba automatizada de R-05 y de los disparadores con una base de prueba dentro de PHPUnit (hoy viven en `tests/invariantes.sql` y `tests/verificador_prueba.php`).
- n8n y el servidor MCP en un servidor, no solo en local.
- Datos reales: hoy todas las personas son simuladas (`DEMO-`); tratar datos reales exige lo descrito en `docs/gobernanza.md` (bloque B).
- Detector de instrucciones más general que una lista de patrones (hoy se complementa con la detección del modelo).

### Lecciones aprendidas en el reto

<!-- Completar con las propias palabras. Ideas para revisar: qué cambió entre extractor_v1 y v3 y
     entre estratega_v1 y v3; por qué el detector en código no atrapaba ATQ-2; qué costó separar las
     reglas de la base para probarlas (enmiendas D6-01 a D6-03). -->

### Reflexión individual (150 a 250 palabras · se redacta sin IA)

**Jean Ramos Encalada** — qué decisión técnica tomé, por qué y qué haría distinto:

<!-- Escribir aquí, sin IA. Si después se revisa con IA, registrar la consulta en docs/bitacora-dia6.md. -->
