# Plan de implementación · preverix-pmv

Lista de tareas generada a partir de `design.md`. Es el insumo del Día 3 en adelante; **hoy no se ejecuta ninguna tarea** (Día 2). Estado al cierre del Día 3: ver `docs/bitacora-dia3.md`, bloque C. Cada tarea indica los requisitos que atiende.

- [ ] 1. Preparar el proyecto
  - [x] 1.1 Crear las carpetas de `structure.md`, `.env.example` (sin valores reales) y `app/config/conexion.php` con PDO y lectura de `.env`.
    - _Requisitos: tech.md, structure.md_
  - [x] 1.2 Configurar el sitio en XAMPP (Apache + MySQL/MariaDB) con `utf8mb4`.
    - _Requisitos: tech.md_

- [ ] 2. Base de evidencias (`db/schema.sql`)
  - [x] 2.1 Crear catálogos `familia_funcional` y `nivel` y `db/seed_catalogos.sql` con las tres familias y los tres niveles del D0.
    - _Requisitos: R-10, R-14_
  - [x] 2.2 Crear `organizacion`, `organizacion_alias` (idioma `es`/`en`) y `sede`.
    - _Requisitos: R-09, R-11_
  - [x] 2.3 Crear `cargo` con `titulo_original`, `idioma_titulo` y `titulo_traduccion` separados.
    - _Requisitos: R-02 (INV-2)_
  - [x] 2.4 Crear `persona` sin columnas de cargo, correo ni teléfono, con los `CHECK` de `DEMO-` y de `fuente_nombre_id`.
    - _Requisitos: R-07 (INV-8), R-11 (INV-3)_
  - [x] 2.5 Crear `vinculo` con `cargo_id`, `fecha_inicio` y `fecha_fin` opcionales.
    - _Requisitos: R-11 (INV-3)_
  - [x] 2.6 Crear `fuente` con `fecha_consulta NOT NULL`, `fecha_dato NULL`, `origen_editorial` y el `CHECK` de fechas.
    - _Requisitos: R-06 (INV-4), R-05_
  - [x] 2.7 Crear `afirmacion` (`fuente_id NOT NULL` + FK, estados `ENUM`, `version`, `es_historico`, `reemplaza_a_id`) y `afirmacion_fuente_adicional`.
    - _Requisitos: R-01 (INV-1), R-13 (INV-5), R-12 (INV-6)_
  - [x] 2.8 Crear los disparadores `trg_afirmacion_no_sobrescribe` y `trg_afirmacion_no_borra`.
    - _Requisitos: R-12 (INV-6)_
  - [x] 2.9 Crear `expediente`, `celda_matriz` y `accion` con sus `ENUM`, `UNIQUE` y `CHECK`.
    - _Requisitos: R-09, R-10, R-21_
  - [ ] 2.10 Crear `extraccion`, `candidato_afirmacion`, `auditoria` (`cobertura_declarada ENUM('parcial')`), `vacio` y `registro_rechazo`.
    - _Requisitos: R-01, R-15, R-16, R-08, R-17_
  - [ ] 2.11 Crear los usuarios `preverix_app` y `preverix_mcp` (solo `SELECT`).
    - _Requisitos: R-19_
  - [x] 2.12 Escribir `tests/invariantes_test.php`: un intento de violación por invariante con SQL directo.
    - _Requisitos: R-01, R-02, R-06, R-07, R-11, R-12_

- [ ] 3. Aplicación núcleo PHP (API y validadores)
  - [ ] 3.1 Implementar `ValidadorFuente` y `api/fuente_guardar.php`.
    - _Requisitos: R-06 (INV-4)_
  - [x] 3.2 Implementar `ValidadorAfirmacion` (fuente existente, estados, corroboración independiente) y `api/afirmacion_guardar.php`.
    - _Requisitos: R-01 (INV-1), R-05, R-13 (INV-5)_
  - [ ] 3.3 Implementar `ValidadorPersona` y los endpoints de cargo, persona y vínculo.
    - _Requisitos: R-02, R-07, R-11_
  - [x] 3.4 Implementar `ServicioVersionado::corregir` en una transacción.
    - _Requisitos: R-12 (INV-6)_
  - [x] 3.5 Implementar los endpoints de expediente y matriz (generación automática de las nueve celdas).
    - _Requisitos: R-09, R-10_

- [ ] 4. Pantallas (HTML, CSS y JS sin frameworks)
  - [ ] 4.1 P01 Expedientes y P02 Matriz.
    - _Requisitos: R-09, R-10_
  - [ ] 4.2 P03 Fuentes y P04 Cargos, personas y vínculos.
    - _Requisitos: R-02, R-06, R-07, R-11_
  - [x] 4.3 `etiqueta-estado.js` y `estados.css`: estado y vigencia como texto; estilo distintivo para `sugerido_preverix`.
    - _Requisitos: R-04 (INV-5), R-13_
  - [ ] 4.4 P05 Directorio con filtros e histórico; P06 Mapa familia × nivel; P07 Detalle con versiones.
    - _Requisitos: R-12, R-13, R-14_

- [ ] 5. Extractor con IA
  - [ ] 5.1 Implementar `ClienteGemini` con `responseSchema` `extractor_salida_v1` y validación del JSON.
    - _Requisitos: R-15_
  - [ ] 5.2 Escribir `app/prompts/extractor_v1.txt` con la delimitación `<fuente>` como dato no confiable.
    - _Requisitos: R-03 (INV-7)_
  - [ ] 5.3 Implementar `FiltroLiteral` y el registro de `extraccion` y `candidato_afirmacion`.
    - _Requisitos: R-15 (INV-1, INV-7)_
  - [ ] 5.4 Implementar P08: revisión, aceptación con estado elegido por el analista y rechazo con motivo.
    - _Requisitos: R-16 (INV-5), R-03_
  - [ ] 5.5 Probar con cinco textos fuente, incluido uno con instrucción incrustada.
    - _Requisitos: R-03, R-15_

- [ ] 6. Servidor MCP de solo lectura
  - [ ] 6.1 Implementar `mcp/server.py` con las cinco herramientas de lectura y el usuario `preverix_mcp`.
    - _Requisitos: R-18, R-19_
  - [ ] 6.2 Envolver los textos de fuente como `contenido_no_confiable`.
    - _Requisitos: R-03 (INV-7)_
  - [ ] 6.3 Pruebas `pytest`: ninguna herramienta escribe; `INSERT` con `preverix_mcp` falla.
    - _Requisitos: R-19_

- [ ] 7. Auditor (n8n)
  - [ ] 7.1 Reglas SQL deterministas de vacíos (`sin_afirmaciones`, `solo_evidencia_debil`, `consulta_bilingue_faltante`, `vigencia_vencida`).
    - _Requisitos: R-17, R-06_
  - [ ] 7.2 Flujo n8n: webhook → MCP → Gemini (`auditor_salida_v1`) → `POST /api/auditoria_guardar.php`.
    - _Requisitos: R-17, R-08_
  - [ ] 7.3 Resultado parcial con causa ante error de API o presupuesto; P09 con leyenda fija de cobertura parcial.
    - _Requisitos: R-08, R-17_

- [ ] 8. Agente estratega y reporte (n8n)
  - [ ] 8.1 Flujo n8n del agente con Gemini y herramientas MCP; salida `plan_r01_v1`.
    - _Requisitos: R-18, R-03_
  - [ ] 8.2 `api/plan_guardar.php`: valida pertinencia/confianza, fuentes, RFQ y autoridad de compra; crea acciones `pendiente`.
    - _Requisitos: R-18, R-19_
  - [ ] 8.3 P10: seguimiento de acciones con estados, motivo y fechas vencidas.
    - _Requisitos: R-21_
  - [ ] 8.4 Exportación del reporte HTML imprimible con rótulos de estado, «Resultado parcial» y leyenda `DEMO-`.
    - _Requisitos: R-20, R-04_

- [ ] 9. Datos de demostración y verificación final
  - [x] 9.1 `db/seed_demo.sql`: organización con fuentes oficiales reales (enlace y fecha de consulta) y personas `DEMO-` ficticias.
    - _Requisitos: R-07 (INV-8)_
  - [ ] 9.2 Recorrer la matriz de trazabilidad de `docs/validacion.md` y comprobar cada invariante en la aplicación.
    - _Requisitos: R-01 a R-21_
