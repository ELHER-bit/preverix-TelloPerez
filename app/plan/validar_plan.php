<?php
/**
 * Validación estructural pura del plan R01 (esquema oficial sección 4.3).
 *
 * Esta capa NO toca la base de datos ni ninguna API externa.
 * Recibe arrays en memoria y devuelve un array de mensajes de error.
 *
 * La capa de BD (verificar que expediente_id exista y que cada AF-NNNN
 * exista en afirmacion) vive en app/plan.php → validate_plan_oficial().
 *
 * Enmienda (Día 5):
 *   Antes: toda la validación del plan estaba inline en app/plan.php y
 *          acoplada a PDO, impidiendo probarla sin base de datos.
 *   Ahora: la lógica estructural pura se extrae aquí y app/plan.php la
 *          reutiliza; el comportamiento de la aplicación web es idéntico.
 */

declare(strict_types=1);

/** Valores permitidos para el campo "pertinencia". */
const PLAN_PERTINENCIAS = ['alta', 'media', 'baja'];

/** Los 7 estados de evidencia exactos reconocidos por PREVERIX. */
const PLAN_CONFIANZAS = [
    'Confirmado por el cliente',
    'Declarado por el profesional',
    'Corroborado por fuentes independientes',
    'Reportado por tercero',
    'Sugerido por PREVERIX',
    'Pendiente o en conflicto',
    'Validado por el usuario',
];

/** Texto exacto e invariable de la advertencia del plan R01. */
const PLAN_ADVERTENCIA_EXACTA = 'El plan no garantiza una solicitud de cotización.';

/** Las 8 claves que debe tener cada objeto de plan_r01[]. */
const PLAN_PASO_CLAVES = [
    'paso', 'accion', 'cargo_o_canal',
    'pertinencia', 'confianza',
    'afirmaciones_citadas', 'es_verificacion', 'simulado',
];

/**
 * Valida la estructura del JSON del plan R01 sin consultar la base de datos.
 *
 * Lo que esta función SÍ valida:
 *   - Claves raíz obligatorias.
 *   - expediente_id: entero positivo (existencia en BD queda para la capa superior).
 *   - advertencia: cadena exacta.
 *   - vacios_que_limitan_el_plan: lista.
 *   - plan_r01: lista de 5 a 8 pasos.
 *   - Cada paso: 8 claves exactas, tipos, longitudes y vocabularios controlados.
 *   - pertinencia y confianza no están mezclados.
 *   - Formato AF-NNNN de cada código en afirmaciones_citadas
 *     (existencia en BD queda para la capa superior).
 *
 * @param array  $plan          Array PHP ya decodificado del JSON del agente.
 * @param array &$pasosLimpios  Se rellena con los pasos si no hay errores.
 *
 * @return string[]  Lista de mensajes de error; vacía si el plan es válido.
 */
function plan_validar_estructura(array $plan, array &$pasosLimpios = []): array
{
    $errores    = [];
    $pasosLimpios = [];

    /* ── 1. Claves raíz ──────────────────────────────────────────────────── */
    foreach (['expediente_id', 'plan_r01', 'vacios_que_limitan_el_plan', 'advertencia'] as $clave) {
        if (!array_key_exists($clave, $plan)) {
            $errores[] = "Falta la clave raíz obligatoria «{$clave}».";
        }
    }
    if (!empty($errores)) {
        return $errores;
    }

    /* ── 2. expediente_id: entero positivo ───────────────────────────────── */
    if (!is_int($plan['expediente_id']) || $plan['expediente_id'] <= 0) {
        $errores[] = '«expediente_id» debe ser un entero positivo (recibido: '
            . json_encode($plan['expediente_id']) . ').';
        return $errores;
    }

    /* ── 3. advertencia exacta ───────────────────────────────────────────── */
    if ($plan['advertencia'] !== PLAN_ADVERTENCIA_EXACTA) {
        $errores[] = '«advertencia» debe ser exactamente: "' . PLAN_ADVERTENCIA_EXACTA . '" '
            . '(recibido: ' . json_encode($plan['advertencia']) . ').';
    }

    /* ── 4. vacios_que_limitan_el_plan: lista indexada ───────────────────── */
    $vacios = $plan['vacios_que_limitan_el_plan'];
    if (!is_array($vacios) || (!empty($vacios) && array_keys($vacios) !== range(0, count($vacios) - 1))) {
        $errores[] = '«vacios_que_limitan_el_plan» debe ser una lista (array JSON).';
    }

    /* ── 5. plan_r01: lista de 5 a 8 pasos ──────────────────────────────── */
    $pasos = $plan['plan_r01'];
    if (!is_array($pasos) || (!empty($pasos) && array_keys($pasos) !== range(0, count($pasos) - 1))) {
        $errores[] = '«plan_r01» debe ser una lista (array JSON).';
        return $errores;
    }
    $numPasos = count($pasos);
    if ($numPasos < 5 || $numPasos > 8) {
        $errores[] = "«plan_r01» debe tener entre 5 y 8 pasos (tiene {$numPasos}).";
    }

    /* ── 6. Validar cada paso ────────────────────────────────────────────── */
    foreach ($pasos as $i => $paso) {
        $num = $i + 1;

        if (!is_array($paso)) {
            $errores[] = "El paso #{$num} no es un objeto.";
            continue;
        }

        /* 6a. Las 8 claves exactas */
        $ausentes = [];
        foreach (PLAN_PASO_CLAVES as $clave) {
            if (!array_key_exists($clave, $paso)) {
                $ausentes[] = $clave;
            }
        }
        if (!empty($ausentes)) {
            $errores[] = "Paso #{$num}: faltan las claves «" . implode('», «', $ausentes) . "».";
            $pasosLimpios[] = $paso;
            continue;
        }

        /* 6b. paso: entero positivo */
        if (!is_int($paso['paso']) || $paso['paso'] <= 0) {
            $errores[] = "Paso #{$num}: «paso» debe ser un entero positivo.";
        }

        /* 6c. accion: cadena ≤ 255 caracteres */
        if (!is_string($paso['accion']) || mb_strlen($paso['accion'], 'UTF-8') > 255) {
            $errores[] = "Paso #{$num}: «accion» debe ser una cadena de hasta 255 caracteres.";
        }

        /* 6d. cargo_o_canal: cadena no vacía */
        if (!is_string($paso['cargo_o_canal']) || trim($paso['cargo_o_canal']) === '') {
            $errores[] = "Paso #{$num}: «cargo_o_canal» debe ser una cadena no vacía.";
        }

        /* 6e. pertinencia: solo alta | media | baja */
        if (!in_array($paso['pertinencia'], PLAN_PERTINENCIAS, true)) {
            $errores[] = "Paso #{$num}: «pertinencia» debe ser \"alta\", \"media\" o \"baja\" "
                . '(recibido: ' . json_encode($paso['pertinencia']) . ').';
        }

        /* 6f. confianza: uno de los 7 estados de evidencia */
        if (!in_array($paso['confianza'], PLAN_CONFIANZAS, true)) {
            $errores[] = "Paso #{$num}: «confianza» debe ser uno de los 7 estados de evidencia del sistema "
                . '(recibido: ' . json_encode($paso['confianza']) . ').';
        }

        /* 6g. Detección de campos mezclados */
        if (in_array($paso['pertinencia'], PLAN_CONFIANZAS, true)) {
            $errores[] = "Paso #{$num}: «pertinencia» contiene un estado de evidencia; los campos están mezclados.";
        }
        if (in_array($paso['confianza'], PLAN_PERTINENCIAS, true)) {
            $errores[] = "Paso #{$num}: «confianza» contiene un valor de pertinencia; los campos están mezclados.";
        }

        /* 6h. es_verificacion y simulado: booleanos */
        if (!is_bool($paso['es_verificacion'])) {
            $errores[] = "Paso #{$num}: «es_verificacion» debe ser un booleano (true o false).";
        }
        if (!is_bool($paso['simulado'])) {
            $errores[] = "Paso #{$num}: «simulado» debe ser un booleano (true o false).";
        }

        /* 6i. afirmaciones_citadas: lista no vacía con formato AF-NNNN */
        $citadas = $paso['afirmaciones_citadas'];
        if (!is_array($citadas) || count($citadas) === 0) {
            $errores[] = "Paso #{$num}: «afirmaciones_citadas» debe ser una lista no vacía.";
            $pasosLimpios[] = $paso;
            continue;
        }
        foreach ($citadas as $codigo) {
            if (!is_string($codigo) || !preg_match('/^AF-\d{4}$/', $codigo)) {
                $errores[] = "Paso #{$num}: el código " . json_encode($codigo)
                    . " no tiene el formato AF-NNNN.";
            }
        }

        $pasosLimpios[] = $paso;
    }

    return $errores;
}

/**
 * Elimina cercas de código Markdown (```json … ```) y devuelve JSON puro.
 */
function plan_limpiar_cercas(string $texto): string
{
    $texto = trim($texto);
    if (preg_match('/^```(?:json)?\s*([\s\S]*?)\s*```$/i', $texto, $m)) {
        return trim($m[1]);
    }
    return $texto;
}
