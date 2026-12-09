USE preverix;
SET NAMES utf8mb4;

-- Añade total_vacios y payload a informe_n8n (nulables para no romper filas existentes).
DELIMITER $$

DROP PROCEDURE IF EXISTS migrate_dia6_informe_n8n$$
CREATE PROCEDURE migrate_dia6_informe_n8n()
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME   = 'informe_n8n'
          AND COLUMN_NAME  = 'total_vacios'
    ) THEN
        ALTER TABLE informe_n8n
            ADD COLUMN total_vacios INT NULL DEFAULT NULL
                AFTER resumen;
    END IF;

    IF NOT EXISTS (
        SELECT 1
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME   = 'informe_n8n'
          AND COLUMN_NAME  = 'payload'
    ) THEN
        ALTER TABLE informe_n8n
            ADD COLUMN payload LONGTEXT NULL DEFAULT NULL
                AFTER total_vacios;
    END IF;
END$$

DELIMITER ;

CALL migrate_dia6_informe_n8n();
DROP PROCEDURE IF EXISTS migrate_dia6_informe_n8n;
