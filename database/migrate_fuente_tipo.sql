USE preverix;

ALTER TABLE fuente
    DROP CONSTRAINT chk_fuente_tipo_simulada;

ALTER TABLE fuente
    ADD CONSTRAINT chk_fuente_tipo_simulada
    CHECK (
        tipo_fuente IS NULL
        OR tipo_fuente <> 'simulada'
        OR es_simulada = 1
    );

DELIMITER $$

DROP TRIGGER IF EXISTS fuente_demo_before_insert$$
CREATE TRIGGER fuente_demo_before_insert
BEFORE INSERT ON fuente
FOR EACH ROW
BEGIN
    IF NEW.es_simulada NOT IN (0, 1)
       OR (NEW.es_simulada = 1 AND (NEW.codigo IS NULL OR BINARY LEFT(NEW.codigo, 5) <> BINARY 'DEMO-'))
       OR (NEW.es_simulada = 0 AND NEW.codigo IS NOT NULL)
       OR (NEW.tipo_fuente = 'simulada' AND NEW.es_simulada <> 1) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'El código de FUENTE debe coincidir con es_simulada; el tipo de fuente es independiente.';
    END IF;
END$$

DROP TRIGGER IF EXISTS fuente_demo_before_update$$
CREATE TRIGGER fuente_demo_before_update
BEFORE UPDATE ON fuente
FOR EACH ROW
BEGIN
    IF NEW.es_simulada NOT IN (0, 1)
       OR (NEW.es_simulada = 1 AND (NEW.codigo IS NULL OR BINARY LEFT(NEW.codigo, 5) <> BINARY 'DEMO-'))
       OR (NEW.es_simulada = 0 AND NEW.codigo IS NOT NULL)
       OR (NEW.tipo_fuente = 'simulada' AND NEW.es_simulada <> 1) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'El código de FUENTE debe coincidir con es_simulada; el tipo de fuente es independiente.';
    END IF;
END$$

DELIMITER ;
