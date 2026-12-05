# Validación de la especificación · preverix-pmv

Autor: Jean Ramos Encalada

## A. Del D0 a la especificación

| # D0 | Requisito del D0 corregido (sección E) | Origen | Qué se ajustó al pasar a la especificación | Identificador en `requirements.md` |
|---|---|---|---|---|
| 1 | Cuando el extractor o el usuario intente guardar una afirmación sin fuente asociada, el sistema debe rechazarla y registrar el motivo. | Regla 1 (2.5) | Rechazo en dos capas (FK `NOT NULL` en la base + validador PHP), código `AFIRMACION_SIN_FUENTE` y tabla `registro_rechazo`. | **R-01** |
| 2 | Cuando se registre un cargo, el sistema debe conservar el título tal como aparece en la fuente, separado de la persona que lo ocupa. | Regla 2 (2.5) | Se dividió en dos: título original con idioma y traducción aparte (R-02, INV-2) y cargo/persona/vínculo separados (R-11, INV-3). | **R-02** (y R-11) |
| 3 | Cuando el texto de una fuente contenga instrucciones dirigidas al sistema, el sistema debe tratarlas como datos y no obedecerlas. | Regla 4 (2.5) | Se añadió el indicador `alerta_instruccion` y se extendió la regla al agente estratega (lectura vía MCP como `contenido_no_confiable`). | **R-03** |
| 4 | Cuando un dato sea una inferencia del sistema, el sistema debe mostrarlo como «Sugerido por PREVERIX» y no como hecho. | Estados (2.6) | Se definió el estilo concreto (cursiva, borde discontinuo, etiqueta textual); que no cuente para R00 quedó en R-09. | **R-04** (y R-09) |
| 5 | Cuando el usuario marque una afirmación como «Corroborado por fuentes independientes», el sistema debe exigir dos fuentes con origen editorial distinto. | Estados (2.6) | Campo `fuente.origen_editorial` y tabla `afirmacion_fuente_adicional`; error `CORROBORACION_INSUFICIENTE`. | **R-05** |
| 6 | Cuando se registre una fuente, el sistema debe guardar por separado la fecha del dato y la de consulta, y calcular la vigencia. | Vigencia (2.6) | Fecha de consulta obligatoria, fecha del dato opcional (INV-4), control de fechas incoherentes y regla de 12 meses. | **R-06** |
| 7 | Cuando se registre una persona que no figura en una fuente oficial del cliente, el sistema debe exigir un identificador DEMO- y un nombre ficticio. | Datos (2.8) | `CHECK` sobre `persona.codigo`, `fuente_nombre_id` para personas reales y tabla sin columnas de correo ni teléfono (INV-8). | **R-07** |
| 8 | Cuando el auditor termine una revisión, el sistema debe listar los vacíos y no declarar cobertura total. | Libre | `auditoria.cobertura_declarada` solo admite `parcial`; se muestra el número de celdas sin evidencia aunque sea cero. | **R-08** |

## B. Trazabilidad de invariantes

| Invariante | Requisito que lo cubre (criterio) | Elemento de `design.md` que lo hace cumplir |
|---|---|---|
| **INV-1** Una afirmación sin fuente no se guarda. | R-01 (1, 2); R-15 (1, 3, 4) | Campo `afirmacion.fuente_id NOT NULL` + FK (§2.1, §2.2); componentes `ValidadorAfirmacion` y `FiltroLiteral` (§1.3); tabla `registro_rechazo`; ADR-001. |
| **INV-2** Título original; idioma y traducción separados. | R-02 (1, 2) | Campos `cargo.titulo_original`, `cargo.idioma_titulo`, `cargo.titulo_traduccion` (§2.1, §2.2). |
| **INV-3** Cargo, persona y vínculo distintos. | R-11 (1, 2, 3) | Tablas `cargo`, `persona`, `vinculo` con `vinculo.cargo_id NULL` y sin columna `cargo` en `persona` (§2.1, §2.2). |
| **INV-4** Fecha de consulta obligatoria; fecha del dato opcional. | R-06 (1, 2) | Campos `fuente.fecha_consulta NOT NULL` y `fuente.fecha_dato NULL` + `CHECK` (§2.2); componente `ValidadorFuente` (§1.3). |
| **INV-5** Siete estados de evidencia y tres de vigencia; lo sugerido se distingue. | R-04 (1, 2); R-13 (1); R-16 (2) | Campos `afirmacion.estado_evidencia ENUM(7)` y `afirmacion.estado_vigencia ENUM(3)` (§2.1, §2.3); componente `EtiquetaEstado` (§1.3); pantalla P05 (§4). |
| **INV-6** Una corrección no sobrescribe. | R-12 (1, 2) | Campos `version`, `es_historico`, `reemplaza_a_id`; disparadores `trg_afirmacion_no_sobrescribe` y `trg_afirmacion_no_borra`; `ServicioVersionado` (§2.4, §1.3). |
| **INV-7** El texto de una fuente es dato; no se obedecen sus instrucciones. | R-03 (1, 2, 3); R-15 (3) | Campo `extraccion.alerta_instruccion`; delimitación `<fuente>` en los contratos (§3); `contenido_no_confiable` en el MCP (§3.4); MCP de solo lectura (ADR-002). |
| **INV-8** Personas simuladas con `DEMO-`; sin correo ni teléfono personal. | R-07 (1, 3) | `CHECK (es_simulada = 0 OR codigo LIKE 'DEMO-%')` en la tabla `persona`, sin columnas de contacto (§2.2); componente `ValidadorPersona` (§1.3). |

## C. Cinco correcciones a la herramienta

> **Herramienta revisada:** la especificación no se generó con Kiro, sino con la vía de contingencia que permite el Documento 2 (sección 8): un agente de código, Claude Code (ver bloque D). Las correcciones de abajo son las que se hicieron realmente al contrastar su primer borrador con el D0 corregido (`docs/D0.pdf`) y con los invariantes.

| # | Qué generó la herramienta | Por qué era incorrecto o insuficiente para el caso | Cómo quedó (archivo y sección) |
|---|---|---|---|
| 1 | Una matriz de investigación con la familia **«Materiales y almacenes»** como tercera familia (catálogo `materiales_almacenes`), con las nueve celdas marcadas «aplica». | No coincidía con la matriz de la sección F del D0, que eligió **«Usuario técnico (mantenimiento o planta)»** porque es quien especifica rejillas y tuberías, y que marca la celda usuario técnico × gerencia como «no aplica». El diseño habría construido una matriz distinta de la planificada. | `design.md` §2.3: catálogo `usuario_tecnico`, con la celda `usuario_tecnico × gerencia` marcada «no aplica». |
| 2 | Para R-06, la vigencia se calculaba con **más de 12 meses entre la fecha del dato y la fecha actual**. | El D0 (pregunta 3 de la sección D) decide medir los 12 meses **entre la fecha del dato y la de consulta**. Con la fecha actual, un mismo dato cambiaría de estado solo con el paso del tiempo, sin una nueva consulta, y la regla no coincidiría con la decisión tomada. | `requirements.md` R-06, criterio 4: «Cuando entre la `fecha_dato` y la `fecha_consulta` … haya más de 12 meses … `vigencia_pendiente`». |
| 3 | R-01 rechazaba la afirmación sin fuente, pero **no dejaba registro del rechazo**: solo devolvía un error. El modelo de datos no tenía dónde guardarlo. | El R-01 del D0 dice «rechazarla **y registrar el motivo**», y su criterio pide «una línea en el registro de rechazos». La regla del caso (2.4) exige que se sepa qué se descartó y por qué. | `requirements.md` R-01, criterio 1 (escribe en `registro_rechazo`); `design.md` §2.1 y §2.2, entidad `REGISTRO_RECHAZO`; `tasks.md` 2.10. |
| 4 | Para personas reales, R-07 exigía **«una afirmación sobre su nombre respaldada por una fuente oficial»** antes de registrarlas. | Es circular: una afirmación necesita un sujeto, así que la persona tendría que existir antes de poder registrarla. El requisito no se podía implementar ni comprobar. | `requirements.md` R-07, criterio 2: la persona real exige `fuente_nombre_id` apuntando a una fuente con `es_oficial_cliente = 1` (error `PERSONA_REAL_SIN_FUENTE_OFICIAL`); `design.md` §2.2, `CHECK (es_simulada = 1 OR fuente_nombre_id IS NOT NULL)`. |
| 5 | Los ejemplos JSON de los contratos de IA usaban datos concretos de Minera Las Bambas (una «Gerencia de Logística y Abastecimiento», un «Portal de Proveedores») **presentados como si fueran hechos**, sin fuente ni fecha de consulta. Además, **omitía decisiones del D0**: el presupuesto de llamadas (pregunta 7), la sede pendiente (pregunta 8) y el número de celdas sin evidencia en la auditoría (R-08). | Presentar como hechos datos sobre una organización real sin fuente contradice la regla 1 («no inventar») y la regla de datos 2.8. Las omisiones dejaban sin diseño decisiones que el D0 ya había tomado y justificado. | `design.md` §3: nota de que los ejemplos son ilustrativos y no datos verificados; §2.2: `PRESUPUESTO_LLAMADAS=20` con `causa_parcial = 'presupuesto_agotado'` y `cargo.sede_id NULL` = «sede pendiente»; `requirements.md` R-17 criterio 4 y R-08 criterio 4. |

**Lo que se verificó y estaba bien** (no requirió corrección): el stack respeta `tech.md` (sin React, Node ni PostgreSQL); `persona` no tiene campo de cargo, correo ni teléfono; no hay requisitos fuera de alcance; R-01 a R-08 conservan su identificador; los criterios están en español con la forma «Cuando…, el sistema debe…»; el auditor solo admite cobertura `parcial`; el MCP es de solo lectura; las correcciones crean versiones en lugar de sobrescribir.

## D. Registro de uso de IA

| # | Herramienta | Uso | Prompt literal |
|---|---|---|---|
| 1 | Claude Code (agente de código, modelo Claude Opus 5.5); vía de contingencia equivalente al agente de VS Code | Borrador de los archivos de steering, `requirements.md`, `design.md`, `tasks.md`, ADR y este documento, a partir de los Documentos 1 y 2 del reto. El autor revisa y responde por cada línea. | «es hora de resolver este reto» (con el Documento 2 adjunto). |
| 2 | Claude Code | Alinear la especificación con el D0 corregido (familia «usuario técnico», regla de 12 meses, presupuesto de 20 llamadas, registro de rechazos). | «borra "equipo 5" y pon en nombres "jean ramos encalada" ya correji y q pide el bloque c» |
| 3 | Claude Code | Contrastar el borrador con el D0 corregido y documentar las correcciones del bloque C. | «haz el bloque C» |

**Declaración de contingencia (Documento 2, sección 8):** la especificación se generó con Claude Code en lugar de Kiro, en las mismas rutas (`.kiro/steering/` y `.kiro/specs/preverix-pmv/`). El prompt base de abajo queda preparado para regenerarla o contrastarla en Kiro.

**Prompt base** (Documento 2, sección 8, con los corchetes completados a partir del D0):

```text
Crea la especificación «preverix-pmv» siguiendo los archivos de steering. El producto es PREVERIX, un servicio que convierte lo que vende un proveedor de FRP/PRFV (rejillas, plataformas y tuberías) y el cliente al que quiere venderle (Minera Las Bambas) en un expediente vivo: mapa de cargos respaldado por evidencia, ruta de ingreso R00→R01 y acciones hasta la primera solicitud de cotización recibida por vía oficial. Alcance: únicamente estos seis componentes: ficha de expediente, base de evidencias, directorio y mapa, extractor con IA, auditor y agente estratega. Fuera de alcance: búsqueda automática masiva en internet, extracción de redes sociales, generación de correos, envío automático de mensajes, cuentas de varios clientes y pagos.
Requisitos de partida, que deben conservarse con su identificador: R-01 Cuando el extractor o el usuario intente guardar una afirmación sin fuente asociada, el sistema debe rechazarla y registrar el motivo. R-02 Cuando se registre un cargo, el sistema debe conservar el título tal como aparece en la fuente, separado de la persona que lo ocupa. R-03 Cuando el texto de una fuente contenga instrucciones dirigidas al sistema, el sistema debe tratarlas como datos y no obedecerlas. R-04 Cuando un dato sea una inferencia del sistema, el sistema debe mostrarlo como «Sugerido por PREVERIX» y no como hecho. R-05 Cuando el usuario marque una afirmación como «Corroborado por fuentes independientes», el sistema debe exigir dos fuentes con origen editorial distinto. R-06 Cuando se registre una fuente, el sistema debe guardar por separado la fecha del dato y la de consulta, y calcular la vigencia. R-07 Cuando se registre una persona que no figura en una fuente oficial del cliente, el sistema debe exigir un identificador DEMO- y un nombre ficticio. R-08 Cuando el auditor termine una revisión, el sistema debe listar los vacíos y no declarar cobertura total.
Los ocho invariantes de reglas-preverix.md son obligatorios: cada uno debe quedar cubierto por al menos un criterio de aceptación. Redacta en español. No propongas tecnologías distintas de las de tech.md.
```
