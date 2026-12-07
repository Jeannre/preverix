-- =====================================================================
-- PREVERIX · Migración del Día 4 · migracion_dia4.sql
-- Reto PREVERIX · Día 4 · Motor de IA · Jean Ramos Encalada
--
-- Aplica a una base YA creada con el schema.sql del Día 3 las enmiendas
-- D4-01 a D4-05 (design.md §8). No borra datos.
-- Una instalación nueva NO necesita este archivo: schema.sql y seed.sql
-- ya incluyen las enmiendas.
--
--   cmd /c "C:\xampp\mysql\bin\mysql.exe -uroot -P3303 preverix < database\migracion_dia4.sql"
-- =====================================================================
USE preverix;
SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- D4-01 · Tipo de fuente (VR-4). El estado de evidencia lo decide el código
-- según esta columna. «es_oficial_cliente» queda amarrado a ella por CHECK.
-- Una fuente simulada (DEMO-) puede ser «oficial del cliente» para las
-- pruebas del Documento 4; sigue rotulada «Simulado».
-- ---------------------------------------------------------------------
ALTER TABLE fuente
  ADD COLUMN categoria_fuente ENUM('oficial_cliente','declaracion_profesional','tercero','usuario','preverix') NULL AFTER tipo;

UPDATE fuente SET categoria_fuente = CASE
    WHEN es_oficial_cliente = 1          THEN 'oficial_cliente'
    WHEN tipo = 'atestacion_usuario'     THEN 'usuario'
    WHEN tipo = 'inferencia_preverix'    THEN 'preverix'
    WHEN codigo = 'DEMO-F03'             THEN 'declaracion_profesional'
    ELSE 'tercero' END;

ALTER TABLE fuente
  MODIFY categoria_fuente ENUM('oficial_cliente','declaracion_profesional','tercero','usuario','preverix') NOT NULL,
  DROP CONSTRAINT chk_fuente_oficial;

ALTER TABLE fuente
  ADD CONSTRAINT chk_fuente_categoria CHECK (categoria_fuente IN ('oficial_cliente','declaracion_profesional','tercero','usuario','preverix')),
  ADD CONSTRAINT chk_fuente_oficial_cat CHECK (es_oficial_cliente = IF(categoria_fuente = 'oficial_cliente', 1, 0));

-- ---------------------------------------------------------------------
-- D4-02 · Familia y nivel del cargo admiten NULL («pendiente»), igual que la
-- sede. El extractor los clasifica en código; si no puede, quedan pendientes
-- en lugar de asignarse por suposición.
-- ---------------------------------------------------------------------
ALTER TABLE cargo
  MODIFY familia_codigo VARCHAR(30) NULL,
  MODIFY nivel_codigo   VARCHAR(30) NULL;

-- ---------------------------------------------------------------------
-- D4-03 · Registro de extracciones y de candidatos (descartes, VR-8)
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
-- D4-04 · Afirmación: campos que vienen del esquema del extractor
--   sujeto_texto: el sujeto tal como lo nombra la fuente (p. ej. un área).
--   idioma / traduccion_es: valor original y traducción en campos separados (INV-2).
--   clave_idempotencia: VR-7, segunda línea de defensa (UNIQUE).
-- ---------------------------------------------------------------------
ALTER TABLE afirmacion
  ADD COLUMN sujeto_texto        VARCHAR(250) NULL AFTER sujeto_id,
  ADD COLUMN idioma              ENUM('es','en') NULL AFTER texto_literal,
  ADD COLUMN traduccion_es       VARCHAR(500) NULL AFTER idioma,
  ADD COLUMN extraccion_id       INT UNSIGNED NULL AFTER origen,
  ADD COLUMN clave_idempotencia  CHAR(40) NULL AFTER extraccion_id,
  ADD UNIQUE KEY uq_af_idempotencia (clave_idempotencia),
  ADD CONSTRAINT chk_af_idioma CHECK (idioma IS NULL OR idioma IN ('es','en')),
  ADD CONSTRAINT fk_af_extraccion FOREIGN KEY (extraccion_id) REFERENCES extraccion(id);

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

-- VR-8: el registro de descartes, con la regla que rechazó cada afirmación
CREATE VIEW registro_descartes AS
  SELECT c.id, c.extraccion_id, e.fuente_id, f.codigo AS fuente_codigo, c.orden, c.regla, c.motivo,
         c.candidato_json, c.registrado_en
    FROM candidato_afirmacion c
    JOIN extraccion e ON e.id = c.extraccion_id
    JOIN fuente f     ON f.id = e.fuente_id
   WHERE c.decision = 'descartada';

-- ---------------------------------------------------------------------
-- INV-6: el disparador protege también los campos nuevos
-- ---------------------------------------------------------------------
DROP TRIGGER IF EXISTS trg_afirmacion_no_sobrescribe;
DELIMITER $$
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
     OR NOT (OLD.fuente_id <=> NEW.fuente_id)
     OR NOT (OLD.estado_evidencia <=> NEW.estado_evidencia)
     OR NOT (OLD.version <=> NEW.version)
     OR NOT (OLD.reemplaza_a_id <=> NEW.reemplaza_a_id)
     OR NOT (OLD.clave_idempotencia <=> NEW.clave_idempotencia)
     OR (OLD.es_historico = 1 AND NEW.es_historico = 0)
     OR (NOT (OLD.estado_vigencia <=> NEW.estado_vigencia) AND NEW.estado_vigencia <> 'historico') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'INV-6: una correccion crea una nueva version; no se sobrescribe';
  END IF;
END$$
DELIMITER ;

-- La vista se recrea para incluir las columnas nuevas
CREATE OR REPLACE VIEW v_afirmacion_actual AS
  SELECT a.*, f.titulo_documento, f.url, f.es_oficial_cliente, f.categoria_fuente, f.es_simulada AS fuente_simulada,
         f.codigo AS fuente_codigo, f.fecha_consulta, f.fecha_dato
    FROM afirmacion a JOIN fuente f ON f.id = a.fuente_id
   WHERE a.es_historico = 0;

-- D4-05 · el usuario de solo lectura del servidor MCP se crea aparte: database/usuario_mcp.sql
