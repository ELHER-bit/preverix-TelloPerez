<?php
/**
 * POST /app/api/informe.php
 *
 * Recibe el resumen de auditoría desde n8n y lo persiste en informe_n8n.
 *
 * Cabeceras esperadas:
 *   Content-Type: application/json; charset=utf-8
 *   X-PREVERIX-TOKEN: <valor de INFORME_TOKEN en .env>  (solo si INFORME_TOKEN no está vacío)
 *
 * Cuerpo JSON:
 *   {
 *     "expediente_id": 1,         // opcional; entero positivo o null
 *     "total_vacios": 3,          // entero >= 0, obligatorio
 *     "resumen": "Texto...",      // cadena no vacía, máximo 1000 caracteres
 *     "payload": { ... }          // cualquier JSON adicional, opcional
 *   }
 *
 * Respuestas:
 *   201  {"ok": true, "informe_id": N}
 *   400  {"error": "..."}   — validación fallida
 *   401  {"error": "..."}   — token requerido o inválido
 *   405  {"error": "..."}   — método no permitido
 *   500  {"error": "..."}   — error interno
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/db.php';

header('Content-Type: application/json; charset=utf-8');

/* ─── Solo POST ─────────────────────────────────────────────────────────── */
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if ($method !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(
        ['error' => 'Método no permitido. Usa POST.'],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}

/* ─── Cargar INFORME_TOKEN desde .env ───────────────────────────────────── */
$informeToken = '';
$envPath = dirname(__DIR__, 2) . '/.env';
if (is_file($envPath)) {
    foreach (file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if (str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$envKey, $envVal] = explode('=', $line, 2);
        if (trim($envKey) === 'INFORME_TOKEN') {
            $informeToken = trim($envVal);
            break;
        }
    }
}

/* ─── Verificar token (si está configurado) ─────────────────────────────── */
if ($informeToken !== '') {
    $headerToken = $_SERVER['HTTP_X_PREVERIX_TOKEN'] ?? '';
    if (!hash_equals($informeToken, $headerToken)) {
        http_response_code(401);
        echo json_encode(
            ['error' => 'Token inválido o ausente. Incluye la cabecera X-PREVERIX-TOKEN.'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        exit;
    }
}

/* ─── Leer y decodificar el cuerpo JSON ─────────────────────────────────── */
$raw = (string) file_get_contents('php://input');
if ($raw === '') {
    http_response_code(400);
    echo json_encode(
        ['error' => 'El cuerpo de la petición está vacío.'],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}

$body = json_decode($raw, true);
if (json_last_error() !== JSON_ERROR_NONE) {
    http_response_code(400);
    echo json_encode(
        ['error' => 'JSON inválido: ' . json_last_error_msg()],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}

/* ─── Validar campos ────────────────────────────────────────────────────── */
$errores = [];

/* expediente_id: opcional; si viene debe ser entero positivo */
$expedienteId = null;
if (array_key_exists('expediente_id', $body) && $body['expediente_id'] !== null) {
    if (!is_int($body['expediente_id']) || $body['expediente_id'] <= 0) {
        $errores[] = '«expediente_id» debe ser un entero positivo o null.';
    } else {
        $expedienteId = (int) $body['expediente_id'];
    }
}

/* total_vacios: obligatorio, entero >= 0 */
if (!array_key_exists('total_vacios', $body)) {
    $errores[] = 'Falta el campo obligatorio «total_vacios».';
} elseif (!is_int($body['total_vacios']) || $body['total_vacios'] < 0) {
    $errores[] = '«total_vacios» debe ser un entero mayor o igual a 0.';
}

/* resumen: obligatorio, cadena no vacía, máximo 1000 caracteres */
if (!array_key_exists('resumen', $body)) {
    $errores[] = 'Falta el campo obligatorio «resumen».';
} elseif (!is_string($body['resumen']) || trim($body['resumen']) === '') {
    $errores[] = '«resumen» debe ser una cadena no vacía.';
} elseif (mb_strlen($body['resumen'], 'UTF-8') > 1000) {
    $errores[] = '«resumen» no puede superar los 1000 caracteres.';
}

if (!empty($errores)) {
    http_response_code(400);
    echo json_encode(
        ['error' => implode(' | ', $errores)],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}

/* ─── Verificar que expediente_id exista en BD (si se proporcionó) ──────── */
try {
    $pdo = database_connection();

    if ($expedienteId !== null) {
        $stmtChk = $pdo->prepare('SELECT 1 FROM expediente WHERE expediente_id = ? LIMIT 1');
        $stmtChk->execute([$expedienteId]);
        if (!$stmtChk->fetch()) {
            http_response_code(400);
            echo json_encode(
                ['error' => "El expediente_id {$expedienteId} no existe en la base de datos."],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );
            exit;
        }
    }

    /* ─── Serializar payload opcional ──────────────────────────────────── */
    $payloadJson = null;
    if (array_key_exists('payload', $body) && $body['payload'] !== null) {
        $payloadJson = json_encode(
            $body['payload'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    }

    /* ─── Insertar en informe_n8n ───────────────────────────────────────── */
    $stmt = $pdo->prepare(
        'INSERT INTO informe_n8n (expediente_id, resumen, total_vacios, payload)
         VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([
        $expedienteId,
        trim((string) $body['resumen']),
        (int) $body['total_vacios'],
        $payloadJson,
    ]);
    $informeId = (int) $pdo->lastInsertId();

    http_response_code(201);
    echo json_encode(
        ['ok' => true, 'informe_id' => $informeId],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );

} catch (Throwable $e) {
    error_log('PREVERIX api/informe: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(
        ['error' => 'Error interno al guardar el informe.'],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
}
