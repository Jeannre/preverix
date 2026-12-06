# Bitácora · Día 3 · Base de evidencias y aplicación núcleo

Autor: Jean Ramos Encalada · Reto PREVERIX · Inteligencia Artificial · UNDC 2026-II

Producto del día: `database/schema.sql`, `database/seed.sql`, la aplicación PHP de cuatro pantallas en `app/` y la prueba de invariantes `tests/invariantes.sql`. Sin IA dentro del producto: la IA solo ayudó a escribir el código.

---

## A. Prompts

**Herramienta usada:** Claude Code (agente de código, modelo Claude Opus 5.5), la misma vía de contingencia declarada el Día 2 en lugar del agente de VS Code o Antigravity.

| # | Prompt literal | Qué produjo |
|---|---|---|
| 1 | «reto numero 3» (con el Documento 3 adjunto) | El agente leyó el Documento 3, `design.md`, `tasks.md` y `reglas-preverix.md` del repositorio y generó el esquema, los datos semilla, las cuatro pantallas y esta bitácora. Después ejecutó las pruebas V1 a V5. |
| 2 | Encargo interno del agente a un subagente de lectura web: «Fetch these official pages of the Peruvian mining company Las Bambas and report facts VERBATIM (exact quotes…) with the exact URL each came from… Do not include any person names.» | Las citas literales y los enlaces del bloque E. El agente no inventó ningún dato de la organización: lo que no aparecía en una fuente oficial quedó fuera o con código `DEMO-`. |

**Prompt base del esquema** (Documento 3, §6). Se completó el corchete con la tabla de la sección 3.1. Queda como referencia para regenerar o contrastar el esquema:

```text
Lee .kiro/specs/preverix-pmv/design.md y .kiro/steering/reglas-preverix.md. Genera database/schema.sql para MySQL sobre XAMPP con las nueve entidades del diseño.
Haz cumplir en la base, con restricciones, los invariantes INV-1, INV-2, INV-3, INV-4, INV-5, INV-6 e INV-8, con estos mecanismos: INV-1: en afirmacion, fuente_id NOT NULL y clave foránea. INV-2: en cargo, titulo_original, idioma_titulo y titulo_traduccion (esta admite nulo). INV-3: cargo, persona y vinculo son tablas distintas; vinculo.cargo_id admite nulo; persona no tiene ningún campo de cargo. INV-4: en fuente, fecha_consulta NOT NULL y fecha_dato NULL. INV-5: estado_evidencia y estado_vigencia son ENUM (o CHECK) con exactamente los siete y los tres valores del caso. INV-6: afirmacion tiene version y es_historico; la aplicación nunca actualiza el valor, inserta una versión nueva. INV-8: todo registro simulado lleva un código que empieza por DEMO-; no existen columnas de correo ni de teléfono.
No agregues tablas ni campos que no estén en el diseño. Antes de escribir el archivo, lista cada invariante con la restricción que usarás y espera mi confirmación.
```

**Prompt de revisión** (Documento 3, §6, prompt 4). El agente escribió `tests/invariantes.sql`, que intenta romper cada invariante con SQL directo. En la primera corrida encontró **tres fallas reales**, que se corrigieron (enmienda D3-05 y bloque D):

1. Con el modo no estricto de MariaDB en XAMPP, un estado inválido (`'confirmadisimo'`) o un idioma `'fr'` se guardaban como cadena vacía en lugar de fallar.
2. Una fuente o un cargo simulados con `codigo = NULL` pasaban el `CHECK (… codigo LIKE 'DEMO-%')`, porque `NULL LIKE …` es desconocido y un `CHECK` desconocido se acepta.
3. Se insertaron dos filas inválidas en `afirmacion`. El conteo pasó de 26 a 28.

En la segunda corrida, **las 21 sentencias fallan** y el conteo de afirmaciones queda en 26.

---

## B. Tres explicaciones

### B.1 · `afirmacion.fuente_id` y el disparador de coherencia (INV-1)

```sql
fuente_id  INT UNSIGNED NOT NULL,                                       -- schema.sql
CONSTRAINT fk_af_fuente FOREIGN KEY (fuente_id) REFERENCES fuente(id),

-- dentro de trg_afirmacion_coherencia (BEFORE INSERT)
IF NEW.fuente_id IS NULL OR NOT EXISTS (SELECT 1 FROM fuente WHERE id = NEW.fuente_id) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'INV-1: AFIRMACION_SIN_FUENTE, ...';
END IF;
```

**Qué hace.** La columna de la fuente no admite vacío y debe apuntar a una fila que exista en `fuente`. El disparador corre antes de cada `INSERT` y, si la fuente falta o no existe, detiene la inserción con un mensaje propio.

**Qué invariante hace cumplir.** INV-1: una afirmación sin fuente no se guarda. Hay tres barreras. La primera es el formulario P4 (`validar_afirmacion`), que además deja una línea en `registro_rechazo`. Las otras dos están en la base: `NOT NULL` + FK, y el disparador. Por eso un `INSERT` escrito a mano en phpMyAdmin también falla (prueba V1).

### B.2 · `corregir_afirmacion()` y `trg_afirmacion_no_sobrescribe` (INV-6)

```php
// app/lib/afirmaciones.php
$pdo->beginTransaction();
... SELECT * FROM afirmacion WHERE id = ? FOR UPDATE
$pdo->prepare("UPDATE afirmacion SET es_historico = 1, estado_vigencia = 'historico' WHERE id = ? AND es_historico = 0")->execute([$anteriorId]);
$ins->execute([... , (int)$ant['version'] + 1, $anteriorId]);   // INSERT de la versión nueva con reemplaza_a_id
$pdo->commit();
```

**Qué hace.** Corregir nunca cambia el valor guardado. Dentro de una transacción:

1. Bloquea la versión vigente.
2. La marca como histórica.
3. Inserta una fila nueva con `version + 1` que apunta a la anterior por `reemplaza_a_id`.

Si algo falla, `rollBack()` deja todo como estaba. En la base, el disparador `trg_afirmacion_no_sobrescribe` rechaza cualquier `UPDATE` que toque el valor, la fuente, el estado, la versión o el sujeto. El único `UPDATE` que admite es pasar a histórico. `trg_afirmacion_no_borra` impide el `DELETE`.

**Qué invariante hace cumplir.** INV-6: una corrección crea una versión nueva y la anterior pasa a histórico. Lo muestra la prueba V4. Además, `UPDATE afirmacion SET valor = …` falla aun ejecutado a mano.

### B.3 · `CHECK` de `DEMO-` y fuente simulada (INV-8 y regla 3.3)

```sql
CONSTRAINT chk_persona_demo   CHECK (es_simulada = 0 OR codigo LIKE 'DEMO-%'),
CONSTRAINT chk_fuente_demo    CHECK (es_simulada = 0 OR (codigo IS NOT NULL AND codigo LIKE 'DEMO-%')),
CONSTRAINT chk_fuente_oficial CHECK (es_simulada = 0 OR es_oficial_cliente = 0),
-- trg_afirmacion_coherencia
IF v_sujeto_simulado = 1 AND v_fuente_simulada = 0 THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'INV-8: un dato sobre un registro simulado debe apuntar a una fuente simulada (DEMO-)';
```

**Qué hace.**

- Toda persona, cargo o fuente marcada como simulada debe tener un código que empiece por `DEMO-`. Se agregó `codigo IS NOT NULL` porque, sin él, un código nulo pasaba el `CHECK` (lo encontró la revisión).
- Una fuente simulada no puede marcarse como oficial del cliente.
- El disparador impide atribuir un dato sobre una persona o un cargo simulados a una fuente real.
- Las tablas no tienen columnas de correo ni de teléfono: la consulta a `information_schema` devuelve 0.

**Qué invariante hace cumplir.** INV-8 (registros simulados identificables y sin datos de contacto) y la regla 3.3 del Documento 3: nunca se atribuye un dato inventado a una fuente real. En pantalla, todo `DEMO-` lleva la etiqueta «Simulado» (`etiqueta_simulado()` en `app/lib/ui.php`).

---

## C. Tareas (`tasks.md`)

| Tarea | Estado | Nota |
|---|---|---|
| 1.1 Carpetas, configuración y conexión PDO | Hecha hoy | Con `app/config.php` en lugar de `.env` (enmienda D3-07). |
| 1.2 Sitio en XAMPP con `utf8mb4` | Hecha hoy | |
| 2.1 a 2.9 Tablas, catálogos, restricciones y disparadores | Hechas hoy | En `database/schema.sql`; los catálogos van en `seed.sql`. |
| 2.10 `registro_rechazo` | Hecha hoy | |
| 2.10 `extraccion`, `candidato_afirmacion`, `auditoria`, `vacio` | Pendientes | Días 4 y 5: hoy no hay IA dentro del producto (D3-09). |
| 2.11 Usuarios `preverix_app` y `preverix_mcp` | Pendiente | Día 5, junto con el servidor MCP. |
| 2.12 Prueba de invariantes con SQL directo | Hecha hoy | Como `tests/invariantes.sql`, que también se puede pegar en phpMyAdmin. |
| 3.1 `ValidadorFuente` y alta de fuentes | Pendiente | Hoy las fuentes entran por `seed.sql`; la base ya exige INV-4. |
| 3.2 Validación de afirmaciones | Hecha hoy | `validar_afirmacion()`: INV-1, INV-5, R-05 y regla 3.3. |
| 3.3 Altas de cargo, persona y vínculo | Pendiente | Hoy entran por `seed.sql`. |
| 3.4 Corrección versionada en transacción | Hecha hoy | `corregir_afirmacion()`. |
| 3.5 Expediente y generación de las 9 celdas | Hecha hoy | P1 crea la matriz al crear el expediente. |
| 4.1 P01 Expedientes | Hecha hoy | P1. |
| 4.1 P02 Edición de la matriz | Pendiente | P1 muestra la matriz, pero todavía no la edita. |
| 4.2 P03 Fuentes y P04 Cargos, personas y vínculos | Pendientes | Ver 3.1 y 3.3. |
| 4.3 Etiquetas de estado y estilo de lo sugerido | Hecha hoy | En PHP + CSS (`ui.php`, `estilos.css`), sin JS. |
| 4.4 P05 Directorio y P07 Detalle con versiones | Hechas hoy | Pantallas P2 y P3 del Documento 3. |
| 4.4 P06 Mapa familia × nivel | Pendiente | |
| 9.1 Datos de demostración | Hecha hoy | `database/seed.sql`. |
| 5 a 8 Extractor, MCP, auditor, agente | Pendientes | Días 4 a 6. |
| Ninguna | Descartada | No se descartó ninguna tarea; solo se pospusieron. |

---

## D. Enmiendas al diseño

| Código | Qué decía `design.md` | Qué dice ahora | Por qué |
|---|---|---|---|
| D3-01 | Carpeta `db/` con `schema.sql`, `seed_catalogos.sql` y `seed_demo.sql`. | `database/schema.sql` y `database/seed.sql`. | Estructura exigida por el Documento 3, §2. |
| D3-02 | Solo `persona` tenía `codigo` `DEMO-`. | `cargo` y `fuente` también tienen `codigo` y `es_simulado`/`es_simulada` con `CHECK`. Una fuente simulada no puede ser oficial. | El Documento 3, §3.1, extiende INV-8 a «todo registro simulado». |
| D3-03 | `expediente` sin país; `oferta` y `objetivo` sin `NOT NULL`. | `pais NOT NULL`; cliente, país, oferta y objetivo con `NOT NULL` + `CHECK`. | P1 exige validar esos cuatro campos (Documento 3, §4). |
| D3-04 | Solo existían los disparadores contra sobrescritura y borrado. | Nuevo `trg_afirmacion_coherencia`. `trg_afirmacion_no_sobrescribe` protege más columnas y solo permite pasar a histórico. | La regla 3.3 («nunca se atribuye un dato inventado a una fuente real») y «Confirmado por el cliente» necesitan datos de otra tabla, y un `CHECK` no puede consultarla. |
| D3-05 | Estados e idioma solo como `ENUM`. | `ENUM` + `CHECK (… IN (…))`. `codigo IS NOT NULL` en los `CHECK` de `DEMO-`. | Lo detectó la revisión (bloque A). Sin modo estricto, MariaDB guardaba `''`, y un `NULL` pasaba el `CHECK`. |
| D3-06 | `celda_matriz.prioridad` siempre obligatoria; sin orden de niveles ni hito por acción. | `prioridad` nula solo si `aplica = 0`; `motivo_no_aplica`; `nivel.orden`; `accion.hito`. | La celda usuario técnico × gerencia «no aplica» no tiene prioridad (D0, F). Los seis hitos del plan R01 tienen nombre propio. |
| D3-07 | Credenciales de MySQL en `.env`. | `app/config.php` (en `.gitignore`) copiado de `app/config.example.php`. | Exigido por el Documento 3, §2 y §4. |
| D3-08 | Pantallas P01 a P10 con API JSON en `app/api/`. | Hoy P1, P2, P3 y P4 como formularios PHP en `app/`, con lógica en `app/lib/`. | El Documento 3 pide cuatro pantallas. La API JSON llega cuando la usen el extractor y n8n. |
| D3-09 | Todas las tablas desde el inicio. | Se posponen `extraccion`, `candidato_afirmacion`, `auditoria`, `vacio` y los usuarios MySQL. | No se usan sin IA. Se crean el día que se construye su componente. |

Las enmiendas quedaron registradas en `design.md`: en el diagrama ER (marcas «enmienda D3-nn») y en la nueva sección 7.

---

## E. Fuentes oficiales

Consultadas el **2026-12-06**. Las tres pertenecen al sitio oficial del cliente (`lasbambas.com`). Ninguna muestra una fecha de publicación del dato, solo «© Las Bambas 2023» al pie, así que en la base `fecha_dato` queda nula (INV-4).

| # | Enlace | Fecha de consulta | Dato que se tomó |
|---|---|---|---|
| F1 | https://www.lasbambas.com/seccion-acerca-de-las-bambas | 2026-12-06 | Ubicación de la operación: distritos de Challhuahuacho, Tambobamba y Coyllurqui (provincia de Cotabambas) y Progreso (provincia de Grau), Región Apurímac. «Una de las minas de cobre más importantes del Perú» (país). Dominio oficial. |
| F2 | https://www.lasbambas.com/proveedores | 2026-12-06 | Canal de proveedores: «Registro para Proveedores» (https://www.lasbambas.com/proveedores-registro-de-proveedores). Cargo real «representante de contratación», a quien la página remite a los proveedores. |
| F3 | https://www.lasbambas.com/contactenos | 2026-12-06 | Nombre «Minera Las Bambas», del texto de la política de privacidad. Oficinas Lima (Av. El Derby 055, Edificio Cronos Torre 3 Piso 9, Surco) y Oficinas operativas (Provincia de Cotabambas, Región Apurímac). |

**Fuente real adicional, no oficial del cliente:** https://www.mmg.com/our-business/las-bambas/ (casa matriz MMG), consultada el 2026-12-06. De ella salen el consorcio accionista y el año de inicio de producción comercial (2016). Está registrada como «Reportado por tercero», porque no se verificó que `lasbambas.com` enlace a ella (D0, pregunta 5).

**Pendiente de verificar por el equipo:** ninguna página oficial muestra la razón social completa con su forma societaria ni el RUC. La base guarda «Minera Las Bambas», tal como aparece en F3, sin agregar «S.A.» por suposición. Si se confirma con una fuente oficial (por ejemplo, la consulta RUC de SUNAT), se registra como afirmación nueva con esa fuente.

**Datos simulados:** todos los cargos salvo «representante de contratación», las 8 personas y 4 fuentes llevan código `DEMO-` y la etiqueta «Simulado». Ninguna persona real entra a la base.
