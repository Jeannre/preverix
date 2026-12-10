-- PREVERIX Â· base DEMO para el despliegue (generado por database/generar_despliegue.ps1).
-- Importar en phpMyAdmin con la base del hosting seleccionada. No contiene credenciales.

-- ===== schema.sql =====
-- =====================================================================
-- PREVERIX · Base de evidencias · schema.sql
-- Reto PREVERIX · Día 3 (con las enmiendas D4-01 a D4-04 del Día 4 y D5-01 a D5-04 del Día 5) · Jean Ramos Encalada
-- MariaDB 10.4 (XAMPP) y MySQL 8.x. Codificación utf8mb4.
--
-- Cada invariante se hace cumplir AQUÍ, en la base; la aplicación lo valida
-- además, no en su lugar (ADR-001). Busque «INV-» para ver dónde.
-- =====================================================================


SET sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';

-- ---------------------------------------------------------------------
-- Catálogos de la matriz (D0, sección F)
-- ---------------------------------------------------------------------
CREATE TABLE familia_funcional (
  codigo     VARCHAR(30)  NOT NULL PRIMARY KEY,
  nombre_es  VARCHAR(120) NOT NULL,
  nombre_en  VARCHAR(120) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE nivel (
  codigo     VARCHAR(30)  NOT NULL PRIMARY KEY,
  orden      TINYINT UNSIGNED NOT NULL,
  nombre_es  VARCHAR(120) NOT NULL,
  nombre_en  VARCHAR(120) NOT NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 1. Organización (real) y sus alias en español e inglés
-- ---------------------------------------------------------------------
CREATE TABLE organizacion (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  razon_social      VARCHAR(200) NOT NULL,
  nombre_comercial  VARCHAR(200) NULL,
  dominio_oficial   VARCHAR(120) NOT NULL,
  CONSTRAINT chk_org_razon CHECK (CHAR_LENGTH(razon_social) > 0)
) ENGINE=InnoDB;

CREATE TABLE organizacion_alias (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  organizacion_id  INT UNSIGNED NOT NULL,
  alias            VARCHAR(200) NOT NULL,
  idioma           ENUM('es','en') NOT NULL,
  UNIQUE KEY uq_alias (organizacion_id, alias, idioma),
  CONSTRAINT chk_alias_idioma CHECK (idioma IN ('es','en')),
  CONSTRAINT fk_alias_org FOREIGN KEY (organizacion_id) REFERENCES organizacion(id)
) ENGINE=InnoDB;

CREATE TABLE sede (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  organizacion_id  INT UNSIGNED NOT NULL,
  nombre           VARCHAR(200) NOT NULL,
  tipo             ENUM('corporativo','operacion') NOT NULL,
  CONSTRAINT fk_sede_org FOREIGN KEY (organizacion_id) REFERENCES organizacion(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 2. Fuente
--   INV-4: fecha_consulta NOT NULL; fecha_dato admite NULL.
--   INV-8: toda fuente simulada lleva código DEMO-; una fuente simulada
--          nunca puede marcarse como oficial del cliente.
-- ---------------------------------------------------------------------
CREATE TABLE fuente (
  id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  codigo              VARCHAR(20)  NULL,
  es_simulada         TINYINT(1)   NOT NULL DEFAULT 0,
  tipo                ENUM('enlace','documento','atestacion_usuario','inferencia_preverix') NOT NULL,
  -- D4-01: tipo de fuente que usa el verificador para fijar el estado (VR-4)
  categoria_fuente    ENUM('oficial_cliente','declaracion_profesional','tercero','usuario','preverix') NOT NULL,
  url                 VARCHAR(500) NULL,
  titulo_documento    VARCHAR(250) NOT NULL,
  autor               VARCHAR(200) NULL,
  seccion             VARCHAR(200) NULL,
  origen_editorial    VARCHAR(200) NOT NULL,
  es_oficial_cliente  TINYINT(1)   NOT NULL DEFAULT 0,
  fecha_consulta      DATE         NOT NULL,                 -- INV-4
  fecha_dato          DATE         NULL,                     -- INV-4
  contenido_texto     MEDIUMTEXT   NULL,                     -- dato no confiable (INV-7, Día 4)
  UNIQUE KEY uq_fuente_codigo (codigo),
  CONSTRAINT chk_fuente_fechas  CHECK (fecha_dato IS NULL OR fecha_dato <= fecha_consulta),       -- INV-4
  CONSTRAINT chk_fuente_demo    CHECK (es_simulada = 0 OR (codigo IS NOT NULL AND codigo LIKE 'DEMO-%')), -- INV-8
  CONSTRAINT chk_fuente_real    CHECK (es_simulada = 1 OR codigo IS NULL OR codigo NOT LIKE 'DEMO-%'), -- INV-8
  CONSTRAINT chk_fuente_categoria   CHECK (categoria_fuente IN ('oficial_cliente','declaracion_profesional','tercero','usuario','preverix')),
  CONSTRAINT chk_fuente_oficial_cat CHECK (es_oficial_cliente = IF(categoria_fuente = 'oficial_cliente', 1, 0)), -- D4-01 (reemplaza chk_fuente_oficial)
  CONSTRAINT chk_fuente_enlace  CHECK (tipo <> 'enlace' OR url IS NOT NULL)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 3. Cargo
--   INV-2: titulo_original NOT NULL, idioma_titulo NOT NULL, titulo_traduccion NULL.
--   INV-3: no hay referencia a persona; el titular sale de VINCULO.
--   INV-8: un cargo simulado lleva código DEMO-.
-- ---------------------------------------------------------------------
CREATE TABLE cargo (
  id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  codigo             VARCHAR(20)  NULL,
  es_simulado        TINYINT(1)   NOT NULL DEFAULT 0,
  organizacion_id    INT UNSIGNED NOT NULL,
  sede_id            INT UNSIGNED NULL,                      -- NULL = «sede pendiente» (D0, pregunta 8)
  familia_codigo     VARCHAR(30)  NULL,                      -- D4-02: NULL = «familia pendiente»
  nivel_codigo       VARCHAR(30)  NULL,                      -- D4-02: NULL = «nivel pendiente»
  titulo_original    VARCHAR(250) NOT NULL,                  -- INV-2: tal como en la fuente
  idioma_titulo      ENUM('es','en') NOT NULL,               -- INV-2
  titulo_traduccion  VARCHAR(250) NULL,                      -- INV-2: admite nulo
  UNIQUE KEY uq_cargo_codigo (codigo),
  CONSTRAINT chk_cargo_titulo CHECK (CHAR_LENGTH(titulo_original) > 0),
  CONSTRAINT chk_cargo_demo   CHECK (es_simulado = 0 OR (codigo IS NOT NULL AND codigo LIKE 'DEMO-%')), -- INV-8
  CONSTRAINT chk_cargo_idioma CHECK (idioma_titulo IN ('es','en')),                                 -- INV-2 (también sin modo estricto)
  CONSTRAINT chk_cargo_real   CHECK (es_simulado = 1 OR codigo IS NULL OR codigo NOT LIKE 'DEMO-%'),
  CONSTRAINT fk_cargo_org     FOREIGN KEY (organizacion_id) REFERENCES organizacion(id),
  CONSTRAINT fk_cargo_sede    FOREIGN KEY (sede_id)         REFERENCES sede(id),
  CONSTRAINT fk_cargo_familia FOREIGN KEY (familia_codigo)  REFERENCES familia_funcional(codigo),
  CONSTRAINT fk_cargo_nivel   FOREIGN KEY (nivel_codigo)    REFERENCES nivel(codigo)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 4. Persona
--   INV-3: NO tiene ningún campo de cargo.
--   INV-8: persona simulada => código DEMO-; NO existen columnas de correo ni teléfono.
--   Persona real => su nombre debe venir de una fuente (fuente_nombre_id).
-- ---------------------------------------------------------------------
CREATE TABLE persona (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  codigo            VARCHAR(20)  NOT NULL,
  nombre_mostrado   VARCHAR(200) NOT NULL,
  es_simulada       TINYINT(1)   NOT NULL DEFAULT 1,
  fuente_nombre_id  INT UNSIGNED NULL,
  UNIQUE KEY uq_persona_codigo (codigo),
  CONSTRAINT chk_persona_demo   CHECK (es_simulada = 0 OR codigo LIKE 'DEMO-%'),                  -- INV-8
  CONSTRAINT chk_persona_real   CHECK (es_simulada = 1 OR (fuente_nombre_id IS NOT NULL AND codigo NOT LIKE 'DEMO-%')),
  CONSTRAINT fk_persona_fuente  FOREIGN KEY (fuente_nombre_id) REFERENCES fuente(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 5. Vínculo
--   INV-3: tabla distinta; cargo_id admite NULL (persona sin cargo conocido).
-- ---------------------------------------------------------------------
CREATE TABLE vinculo (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  persona_id       INT UNSIGNED NOT NULL,
  organizacion_id  INT UNSIGNED NOT NULL,
  cargo_id         INT UNSIGNED NULL,                        -- INV-3
  fecha_inicio     DATE NULL,
  fecha_fin        DATE NULL,
  CONSTRAINT chk_vinculo_fechas CHECK (fecha_fin IS NULL OR fecha_inicio IS NULL OR fecha_fin >= fecha_inicio),
  CONSTRAINT fk_vinculo_persona FOREIGN KEY (persona_id)      REFERENCES persona(id),
  CONSTRAINT fk_vinculo_org     FOREIGN KEY (organizacion_id) REFERENCES organizacion(id),
  CONSTRAINT fk_vinculo_cargo   FOREIGN KEY (cargo_id)        REFERENCES cargo(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 6. Expediente (ficha del caso, D0 sección B)
--   P1 exige cliente, país, oferta y objetivo: aquí NOT NULL + CHECK.
-- ---------------------------------------------------------------------
CREATE TABLE expediente (
  id                      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  organizacion_id         INT UNSIGNED NOT NULL,             -- cliente
  pais                    VARCHAR(80)  NOT NULL,
  sector                  VARCHAR(120) NULL,
  oferta                  VARCHAR(300) NOT NULL,
  relacion_actual         VARCHAR(200) NULL,
  area_interes            VARCHAR(300) NULL,
  ruta_actual             ENUM('R00','R01') NOT NULL DEFAULT 'R00',
  objetivo                VARCHAR(300) NOT NULL,
  idiomas                 VARCHAR(20)  NOT NULL DEFAULT 'es,en',
  profundidad             ENUM('estandar','ampliada') NOT NULL DEFAULT 'estandar',
  just_profundidad        VARCHAR(300) NOT NULL,
  modo                    ENUM('desde_cero','continuidad') NOT NULL DEFAULT 'desde_cero',
  just_modo               VARCHAR(300) NOT NULL,
  formato_reporte         ENUM('html_imprimible') NOT NULL DEFAULT 'html_imprimible',
  just_formato            VARCHAR(300) NOT NULL,
  hito_r00_afirmacion_id  INT UNSIGNED NULL,
  hito_r01_afirmacion_id  INT UNSIGNED NULL,
  creado_en               DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_exp_obligatorios CHECK (CHAR_LENGTH(TRIM(pais)) > 0 AND CHAR_LENGTH(TRIM(oferta)) > 0 AND CHAR_LENGTH(TRIM(objetivo)) > 0),
  CONSTRAINT chk_exp_justific     CHECK (CHAR_LENGTH(just_profundidad) > 0 AND CHAR_LENGTH(just_modo) > 0 AND CHAR_LENGTH(just_formato) > 0),
  CONSTRAINT fk_exp_org FOREIGN KEY (organizacion_id) REFERENCES organizacion(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- D4-03 · Extracción con IA: una fila por ejecución del extractor
-- ---------------------------------------------------------------------
CREATE TABLE extraccion (
  id                        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  expediente_id             INT UNSIGNED NOT NULL,
  fuente_id                 INT UNSIGNED NOT NULL,                -- INV-1: sin fuente no se extrae
  prompt_version            VARCHAR(40)  NOT NULL,
  proveedor                 ENUM('gemini','groq') NOT NULL,
  modelo                    VARCHAR(80)  NOT NULL,
  intentos                  TINYINT UNSIGNED NOT NULL,
  resultado                 ENUM('procesada','esquema_invalido','error_api') NOT NULL,
  propuestas                SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  aceptadas                 SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  descartadas               SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  instrucciones_detectadas  TEXT NULL,                            -- JSON: [{fragmento, detectada_por}]
  respuesta_modelo          MEDIUMTEXT NULL,                      -- JSON crudo, para auditoría
  error                     VARCHAR(500) NULL,
  creado_en                 DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_ext_exp    FOREIGN KEY (expediente_id) REFERENCES expediente(id),
  CONSTRAINT fk_ext_fuente FOREIGN KEY (fuente_id)     REFERENCES fuente(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 7. Afirmación
--   INV-1: fuente_id NOT NULL + clave foránea.
--   INV-5: estado_evidencia ENUM(7) y estado_vigencia ENUM(3), NOT NULL.
--   INV-6: version, es_historico, reemplaza_a_id + disparadores (abajo).
-- ---------------------------------------------------------------------
CREATE TABLE afirmacion (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  expediente_id     INT UNSIGNED NOT NULL,
  sujeto_tipo       ENUM('organizacion','sede','cargo','persona','vinculo') NOT NULL,
  sujeto_id         INT UNSIGNED NOT NULL,
  sujeto_texto      VARCHAR(250) NULL,                                            -- D4-04: sujeto tal como lo nombra la fuente
  atributo          VARCHAR(80)  NOT NULL,
  valor             TEXT         NOT NULL,
  texto_literal     TEXT         NULL,
  idioma            ENUM('es','en') NULL,                                         -- D4-04 / INV-2: idioma del valor original
  traduccion_es     VARCHAR(500) NULL,                                            -- D4-04 / INV-2: traducción en campo aparte
  fuente_id         INT UNSIGNED NOT NULL,                                        -- INV-1
  estado_evidencia  ENUM('confirmado_cliente','declarado_profesional','corroborado_independiente',
                         'reportado_tercero','sugerido_preverix','pendiente_conflicto',
                         'validado_usuario') NOT NULL,                             -- INV-5
  estado_vigencia   ENUM('vigente_con_evidencia','vigencia_pendiente','historico') NOT NULL, -- INV-5
  version           INT UNSIGNED NOT NULL DEFAULT 1,                              -- INV-6
  es_historico      TINYINT(1)   NOT NULL DEFAULT 0,                              -- INV-6
  reemplaza_a_id    INT UNSIGNED NULL,                                            -- INV-6
  origen            ENUM('manual','extractor','agente','usuario') NOT NULL DEFAULT 'manual',
  extraccion_id     INT UNSIGNED NULL,                                            -- D4-04
  clave_idempotencia CHAR(40)    NULL,                                            -- D4-04 / VR-7
  creado_en         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  -- INV-5: el CHECK repite el ENUM para que un valor inválido falle aun si el servidor no está en modo estricto
  CONSTRAINT chk_af_estado    CHECK (estado_evidencia IN ('confirmado_cliente','declarado_profesional','corroborado_independiente',
                                                   'reportado_tercero','sugerido_preverix','pendiente_conflicto','validado_usuario')),
  CONSTRAINT chk_af_vigencia  CHECK (estado_vigencia IN ('vigente_con_evidencia','vigencia_pendiente','historico')),
  CONSTRAINT chk_af_version   CHECK (version >= 1),
  CONSTRAINT chk_af_cadena    CHECK ((version = 1 AND reemplaza_a_id IS NULL) OR (version > 1 AND reemplaza_a_id IS NOT NULL)),
  CONSTRAINT chk_af_historico CHECK (es_historico = 0 OR estado_vigencia = 'historico'),
  CONSTRAINT chk_af_valor     CHECK (CHAR_LENGTH(TRIM(valor)) > 0 AND CHAR_LENGTH(TRIM(atributo)) > 0),
  CONSTRAINT chk_af_idioma    CHECK (idioma IS NULL OR idioma IN ('es','en')),
  UNIQUE KEY uq_af_reemplazo (reemplaza_a_id),           -- una versión solo se reemplaza una vez
  UNIQUE KEY uq_af_idempotencia (clave_idempotencia),    -- VR-7: la misma afirmación de la misma fuente no entra dos veces
  CONSTRAINT fk_af_extraccion FOREIGN KEY (extraccion_id) REFERENCES extraccion(id),
  KEY ix_af_sujeto (sujeto_tipo, sujeto_id),
  CONSTRAINT fk_af_fuente     FOREIGN KEY (fuente_id)      REFERENCES fuente(id),       -- INV-1
  CONSTRAINT fk_af_expediente FOREIGN KEY (expediente_id)  REFERENCES expediente(id),
  CONSTRAINT fk_af_reemplaza  FOREIGN KEY (reemplaza_a_id) REFERENCES afirmacion(id)
) ENGINE=InnoDB;

-- Fuentes que corroboran (R-05: origen editorial distinto)
CREATE TABLE afirmacion_fuente_adicional (
  afirmacion_id  INT UNSIGNED NOT NULL,
  fuente_id      INT UNSIGNED NOT NULL,
  PRIMARY KEY (afirmacion_id, fuente_id),
  CONSTRAINT fk_afa_af     FOREIGN KEY (afirmacion_id) REFERENCES afirmacion(id),
  CONSTRAINT fk_afa_fuente FOREIGN KEY (fuente_id)     REFERENCES fuente(id)
) ENGINE=InnoDB;

-- D4-03 · Cada candidato propuesto por el modelo, con su decisión y su motivo (VR-8)
CREATE TABLE candidato_afirmacion (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  extraccion_id  INT UNSIGNED NOT NULL,
  orden          SMALLINT UNSIGNED NOT NULL,
  decision       ENUM('aceptada','descartada') NOT NULL,
  regla          VARCHAR(10)  NULL,              -- regla que descartó (VR-1 … VR-7, BD) o que fijó el estado (VR-3/VR-4)
  motivo         VARCHAR(500) NOT NULL,
  candidato_json TEXT NOT NULL,                  -- la afirmación tal como la propuso el modelo
  afirmacion_id  INT UNSIGNED NULL,
  registrado_en  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_cand_decision CHECK ((decision = 'aceptada' AND afirmacion_id IS NOT NULL)
                                   OR (decision = 'descartada' AND afirmacion_id IS NULL AND regla IS NOT NULL)),
  CONSTRAINT fk_cand_ext FOREIGN KEY (extraccion_id) REFERENCES extraccion(id),
  CONSTRAINT fk_cand_af  FOREIGN KEY (afirmacion_id) REFERENCES afirmacion(id)
) ENGINE=InnoDB;

ALTER TABLE expediente
  ADD CONSTRAINT fk_exp_hito_r00 FOREIGN KEY (hito_r00_afirmacion_id) REFERENCES afirmacion(id),
  ADD CONSTRAINT fk_exp_hito_r01 FOREIGN KEY (hito_r01_afirmacion_id) REFERENCES afirmacion(id);

-- ---------------------------------------------------------------------
-- 8. Celda de matriz (familia × nivel)
-- ---------------------------------------------------------------------
CREATE TABLE celda_matriz (
  id                    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  expediente_id         INT UNSIGNED NOT NULL,
  familia_codigo        VARCHAR(30) NOT NULL,
  nivel_codigo          VARCHAR(30) NOT NULL,
  aplica                TINYINT(1)  NOT NULL,
  motivo_no_aplica      VARCHAR(250) NULL,
  prioridad             ENUM('alta','media','baja') NULL,
  estado_investigacion  ENUM('sin_iniciar','en_curso','con_evidencia','sin_resultados','bloqueada') NOT NULL DEFAULT 'sin_iniciar',
  es_critica            TINYINT(1)  NOT NULL DEFAULT 0,
  consulta_es           VARCHAR(300) NULL,
  consulta_en           VARCHAR(300) NULL,
  UNIQUE KEY uq_celda (expediente_id, familia_codigo, nivel_codigo),
  CONSTRAINT chk_celda_prioridad CHECK (aplica = 0 OR prioridad IS NOT NULL),
  CONSTRAINT chk_celda_critica   CHECK (es_critica = 0 OR (consulta_es IS NOT NULL AND consulta_en IS NOT NULL)),
  CONSTRAINT fk_celda_exp     FOREIGN KEY (expediente_id)  REFERENCES expediente(id),
  CONSTRAINT fk_celda_familia FOREIGN KEY (familia_codigo) REFERENCES familia_funcional(codigo),
  CONSTRAINT fk_celda_nivel   FOREIGN KEY (nivel_codigo)   REFERENCES nivel(codigo)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 9. Acción (plan R01)
--   D5-01/D5-02: las acciones de un plan aceptado llevan plan_id, las
--   afirmaciones citadas y el estado de evidencia (confianza_evidencia),
--   separado de la pertinencia. plan_id NULL = acciones del seed del Día 3.
-- ---------------------------------------------------------------------
CREATE TABLE plan_r01 (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  expediente_id    INT UNSIGNED NOT NULL,
  estado           ENUM('propuesto','aceptado','descartado') NOT NULL DEFAULT 'propuesto',
  plan_json        MEDIUMTEXT   NOT NULL,
  prompt_version   VARCHAR(40)  NOT NULL,
  proveedor        VARCHAR(20)  NOT NULL,
  modelo           VARCHAR(80)  NOT NULL,
  creado_en        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  aceptado_en      DATETIME NULL,
  CONSTRAINT chk_plan_aceptado CHECK (estado <> 'aceptado' OR aceptado_en IS NOT NULL),
  CONSTRAINT fk_plan_exp FOREIGN KEY (expediente_id) REFERENCES expediente(id)
) ENGINE=InnoDB;

CREATE TABLE accion (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  expediente_id   INT UNSIGNED NOT NULL,
  plan_id         INT UNSIGNED NULL,
  paso_orden      TINYINT UNSIGNED NOT NULL,
  hito            VARCHAR(40)  NOT NULL,
  descripcion     TEXT         NOT NULL,
  cargo_id        INT UNSIGNED NULL,
  responsable     VARCHAR(150) NOT NULL,
  fecha_prevista  DATE         NOT NULL,
  canal           VARCHAR(250) NOT NULL,
  pertinencia     ENUM('alta','media','baja') NOT NULL,
  confianza       ENUM('alta','media','baja') NOT NULL,
  confianza_evidencia ENUM('confirmado_cliente','declarado_profesional','corroborado_independiente',
                           'reportado_tercero','sugerido_preverix','pendiente_conflicto','validado_usuario') NULL,
  fuente_ids      VARCHAR(100) NULL,
  afirmaciones_citadas VARCHAR(250) NULL,
  es_verificacion TINYINT(1) NOT NULL DEFAULT 0,
  es_simulado     TINYINT(1) NOT NULL DEFAULT 0,
  estado          ENUM('pendiente','en_gestion','completado','bloqueado','no_requerido') NOT NULL DEFAULT 'pendiente',
  motivo_estado   VARCHAR(250) NULL,
  UNIQUE KEY uq_accion_paso (expediente_id, plan_id, paso_orden),
  CONSTRAINT chk_accion_citas CHECK (plan_id IS NULL OR (afirmaciones_citadas IS NOT NULL AND confianza_evidencia IS NOT NULL)),
  CONSTRAINT chk_accion_verif CHECK (confianza_evidencia IS NULL
                                     OR confianza_evidencia NOT IN ('sugerido_preverix','pendiente_conflicto')
                                     OR es_verificacion = 1),
  CONSTRAINT fk_accion_exp   FOREIGN KEY (expediente_id) REFERENCES expediente(id),
  CONSTRAINT fk_accion_plan  FOREIGN KEY (plan_id)       REFERENCES plan_r01(id),
  CONSTRAINT fk_accion_cargo FOREIGN KEY (cargo_id)      REFERENCES cargo(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- D5-03 · Informes del flujo de n8n: el resumen es un DATO (≤ 1000 caracteres)
-- ---------------------------------------------------------------------
CREATE TABLE informe_auditoria (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  expediente_id    INT UNSIGNED NOT NULL,
  origen           ENUM('n8n','app') NOT NULL DEFAULT 'n8n',
  total_vacios     SMALLINT UNSIGNED NOT NULL,
  resumen          VARCHAR(1000) NOT NULL,
  creado_en        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_informe_largo CHECK (CHAR_LENGTH(resumen) BETWEEN 1 AND 1000),
  CONSTRAINT fk_informe_exp FOREIGN KEY (expediente_id) REFERENCES expediente(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Registro de rechazos (R-01: «rechazar y registrar el motivo»)
-- ---------------------------------------------------------------------
CREATE TABLE registro_rechazo (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  expediente_id    INT UNSIGNED NULL,
  origen           ENUM('manual','extractor','agente','n8n') NOT NULL,   -- D5-04
  codigo_error     VARCHAR(60) NOT NULL,
  datos_rechazados TEXT NOT NULL,
  registrado_en    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_rechazo_exp FOREIGN KEY (expediente_id) REFERENCES expediente(id)
) ENGINE=InnoDB;

-- =====================================================================
-- Disparadores
-- =====================================================================
DELIMITER $$

-- Coherencia al insertar una afirmación:
--  * el sujeto existe (la referencia es polimórfica, sin FK posible);
--  * regla 3.3 / INV-8: un dato sobre una persona o cargo SIMULADO solo puede
--    apuntar a una fuente SIMULADA (nunca se atribuye lo inventado a una fuente real);
--  * «Confirmado por el cliente» exige una fuente oficial del cliente;
--  * INV-6: una versión nueva siempre nace vigente (es_historico = 0).
CREATE TRIGGER trg_afirmacion_coherencia
BEFORE INSERT ON afirmacion FOR EACH ROW
BEGIN
  DECLARE v_existe INT DEFAULT 0;
  DECLARE v_sujeto_simulado INT DEFAULT 0;
  DECLARE v_fuente_simulada INT DEFAULT 0;
  DECLARE v_fuente_oficial INT DEFAULT 0;

  IF NEW.sujeto_tipo = 'organizacion' THEN
    SELECT COUNT(*) INTO v_existe FROM organizacion WHERE id = NEW.sujeto_id;
  ELSEIF NEW.sujeto_tipo = 'sede' THEN
    SELECT COUNT(*) INTO v_existe FROM sede WHERE id = NEW.sujeto_id;
  ELSEIF NEW.sujeto_tipo = 'cargo' THEN
    SELECT COUNT(*), COALESCE(MAX(es_simulado),0) INTO v_existe, v_sujeto_simulado FROM cargo WHERE id = NEW.sujeto_id;
  ELSEIF NEW.sujeto_tipo = 'persona' THEN
    SELECT COUNT(*), COALESCE(MAX(es_simulada),0) INTO v_existe, v_sujeto_simulado FROM persona WHERE id = NEW.sujeto_id;
  ELSEIF NEW.sujeto_tipo = 'vinculo' THEN
    SELECT COUNT(*), COALESCE(MAX(p.es_simulada),0) INTO v_existe, v_sujeto_simulado
      FROM vinculo v JOIN persona p ON p.id = v.persona_id WHERE v.id = NEW.sujeto_id;
  END IF;

  IF v_existe = 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'SUJETO_INEXISTENTE: el sujeto de la afirmacion no existe';
  END IF;

  -- INV-1 (segunda línea de defensa; la primera es NOT NULL + FK)
  IF NEW.fuente_id IS NULL OR NOT EXISTS (SELECT 1 FROM fuente WHERE id = NEW.fuente_id) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'INV-1: AFIRMACION_SIN_FUENTE, una afirmacion sin fuente no se guarda';
  END IF;

  SELECT es_simulada, es_oficial_cliente INTO v_fuente_simulada, v_fuente_oficial
    FROM fuente WHERE id = NEW.fuente_id;

  IF v_sujeto_simulado = 1 AND v_fuente_simulada = 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'INV-8: un dato sobre un registro simulado debe apuntar a una fuente simulada (DEMO-)';
  END IF;

  IF NEW.estado_evidencia = 'confirmado_cliente' AND v_fuente_oficial = 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'INV-5: Confirmado por el cliente exige una fuente oficial del cliente';
  END IF;

  IF NEW.es_historico = 1 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'INV-6: una afirmacion nueva no puede nacer historica';
  END IF;
END$$

-- INV-6: bloquea la sobrescritura. El único UPDATE permitido es marcar una
-- versión como histórica (es_historico 0 -> 1 y estado_vigencia -> 'historico').
CREATE TRIGGER trg_afirmacion_no_sobrescribe
BEFORE UPDATE ON afirmacion FOR EACH ROW
BEGIN
  IF NOT (OLD.expediente_id <=> NEW.expediente_id)
     OR NOT (OLD.sujeto_tipo <=> NEW.sujeto_tipo)
     OR NOT (OLD.sujeto_id <=> NEW.sujeto_id)
     OR NOT (OLD.sujeto_texto <=> NEW.sujeto_texto)
     OR NOT (OLD.atributo <=> NEW.atributo)
     OR NOT (OLD.valor <=> NEW.valor)
     OR NOT (OLD.texto_literal <=> NEW.texto_literal)
     OR NOT (OLD.idioma <=> NEW.idioma)
     OR NOT (OLD.traduccion_es <=> NEW.traduccion_es)
     OR NOT (OLD.clave_idempotencia <=> NEW.clave_idempotencia)
     OR NOT (OLD.fuente_id <=> NEW.fuente_id)
     OR NOT (OLD.estado_evidencia <=> NEW.estado_evidencia)
     OR NOT (OLD.version <=> NEW.version)
     OR NOT (OLD.reemplaza_a_id <=> NEW.reemplaza_a_id)
     OR (OLD.es_historico = 1 AND NEW.es_historico = 0)
     OR (NOT (OLD.estado_vigencia <=> NEW.estado_vigencia) AND NEW.estado_vigencia <> 'historico') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'INV-6: una correccion crea una nueva version; no se sobrescribe';
  END IF;
END$$

-- INV-6: el historial es permanente.
CREATE TRIGGER trg_afirmacion_no_borra
BEFORE DELETE ON afirmacion FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'INV-6: las afirmaciones no se borran';
END$$

DELIMITER ;

-- =====================================================================
-- Vista de apoyo: solo la versión vigente de cada afirmación
-- =====================================================================
CREATE VIEW v_afirmacion_actual AS
  SELECT a.*, f.titulo_documento, f.url, f.es_oficial_cliente, f.categoria_fuente, f.es_simulada AS fuente_simulada,
         f.codigo AS fuente_codigo, f.fecha_consulta, f.fecha_dato
    FROM afirmacion a JOIN fuente f ON f.id = a.fuente_id
   WHERE a.es_historico = 0;

-- VR-8 · Registro de descartes: cada afirmación rechazada con la regla que la rechazó
CREATE VIEW registro_descartes AS
  SELECT c.id, c.extraccion_id, e.fuente_id, f.codigo AS fuente_codigo, c.orden, c.regla, c.motivo,
         c.candidato_json, c.registrado_en
    FROM candidato_afirmacion c
    JOIN extraccion e ON e.id = c.extraccion_id
    JOIN fuente f     ON f.id = e.fuente_id
   WHERE c.decision = 'descartada';
-- ===== seed.sql =====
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
