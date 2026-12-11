-- ============================================================
-- Usuario de aplicación PREVERIX — permisos mínimos (S4)
--
-- Ejecutar como root en MySQL:
--   mysql -u root -p < database/usuario_app.sql
--
-- Luego configurar en app/config.php:
--   'username' => 'preverix_app',
--   'password' => 'Preverix2026!',
-- ============================================================

-- 1. Crear el usuario (cambiar la contraseña antes de ejecutar).
CREATE USER IF NOT EXISTS 'preverix_app'@'localhost'
    IDENTIFIED BY 'CAMBIAR_CLAVE';

-- 2. Permisos mínimos según el código de la aplicación web:
--    SELECT  — lectura en todas las pantallas.
--    INSERT  — afirmacion, accion, cargo, persona, vinculo, fuente,
--              extraccion, instruccion_detectada, afirmacion_descartada,
--              expediente, celda_matriz, plan_r01, informe_n8n.
--    UPDATE  — afirmacion (marcar histórico), extraccion (estado_resultado),
--              expediente.
--    DELETE  — ninguna pantalla usa DELETE; no se otorga.
GRANT SELECT, INSERT, UPDATE
    ON preverix.*
    TO 'preverix_app'@'localhost';

FLUSH PRIVILEGES;

-- ============================================================
-- Cómo cambiar la contraseña
-- ============================================================
-- Opción A — desde MySQL:
--   ALTER USER 'preverix_app'@'localhost'
--       IDENTIFIED BY 'nueva_clave_segura';
--   FLUSH PRIVILEGES;
--
-- Opción B — desde la línea de comandos:
--   mysql -u root -p -e \
--     "ALTER USER 'preverix_app'@'localhost' IDENTIFIED BY 'nueva_clave';"
--
-- Luego editar app/config.php:
--   'username' => 'preverix_app',
--   'password' => 'Preverix2026!',
-- ============================================================
-- IMPORTANTE: nunca subir app/config.php al repositorio.
-- Está excluido por .gitignore (/app/config.php).
-- La plantilla sin credenciales es app/config.example.php.
-- ============================================================
