-- =====================================================================
-- PREVERIX · Datos semilla · seed.sql
-- Reto PREVERIX · Día 3 · Jean Ramos Encalada
--
-- Regla de datos (Documento 3, §3.3):
--  * REAL: solo la organización y sus fuentes oficiales (consultadas el 2026-12-06).
--  * SIMULADO: todo cargo, persona o fuente que no proviene de una fuente oficial
--    real lleva código DEMO- y la aplicación lo muestra como «Simulado».
--  * Ninguna persona real entra a la base. Los datos sobre registros simulados
--    apuntan a fuentes simuladas (lo exige el disparador trg_afirmacion_coherencia).
-- Ejecutar después de schema.sql.
-- =====================================================================
USE preverix;
SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- Catálogos (D0, sección F)
-- ---------------------------------------------------------------------
INSERT INTO familia_funcional (codigo, nombre_es, nombre_en) VALUES
 ('compras_bienes',  'Compras de bienes',                       'Goods procurement'),
 ('contratos',       'Contratos',                               'Contracts'),
 ('usuario_tecnico', 'Usuario técnico (mantenimiento o planta)', 'Technical user (maintenance or plant)');

INSERT INTO nivel (codigo, orden, nombre_es, nombre_en) VALUES
 ('gerencia',    1, 'Gerencia (gerente)',                     'Management (manager)'),
 ('jefatura',    2, 'Jefatura o superintendencia',            'Head / superintendent'),
 ('profesional', 3, 'Profesional (comprador, analista, especialista)', 'Professional (buyer, analyst, specialist)');

-- ---------------------------------------------------------------------
-- Organización REAL (datos tomados de las fuentes oficiales F1–F3)
-- ---------------------------------------------------------------------
INSERT INTO organizacion (id, razon_social, nombre_comercial, dominio_oficial) VALUES
 (1, 'Minera Las Bambas', 'Las Bambas', 'lasbambas.com');

INSERT INTO organizacion_alias (organizacion_id, alias, idioma) VALUES
 (1, 'Minera Las Bambas', 'es'),
 (1, 'Las Bambas',        'es'),
 (1, 'Las Bambas',        'en'),
 (1, 'Las Bambas copper mine', 'en');

INSERT INTO sede (id, organizacion_id, nombre, tipo) VALUES
 (1, 1, 'Oficinas Lima (Surco)', 'corporativo'),
 (2, 1, 'Oficinas operativas · Provincia de Cotabambas, Región Apurímac', 'operacion');

-- ---------------------------------------------------------------------
-- Fuentes: 4 reales (3 oficiales del cliente + 1 de la casa matriz) y 4 simuladas
-- ---------------------------------------------------------------------
INSERT INTO fuente (id, codigo, es_simulada, tipo, categoria_fuente, url, titulo_documento, autor, seccion, origen_editorial,
                    es_oficial_cliente, fecha_consulta, fecha_dato, contenido_texto) VALUES
 (1, NULL, 0, 'enlace', 'oficial_cliente', 'https://www.lasbambas.com/seccion-acerca-de-las-bambas',
  'Acerca de Las Bambas', 'Las Bambas', 'Acerca de Las Bambas', 'lasbambas.com (sitio oficial)',
  1, '2026-12-06', NULL,
  'Las Bambas es una de las minas de cobre más importantes del Perú. Ubicada entre los distritos de Challhuahuacho, Tambobamba y Coyllurqui (provincia de Cotabambas), y el distrito de Progreso (provincia de Grau), en la Región Apurímac.'),
 (2, NULL, 0, 'enlace', 'oficial_cliente', 'https://www.lasbambas.com/proveedores',
  'Proveedores - Las Bambas', 'Las Bambas', 'Proveedores', 'lasbambas.com (sitio oficial)',
  1, '2026-12-06', NULL,
  'Registro para Proveedores. Para más información, comunicarse con su representante de contratación.'),
 (3, NULL, 0, 'enlace', 'oficial_cliente', 'https://www.lasbambas.com/contactenos',
  'Contáctenos - Las Bambas', 'Las Bambas', 'Oficinas Lima / Oficinas operativas', 'lasbambas.com (sitio oficial)',
  1, '2026-12-06', NULL,
  'OFICINAS LIMA: Avenida El Derby 055, Edificio Cronos Torre 3 Piso 9, Surco. OFICINAS OPERATIVAS: Provincia de Cotabambas, Región Apurímac, Perú. Acepto las Políticas de Privacidad de Minera Las Bambas.'),
 (4, NULL, 0, 'enlace', 'tercero', 'https://www.mmg.com/our-business/las-bambas/',
  'Las Bambas - MMG', 'MMG Limited', 'Our business / Las Bambas', 'mmg.com (casa matriz)',
  0, '2026-12-06', '2026-08-11',
  'Minera Las Bambas belongs to a consortium led by MMG Limited (MMG) (62.5%) together with Guoxin International Investment Co. Ltd (22.5%) and CITIC Metal Co. Ltd (15%), with MMG as the operator. Commercial production began in 2016.'),
 -- Simuladas (DEMO-): nunca son oficiales del cliente
 (5, 'DEMO-F01', 1, 'atestacion_usuario', 'usuario', NULL,
  'DEMO · Nota de reunión interna del proveedor (simulada)', 'DEMO · Analista comercial', 'Acta 1', 'DEMO · equipo comercial del proveedor',
  0, '2026-12-06', '2026-12-01', NULL),
 (6, 'DEMO-F02', 1, 'documento', 'tercero', NULL,
  'DEMO · Organigrama de Supply Chain (simulado)', 'DEMO · Revista sectorial ficticia', 'p. 4', 'DEMO · Revista Minera Ficticia',
  0, '2026-12-06', '2024-06-30', NULL),
 (7, 'DEMO-F03', 1, 'documento', 'declaracion_profesional', NULL,
  'DEMO · Perfiles profesionales publicados por sus titulares (simulado)', 'DEMO · Directorio ficticio', 'Perfiles', 'DEMO · Directorio Profesional Ficticio',
  0, '2026-12-06', '2026-10-15', NULL),
 (8, 'DEMO-F04', 1, 'inferencia_preverix', 'preverix', NULL,
  'DEMO · Inferencia de PREVERIX a partir de la matriz (no es evidencia)', 'PREVERIX', 'Matriz F', 'PREVERIX',
  0, '2026-12-06', NULL, NULL);

-- ---------------------------------------------------------------------
-- Cargos: 10 (3 familias × 3 niveles). 1 real (lo nombra la fuente oficial F2), 9 DEMO-.
-- Dos con título original en inglés y su traducción (C02, C03).
-- Sin titular: 1, 6, 7, 10.
-- ---------------------------------------------------------------------
INSERT INTO cargo (id, codigo, es_simulado, organizacion_id, sede_id, familia_codigo, nivel_codigo,
                   titulo_original, idioma_titulo, titulo_traduccion) VALUES
 (1,  NULL,       0, 1, NULL, 'contratos',       'profesional', 'representante de contratación', 'es', NULL),
 (2,  'DEMO-C02', 1, 1, 1,    'compras_bienes',  'gerencia',    'Supply Chain Manager',          'en', 'Gerente de Cadena de Suministro'),
 (3,  'DEMO-C03', 1, 1, NULL, 'contratos',       'jefatura',    'Contracts Superintendent',      'en', 'Superintendente de Contratos'),
 (4,  'DEMO-C04', 1, 1, 1,    'compras_bienes',  'jefatura',    'Jefe de Compras de Bienes',     'es', NULL),
 (5,  'DEMO-C05', 1, 1, NULL, 'compras_bienes',  'profesional', 'Comprador Senior de Materiales','es', NULL),
 (6,  'DEMO-C06', 1, 1, NULL, 'compras_bienes',  'profesional', 'Analista de Abastecimiento',    'es', NULL),
 (7,  'DEMO-C07', 1, 1, 1,    'contratos',       'gerencia',    'Gerente de Contratos',          'es', NULL),
 (8,  'DEMO-C08', 1, 1, 2,    'usuario_tecnico', 'jefatura',    'Superintendente de Mantenimiento de Planta', 'es', NULL),
 (9,  'DEMO-C09', 1, 1, 2,    'usuario_tecnico', 'profesional', 'Ingeniero de Confiabilidad',    'es', NULL),
 (10, 'DEMO-C10', 1, 1, NULL, 'contratos',       'profesional', 'Especialista de Contratos',     'es', NULL);

-- ---------------------------------------------------------------------
-- Personas: 8, todas simuladas (DEMO-), nombres evidentemente ficticios.
-- Sin columnas de correo ni teléfono (INV-8).
-- ---------------------------------------------------------------------
INSERT INTO persona (id, codigo, nombre_mostrado, es_simulada) VALUES
 (1, 'DEMO-001', 'Ana Ficticia Demo',      1),
 (2, 'DEMO-002', 'Bruno Ejemplo Demo',     1),
 (3, 'DEMO-003', 'Carla Simulada Demo',    1),
 (4, 'DEMO-004', 'Diego Inventado Demo',   1),
 (5, 'DEMO-005', 'Elena Prueba Demo',      1),
 (6, 'DEMO-006', 'Fabio Muestra Demo',     1),
 (7, 'DEMO-007', 'Gina Supuesta Demo',     1),
 (8, 'DEMO-008', 'Hugo Hipotético Demo',   1);

-- ---------------------------------------------------------------------
-- Vínculos: 8 (6 con cargo, 2 con cargo NULL = persona sin cargo conocido)
-- ---------------------------------------------------------------------
INSERT INTO vinculo (id, persona_id, organizacion_id, cargo_id, fecha_inicio, fecha_fin) VALUES
 (1, 1, 1, 2,    '2022-03-01', NULL),
 (2, 2, 1, 3,    NULL,         NULL),
 (3, 3, 1, 4,    '2023-01-15', NULL),
 (4, 4, 1, 5,    NULL,         NULL),
 (5, 5, 1, 8,    '2021-07-01', NULL),
 (6, 6, 1, 9,    NULL,         NULL),
 (7, 7, 1, NULL, NULL,         NULL),
 (8, 8, 1, NULL, NULL,         NULL);

-- ---------------------------------------------------------------------
-- Expediente: la ficha del caso (D0, sección B)
-- ---------------------------------------------------------------------
INSERT INTO expediente (id, organizacion_id, pais, sector, oferta, relacion_actual, area_interes, ruta_actual, objetivo,
                        idiomas, profundidad, just_profundidad, modo, just_modo, formato_reporte, just_formato) VALUES
 (1, 1, 'Perú', 'Minería',
  'Productos de FRP / PRFV: rejillas, plataformas y tuberías',
  'Nunca le ha vendido',
  'Logística, compras, abastecimiento, contratos, materiales y almacenes',
  'R00',
  'R00: identificar un cargo o canal pertinente con fuente oficial; R01: recibir la primera RFQ por vía oficial',
  'es,en',
  'estandar',  'Tres familias × tres niveles cubren R00 y R01 en seis días; la ampliada multiplica fuentes sin cambiar la ruta.',
  'desde_cero','El proveedor nunca le ha vendido a Las Bambas: no existe historial que continuar.',
  'html_imprimible', 'Se genera con PHP sin librerías extra y conserva los rótulos de estado de evidencia y vigencia.');

-- ---------------------------------------------------------------------
-- Matriz de investigación: 9 celdas (D0, sección F)
-- ---------------------------------------------------------------------
INSERT INTO celda_matriz (expediente_id, familia_codigo, nivel_codigo, aplica, motivo_no_aplica, prioridad, es_critica, consulta_es, consulta_en) VALUES
 (1, 'compras_bienes',  'gerencia',    1, NULL, 'alta',  1, '"Las Bambas" gerencia abastecimiento logística', '"Las Bambas" supply chain manager'),
 (1, 'compras_bienes',  'jefatura',    1, NULL, 'alta',  0, NULL, NULL),
 (1, 'compras_bienes',  'profesional', 1, NULL, 'alta',  1, '"Las Bambas" comprador bienes proveedores', '"Las Bambas" procurement buyer'),
 (1, 'contratos',       'gerencia',    1, NULL, 'media', 0, NULL, NULL),
 (1, 'contratos',       'jefatura',    1, NULL, 'alta',  1, '"Las Bambas" superintendencia contratos', '"Las Bambas" contracts superintendent'),
 (1, 'contratos',       'profesional', 1, NULL, 'baja',  0, NULL, NULL),
 (1, 'usuario_tecnico', 'gerencia',    0, 'No compra ni especifica en el día a día', NULL, 0, NULL, NULL),
 (1, 'usuario_tecnico', 'jefatura',    1, NULL, 'media', 0, NULL, NULL),
 (1, 'usuario_tecnico', 'profesional', 1, NULL, 'baja',  0, NULL, NULL);

-- ---------------------------------------------------------------------
-- Afirmaciones: 26 registros (25 actuales + 1 versión histórica).
-- Cubren los 7 estados de evidencia y los 3 de vigencia.
-- ---------------------------------------------------------------------
INSERT INTO afirmacion (id, expediente_id, sujeto_tipo, sujeto_id, atributo, valor, texto_literal, fuente_id, estado_evidencia, estado_vigencia) VALUES
 -- Organización: datos reales con fuente oficial real (confirmado_cliente)
 (1,  1, 'organizacion', 1, 'nombre_legal', 'Minera Las Bambas',
      'Acepto las Políticas de Privacidad de Minera Las Bambas', 3, 'confirmado_cliente', 'vigencia_pendiente'),
 (2,  1, 'organizacion', 1, 'ubicacion_operacion', 'Distritos de Challhuahuacho, Tambobamba y Coyllurqui (provincia de Cotabambas) y Progreso (provincia de Grau), Región Apurímac',
      'Ubicada entre los distritos de Challhuahuacho, Tambobamba y Coyllurqui (provincia de Cotabambas), y el distrito de Progreso (provincia de Grau), en la Región Apurímac.', 1, 'confirmado_cliente', 'vigente_con_evidencia'),
 (3,  1, 'organizacion', 1, 'canal_proveedores', 'Registro para Proveedores: https://www.lasbambas.com/proveedores-registro-de-proveedores',
      'Registro para Proveedores', 2, 'confirmado_cliente', 'vigente_con_evidencia'),
 (4,  1, 'organizacion', 1, 'oficina_corporativa', 'Avenida El Derby 055, Edificio Cronos Torre 3 Piso 9, Surco (Lima)',
      'Avenida El Derby 055, Edificio Cronos Torre 3 Piso 9, Surco', 3, 'confirmado_cliente', 'vigente_con_evidencia'),
 (5,  1, 'organizacion', 1, 'sitio_oficial', 'https://www.lasbambas.com',
      NULL, 1, 'confirmado_cliente', 'vigente_con_evidencia'),
 (6,  1, 'organizacion', 1, 'accionistas', 'Consorcio liderado por MMG Limited (62,5 %), con Guoxin International (22,5 %) y CITIC Metal (15 %); MMG es el operador',
      'Minera Las Bambas belongs to a consortium led by MMG Limited (MMG) (62.5%)', 4, 'reportado_tercero', 'vigente_con_evidencia'),
 (7,  1, 'organizacion', 1, 'inicio_produccion_comercial', '2016',
      'Commercial production began in 2016', 4, 'reportado_tercero', 'vigente_con_evidencia'),
 -- Cargo real nombrado por la fuente oficial (sin titular conocido)
 (8,  1, 'cargo', 1, 'existe_cargo', 'representante de contratación',
      'comunicarse con su representante de contratación', 2, 'confirmado_cliente', 'vigencia_pendiente'),
 (9,  1, 'cargo', 1, 'funcion', 'Atiende las consultas de los proveedores',
      'Para más información, comunicarse con su representante de contratación.', 2, 'confirmado_cliente', 'vigencia_pendiente'),
 -- Cargos simulados con fuentes simuladas
 (10, 1, 'cargo', 2, 'existe_cargo', 'Supply Chain Manager', NULL, 6, 'corroborado_independiente', 'vigente_con_evidencia'),
 (11, 1, 'cargo', 3, 'existe_cargo', 'Contracts Superintendent', NULL, 6, 'reportado_tercero', 'vigencia_pendiente'),
 (12, 1, 'cargo', 3, 'funcion', 'Administra contratos de servicios', NULL, 6, 'reportado_tercero', 'vigencia_pendiente'),
 (13, 1, 'cargo', 4, 'existe_cargo', 'Jefe de Compras de Bienes', NULL, 6, 'reportado_tercero', 'vigencia_pendiente'),
 (14, 1, 'cargo', 5, 'funcion', 'Compra materiales de mantenimiento, incluidas rejillas', NULL, 8, 'sugerido_preverix', 'vigencia_pendiente'),
 (15, 1, 'cargo', 6, 'funcion', 'Gestiona el catálogo de proveedores de bienes', NULL, 6, 'pendiente_conflicto', 'vigencia_pendiente'),
 (16, 1, 'cargo', 7, 'existe_cargo', 'Gerente de Contratos', NULL, 6, 'pendiente_conflicto', 'vigencia_pendiente'),
 (17, 1, 'cargo', 8, 'funcion', 'Especifica rejillas y tuberías para la planta concentradora', NULL, 8, 'sugerido_preverix', 'vigencia_pendiente'),
 (18, 1, 'cargo', 9, 'funcion', 'Evalúa materiales resistentes a la corrosión', NULL, 5, 'validado_usuario', 'vigente_con_evidencia'),
 (19, 1, 'cargo', 10, 'existe_cargo', 'Especialista de Contratos', NULL, 8, 'sugerido_preverix', 'vigencia_pendiente'),
 -- Personas simuladas con fuentes simuladas
 (20, 1, 'persona', 1, 'experiencia', '12 años en cadena de suministro minera', NULL, 7, 'declarado_profesional', 'vigente_con_evidencia'),
 (21, 1, 'persona', 2, 'experiencia', '8 años en administración de contratos', NULL, 7, 'declarado_profesional', 'vigencia_pendiente'),
 (22, 1, 'persona', 3, 'idiomas', 'Español e inglés', NULL, 5, 'validado_usuario', 'vigente_con_evidencia'),
 (23, 1, 'persona', 4, 'especialidad', 'Compras de materiales de mantenimiento', NULL, 7, 'declarado_profesional', 'vigente_con_evidencia'),
 (24, 1, 'persona', 7, 'situacion', 'Trabaja en la organización; cargo no identificado', NULL, 6, 'pendiente_conflicto', 'vigencia_pendiente'),
 (25, 1, 'persona', 8, 'posible_area', 'Mantenimiento de planta', NULL, 8, 'sugerido_preverix', 'vigencia_pendiente');

-- Corroboración de la afirmación 10 con una segunda fuente de origen editorial distinto (R-05)
INSERT INTO afirmacion_fuente_adicional (afirmacion_id, fuente_id) VALUES (10, 7);

-- Afirmación con dos versiones (INV-6): la 12 se corrige sin sobrescribir.
-- Paso 1: único UPDATE permitido, marcar la versión anterior como histórica.
UPDATE afirmacion SET es_historico = 1, estado_vigencia = 'historico' WHERE id = 12;
-- Paso 2: insertar la versión 2 que la reemplaza.
INSERT INTO afirmacion (id, expediente_id, sujeto_tipo, sujeto_id, atributo, valor, texto_literal, fuente_id,
                        estado_evidencia, estado_vigencia, version, reemplaza_a_id) VALUES
 (26, 1, 'cargo', 3, 'funcion', 'Administra contratos de servicios y de suministro de bienes', NULL, 6,
  'reportado_tercero', 'vigencia_pendiente', 2, 12);

-- Hito R00 del expediente: canal de proveedores con fuente oficial
UPDATE expediente SET hito_r00_afirmacion_id = 3 WHERE id = 1;

-- ---------------------------------------------------------------------
-- Acciones: los 6 hitos del plan R01, todos «pendiente»
-- ---------------------------------------------------------------------
INSERT INTO accion (expediente_id, paso_orden, hito, descripcion, cargo_id, responsable, fecha_prevista, canal, pertinencia, confianza, fuente_ids, estado) VALUES
 (1, 1, 'registro',     'Registrarse como proveedor de Las Bambas.', NULL,
     'Analista comercial del proveedor', '2026-12-15', 'Registro para Proveedores (lasbambas.com)', 'alta', 'alta', '2', 'pendiente'),
 (1, 2, 'categoria',    'Inscribirse en la categoría de materiales FRP/PRFV (rejillas, plataformas y tuberías).', NULL,
     'Analista comercial del proveedor', '2026-12-22', 'Registro para Proveedores (lasbambas.com)', 'alta', 'media', '2', 'pendiente'),
 (1, 3, 'interlocutor', 'Identificar al representante de contratación que atiende la categoría.', 1,
     'Analista comercial del proveedor', '2027-01-08', 'Representante de contratación (canal indicado en lasbambas.com/proveedores)', 'alta', 'media', '2', 'pendiente'),
 (1, 4, 'presentacion', 'Presentar la ficha técnica de rejillas y tuberías FRP por el canal oficial.', 1,
     'Gerente comercial del proveedor', '2027-01-22', 'Canal oficial de proveedores', 'alta', 'media', '2', 'pendiente'),
 (1, 5, 'evaluacion',   'Atender la evaluación técnica y documentaria del proveedor.', NULL,
     'Jefe técnico del proveedor', '2027-02-12', 'Canal oficial de proveedores', 'media', 'baja', NULL, 'pendiente'),
 (1, 6, 'solicitud_cotizacion', 'Recibir la primera solicitud de cotización (RFQ) por la vía oficial (hito R01).', NULL,
     'Gerente comercial del proveedor', '2027-03-15', 'Canal oficial de proveedores', 'alta', 'baja', NULL, 'pendiente');
