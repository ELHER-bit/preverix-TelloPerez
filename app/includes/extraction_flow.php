<?php
require_once dirname(__DIR__) . '/verificador/reglas.php';

function extraer_respuesta_verificada(callable $apiCall): array
{
    $result = $apiCall();
    $validation = verificador_vr1_validar_respuesta($result['raw_json'] ?? null);

    if (!$validation['valida']) {
        $result = $apiCall();
        $validation = verificador_vr1_validar_respuesta($result['raw_json'] ?? null);
    }

    if (!$validation['valida']) {
        throw new RuntimeException('La respuesta volvió a incumplir VR-1. No se guardó ninguna extracción.');
    }

    $result['data'] = $validation['datos'];

    return $result;
}
