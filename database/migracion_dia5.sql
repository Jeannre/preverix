-- =====================================================================
-- PREVERIX · Migración del Día 5 · migracion_dia5.sql
-- Reto PREVERIX · Día 5 · Agentes y orquestación · Jean Ramos Encalada
--
-- Aplica a una base YA creada (Día 3 + migracion_dia4.sql) las enmiendas
-- D5-01 a D5-04 (design.md §9). No borra datos.
-- Una instalación nueva NO necesita este archivo: schema.sql ya las incluye.
--
--   cmd /c "C:\xampp\mysql\bin\mysql.exe -uroot -P3303 preverix < database\migracion_dia5.sql"
-- =====================================================================
USE preverix;
SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- D5-01 · Propuestas de plan R01 del agente estratega.
--   El agente NO escribe: la aplicación guarda la propuesta (ya validada en
--   código) y, solo cuando la persona pulsa «Aceptar plan», crea las acciones.
-- ---------------------------------------------------------------------
CREATE TABLE plan_r01 (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  expediente_id    INT UNSIGNED NOT NULL,
  estado           ENUM('propuesto','aceptado','descartado') NOT NULL DEFAULT 'propuesto',
  plan_json        MEDIUMTEXT   NOT NULL,                 -- JSON validado (Documento 5, §4.4)
  prompt_version   VARCHAR(40)  NOT NULL,
  proveedor        VARCHAR(20)  NOT NULL,
  modelo           VARCHAR(80)  NOT NULL,
  creado_en        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  aceptado_en      DATETIME NULL,
  CONSTRAINT chk_plan_aceptado CHECK (estado <> 'aceptado' OR aceptado_en IS NOT NULL),
  CONSTRAINT fk_plan_exp FOREIGN KEY (expediente_id) REFERENCES expediente(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- D5-02 · Acción: guarda las citas y separa pertinencia de confianza.
--   confianza_evidencia = estado de evidencia de la afirmación citada (no lo
--   inventa el agente); «confianza» (alta/media/baja) se DERIVA en código de él.
--   plan_id NULL = acciones del seed del Día 3.
-- ---------------------------------------------------------------------
ALTER TABLE accion
  ADD COLUMN plan_id               INT UNSIGNED NULL AFTER expediente_id,
  ADD COLUMN confianza_evidencia   ENUM('confirmado_cliente','declarado_profesional','corroborado_independiente',
                                        'reportado_tercero','sugerido_preverix','pendiente_conflicto',
                                        'validado_usuario') NULL AFTER confianza,
  ADD COLUMN afirmaciones_citadas  VARCHAR(250) NULL AFTER fuente_ids,
  ADD COLUMN es_verificacion       TINYINT(1) NOT NULL DEFAULT 0 AFTER afirmaciones_citadas,
  ADD COLUMN es_simulado           TINYINT(1) NOT NULL DEFAULT 0 AFTER es_verificacion,
  DROP INDEX uq_accion_paso,
  ADD UNIQUE KEY uq_accion_paso (expediente_id, plan_id, paso_orden),
  ADD CONSTRAINT fk_accion_plan FOREIGN KEY (plan_id) REFERENCES plan_r01(id),
  -- una acción que viene de un plan siempre trae citas y el estado de evidencia
  ADD CONSTRAINT chk_accion_citas CHECK (plan_id IS NULL OR (afirmaciones_citadas IS NOT NULL AND confianza_evidencia IS NOT NULL)),
  -- evidencia sugerida o pendiente => el paso es una verificación, no un contacto
  ADD CONSTRAINT chk_accion_verif CHECK (confianza_evidencia IS NULL
                                         OR confianza_evidencia NOT IN ('sugerido_preverix','pendiente_conflicto')
                                         OR es_verificacion = 1);

-- ---------------------------------------------------------------------
-- D5-03 · Informes del flujo de n8n (Documento 5, §5).
--   El resumen se guarda como DATO (nunca como instrucción) y no supera 1000 caracteres.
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
-- D5-04 · registro_rechazo admite el origen «n8n» (informes rechazados)
-- ---------------------------------------------------------------------
ALTER TABLE registro_rechazo
  MODIFY origen ENUM('manual','extractor','agente','n8n') NOT NULL;
