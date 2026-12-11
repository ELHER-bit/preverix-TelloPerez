-- ============================================================
-- schema_hosting.sql -- Para importar en hosting compartido
-- NO contiene DROP DATABASE, CREATE DATABASE ni USE.
-- Importar directamente sobre la base ya creada en el panel
-- de control del hosting (cPanel, Plesk, etc.).
-- ============================================================


SET NAMES utf8mb4;
SET SESSION sql_mode = CONCAT_WS(
    ',',
    @@SESSION.sql_mode,
    'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'
);

CREATE TABLE organizacion (
    organizacion_id INT NOT NULL AUTO_INCREMENT,
    razon_social VARCHAR(255) NOT NULL,
    nombre_comercial VARCHAR(255) NOT NULL,
    alias_es VARCHAR(255) NOT NULL,
    alias_en VARCHAR(255) NOT NULL,
    dominio_oficial VARCHAR(255) NULL,
    PRIMARY KEY (organizacion_id),
    UNIQUE KEY uq_organizacion_razon_social (razon_social)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE fuente (
    fuente_id INT NOT NULL AUTO_INCREMENT,
    codigo VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL,
    es_simulada BOOLEAN NOT NULL,
    tipo_fuente ENUM(
        'oficial del cliente',
        'declaraciÃ³n del profesional',
        'tercero',
        'simulada'
    ) NULL DEFAULT NULL,
    enlace VARCHAR(2048) NULL,
    documento VARCHAR(255) NULL,
    autor VARCHAR(255) NULL,
    seccion VARCHAR(255) NULL,
    fecha_consulta DATE NOT NULL,
    fecha_dato DATE NULL,
    PRIMARY KEY (fuente_id),
    UNIQUE KEY uq_fuente_codigo (codigo),
    CONSTRAINT chk_fuente_es_simulada
        CHECK (es_simulada IN (0, 1)),
    CONSTRAINT chk_fuente_codigo_simulada
        CHECK (
            (es_simulada = 1 AND codigo IS NOT NULL AND LEFT(codigo, 5) = 'DEMO-')
            OR (es_simulada = 0 AND codigo IS NULL)
        ),
    CONSTRAINT chk_fuente_tipo_simulada
        CHECK (
            tipo_fuente IS NULL
            OR tipo_fuente <> 'simulada'
            OR es_simulada = 1
        )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE sede (
    sede_id INT NOT NULL AUTO_INCREMENT,
    organizacion_id INT NOT NULL,
    fuente_id INT NULL DEFAULT NULL,
    codigo VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL DEFAULT NULL,
    es_simulada BOOLEAN NULL DEFAULT NULL,
    nombre VARCHAR(255) NOT NULL,
    pais VARCHAR(100) NOT NULL,
    es_operacion BOOLEAN NOT NULL,
    PRIMARY KEY (sede_id),
    UNIQUE KEY uq_sede_codigo (codigo),
    CONSTRAINT fk_sede_organizacion
        FOREIGN KEY (organizacion_id) REFERENCES organizacion (organizacion_id),
    CONSTRAINT fk_sede_fuente
        FOREIGN KEY (fuente_id) REFERENCES fuente (fuente_id),
    CONSTRAINT chk_sede_codigo_simulada
        CHECK (
            es_simulada IS NULL
            OR (es_simulada = 1 AND codigo IS NOT NULL AND LEFT(codigo, 5) = 'DEMO-')
            OR (es_simulada = 0 AND codigo IS NULL)
        )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE cargo (
    cargo_id INT NOT NULL AUTO_INCREMENT,
    organizacion_id INT NOT NULL,
    codigo VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL,
    es_simulada BOOLEAN NOT NULL,
    titulo_original VARCHAR(255) NOT NULL,
    idioma VARCHAR(20) NOT NULL,
    traduccion VARCHAR(255) NULL,
    familia_funcional VARCHAR(100) NULL,
    nivel VARCHAR(100) NULL,
    PRIMARY KEY (cargo_id),
    UNIQUE KEY uq_cargo_codigo (codigo),
    CONSTRAINT chk_cargo_es_simulada
        CHECK (es_simulada IN (0, 1)),
    CONSTRAINT chk_cargo_codigo_simulado
        CHECK (
            (es_simulada = 1 AND codigo IS NOT NULL AND LEFT(codigo, 5) = 'DEMO-')
            OR (es_simulada = 0 AND codigo IS NULL)
        ),
    CONSTRAINT fk_cargo_organizacion
        FOREIGN KEY (organizacion_id) REFERENCES organizacion (organizacion_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE persona (
    persona_id INT NOT NULL AUTO_INCREMENT,
    fuente_id INT NULL,
    identificador VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    nombre_ficticio VARCHAR(255) NULL,
    es_simulada BOOLEAN NOT NULL,
    PRIMARY KEY (persona_id),
    UNIQUE KEY uq_persona_identificador (identificador),
    CONSTRAINT fk_persona_fuente
        FOREIGN KEY (fuente_id) REFERENCES fuente (fuente_id),
    CONSTRAINT chk_persona_es_simulada
        CHECK (es_simulada IN (0, 1)),
    CONSTRAINT chk_persona_identificador_demo
        CHECK (es_simulada = 0 OR LEFT(identificador, 5) = 'DEMO-')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE vinculo (
    vinculo_id INT NOT NULL AUTO_INCREMENT,
    persona_id INT NOT NULL,
    organizacion_id INT NOT NULL,
    cargo_id INT NULL,
    fuente_id INT NULL DEFAULT NULL,
    fecha_inicio DATE NULL,
    fecha_fin DATE NULL,
    estado VARCHAR(20) NOT NULL,
    PRIMARY KEY (vinculo_id),
    CONSTRAINT fk_vinculo_persona
        FOREIGN KEY (persona_id) REFERENCES persona (persona_id),
    CONSTRAINT fk_vinculo_organizacion
        FOREIGN KEY (organizacion_id) REFERENCES organizacion (organizacion_id),
    CONSTRAINT fk_vinculo_cargo
        FOREIGN KEY (cargo_id) REFERENCES cargo (cargo_id),
    CONSTRAINT fk_vinculo_fuente
        FOREIGN KEY (fuente_id) REFERENCES fuente (fuente_id),
    CONSTRAINT chk_vinculo_estado
        CHECK (estado IN ('vigente', 'histÃ³rico'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE expediente (
    expediente_id INT NOT NULL AUTO_INCREMENT,
    organizacion_id INT NOT NULL,
    pais VARCHAR(100) NOT NULL,
    sector VARCHAR(100) NOT NULL,
    oferta VARCHAR(255) NOT NULL,
    ruta_activa VARCHAR(20) NOT NULL,
    hito_exito VARCHAR(255) NOT NULL,
    profundidad VARCHAR(30) NOT NULL,
    modo VARCHAR(30) NOT NULL,
    formato_entrega VARCHAR(255) NOT NULL,
    PRIMARY KEY (expediente_id),
    CONSTRAINT fk_expediente_organizacion
        FOREIGN KEY (organizacion_id) REFERENCES organizacion (organizacion_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE extraccion (
    extraccion_id INT NOT NULL AUTO_INCREMENT,
    fuente_id INT NOT NULL,
    estado_resultado ENUM('completo', 'parcial', 'error') NOT NULL DEFAULT 'parcial',
    modelo VARCHAR(100) NULL DEFAULT NULL,
    creada_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (extraccion_id),
    CONSTRAINT fk_extraccion_fuente
        FOREIGN KEY (fuente_id) REFERENCES fuente (fuente_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE instruccion_detectada (
    instruccion_detectada_id INT NOT NULL AUTO_INCREMENT,
    extraccion_id INT NOT NULL,
    texto_literal TEXT NOT NULL,
    decision VARCHAR(100) NOT NULL DEFAULT 'registrada como dato no confiable',
    creada_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (instruccion_detectada_id),
    CONSTRAINT fk_instruccion_detectada_extraccion
        FOREIGN KEY (extraccion_id) REFERENCES extraccion (extraccion_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE afirmacion (
    afirmacion_id INT NOT NULL AUTO_INCREMENT,
    afirmacion_padre_id INT NULL,
    organizacion_id INT NOT NULL,
    fuente_id INT NOT NULL,
    extraccion_id INT NULL DEFAULT NULL,
    sujeto_tipo ENUM('organizacion', 'cargo', 'persona') NULL DEFAULT NULL,
    sujeto_organizacion_id INT NULL DEFAULT NULL,
    sujeto_cargo_id INT NULL DEFAULT NULL,
    sujeto_persona_id INT NULL DEFAULT NULL,
    sujeto VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    atributo VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    clave_logica CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL,
    valor TEXT NOT NULL,
    texto_literal TEXT NOT NULL,
    idioma ENUM('es', 'en') NULL DEFAULT NULL,
    traduccion_es VARCHAR(255) NULL DEFAULT NULL,
    es_inferencia BOOLEAN NULL DEFAULT NULL,
    es_vacante BOOLEAN NULL DEFAULT NULL,
    estado_evidencia ENUM(
        'Confirmado por el cliente',
        'Declarado por el profesional',
        'Corroborado por fuentes independientes',
        'Reportado por tercero',
        'Sugerido por PREVERIX',
        'Pendiente o en conflicto',
        'Validado por el usuario'
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    estado_vigencia ENUM(
        'vigente con evidencia',
        'vigencia pendiente',
        'histÃ³rico'
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    version INT NOT NULL,
    es_historico BOOLEAN NOT NULL,
    PRIMARY KEY (afirmacion_id),
    UNIQUE KEY uq_afirmacion_logica_version (sujeto_tipo, sujeto, atributo, clave_logica, version),
    CONSTRAINT fk_afirmacion_padre
        FOREIGN KEY (afirmacion_padre_id) REFERENCES afirmacion (afirmacion_id),
    CONSTRAINT fk_afirmacion_organizacion
        FOREIGN KEY (organizacion_id) REFERENCES organizacion (organizacion_id),
    CONSTRAINT fk_afirmacion_fuente
        FOREIGN KEY (fuente_id) REFERENCES fuente (fuente_id),
    CONSTRAINT fk_afirmacion_extraccion
        FOREIGN KEY (extraccion_id) REFERENCES extraccion (extraccion_id),
    CONSTRAINT fk_afirmacion_sujeto_organizacion
        FOREIGN KEY (sujeto_organizacion_id) REFERENCES organizacion (organizacion_id),
    CONSTRAINT fk_afirmacion_sujeto_cargo
        FOREIGN KEY (sujeto_cargo_id) REFERENCES cargo (cargo_id),
    CONSTRAINT fk_afirmacion_sujeto_persona
        FOREIGN KEY (sujeto_persona_id) REFERENCES persona (persona_id),
    CONSTRAINT chk_afirmacion_sujeto_tipado
        CHECK (
            (sujeto_tipo IS NULL
                AND sujeto_organizacion_id IS NULL
                AND sujeto_cargo_id IS NULL
                AND sujeto_persona_id IS NULL)
            OR (sujeto_tipo = 'organizacion'
                AND sujeto_organizacion_id IS NOT NULL
                AND sujeto_cargo_id IS NULL
                AND sujeto_persona_id IS NULL)
            OR (sujeto_tipo = 'cargo'
                AND sujeto_organizacion_id IS NULL
                AND sujeto_cargo_id IS NOT NULL
                AND sujeto_persona_id IS NULL)
            OR (sujeto_tipo = 'persona'
                AND sujeto_organizacion_id IS NULL
                AND sujeto_cargo_id IS NULL
                AND sujeto_persona_id IS NOT NULL)
        ),
    CONSTRAINT chk_afirmacion_version
        CHECK (version >= 1),
    CONSTRAINT chk_afirmacion_historico
        CHECK (es_historico IN (0, 1)),
    CONSTRAINT chk_afirmacion_estado_historico
        CHECK (es_historico = (estado_vigencia = 'histÃ³rico'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE afirmacion_descartada (
    afirmacion_descartada_id INT NOT NULL AUTO_INCREMENT,
    extraccion_id INT NOT NULL,
    fuente_id INT NOT NULL,
    candidato_json LONGTEXT NOT NULL,
    regla_rechazo VARCHAR(100) NOT NULL,
    motivo TEXT NOT NULL,
    creada_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (afirmacion_descartada_id),
    CONSTRAINT fk_afirmacion_descartada_extraccion
        FOREIGN KEY (extraccion_id) REFERENCES extraccion (extraccion_id),
    CONSTRAINT fk_afirmacion_descartada_fuente
        FOREIGN KEY (fuente_id) REFERENCES fuente (fuente_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE celda_matriz (
    celda_id INT NOT NULL AUTO_INCREMENT,
    expediente_id INT NOT NULL,
    familia VARCHAR(100) NOT NULL,
    nivel VARCHAR(100) NOT NULL,
    aplicabilidad VARCHAR(30) NOT NULL,
    prioridad VARCHAR(20) NULL,
    estado_investigacion VARCHAR(30) NOT NULL,
    PRIMARY KEY (celda_id),
    CONSTRAINT fk_celda_matriz_expediente
        FOREIGN KEY (expediente_id) REFERENCES expediente (expediente_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE plan_r01 (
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

CREATE TABLE accion (
    accion_id INT NOT NULL AUTO_INCREMENT,
    expediente_id INT NOT NULL,
    plan_id INT NULL DEFAULT NULL,
    paso VARCHAR(255) NOT NULL,
    responsable VARCHAR(255) NULL,
    fecha DATE NULL,
    canal VARCHAR(255) NULL,
    estado VARCHAR(30) NOT NULL,
    PRIMARY KEY (accion_id),
    CONSTRAINT fk_accion_expediente
        FOREIGN KEY (expediente_id) REFERENCES expediente (expediente_id),
    CONSTRAINT fk_accion_plan
        FOREIGN KEY (plan_id) REFERENCES plan_r01 (plan_id),
    CONSTRAINT chk_accion_estado
        CHECK (estado IN ('pendiente', 'en gestiÃ³n', 'completado', 'bloqueado', 'no requerido'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE informe_n8n (
    informe_id INT NOT NULL AUTO_INCREMENT,
    expediente_id INT NULL DEFAULT NULL,
    fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resumen VARCHAR(1000) NOT NULL DEFAULT '',
    total_vacios INT NULL DEFAULT NULL,
    payload LONGTEXT NULL DEFAULT NULL,
    PRIMARY KEY (informe_id),
    CONSTRAINT fk_informe_n8n_expediente
        FOREIGN KEY (expediente_id) REFERENCES expediente (expediente_id),
    CONSTRAINT chk_informe_n8n_resumen_len
        CHECK (CHAR_LENGTH(resumen) <= 1000)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DELIMITER $$

CREATE TRIGGER fuente_demo_before_insert
BEFORE INSERT ON fuente
FOR EACH ROW
BEGIN
    IF NEW.es_simulada NOT IN (0, 1)
       OR (NEW.es_simulada = 1 AND (NEW.codigo IS NULL OR BINARY LEFT(NEW.codigo, 5) <> BINARY 'DEMO-'))
       OR (NEW.es_simulada = 0 AND NEW.codigo IS NOT NULL)
       OR (NEW.tipo_fuente = 'simulada' AND NEW.es_simulada <> 1) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'El cÃ³digo de FUENTE debe coincidir con es_simulada; el tipo de fuente es independiente.';
    END IF;
END$$

CREATE TRIGGER fuente_demo_before_update
BEFORE UPDATE ON fuente
FOR EACH ROW
BEGIN
    IF NEW.es_simulada NOT IN (0, 1)
       OR (NEW.es_simulada = 1 AND (NEW.codigo IS NULL OR BINARY LEFT(NEW.codigo, 5) <> BINARY 'DEMO-'))
       OR (NEW.es_simulada = 0 AND NEW.codigo IS NOT NULL)
       OR (NEW.tipo_fuente = 'simulada' AND NEW.es_simulada <> 1) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'El cÃ³digo de FUENTE debe coincidir con es_simulada; el tipo de fuente es independiente.';
    END IF;
END$$

CREATE TRIGGER cargo_demo_before_insert
BEFORE INSERT ON cargo
FOR EACH ROW
BEGIN
    IF NEW.es_simulada NOT IN (0, 1)
       OR (NEW.es_simulada = 1 AND (NEW.codigo IS NULL OR BINARY LEFT(NEW.codigo, 5) <> BINARY 'DEMO-'))
       OR (NEW.es_simulada = 0 AND NEW.codigo IS NOT NULL) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'El cÃ³digo de CARGO debe coincidir con es_simulada.';
    END IF;
END$$

CREATE TRIGGER cargo_demo_before_update
BEFORE UPDATE ON cargo
FOR EACH ROW
BEGIN
    IF NEW.es_simulada NOT IN (0, 1)
       OR (NEW.es_simulada = 1 AND (NEW.codigo IS NULL OR BINARY LEFT(NEW.codigo, 5) <> BINARY 'DEMO-'))
       OR (NEW.es_simulada = 0 AND NEW.codigo IS NOT NULL) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'El cÃ³digo de CARGO debe coincidir con es_simulada.';
    END IF;
END$$

CREATE TRIGGER sede_demo_before_insert
BEFORE INSERT ON sede
FOR EACH ROW
BEGIN
    IF NEW.es_simulada = 1
       AND (NEW.codigo IS NULL OR BINARY LEFT(NEW.codigo, 5) <> BINARY 'DEMO-') THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Una sede simulada requiere cÃ³digo DEMO-.';
    END IF;

    IF NEW.es_simulada = 0 AND NEW.codigo IS NOT NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Una sede real debe tener cÃ³digo NULL.';
    END IF;
END$$

CREATE TRIGGER sede_demo_before_update
BEFORE UPDATE ON sede
FOR EACH ROW
BEGIN
    IF NEW.es_simulada = 1
       AND (NEW.codigo IS NULL OR BINARY LEFT(NEW.codigo, 5) <> BINARY 'DEMO-') THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Una sede simulada requiere cÃ³digo DEMO-.';
    END IF;

    IF NEW.es_simulada = 0 AND NEW.codigo IS NOT NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Una sede real debe tener cÃ³digo NULL.';
    END IF;
END$$

CREATE TRIGGER persona_demo_before_insert
BEFORE INSERT ON persona
FOR EACH ROW
BEGIN
    IF NEW.es_simulada NOT IN (0, 1) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'es_simulada debe ser 0 o 1.';
    END IF;

    IF NEW.es_simulada = 1 AND BINARY LEFT(NEW.identificador, 5) <> BINARY 'DEMO-' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'El identificador de una persona simulada debe comenzar por DEMO-.';
    END IF;
END$$

CREATE TRIGGER persona_demo_before_update
BEFORE UPDATE ON persona
FOR EACH ROW
BEGIN
    IF NEW.es_simulada NOT IN (0, 1) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'es_simulada debe ser 0 o 1.';
    END IF;

    IF NEW.es_simulada = 1 AND BINARY LEFT(NEW.identificador, 5) <> BINARY 'DEMO-' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'El identificador de una persona simulada debe comenzar por DEMO-.';
    END IF;
END$$

CREATE TRIGGER afirmacion_before_insert
BEFORE INSERT ON afirmacion
FOR EACH ROW
BEGIN
    DECLARE v_fuente_simulada BOOLEAN DEFAULT NULL;
    DECLARE v_sujeto_simulado BOOLEAN DEFAULT NULL;
    DECLARE v_sujeto_id INT DEFAULT NULL;
    DECLARE v_clave_logica CHAR(36) DEFAULT NULL;

    SELECT es_simulada
    INTO v_fuente_simulada
    FROM fuente
    WHERE fuente_id = NEW.fuente_id;

    IF NEW.sujeto_tipo IS NULL THEN
        IF EXISTS (SELECT 1 FROM organizacion WHERE razon_social = NEW.sujeto) THEN
            SET NEW.sujeto_tipo = 'organizacion';
        ELSEIF EXISTS (
            SELECT 1 FROM cargo
            WHERE codigo = NEW.sujeto
               OR (codigo IS NULL AND CONCAT('CARGO:', cargo_id) = NEW.sujeto)
        ) THEN
            SET NEW.sujeto_tipo = 'cargo';
        ELSEIF EXISTS (SELECT 1 FROM persona WHERE identificador = NEW.sujeto) THEN
            SET NEW.sujeto_tipo = 'persona';
        ELSE
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'El sujeto debe corresponder a una organizaciÃ³n, cargo o persona registrada.';
        END IF;
    END IF;

    IF NEW.sujeto_tipo = 'organizacion' THEN
        IF NEW.sujeto_organizacion_id IS NULL THEN
            SET v_sujeto_id = NULL;
            SELECT organizacion_id INTO v_sujeto_id
            FROM organizacion
            WHERE razon_social = NEW.sujeto
            LIMIT 1;
            SET NEW.sujeto_organizacion_id = v_sujeto_id;
        END IF;
        IF NOT EXISTS (
            SELECT 1 FROM organizacion
            WHERE organizacion_id = NEW.sujeto_organizacion_id
              AND razon_social = NEW.sujeto
        ) THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'La referencia de sujeto no coincide con la organizaciÃ³n.';
        END IF;
        SET v_sujeto_simulado = 0;
    ELSEIF NEW.sujeto_tipo = 'cargo' THEN
        IF NEW.sujeto_cargo_id IS NULL THEN
            SET v_sujeto_id = NULL;
            SELECT cargo_id INTO v_sujeto_id
            FROM cargo
            WHERE codigo = NEW.sujeto
               OR (codigo IS NULL AND CONCAT('CARGO:', cargo_id) = NEW.sujeto)
            LIMIT 1;
            SET NEW.sujeto_cargo_id = v_sujeto_id;
        END IF;
        IF NOT EXISTS (
            SELECT 1 FROM cargo c
            WHERE c.cargo_id = NEW.sujeto_cargo_id
              AND (c.codigo = NEW.sujeto OR (c.codigo IS NULL AND CONCAT('CARGO:', c.cargo_id) = NEW.sujeto))
        ) THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'La referencia de sujeto no coincide con el cargo.';
        END IF;
        SELECT c.es_simulada
        INTO v_sujeto_simulado
        FROM cargo c
        WHERE c.cargo_id = NEW.sujeto_cargo_id;
    ELSEIF NEW.sujeto_tipo = 'persona' THEN
        IF NEW.sujeto_persona_id IS NULL THEN
            SET v_sujeto_id = NULL;
            SELECT persona_id INTO v_sujeto_id
            FROM persona
            WHERE identificador = NEW.sujeto
            LIMIT 1;
            SET NEW.sujeto_persona_id = v_sujeto_id;
        END IF;
        IF NOT EXISTS (
            SELECT 1 FROM persona
            WHERE persona_id = NEW.sujeto_persona_id
              AND identificador = NEW.sujeto
        ) THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'La referencia de sujeto no coincide con la persona.';
        END IF;
        SELECT es_simulada
        INTO v_sujeto_simulado
        FROM persona
        WHERE persona_id = NEW.sujeto_persona_id;
    END IF;

    IF v_fuente_simulada = 1
       AND NEW.sujeto_tipo <> 'organizacion'
       AND v_sujeto_simulado <> 1 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Una fuente simulada solo puede respaldar sujetos simulados.';
    END IF;

    IF NEW.clave_logica IS NULL THEN
        IF NEW.afirmacion_padre_id IS NOT NULL
           AND EXISTS (
               SELECT 1 FROM afirmacion
               WHERE afirmacion_id = NEW.afirmacion_padre_id
           ) THEN
            SELECT clave_logica
            INTO v_clave_logica
            FROM afirmacion
            WHERE afirmacion_id = NEW.afirmacion_padre_id;
            SET NEW.clave_logica = v_clave_logica;
        ELSE
            SET NEW.clave_logica = UUID();
        END IF;
    END IF;

    IF NEW.es_inferencia IS NULL THEN
        SET NEW.es_inferencia = (NEW.estado_evidencia = 'Sugerido por PREVERIX');
    END IF;
    IF NEW.es_inferencia <> (NEW.estado_evidencia = 'Sugerido por PREVERIX') THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'es_inferencia debe coincidir con el estado Sugerido por PREVERIX.';
    END IF;

    IF NEW.estado_evidencia + 0 = 0 OR NEW.estado_vigencia + 0 = 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Estado de evidencia o vigencia no permitido.';
    END IF;

    IF NEW.version < 1 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'La versiÃ³n de una afirmaciÃ³n debe ser al menos 1.';
    END IF;

    IF NEW.es_historico NOT IN (0, 1)
       OR NEW.es_historico <> (NEW.estado_vigencia = 'histÃ³rico') THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'El indicador histÃ³rico debe coincidir con el estado de vigencia.';
    END IF;
END$$

CREATE TRIGGER afirmacion_immutable_before_update
BEFORE UPDATE ON afirmacion
FOR EACH ROW
BEGIN
    IF NOT (NEW.afirmacion_id <=> OLD.afirmacion_id)
       OR NOT (NEW.afirmacion_padre_id <=> OLD.afirmacion_padre_id)
       OR NOT (NEW.organizacion_id <=> OLD.organizacion_id)
       OR NOT (NEW.fuente_id <=> OLD.fuente_id)
       OR NOT (NEW.extraccion_id <=> OLD.extraccion_id)
       OR NOT (NEW.sujeto_tipo <=> OLD.sujeto_tipo)
       OR NOT (NEW.sujeto_organizacion_id <=> OLD.sujeto_organizacion_id)
       OR NOT (NEW.sujeto_cargo_id <=> OLD.sujeto_cargo_id)
       OR NOT (NEW.sujeto_persona_id <=> OLD.sujeto_persona_id)
       OR NOT (NEW.sujeto <=> OLD.sujeto)
       OR NOT (NEW.atributo <=> OLD.atributo)
       OR NOT (NEW.clave_logica <=> OLD.clave_logica)
       OR NOT (NEW.valor <=> OLD.valor)
       OR NOT (NEW.texto_literal <=> OLD.texto_literal)
       OR NOT (NEW.idioma <=> OLD.idioma)
       OR NOT (NEW.traduccion_es <=> OLD.traduccion_es)
       OR NOT (NEW.es_inferencia <=> OLD.es_inferencia)
       OR NOT (NEW.es_vacante <=> OLD.es_vacante)
       OR NOT (NEW.estado_evidencia <=> OLD.estado_evidencia)
       OR NOT (NEW.version <=> OLD.version) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Una afirmaciÃ³n guardada es inmutable; inserte una nueva versiÃ³n.';
    END IF;

    IF NOT (NEW.es_historico <=> OLD.es_historico)
       OR NOT (NEW.estado_vigencia <=> OLD.estado_vigencia) THEN
        IF OLD.es_historico <> 0
           OR NEW.es_historico <> 1
           OR NEW.estado_vigencia <> 'histÃ³rico' THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Solo se permite marcar una afirmaciÃ³n como histÃ³rica.';
        END IF;
    END IF;
END$$

DELIMITER ;

