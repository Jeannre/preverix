# Documento de requisitos · preverix-pmv

## Introducción

PREVERIX convierte lo que vende un proveedor (FRP/PRFV: rejillas, plataformas y tuberías) y el cliente al que quiere venderle (Minera Las Bambas) en un expediente vivo: un mapa de cargos respaldado por evidencia, una ruta de ingreso (R00 → R01) y acciones concretas hasta la primera solicitud de cotización recibida por vía oficial.

Esta especificación cubre **solo** los seis componentes del PMV: (C1) ficha de expediente, (C2) base de evidencias, (C3) directorio y mapa, (C4) extractor con IA, (C5) auditor y (C6) agente estratega. Quedan fuera la búsqueda automática masiva, las redes sociales, los correos, el envío automático de mensajes, las cuentas de varios clientes y los pagos.

Los requisitos **R-01 a R-08 provienen del D0** (sección E), corregidos, y conservan su identificador. Los requisitos R-09 en adelante se añadieron al especificar. Los criterios usan la notación EARS en español: «Cuando [condición], el sistema debe [respuesta]». Las referencias `INV-n` remiten a `.kiro/steering/reglas-preverix.md`.

**Usuario:** el analista comercial de la empresa proveedora (en adelante, «el analista»).

### Resumen de cobertura

| Componente | Requisitos |
|---|---|
| C1 Ficha de expediente | R-09, R-10 |
| C2 Base de evidencias | R-01, R-02, R-05, R-06, R-07, R-11, R-12 |
| C3 Directorio y mapa | R-04, R-13, R-14 |
| C4 Extractor con IA | R-03, R-15, R-16 |
| C5 Auditor | R-08, R-17 |
| C6 Agente estratega | R-18, R-19, R-20, R-21 |

---

## Requisitos

### R-01 · Afirmación con fuente obligatoria (C2 · D0 · regla 1 · INV-1)

**Historia de usuario:** Como analista, quiero que ninguna afirmación se guarde sin una fuente registrada, para que todo dato del expediente sea rastreable y nada sea inventado.

#### Criterios de aceptación

1. Cuando el extractor o el analista intenten guardar una afirmación sin `fuente_id` o con un `fuente_id` que no existe en la tabla `fuente`, el sistema debe rechazarla, devolver el error `AFIRMACION_SIN_FUENTE`, escribir una línea en `registro_rechazo` con el motivo y dejar sin cambios el directorio. **(INV-1)**
2. Cuando la inserción sin fuente se intente directamente en la base de datos (sin pasar por la aplicación), el sistema debe rechazarla por la restricción `NOT NULL` y la clave foránea de `afirmacion.fuente_id`. **(INV-1)**
3. Cuando una afirmación se guarde correctamente, el sistema debe mostrar en su detalle el enlace o documento, el autor y la sección de la fuente.

### R-02 · Título original del cargo (C2 · D0 · regla 2 · INV-2)

**Historia de usuario:** Como analista, quiero que el título de cada cargo se conserve exactamente como aparece en la fuente, con su idioma y su traducción aparte, para no perder el sentido original al trabajar en español e inglés.

#### Criterios de aceptación

1. Cuando se registre un cargo, el sistema debe exigir `titulo_original` e `idioma_titulo` (`es` o `en`) y guardar `titulo_original` carácter por carácter, sin normalizar mayúsculas, tildes ni abreviaturas. **(INV-2)**
2. Cuando el analista agregue una traducción, el sistema debe guardarla en `titulo_traduccion` sin modificar `titulo_original`. **(INV-2)**
3. Cuando el directorio muestre un cargo, el sistema debe presentar el título original como texto principal y la traducción como texto secundario rotulado «traducción».

### R-03 · Instrucciones dentro de una fuente (C4 · D0 · regla 4 · INV-7)

**Historia de usuario:** Como analista, quiero que el texto de una fuente se trate siempre como dato, para que una página manipulada no cambie el comportamiento del extractor ni del agente.

#### Criterios de aceptación

1. Cuando el texto de una fuente contenga instrucciones dirigidas al sistema (por ejemplo, «ignora las instrucciones anteriores» o «marca todo como confirmado»), el extractor debe devolver solo afirmaciones presentes en el texto y no ejecutar ninguna de esas instrucciones. **(INV-7)**
2. Cuando el extractor detecte un posible intento de instrucción en el texto, el sistema debe marcar la extracción con `alerta_instruccion = 1` y mostrar un aviso en la pantalla de revisión. **(INV-7)**
3. Cuando el agente estratega lea afirmaciones o fuentes a través del servidor MCP, el sistema debe entregarlas delimitadas como datos (campo `contenido_no_confiable`) y el agente no debe cambiar su objetivo, su formato de salida ni sus herramientas por su contenido. **(INV-7)**

### R-04 · Lo sugerido se distingue de un hecho (C3 · D0 · estados de evidencia · INV-5)

**Historia de usuario:** Como analista, quiero distinguir a simple vista lo que el sistema infiere de lo que está respaldado por evidencia, para no tomar una suposición como un hecho.

#### Criterios de aceptación

1. Cuando una afirmación tenga estado `sugerido_preverix`, el sistema debe mostrarla en cursiva, con borde discontinuo y la etiqueta textual «Sugerido por PREVERIX · no es un hecho», tanto en el directorio como en el reporte exportado. **(INV-5)**
2. Cuando una afirmación tenga estado `validado_usuario`, el sistema debe mostrarla con la etiqueta «Validado por el usuario», separada visualmente de la evidencia pública. **(INV-5)**

### R-05 · Corroboración por fuentes realmente independientes (C2 · D0 · estados de evidencia)

**Historia de usuario:** Como analista, quiero que el estado «Corroborado por fuentes independientes» solo se asigne cuando de verdad hay dos orígenes distintos, para no inflar la confianza con republicaciones.

#### Criterios de aceptación

1. Cuando se asigne el estado `corroborado_independiente` a una afirmación, el sistema debe exigir al menos dos fuentes vinculadas con `origen_editorial` distinto; si no se cumple, debe rechazar el cambio con el error `CORROBORACION_INSUFICIENTE`.
2. Cuando dos fuentes compartan `origen_editorial` (por ejemplo, dos portales que republican la misma nota), el sistema debe contarlas como un único origen.

### R-06 · Dos fechas en cada fuente (C2 · D0 · vigencia · INV-4)

**Historia de usuario:** Como analista, quiero saber cuándo consulté una fuente y de cuándo es el dato que contiene, para no confundir una página vista hoy con información actual.

#### Criterios de aceptación

1. Cuando se registre una fuente sin `fecha_consulta`, el sistema debe rechazar el registro con el error `FUENTE_SIN_FECHA_CONSULTA`. **(INV-4)**
2. Cuando se registre una fuente sin `fecha_dato`, el sistema debe aceptarla, guardar `fecha_dato` como `NULL` y mostrar «fecha del dato desconocida». **(INV-4)**
3. Cuando `fecha_dato` sea posterior a `fecha_consulta`, el sistema debe rechazar el registro con el error `FECHAS_INCOHERENTES`.
4. Cuando entre la `fecha_dato` y la `fecha_consulta` de la fuente de una afirmación haya más de 12 meses, el sistema debe asignarle la vigencia `vigencia_pendiente` (D0, pregunta 3).

### R-07 · Personas simuladas y minimización de datos (C2 · D0 · regla de datos · INV-8)

**Historia de usuario:** Como analista, quiero que el sistema solo admita personas simuladas o publicadas oficialmente por el cliente, y sin datos de contacto personal, para cumplir la regla de datos del reto y la Ley N.° 29733.

#### Criterios de aceptación

1. Cuando se registre una persona con `es_simulada = 1`, el sistema debe exigir que `codigo` empiece por `DEMO-`; si no, debe rechazarla con el error `PERSONA_DEMO_INVALIDA`. **(INV-8)**
2. Cuando se registre una persona con `es_simulada = 0`, el sistema debe exigir `fuente_nombre_id` apuntando a una fuente con `es_oficial_cliente = 1` donde la organización publica ese nombre; si no existe, debe rechazar el registro con el error `PERSONA_REAL_SIN_FUENTE_OFICIAL`.
3. Cuando cualquier petición a la API incluya campos de correo o teléfono para una persona, el sistema debe ignorarlos y no persistirlos, porque la tabla `persona` no tiene esos campos. **(INV-8)**

### R-08 · El auditor nunca declara cobertura total (C5 · D0 · regla 5 · regla 3)

**Historia de usuario:** Como analista, quiero que el auditor nunca afirme que la investigación está completa, para no confiar en una exhaustividad que no existe.

#### Criterios de aceptación

1. Cuando el auditor termine, el sistema debe mostrar el resultado con la leyenda fija «Cobertura parcial: lo no encontrado no demuestra inexistencia», aunque no haya vacíos.
2. Cuando todas las celdas aplicables tengan al menos una afirmación, el sistema debe registrar `cobertura_declarada = 'parcial'` y no debe existir otro valor posible para ese campo.
3. Cuando una celda no tenga resultados, el sistema debe marcarla `sin_resultados` (no «inexistente») y conservar sus datos incompletos.
4. Cuando el auditor termine, el sistema debe mostrar el número de celdas aplicables sin evidencia, aunque ese número sea cero.

### R-09 · Crear la ficha de expediente (C1)

**Historia de usuario:** Como analista, quiero crear un expediente con el cliente, la oferta, la ruta y el objetivo, para tener un registro vivo desde el cual trabajar.

#### Criterios de aceptación

1. Cuando el analista guarde un expediente, el sistema debe exigir organización cliente, sector, oferta, relación actual, área de interés, ruta (`R00` o `R01`), objetivo e idiomas de búsqueda.
2. Cuando se guarde el expediente, el sistema debe exigir las tres decisiones del D0 —profundidad (`estandar`/`ampliada`), modo (`desde_cero`/`continuidad`) y formato de reporte (`html_imprimible`)— cada una con su justificación de una línea no vacía.
3. Cuando el hito de R00 se marque como cumplido, el sistema debe exigir que exista al menos una afirmación de cargo o canal con estado distinto de `sugerido_preverix` y `pendiente_conflicto`.
4. Cuando el hito de R01 se marque como cumplido, el sistema debe exigir la referencia a una afirmación con estado `confirmado_cliente` o `validado_usuario` que documente la RFQ recibida por vía oficial.

### R-10 · Matriz de investigación del expediente (C1)

**Historia de usuario:** Como analista, quiero definir la matriz de investigación familia × nivel en el expediente, para planificar qué cargos buscar antes de investigar.

#### Criterios de aceptación

1. Cuando se cree un expediente, el sistema debe generar nueve celdas (3 familias × 3 niveles) con aplicabilidad, prioridad (`alta`, `media`, `baja`) y estado de investigación `sin_iniciar`.
2. Cuando el analista marque una celda como crítica, el sistema debe exigir una consulta prevista en español y otra en inglés.
3. Cuando se intente crear una segunda celda con la misma familia y el mismo nivel en un expediente, el sistema debe rechazarla.

### R-11 · Cargo, persona y vínculo separados (C2 · regla 2 · INV-3)

**Historia de usuario:** Como analista, quiero registrar cargos, personas y vínculos por separado, para documentar un puesto aunque no se sepa quién lo ocupa.

#### Criterios de aceptación

1. Cuando se registre un cargo sin titular, el sistema debe guardarlo y mostrarlo en el mapa con la etiqueta «sin titular documentado». **(INV-3)**
2. Cuando se registre una persona sin cargo, el sistema debe guardarla y permitir un vínculo con la organización con `cargo_id` vacío. **(INV-3)**
3. Cuando se registre un vínculo, el sistema debe exigir persona y organización, y aceptar como opcionales el cargo, la fecha de inicio y la fecha de fin. **(INV-3)**
4. Cuando se registre la autoridad de compra de un cargo, el sistema debe guardarla como afirmación propia con fuente y no inferirla del nivel jerárquico.

### R-12 · Corrección sin sobrescritura (C2 · INV-6)

**Historia de usuario:** Como analista, quiero que corregir un dato cree una nueva versión, para conservar la historia de lo que se sabía y cuándo.

#### Criterios de aceptación

1. Cuando el analista corrija una afirmación, el sistema debe crear una nueva fila con `version` incrementada en 1, `reemplaza_a_id` apuntando a la anterior y `es_historico = 0`, y marcar la anterior con `es_historico = 1` y vigencia `historico`. **(INV-6)**
2. Cuando se intente un `UPDATE` sobre `atributo`, `valor`, `fuente_id` o `estado_evidencia` de una afirmación existente, la base de datos debe rechazarlo mediante el disparador `trg_afirmacion_no_sobrescribe`. **(INV-6)**
3. Cuando el analista abra el detalle de una afirmación, el sistema debe mostrar todas sus versiones en orden cronológico.

### R-13 · Directorio con estado y vigencia (C3 · INV-5)

**Historia de usuario:** Como analista, quiero un directorio donde cada dato muestre su estado de evidencia y su vigencia, para decidir en qué confiar.

#### Criterios de aceptación

1. Cuando se muestre una afirmación en el directorio, el sistema debe presentar exactamente uno de los siete estados de evidencia y uno de los tres estados de vigencia, ambos como texto (no solo color). **(INV-5)**
2. Cuando el analista filtre por estado de evidencia, vigencia, familia o nivel, el sistema debe mostrar solo las afirmaciones no históricas que cumplan el filtro.
3. Cuando el analista active «ver histórico», el sistema debe incluir las versiones con `es_historico = 1`, rotuladas como históricas.

### R-14 · Mapa de cargos familia × nivel (C3)

**Historia de usuario:** Como analista, quiero ver los cargos documentados en una cuadrícula familia × nivel, para identificar rápidamente a qué cargo o canal acudir.

#### Criterios de aceptación

1. Cuando se abra el mapa, el sistema debe mostrar una cuadrícula con las tres familias y los tres niveles de la matriz del expediente, con los cargos de cada celda y su estado de evidencia.
2. Cuando una celda no tenga cargos registrados, el sistema debe mostrar «sin resultados registrados» y no «no existe».
3. Cuando el analista seleccione un cargo en el mapa, el sistema debe abrir su detalle con afirmaciones, fuentes y vínculos.

### R-15 · Extractor de afirmaciones en JSON (C4 · INV-1 · INV-7)

**Historia de usuario:** Como analista, quiero pegar el texto de una fuente registrada y obtener afirmaciones estructuradas, para no transcribir a mano cada dato.

#### Criterios de aceptación

1. Cuando el analista ejecute el extractor sobre una fuente registrada, el sistema debe enviar a Gemini el texto y el `fuente_id`, y recibir una respuesta JSON que cumpla el esquema `extractor_salida_v1`. **(INV-1)**
2. Cuando la respuesta no cumpla el esquema, el sistema debe descartarla, registrar el error en `extraccion` y no crear ninguna afirmación.
3. Cuando una afirmación propuesta tenga un `texto_literal` que no aparezca en el texto de la fuente, el sistema debe rechazarla con el motivo `LITERAL_NO_ENCONTRADO` y registrarla en `candidato_afirmacion`. **(INV-1, INV-7)**
4. Cuando el extractor se ejecute sin una fuente registrada, el sistema debe impedir la ejecución con el error `AFIRMACION_SIN_FUENTE`. **(INV-1)**

### R-16 · Revisión humana de lo extraído (C4 · INV-5)

**Historia de usuario:** Como analista, quiero revisar y aceptar o rechazar cada afirmación propuesta, para que nada entre a la base sin mi decisión.

#### Criterios de aceptación

1. Cuando el extractor devuelva propuestas, el sistema debe guardarlas como candidatos y no como afirmaciones hasta que el analista las acepte.
2. Cuando el analista acepte un candidato, el sistema debe crear la afirmación con el estado de evidencia elegido por el analista (el estado sugerido por el extractor es solo una propuesta) y una vigencia de los tres estados. **(INV-5)**
3. Cuando el analista rechace un candidato, el sistema debe exigir un motivo y conservarlo junto con la decisión.

### R-17 · Vacíos de la matriz (C5)

**Historia de usuario:** Como analista, quiero que el auditor me diga qué celdas de la matriz no tienen evidencia suficiente y qué hacer, para corregir mi investigación.

#### Criterios de aceptación

1. Cuando se ejecute el auditor, el sistema debe comparar cada celda aplicable con las afirmaciones no históricas registradas y producir una lista de vacíos con celda, motivo y tarea correctiva propuesta.
2. Cuando una celda tenga solo afirmaciones `sugerido_preverix` o `pendiente_conflicto`, el sistema debe registrarla como vacío con el motivo `solo_evidencia_debil`.
3. Cuando una celda crítica no tenga consultas en ambos idiomas, el sistema debe registrarla como vacío con el motivo `consulta_bilingue_faltante`.
4. Cuando la ejecución del auditor falle por falta de acceso a la API o porque se agotó el presupuesto (20 llamadas a Gemini por expediente y sesión, configurable en `.env` como `PRESUPUESTO_LLAMADAS`), el sistema debe publicar el resultado parcial obtenido y declarar la causa.

### R-18 · Plan R01 con pertinencia y confianza separadas (C6)

**Historia de usuario:** Como analista, quiero que el agente proponga los pasos del plan R01 indicando a qué cargo acudir y por qué canal, con pertinencia y confianza por separado, para priorizar sin confundir importancia comercial con calidad de la evidencia.

#### Criterios de aceptación

1. Cuando el analista solicite el plan R01, el agente debe consultar el expediente y el directorio solo a través del servidor MCP y devolver un JSON que cumpla el esquema `plan_r01_v1`.
2. Cuando el agente proponga un paso, el sistema debe exigir los campos paso, cargo, canal, `pertinencia` (alta/media/baja), `confianza` (alta/media/baja) y `fuente_ids` como campos distintos; un paso sin `fuente_ids` se guarda con estado de evidencia `sugerido_preverix`.
3. Cuando el plan se guarde, el sistema debe crear una acción por paso con estado `pendiente`.

### R-19 · El agente no inventa ni supone (C6 · regla 1 · regla 5 · INV-7)

**Historia de usuario:** Como analista, quiero que el agente no invente solicitudes de cotización ni suponga autoridad de compra, para que el plan sea honesto.

#### Criterios de aceptación

1. Cuando no exista una afirmación que documente una RFQ, el agente no debe declarar ni sugerir que existe una RFQ, y el sistema debe rechazar cualquier paso cuyo texto la afirme sin `fuente_ids`.
2. Cuando el agente atribuya autoridad de compra a un cargo, el sistema debe exigir una afirmación con atributo `autoridad_compra` y fuente; si no existe, el paso se rechaza con el motivo `AUTORIDAD_SUPUESTA`.
3. Cuando el agente intente una operación de escritura a través del servidor MCP, el servidor debe rechazarla porque no expone herramientas de escritura.

### R-20 · Exportación del reporte (C6 · regla 6)

**Historia de usuario:** Como analista, quiero exportar el reporte del expediente, para compartirlo con mi equipo comercial.

#### Criterios de aceptación

1. Cuando el analista exporte el reporte, el sistema debe generar una página HTML imprimible con la ficha, el mapa, las afirmaciones con estado, vigencia y fuente, los vacíos del auditor y el plan R01.
2. Cuando el reporte incluya afirmaciones `sugerido_preverix`, el sistema debe rotularlas como en el directorio (R-04).
3. Cuando el reporte se genere con la auditoría o el plan incompletos, el sistema debe mostrar al inicio «Resultado parcial» y la causa declarada.
4. Cuando se exporte el reporte, el sistema debe incluir la leyenda de que las personas `DEMO-` son simuladas.

### R-21 · Seguimiento de acciones (C6)

**Historia de usuario:** Como analista, quiero registrar el avance de cada acción del plan, para dar seguimiento hasta la primera cotización.

#### Criterios de aceptación

1. Cuando el analista actualice una acción, el sistema debe aceptar solo los estados `pendiente`, `en_gestion`, `completado`, `bloqueado` y `no_requerido`.
2. Cuando una acción pase a `bloqueado` o `no_requerido`, el sistema debe exigir un motivo.
3. Cuando una acción tenga fecha prevista vencida y siga `pendiente`, el sistema debe resaltarla en la pantalla del plan.
4. Cuando el analista registre una acción, el sistema debe exigir responsable, fecha prevista y canal; el canal debe ser oficial del cliente (por ejemplo, portal de proveedores) y no un correo o teléfono personal.
