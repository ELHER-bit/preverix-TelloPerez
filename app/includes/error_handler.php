<?php
/**
 * Manejador centralizado de errores — PREVERIX (S6).
 *
 * Reglas:
 *  - display_errors siempre OFF en tiempo de ejecución.
 *  - Los detalles técnicos van únicamente a error_log().
 *  - El usuario ve solo el mensaje genérico en español.
 *  - Los endpoints de API (app/api/) devuelven JSON con HTTP 500.
 */

declare(strict_types=1);

// Suprimir salida de errores al navegador en todos los entornos.
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
error_reporting(E_ALL);

/** Mensaje genérico mostrado al usuario en pantallas HTML. */
const ERROR_GENERICO_HTML = 'No se pudo completar la operación. Inténtalo de nuevo más tarde.';

/** Mensaje genérico devuelto por los endpoints de API. */
const ERROR_GENERICO_API = 'Error interno del servidor. Inténtalo de nuevo más tarde.';

/**
 * Registra el detalle técnico en error_log() y devuelve el mensaje
 * genérico que se puede mostrar sin riesgo al usuario HTML.
 *
 * @param Throwable $e       Excepción capturada.
 * @param string    $contexto Prefijo para el log (p. ej. 'directorio').
 * @param string    $extra    Texto adicional opcional para el log.
 */
function error_seguro(Throwable $e, string $contexto = 'app', string $extra = ''): string
{
    $detalle = sprintf(
        'PREVERIX [%s]: %s en %s:%d%s',
        $contexto,
        get_class($e) . ' — ' . $e->getMessage(),
        $e->getFile(),
        $e->getLine(),
        $extra !== '' ? ' | ' . $extra : ''
    );
    error_log($detalle);

    return ERROR_GENERICO_HTML;
}

/**
 * Variante para endpoints API: registra el error y termina con HTTP 500 + JSON.
 * Solo debe llamarse si aún no se enviaron cabeceras.
 *
 * @param Throwable $e
 * @param string    $contexto
 */
function error_seguro_api(Throwable $e, string $contexto = 'api'): never
{
    error_log(sprintf(
        'PREVERIX [%s]: %s en %s:%d',
        $contexto,
        get_class($e) . ' — ' . $e->getMessage(),
        $e->getFile(),
        $e->getLine()
    ));

    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode(
        ['error' => ERROR_GENERICO_API],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}
