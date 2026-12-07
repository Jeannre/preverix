-- =====================================================================
-- PREVERIX · Intentos de romper cada invariante con SQL directo.
-- Cada sentencia DEBE fallar. Ejecutar con:
--   mysql -uroot --force preverix < tests/invariantes.sql
-- (o pegar cada bloque en la pestaña SQL de phpMyAdmin).
-- Al final, los conteos deben ser iguales a los del inicio.
-- =====================================================================
USE preverix;
SELECT COUNT(*) AS afirmaciones_antes FROM afirmacion;

-- INV-1 · V1: afirmación sin fuente (columna omitida) -> «Field 'fuente_id' doesn't have a default value»
INSERT INTO afirmacion (expediente_id, sujeto_tipo, sujeto_id, atributo, valor, estado_evidencia, estado_vigencia)
VALUES (1, 'cargo', 1, 'canal', 'Prueba V1 sin fuente', 'reportado_tercero', 'vigencia_pendiente');

-- INV-1: fuente_id NULL explícito -> «Column 'fuente_id' cannot be null» / INV-1
INSERT INTO afirmacion (expediente_id, sujeto_tipo, sujeto_id, atributo, valor, fuente_id, estado_evidencia, estado_vigencia)
VALUES (1, 'cargo', 1, 'canal', 'Prueba V1 sin fuente', NULL, 'reportado_tercero', 'vigencia_pendiente');

-- INV-1: fuente inexistente -> INV-1 (disparador) o error de clave foránea
INSERT INTO afirmacion (expediente_id, sujeto_tipo, sujeto_id, atributo, valor, fuente_id, estado_evidencia, estado_vigencia)
VALUES (1, 'cargo', 1, 'canal', 'Prueba', 9999, 'reportado_tercero', 'vigencia_pendiente');

-- INV-2: cargo sin título original o sin idioma -> NOT NULL
INSERT INTO cargo (organizacion_id, familia_codigo, nivel_codigo, titulo_original, idioma_titulo) VALUES (1, 'contratos', 'jefatura', NULL, 'es');
INSERT INTO cargo (organizacion_id, familia_codigo, nivel_codigo, titulo_original, idioma_titulo) VALUES (1, 'contratos', 'jefatura', 'Buyer', NULL);
INSERT INTO cargo (organizacion_id, familia_codigo, nivel_codigo, titulo_original, idioma_titulo) VALUES (1, 'contratos', 'jefatura', 'Buyer', 'fr');

-- INV-3: la tabla persona no tiene campo de cargo -> «Unknown column 'cargo'»
INSERT INTO persona (codigo, nombre_mostrado, es_simulada, cargo) VALUES ('DEMO-099', 'Prueba Demo', 1, 'Gerente');

-- INV-4: fuente sin fecha de consulta -> NOT NULL; fecha del dato posterior a la consulta -> CHECK
INSERT INTO fuente (tipo, categoria_fuente, url, titulo_documento, origen_editorial, fecha_consulta) VALUES ('enlace', 'tercero', 'https://x', 'Prueba', 'x', NULL);
INSERT INTO fuente (tipo, categoria_fuente, url, titulo_documento, origen_editorial, fecha_consulta, fecha_dato) VALUES ('enlace', 'tercero', 'https://x', 'Prueba', 'x', '2026-01-01', '2026-06-01');

-- INV-5: estado fuera de los siete / vigencia fuera de las tres -> ENUM en modo estricto
INSERT INTO afirmacion (expediente_id, sujeto_tipo, sujeto_id, atributo, valor, fuente_id, estado_evidencia, estado_vigencia)
VALUES (1, 'organizacion', 1, 'x', 'y', 1, 'confirmadisimo', 'vigente_con_evidencia');
INSERT INTO afirmacion (expediente_id, sujeto_tipo, sujeto_id, atributo, valor, fuente_id, estado_evidencia, estado_vigencia)
VALUES (1, 'organizacion', 1, 'x', 'y', 1, 'confirmado_cliente', 'eterno');

-- INV-6: sobrescribir el valor con UPDATE -> disparador trg_afirmacion_no_sobrescribe
UPDATE afirmacion SET valor = 'Valor sobrescrito' WHERE id = 9;
-- INV-6: revivir una versión histórica -> disparador
UPDATE afirmacion SET es_historico = 0, estado_vigencia = 'vigente_con_evidencia' WHERE id = 12;
-- INV-6: borrar -> disparador trg_afirmacion_no_borra
DELETE FROM afirmacion WHERE id = 9;

-- INV-8: persona simulada sin DEMO- -> CHECK; columnas de contacto no existen
INSERT INTO persona (codigo, nombre_mostrado, es_simulada) VALUES ('P-001', 'Prueba', 1);
INSERT INTO persona (codigo, nombre_mostrado, es_simulada, correo) VALUES ('DEMO-098', 'Prueba Demo', 1, 'x@y.com');
-- INV-8: cargo y fuente simulados sin DEMO-
INSERT INTO cargo (codigo, es_simulado, organizacion_id, familia_codigo, nivel_codigo, titulo_original, idioma_titulo) VALUES ('C-11', 1, 1, 'contratos', 'jefatura', 'Prueba', 'es');
INSERT INTO fuente (codigo, es_simulada, tipo, categoria_fuente, titulo_documento, origen_editorial, fecha_consulta) VALUES (NULL, 1, 'documento', 'tercero', 'Prueba', 'x', '2026-12-06');
-- D4-01: fuente marcada como oficial con un tipo de fuente que no es «oficial del cliente» -> CHECK chk_fuente_oficial_cat
INSERT INTO fuente (codigo, es_simulada, tipo, categoria_fuente, titulo_documento, origen_editorial, es_oficial_cliente, fecha_consulta) VALUES ('DEMO-F99', 1, 'documento', 'tercero', 'Prueba', 'x', 1, '2026-12-06');
-- Regla 3.3: dato inventado sobre persona simulada atribuido a fuente real -> disparador
INSERT INTO afirmacion (expediente_id, sujeto_tipo, sujeto_id, atributo, valor, fuente_id, estado_evidencia, estado_vigencia)
VALUES (1, 'persona', 1, 'cargo', 'Gerente', 2, 'reportado_tercero', 'vigencia_pendiente');
-- «Confirmado por el cliente» con fuente no oficial -> disparador
INSERT INTO afirmacion (expediente_id, sujeto_tipo, sujeto_id, atributo, valor, fuente_id, estado_evidencia, estado_vigencia)
VALUES (1, 'cargo', 2, 'x', 'y', 6, 'confirmado_cliente', 'vigencia_pendiente');

SELECT COUNT(*) AS afirmaciones_despues FROM afirmacion;
SELECT COUNT(*) AS columnas_de_contacto FROM information_schema.columns
 WHERE table_schema = 'preverix' AND (column_name LIKE '%correo%' OR column_name LIKE '%mail%' OR column_name LIKE '%telefono%' OR column_name LIKE '%phone%');
