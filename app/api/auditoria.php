<?php
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/error_handler.php';
require_once dirname(__DIR__) . '/auditor/auditor.php';

header('Content-Type: application/json; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode(
        ['error' => 'Método no permitido. Usa GET.'],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}

$expedienteId = null;
if (isset($_GET['expediente_id'])) {
    $rawId = $_GET['expediente_id'];
    if (!is_string($rawId) || !ctype_digit($rawId) || (int) $rawId < 1) {
        http_response_code(400);
        echo json_encode(
            ['error' => 'El parámetro expediente_id debe ser un entero positivo.'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        exit;
    }
    $expedienteId = (int) $rawId;
}

try {
    $pdo = database_connection();
    $auditoria = auditor_evaluar_expediente($pdo, $expedienteId, false);
    if ($auditoria === null) {
        http_response_code(404);
        echo json_encode(
            ['error' => 'No se encontró el expediente solicitado.'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        exit;
    }

    $respuesta = [
        'expediente_id' => (int) $auditoria['expediente_id'],
        'celdas' => $auditoria['celdas'],
        'vacios' => $auditoria['vacios'],
        'total_vacios' => (int) $auditoria['total_vacios'],
        'conflictos' => $auditoria['conflictos'],
        'cargos_sin_clasificar' => $auditoria['cargos_sin_clasificar'],
        'umbral_r01' => $auditoria['umbral_r01'],
        'cobertura' => $auditoria['cobertura'],
        'aviso' => $auditoria['aviso'],
    ];

    if ($respuesta['total_vacios'] === 0) {
        $respuesta['frase_cierre'] = auditor_frase_cierre();
    }

    echo json_encode(
        $respuesta,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
} catch (PDOException $exception) {
    error_log('PREVERIX: error en API de auditoría: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(
        ['error' => 'No fue posible consultar la auditoría en la base de datos.'],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
} catch (RuntimeException $exception) {
    error_log('PREVERIX: configuración de base inválida: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(
        ['error' => ERROR_GENERICO_API],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
}
