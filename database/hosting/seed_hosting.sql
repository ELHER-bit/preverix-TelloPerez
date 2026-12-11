-- ============================================================
-- seed_hosting.sql -- Datos iniciales para hosting compartido
-- NO contiene USE. Importar después de schema_hosting.sql.
-- ============================================================

SET NAMES utf8mb4;

INSERT INTO organizacion (
    organizacion_id,
    razon_social,
    nombre_comercial,
    alias_es,
    alias_en,
    dominio_oficial
) VALUES (
    1,
    'Minera Las Bambas S.A.',
    'Las Bambas',
    'Minera Las Bambas; Las Bambas',
    'Las Bambas; Las Bambas Mine',
    'lasbambas.com'
);

INSERT INTO fuente (
    fuente_id,
    codigo,
    es_simulada,
    tipo_fuente,
    enlace,
    documento,
    autor,
    seccion,
    fecha_consulta,
    fecha_dato
) VALUES
    (1, NULL, 0, 'oficial del cliente', 'https://www.mmg.com/operations/las-bambas/', NULL, NULL, NULL, '2026-12-06', NULL),
    (2, NULL, 0, 'oficial del cliente', 'https://www.lasbambas.com/userfiles/cms/pagina/documento/anexo1-procedimiento-empresarios-proveedores-locales.pdf', NULL, NULL, NULL, '2026-12-06', NULL),
    (3, NULL, 0, 'oficial del cliente', 'https://www.mmg.com/who-we-are/supply-chain/', NULL, NULL, NULL, '2026-12-06', NULL),
    (4, 'DEMO-FUENTE-01', 1, 'simulada', 'https://demo.invalid/DEMO-FUENTE-01', 'Registro de prueba sintÃ©tico 01', NULL, NULL, '2026-12-06', '2026-07-06'),
    (5, 'DEMO-FUENTE-02', 1, 'simulada', 'https://demo.invalid/DEMO-FUENTE-02', 'Registro de prueba sintÃ©tico 02', NULL, NULL, '2026-12-06', '2024-06-06'),
    (6, 'DEMO-FUENTE-03', 1, 'simulada', 'https://demo.invalid/DEMO-FUENTE-03', 'Registro de prueba sintÃ©tico 03', NULL, NULL, '2026-12-06', NULL);

INSERT INTO cargo (
    cargo_id,
    organizacion_id,
    codigo,
    es_simulada,
    titulo_original,
    idioma,
    traduccion,
    familia_funcional,
    nivel
) VALUES
    (1, 1, 'DEMO-CARGO-01', 1, 'Superintendente de Contratos y Abastecimiento', 'es', NULL, 'Contratos', 'Jefatura/Superintendencia'),
    (2, 1, 'DEMO-CARGO-02', 1, 'Jefe de Compras de Bienes', 'es', NULL, 'Compras de bienes', 'Jefatura/Superintendencia'),
    (3, 1, 'DEMO-CARGO-03', 1, 'Procurement Superintendent', 'en', 'Superintendente de Compras', 'Compras de bienes', 'Jefatura/Superintendencia'),
    (4, 1, 'DEMO-CARGO-04', 1, 'Warehouse Supervisor', 'en', 'Supervisor de AlmacÃ©n', 'Materiales y almacenes', 'Jefatura/Superintendencia'),
    (5, 1, 'DEMO-CARGO-05', 1, 'Gerente de Compras', 'es', NULL, 'Compras de bienes', 'Gerencia'),
    (6, 1, 'DEMO-CARGO-06', 1, 'Gerente de Contratos', 'es', NULL, 'Contratos', 'Gerencia'),
    (7, 1, 'DEMO-CARGO-07', 1, 'Analista de Compras de Bienes', 'es', NULL, 'Compras de bienes', 'Profesional'),
    (8, 1, 'DEMO-CARGO-08', 1, 'Especialista de Contratos', 'es', NULL, 'Contratos', 'Profesional'),
    (9, 1, 'DEMO-CARGO-09', 1, 'Gerente de Materiales y Almacenes', 'es', NULL, 'Materiales y almacenes', 'Gerencia'),
    (10, 1, 'DEMO-CARGO-10', 1, 'Analista de AlmacÃ©n', 'es', NULL, 'Materiales y almacenes', 'Profesional');

INSERT INTO persona (
    persona_id,
    fuente_id,
    identificador,
    nombre_ficticio,
    es_simulada
) VALUES
    (1, 4, 'DEMO-PERSONA-01', 'Persona Demo Uno', 1),
    (2, 5, 'DEMO-PERSONA-02', 'Persona Demo Dos', 1),
    (3, 6, 'DEMO-PERSONA-03', 'Persona Demo Tres', 1),
    (4, 4, 'DEMO-PERSONA-04', 'Persona Demo Cuatro', 1),
    (5, 5, 'DEMO-PERSONA-05', 'Persona Demo Cinco', 1),
    (6, 6, 'DEMO-PERSONA-06', 'Persona Demo Seis', 1),
    (7, 4, 'DEMO-PERSONA-07', 'Persona Demo Siete', 1),
    (8, 5, 'DEMO-PERSONA-08', 'Persona Demo Ocho', 1);

INSERT INTO vinculo (
    vinculo_id,
    persona_id,
    organizacion_id,
    cargo_id,
    fecha_inicio,
    fecha_fin,
    estado
) VALUES
    (1, 1, 1, 1, NULL, NULL, 'vigente'),
    (2, 2, 1, 2, NULL, NULL, 'vigente'),
    (3, 3, 1, 3, NULL, NULL, 'vigente'),
    (4, 4, 1, 4, NULL, NULL, 'vigente'),
    (5, 5, 1, 5, NULL, NULL, 'vigente'),
    (6, 6, 1, 6, NULL, NULL, 'vigente'),
    (7, 7, 1, NULL, NULL, NULL, 'vigente'),
    (8, 8, 1, NULL, NULL, NULL, 'vigente');

INSERT INTO expediente (
    expediente_id,
    organizacion_id,
    pais,
    sector,
    oferta,
    ruta_activa,
    hito_exito,
    profundidad,
    modo,
    formato_entrega
) VALUES (
    1,
    1,
    'PerÃº',
    'MinerÃ­a',
    'Productos de plÃ¡stico reforzado con fibra de vidrio (FRP/PRFV): rejillas, plataformas y tuberÃ­as',
    'R00 y luego R01',
    'R00: identificar al menos un cargo o canal oficial pertinente con evidencia verificable. R01: recibir la primera solicitud de cotizaciÃ³n (RFQ) por vÃ­a oficial',
    'EstÃ¡ndar',
    'Desde cero',
    'PDF estructurado descargable (y vista web HTML/JSON auditable)'
);

INSERT INTO celda_matriz (
    celda_id,
    expediente_id,
    familia,
    nivel,
    aplicabilidad,
    prioridad,
    estado_investigacion
) VALUES
    (1, 1, 'Compras de bienes', 'Gerencia', 'Aplica', 'Media', 'Pendiente'),
    (2, 1, 'Compras de bienes', 'Jefatura/Superintendencia', 'Aplica', 'Alta (crÃ­tica 1)', 'Pendiente'),
    (3, 1, 'Compras de bienes', 'Profesional', 'Aplica', 'Alta (crÃ­tica 2)', 'Pendiente'),
    (4, 1, 'Contratos', 'Gerencia', 'Aplica', 'Baja', 'Pendiente'),
    (5, 1, 'Contratos', 'Jefatura/Superintendencia', 'Aplica', 'Alta (crÃ­tica 3)', 'Pendiente'),
    (6, 1, 'Contratos', 'Profesional', 'Aplica', 'Media', 'Pendiente'),
    (7, 1, 'Materiales y almacenes', 'Gerencia', 'No aplica', NULL, 'Pendiente'),
    (8, 1, 'Materiales y almacenes', 'Jefatura/Superintendencia', 'Aplica', 'Media', 'Pendiente'),
    (9, 1, 'Materiales y almacenes', 'Profesional', 'Aplica', 'Baja', 'Pendiente');

INSERT INTO afirmacion (
    afirmacion_id,
    afirmacion_padre_id,
    organizacion_id,
    fuente_id,
    sujeto,
    atributo,
    valor,
    texto_literal,
    estado_evidencia,
    estado_vigencia,
    version,
    es_historico
) VALUES
    (1, NULL, 1, 1, 'Minera Las Bambas S.A.', 'propiedad_y_operador', 'Minera Las Bambas pertenece a un consorcio liderado por MMG Limited (62,5 %), junto con Guoxin International Investment Co. Ltd (22,5 %) y CITIC Metal Co. Ltd (15 %); MMG es el operador.', 'Minera Las Bambas pertenece a un consorcio liderado por MMG Limited (62,5 %), junto con Guoxin International Investment Co. Ltd (22,5 %) y CITIC Metal Co. Ltd (15 %); MMG es el operador.', 'Confirmado por el cliente', 'vigencia pendiente', 1, 0),
    (2, NULL, 1, 2, 'Minera Las Bambas S.A.', 'gerencias_y_solicitudes_locales', 'Minera Las Bambas S.A. cuenta con una Gerencia de Desarrollo Social (DS), una Gerencia de Relaciones Comunitarias (RRCC) y una Gerencia de ProtecciÃ³n Interna (PI) que intervienen en la contrataciÃ³n de bienes y servicios locales; las solicitudes se envÃ­an por correo electrÃ³nico a la Gerencia de DS.', 'Minera Las Bambas S.A. cuenta con una Gerencia de Desarrollo Social (DS), una Gerencia de Relaciones Comunitarias (RRCC) y una Gerencia de ProtecciÃ³n Interna (PI) que intervienen en la contrataciÃ³n de bienes y servicios locales; las solicitudes se envÃ­an por correo electrÃ³nico a la Gerencia de DS.', 'Confirmado por el cliente', 'vigencia pendiente', 1, 0),
    (3, NULL, 1, 3, 'Minera Las Bambas S.A.', 'criterios_de_evaluacion_de_proveedores', 'MMG evalÃºa a sus proveedores con criterios de seguridad, comercial, calidad y capacidad tÃ©cnica, gestiÃ³n ambiental y contribuciÃ³n local, y les exige acatar su CÃ³digo de Conducta del Proveedor.', 'MMG evalÃºa a sus proveedores con criterios de seguridad, comercial, calidad y capacidad tÃ©cnica, gestiÃ³n ambiental y contribuciÃ³n local, y les exige acatar su CÃ³digo de Conducta del Proveedor.', 'Confirmado por el cliente', 'vigencia pendiente', 1, 0),
    (4, NULL, 1, 4, 'DEMO-CARGO-01', 'alcance_sintetico', 'VersiÃ³n sintÃ©tica anterior: supervisiÃ³n de contratos de prueba.', 'VersiÃ³n sintÃ©tica anterior: supervisiÃ³n de contratos de prueba.', 'Pendiente o en conflicto', 'histÃ³rico', 1, 1),
    (5, 4, 1, 4, 'DEMO-CARGO-01', 'alcance_sintetico', 'VersiÃ³n sintÃ©tica actual: supervisiÃ³n de contratos de prueba.', 'VersiÃ³n sintÃ©tica actual: supervisiÃ³n de contratos de prueba.', 'Validado por el usuario', 'vigente con evidencia', 2, 0),
    (6, NULL, 1, 4, 'DEMO-CARGO-02', 'funcion_sugerida', 'Registro simulado para una funciÃ³n de compras de bienes.', 'Registro simulado para una funciÃ³n de compras de bienes.', 'Sugerido por PREVERIX', 'vigencia pendiente', 1, 0),
    (7, NULL, 1, 4, 'DEMO-CARGO-03', 'dato_corroborado_sintetico', 'Registro sintÃ©tico de prueba corroborado por fuentes independientes simuladas.', 'Registro sintÃ©tico de prueba corroborado por fuentes independientes simuladas.', 'Corroborado por fuentes independientes', 'vigencia pendiente', 1, 0),
    (8, NULL, 1, 5, 'DEMO-PERSONA-01', 'declaracion_profesional_sintetica', 'La persona ficticia declara interÃ©s en procesos de compras simulados.', 'La persona ficticia declara interÃ©s en procesos de compras simulados.', 'Declarado por el profesional', 'vigencia pendiente', 1, 0),
    (9, NULL, 1, 5, 'DEMO-CARGO-04', 'reporte_de_tercero_sintetico', 'Registro simulado reportado por una fuente de prueba.', 'Registro simulado reportado por una fuente de prueba.', 'Reportado por tercero', 'vigencia pendiente', 1, 0),
    (10, NULL, 1, 6, 'DEMO-PERSONA-02', 'validacion_sintetica', 'ValidaciÃ³n de prueba asociada a una persona ficticia.', 'ValidaciÃ³n de prueba asociada a una persona ficticia.', 'Validado por el usuario', 'vigencia pendiente', 1, 0),
    (11, NULL, 1, 4, 'DEMO-CARGO-05', 'clasificacion_sintetica', 'ClasificaciÃ³n simulada de prueba para compras de bienes.', 'ClasificaciÃ³n simulada de prueba para compras de bienes.', 'Confirmado por el cliente', 'vigencia pendiente', 1, 0),
    (12, NULL, 1, 5, 'DEMO-PERSONA-03', 'estado_sintetico', 'Dato ficticio marcado como pendiente para pruebas.', 'Dato ficticio marcado como pendiente para pruebas.', 'Pendiente o en conflicto', 'vigencia pendiente', 1, 0),
    (13, NULL, 1, 6, 'DEMO-CARGO-06', 'familia_sintetica', 'Registro sintÃ©tico de prueba: familia de contratos.', 'Registro sintÃ©tico de prueba: familia de contratos.', 'Reportado por tercero', 'vigencia pendiente', 1, 0),
    (14, NULL, 1, 4, 'DEMO-CARGO-07', 'nivel_sintetico', 'Registro sintÃ©tico de prueba: nivel profesional.', 'Registro sintÃ©tico de prueba: nivel profesional.', 'Sugerido por PREVERIX', 'vigencia pendiente', 1, 0),
    (15, NULL, 1, 5, 'DEMO-CARGO-08', 'especialidad_sintetica', 'Registro simulado para probar una especialidad de contratos.', 'Registro simulado para probar una especialidad de contratos.', 'Declarado por el profesional', 'vigencia pendiente', 1, 0),
    (16, NULL, 1, 6, 'DEMO-CARGO-09', 'alcance_de_prueba', 'Registro sintÃ©tico de prueba para materiales y almacenes.', 'Registro sintÃ©tico de prueba para materiales y almacenes.', 'Corroborado por fuentes independientes', 'vigencia pendiente', 1, 0),
    (17, NULL, 1, 4, 'DEMO-CARGO-10', 'funcion_de_prueba', 'Registro simulado para probar una funciÃ³n profesional de almacÃ©n.', 'Registro simulado para probar una funciÃ³n profesional de almacÃ©n.', 'Reportado por tercero', 'vigencia pendiente', 1, 0),
    (18, NULL, 1, 5, 'DEMO-PERSONA-04', 'preferencia_sintetica', 'Preferencia ficticia usada solo para pruebas.', 'Preferencia ficticia usada solo para pruebas.', 'Declarado por el profesional', 'vigencia pendiente', 1, 0),
    (19, NULL, 1, 6, 'DEMO-PERSONA-05', 'atributo_sintetico', 'Atributo de prueba de una persona evidentemente ficticia.', 'Atributo de prueba de una persona evidentemente ficticia.', 'Sugerido por PREVERIX', 'vigencia pendiente', 1, 0),
    (20, NULL, 1, 4, 'DEMO-PERSONA-06', 'revision_sintetica', 'Registro ficticio pendiente de revisiÃ³n para la semilla.', 'Registro ficticio pendiente de revisiÃ³n para la semilla.', 'Pendiente o en conflicto', 'vigencia pendiente', 1, 0),
    (21, NULL, 1, 5, 'DEMO-CARGO-01', 'familia_funcional_sintetica', 'Registro de prueba asociado a la familia de contratos.', 'Registro de prueba asociado a la familia de contratos.', 'Validado por el usuario', 'vigencia pendiente', 1, 0),
    (22, NULL, 1, 6, 'DEMO-PERSONA-07', 'cargo_conocido', 'No se asigna un cargo conocido a esta persona ficticia en la semilla.', 'No se asigna un cargo conocido a esta persona ficticia en la semilla.', 'Pendiente o en conflicto', 'vigencia pendiente', 1, 0),
    (23, NULL, 1, 4, 'DEMO-PERSONA-08', 'participacion_sintetica', 'ParticipaciÃ³n ficticia para pruebas de vÃ­nculos.', 'ParticipaciÃ³n ficticia para pruebas de vÃ­nculos.', 'Reportado por tercero', 'vigencia pendiente', 1, 0),
    (24, NULL, 1, 5, 'DEMO-CARGO-05', 'idioma_de_prueba', 'Registro sintÃ©tico de prueba con tÃ­tulo original en espaÃ±ol.', 'Registro sintÃ©tico de prueba con tÃ­tulo original en espaÃ±ol.', 'Confirmado por el cliente', 'vigencia pendiente', 1, 0),
    (25, NULL, 1, 4, 'DEMO-CARGO-09', 'afirmacion_v4_prueba', 'AfirmaciÃ³n sintÃ©tica vigente reservada para la prueba de correcciÃ³n V4.', 'AfirmaciÃ³n sintÃ©tica vigente reservada para la prueba de correcciÃ³n V4.', 'Sugerido por PREVERIX', 'vigente con evidencia', 1, 0);

INSERT INTO accion (
    accion_id,
    expediente_id,
    paso,
    responsable,
    fecha,
    canal,
    estado
) VALUES
    (1, 1, 'Registro de proveedor', NULL, NULL, NULL, 'pendiente'),
    (2, 1, 'CategorÃ­a de productos FRP/PRFV', NULL, NULL, NULL, 'pendiente'),
    (3, 1, 'IdentificaciÃ³n de interlocutor', NULL, NULL, NULL, 'pendiente'),
    (4, 1, 'PresentaciÃ³n de la oferta', NULL, NULL, NULL, 'pendiente'),
    (5, 1, 'EvaluaciÃ³n de proveedor', NULL, NULL, NULL, 'pendiente'),
    (6, 1, 'Solicitud de cotizaciÃ³n (RFQ)', NULL, NULL, NULL, 'pendiente');

