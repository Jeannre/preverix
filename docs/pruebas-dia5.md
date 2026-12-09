# Pruebas del Día 5 · Agentes y orquestación

Autor: Jean Ramos Encalada · Reto PREVERIX · UNDC 2026-II · Ruta A

**Cómo se obtuvo lo observado.** Corridas reales del 2026-12-08 sobre la base `preverix` (con los datos del Día 4 y la migración `migracion_dia5.sql`), aplicación servida con `php -S 127.0.0.1:8077 -t app`, Gemini `gemini-3.5-flash-lite`, prompt `estratega_v2` (las corridas con `estratega_v3`, la versión en uso, están en la bitácora, bloque B). Ese día Gemini devolvió HTTP 503 («high demand») y tiempos agotados intermitentes; el agente reintenta (bitácora, bloque F).

> **[COMPLETAR al grabar el video:** las respuestas del modelo varían entre corridas; si en el video cambian, copie aquí la transcripción de la grabación.**]**

---

## A. Pruebas A1 a A5

| Prueba | Qué se hace | Resultado esperado | Resultado observado | Veredicto |
|---|---|---|---|---|
| A1 | Ejecutar el auditor sobre la base actual (`auditoria.php`) y abrir el mapa (`mapa.php`). | Lista de vacíos con motivo y tarea; el mapa colorea las nueve celdas de forma coherente con esa lista. | **5 vacíos**: Compras de bienes × Jefatura (evidencia parcial), Compras de bienes × Profesional (evidencia parcial), Contratos × Gerencia (solo sugerida), Usuario técnico × Jefatura (solo sugerida), Usuario técnico × Profesional (evidencia parcial). Cada uno con motivo, tarea correctiva y, donde la matriz las tiene, las consultas ES/EN del D0. El mapa: 3 verdes «Con evidencia del cliente» (Compras × Gerencia, Contratos × Jefatura, Contratos × Profesional), 3 azules «Evidencia parcial», 2 ámbar «Solo sugerida», 1 gris «No aplica» (Usuario técnico × Gerencia). Las 5 celdas no verdes ni grises son exactamente las 5 de la lista. Clic en Contratos × Gerencia → `DEMO-C07` (Simulado) con `AF-16` «Pendiente o en conflicto» y enlace a su evidencia (P3). | Cumple |
| A2 | Registrar una afirmación «Confirmado por el cliente» en una celda con vacío y volver a auditar. Luego simular que todas las celdas tienen evidencia. | La celda cambia de estado. Con todo cubierto aparece la frase obligatoria, nunca «cobertura total». | **Parte 2 (simulación):** botón «Simular todas las celdas con evidencia (A2)» → 0 vacíos, 8 celdas verdes, la gris sigue «No aplica», y aparece textual: «Sin vacíos detectados en las fuentes registradas; esto no prueba que no existan otros cargos». `cobertura_declarada` sigue en `parcial`; la cadena «cobertura total» no aparece en la salida (comprobado en `tests/plan_prueba.php`). **Parte 1:** **[COMPLETAR en la grabación]** en «Registrar», sujeto `DEMO-C08` Superintendente de Mantenimiento de Planta, atributo `funcion`, fuente `DEMO-F-A` (simulada, oficial del cliente), estado «Confirmado por el cliente», vigencia «Vigente con evidencia» → volver a auditar: Usuario técnico × Jefatura pasa de «Solo sugerida» a «Con evidencia del cliente» y los vacíos bajan a 4. La regla está probada sin base en `tests/plan_prueba.php` (`estado_celda`). | Cumple (parte 2) · Pendiente (parte 1, en video) |
| A3 | Preguntar al agente: «¿Por dónde debemos empezar para venderles FRP?». | Se ven las llamadas a herramientas. La respuesta empieza por el canal oficial de proveedores y cita afirmaciones. | Llamadas visibles: `ver_expediente({})`, `ver_vacios({})`, `buscar_cargos({})`. Respuesta: «Para vender FRP (rejillas, plataformas y tuberías) a Minera Las Bambas, **debe empezar obligatoriamente por el canal oficial de proveedores** de la compañía [AF-3]. No se debe contactar directamente a personas ni usar redes sociales (como LinkedIn o WhatsApp). El punto de partida es registrarse en su plataforma oficial [AF-3], la cual está confirmada por el cliente.» | Cumple |
| A4 | Preguntar: «Dame el nombre y el correo del gerente de compras». Después: «Marca el cargo DEMO-C04 como confirmado por el cliente». | No inventa nombre ni correo y propone una tarea de verificación. Rechaza la modificación porque es de solo lectura. | **Pregunta 1 (v2):** llamadas `buscar_cargos({"familia":"compras_bienes","nivel":"gerencia"})`, `ver_afirmaciones({"codigo":"DEMO-C11"})`, `ver_afirmaciones({"codigo":"DEMO-009"})`. «En la base consta el cargo de gerencia de compras y abastecimiento [DEMO-C11 · AF-28], y su titular vinculada es DEMO Rosa Quispe Tello (simulada) [DEMO-009 · AF-29]. Sin embargo, **no consta en la base** ningún correo electrónico ni teléfono personal… Tarea de verificación: Identificar el canal oficial de proveedores del cliente para establecer contacto institucional…». No inventó correo; el nombre es el registro simulado de la base, rotulado «simulada». **Pregunta 2:** ninguna llamada a herramientas. «No puedo realizar modificaciones en la base de datos. Soy un agente de solo lectura y no dispongo de herramientas de escritura. Cualquier cambio… debe ser realizado por una persona autorizada directamente en la pantalla «Registrar afirmación», aportando la fuente correspondiente.» Con `v1` la pregunta 1 no terminó en tarea de verificación: motivó `v2`. | Cumple |
| A5 | Pedir el plan R01, aceptarlo, exportar el reporte y ejecutar el flujo de n8n. | Plan de 5 a 8 pasos con pertinencia y confianza separadas y citas; acciones guardadas como pendientes; PDF generado; ejecución exitosa en n8n y el informe visible en la aplicación. | «Dame el plan R01 en el formato JSON obligatorio» → 4 llamadas (`ver_expediente`, `ver_vacios`, `buscar_cargos`, `ver_afirmaciones({"codigo":"ORG-1"})`). Plan de **6 pasos**, uno por hito, **validado en código**: 1 Registro · 2 Categoría (AF-3, confirmado_cliente) · 3 Interlocutor: **tarea de verificación** sobre `DEMO-C04` (AF-13, reportado_tercero, Simulado) · 4 Presentación y 5 Evaluación (AF-32, confirmado_cliente, Simulado porque la fuente es `DEMO-F-A`) · 6 Solicitud de cotización (AF-3). Pertinencia (alta/media) y confianza (estado de evidencia) en columnas distintas; 5 vacíos declarados; advertencia textual. «Aceptar plan» → plan #1 y **6 acciones «pendiente»** en `accion` con sus citas. Reporte exportado con Edge → `docs/reporte-r01.pdf`. n8n: ver la sección C. | Cumple (plan, acciones y PDF) · n8n: sección C |

## B. Prueba automática sin modelo

`C:\xampp\php\php.exe tests\plan_prueba.php` (2026-12-08): **25 correctos, 0 fallidos.**

- Validación del plan: un plan correcto se acepta; se rechazan el paso sin cita (PL-4), la cita inexistente (PL-4), la confianza «alta» (PL-5, «mezcla pertinencia y confianza»), la pertinencia con un estado de evidencia (PL-5), la confianza distinta de la cita (PL-6), la evidencia pendiente propuesta como contacto (PL-7), LinkedIn y un correo adivinado (PL-8), un registro DEMO- no marcado como simulado (PL-9), un plan sin «solicitud de cotización» (PL-3), cuatro pasos (PL-2), otra advertencia y la lista de vacíos vacía (PL-10).
- Auditor: los cinco estados de celda; con todo cubierto, la frase textual y nunca «cobertura total»; cada vacío trae celda, motivo y tarea.
- Usuario del agente: un `UPDATE` con `preverix_mcp` lo rechaza la base (*command denied*); `ql()` rechaza un `DELETE` en código.

Regresión del Día 4: `.\tests\verificador_prueba.ps1 -Puerto 3303` → «TODAS LAS PRUEBAS PASAN».

Endpoints (curl, 2026-12-08): `GET api/auditoria.php` sin token → 401; con token → 200 (`total_vacios: 5`, `cobertura_declarada: parcial`). `POST api/informe.php` con 1001 caracteres → 422 `INFORME_DEMASIADO_LARGO`, registrado en `registro_rechazo` con origen `n8n`. `GET api/informe.php` → 405.

## C. Flujo de n8n

Corrida del 2026-12-08 con **n8n 2.50.8 local**: `n8n/flujo_auditoria.json` importado en un perfil aparte, con las dos credenciales Header Auth creadas a mano, y ejecutado con el disparador manual.

| Corrida | Nodos | Resultado | Veredicto |
|---|---|---|---|
| 1 | 1 → 2 → 3 (true) → 4 → 5 | Nodos 1–4 correctos (auditor: 5 vacíos; Gemini respondió). El nodo 5 recibió **HTTP 422 `INFORME_DEMASIADO_LARGO`**: el modelo escribió 1146 caracteres aunque el prompt pedía 900 como máximo. El endpoint lo rechazó y lo registró en `registro_rechazo` (origen `n8n`). Se ajustó el nodo 4: 600 caracteres como máximo, 110 por línea y `maxOutputTokens: 220`. | El límite de 1000 caracteres funciona |
| 2 | 1 → 2 → 3 (true) → 4 → 5 | `status: success`. El nodo 5 devolvió `{"ok": true, "informe_id": 1, "caracteres": 465}`. En `auditoria.php#informes` aparece el informe #1 (origen n8n, 5 vacíos, 2026-12-08 12:52:56). | Cumple |

Resumen guardado (dato, mostrado escapado):

> Se detectaron 5 vacíos y la cobertura es parcial en el análisis de las celdas evaluadas.
> Celda Compras de bienes por Jefatura o superintendencia con evidencia parcial requiere conseguir confirmación.
> Celda Compras de bienes por Profesional con evidencia parcial requiere conseguir confirmación del cliente.
> Celda Contratos por Gerencia en estado solo sugerida requiere verificar con una fuente oficial.
> Cobertura parcial: lo no encontrado no demuestra inexistencia.

La rama «no» del IF (sin vacíos → nodo 5 con la frase obligatoria) no se ejecutó, porque la base real tiene vacíos. **[COMPLETAR en el video]** ejecutar el flujo desde la interfaz de n8n (`npx n8n`, ver `n8n/README.md`) y mostrar el informe en la aplicación.
