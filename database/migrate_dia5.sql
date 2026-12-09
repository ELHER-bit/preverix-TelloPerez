USE preverix;
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS plan_r01 (
    plan_id INT NOT NULL AUTO_INCREMENT,
    expediente_id INT NOT NULL,
    plan_json LONGTEXT NOT NULL,
    resultado VARCHAR(30) NOT NULL DEFAULT 'completo',
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (plan_id),
    CONSTRAINT fk_plan_r01_expediente
        FOREIGN KEY (expediente_id) REFERENCES expediente (expediente_id),
    CONSTRAINT chk_plan_r01_resultado
        CHECK (resultado IN ('completo', 'parcial')),
    CONSTRAINT chk_plan_r01_json
        CHECK (JSON_VALID(plan_json))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS informe_n8n (
    informe_id INT NOT NULL AUTO_INCREMENT,
    expediente_id INT NULL DEFAULT NULL,
    fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resumen VARCHAR(1000) NOT NULL DEFAULT '',
    PRIMARY KEY (informe_id),
    CONSTRAINT fk_informe_n8n_expediente
        FOREIGN KEY (expediente_id) REFERENCES expediente (expediente_id),
    CONSTRAINT chk_informe_n8n_resumen_len
        CHECK (CHAR_LENGTH(resumen) <= 1000)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DELIMITER $$

DROP PROCEDURE IF EXISTS migrate_dia5_accion$$
CREATE PROCEDURE migrate_dia5_accion()
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'accion'
          AND COLUMN_NAME = 'plan_id'
    ) THEN
        ALTER TABLE accion
            ADD COLUMN plan_id INT NULL DEFAULT NULL AFTER expediente_id;
    END IF;

    IF NOT EXISTS (
        SELECT 1
        FROM information_schema.TABLE_CONSTRAINTS
        WHERE CONSTRAINT_SCHEMA = DATABASE()
          AND TABLE_NAME = 'accion'
          AND CONSTRAINT_NAME = 'fk_accion_plan'
          AND CONSTRAINT_TYPE = 'FOREIGN KEY'
    ) THEN
        ALTER TABLE accion
            ADD CONSTRAINT fk_accion_plan
                FOREIGN KEY (plan_id) REFERENCES plan_r01 (plan_id);
    END IF;
END$$

DELIMITER ;

CALL migrate_dia5_accion();
DROP PROCEDURE IF EXISTS migrate_dia5_accion;
