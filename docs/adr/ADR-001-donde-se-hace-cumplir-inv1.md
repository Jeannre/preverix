# ADR-001 · Dónde se hace cumplir INV-1 (una afirmación sin fuente no se guarda)

- **Estado:** aceptado
- **Fecha:** 2026-12-05
- **Requisitos relacionados:** R-01, R-15, R-19
- **Invariantes:** INV-1 (y, por el mismo patrón, INV-4, INV-6 e INV-8)

## Contexto

La regla 1 del motor («No inventar») es la que da valor a PREVERIX: un expediente sobre Minera Las Bambas solo sirve si cada dato apunta a una evidencia registrada. Las afirmaciones pueden llegar por tres caminos: el formulario manual (P03/P07), el extractor con Gemini (P08) y el agente estratega a través de n8n (P10). Los dos últimos dependen de un modelo de lenguaje que puede omitir la fuente, inventar un `fuente_id` o recibir un texto con instrucciones incrustadas (INV-7). Además, durante los días 3 a 6 se escribirán scripts de carga (`seed_demo.sql`) y pruebas que insertan directamente en la base.

La pregunta es si la regla se impone en la base de datos, en la aplicación PHP o en ambas.

## Decisión

**En ambas capas, con responsabilidades distintas:**

1. **Base de datos (garantía final):** `afirmacion.fuente_id INT UNSIGNED NOT NULL` con clave foránea a `fuente(id)` (`ON DELETE RESTRICT`). Ninguna fila sin fuente válida puede existir, venga de donde venga la inserción.
2. **Aplicación PHP (mensaje y contexto):** `ValidadorAfirmacion` comprueba antes del `INSERT` que la fuente existe y pertenece al expediente, y devuelve el error de negocio `AFIRMACION_SIN_FUENTE` (HTTP 422) con un mensaje comprensible. El extractor, además, no se ejecuta sin una fuente registrada y `FiltroLiteral` rechaza los literales que no estén en el texto.

## Alternativas descartadas

| Alternativa | Por qué se descarta |
|---|---|
| Solo en la aplicación | Un script de carga, una prueba o un error en un nuevo endpoint podrían insertar afirmaciones sin fuente; el invariante dependería de que nadie se equivoque nunca. |
| Solo en la base de datos | El usuario recibiría un error SQL críptico (`1452 Cannot add or update a child row`) y no se podría validar lo que la base no conoce (por ejemplo, que la fuente pertenezca al mismo expediente o que el literal esté en el texto). |
| Confiar en la instrucción del prompt («incluye siempre la fuente») | Contradice el principio del caso: el prompt razona, el software controla la calidad. Un modelo puede ignorar la instrucción o ser manipulado por el texto fuente (INV-7). |

## Consecuencias

- **Positivas:** el invariante se cumple aunque falle una capa; los errores llegan al analista con un código claro; las pruebas (`tests/invariantes_test.php`) pueden verificar la base sin pasar por la aplicación.
- **Negativas:** la regla está en dos lugares y hay que mantenerlos coherentes; los cambios de esquema exigen revisar el validador. Lo mitigamos con una prueba por capa.
- **Efecto en el diseño:** las inferencias del sistema también necesitan fuente. Por eso `fuente.tipo` incluye `inferencia_preverix` (y `atestacion_usuario` para lo validado por el usuario): una sugerencia del agente se guarda con una fuente de ese tipo y con estado `sugerido_preverix`, nunca sin fuente.
- El mismo patrón «base + aplicación» se aplica a INV-4 (`fecha_consulta NOT NULL` + `ValidadorFuente`), INV-6 (disparador + `ServicioVersionado`) e INV-8 (`CHECK` + `ValidadorPersona`).
