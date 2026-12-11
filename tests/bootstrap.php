<?php
/**
 * Bootstrap de PHPUnit para PREVERIX.
 *
 * Define las constantes de entorno mínimas que algunos archivos de la
 * aplicación esperan al ser incluidos fuera del contexto de XAMPP.
 */

declare(strict_types=1);

// Evitar que app/includes/db.php intente conectarse automáticamente.
// El bootstrap no instancia PDO; los tests que necesitan BD usan SQLite en memoria.
if (!defined('PREVERIX_TEST_MODE')) {
    define('PREVERIX_TEST_MODE', true);
}
