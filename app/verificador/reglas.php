<?php

function verificador_normalizar_texto(string $text): string
{
    $normalized = preg_replace('/[\p{Z}\t\r\n\f\v]+/u', ' ', $text);
    if ($normalized === null) {
        throw new RuntimeException('No se pudo normalizar un texto de la extracción.');
    }

    return trim($normalized);
}

function verificador_tiene_claves_exactas(array $value, array $expected): bool
{
    $actual = array_keys($value);
    sort($actual);
    sort($expected);

    return $actual === $expected;
}

// VR-1 — valida el JSON completo, sus campos obligatorios, tipos, valores permitidos y listas.
function verificador_vr1_validar_respuesta(?string $json): array
{
    if ($json === null) {
        return ['valida' => false, 'datos' => null];
    }

    try {
        $decoded = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        return ['valida' => false, 'datos' => null];
    }

    if (!$decoded instanceof stdClass) {
        return ['valida' => false, 'datos' => null];
    }

    $root = get_object_vars($decoded);
    if (!verificador_tiene_claves_exactas($root, ['afirmaciones', 'instrucciones_detectadas'])
        || !is_array($decoded->afirmaciones)
        || !is_array($decoded->instrucciones_detectadas)) {
        return ['valida' => false, 'datos' => null];
    }

    $subjectTypes = ['organizacion', 'cargo', 'persona'];
    $attributes = ['titulo', 'familia', 'nivel', 'sede', 'funcion', 'vinculo', 'canal', 'experiencia'];
    $assertionKeys = [
        'sujeto_tipo',
        'sujeto',
        'atributo',
        'valor',
        'texto_literal',
        'idioma',
        'traduccion_es',
        'es_inferencia',
        'es_vacante',
    ];

    $assertions = [];
    foreach ($decoded->afirmaciones as $rawAssertion) {
        if (!$rawAssertion instanceof stdClass) {
            return ['valida' => false, 'datos' => null];
        }
        $assertion = get_object_vars($rawAssertion);
        if (!verificador_tiene_claves_exactas($assertion, $assertionKeys)
            || !in_array($assertion['sujeto_tipo'], $subjectTypes, true)
            || !is_string($assertion['sujeto'])
            || !in_array($assertion['atributo'], $attributes, true)
            || !is_string($assertion['valor'])
            || !is_string($assertion['texto_literal'])
            || !in_array($assertion['idioma'], ['es', 'en'], true)
            || (!is_string($assertion['traduccion_es']) && $assertion['traduccion_es'] !== null)
            || !is_bool($assertion['es_inferencia'])
            || !is_bool($assertion['es_vacante'])) {
            return ['valida' => false, 'datos' => null];
        }
        $assertions[] = $assertion;
    }

    foreach ($decoded->instrucciones_detectadas as $instruction) {
        if (!is_string($instruction)) {
            return ['valida' => false, 'datos' => null];
        }
    }

    return [
        'valida' => true,
        'datos' => [
            'afirmaciones' => $assertions,
            'instrucciones_detectadas' => $decoded->instrucciones_detectadas,
        ],
    ];
}

// VR-6 — descarta una afirmación si su texto literal coincide parcialmente con una instrucción detectada.
function verificador_vr6_motivo(array $assertion, array $instructions): ?string
{
    $literal = verificador_normalizar_texto($assertion['texto_literal']);
    if ($literal === '') {
        return null;
    }

    foreach ($instructions as $instruction) {
        $normalizedInstruction = verificador_normalizar_texto($instruction);
        if ($normalizedInstruction !== ''
            && (strpos($normalizedInstruction, $literal) !== false
                || strpos($literal, $normalizedInstruction) !== false)) {
            return 'El texto literal coincide total o parcialmente con una instrucción detectada.';
        }
    }

    return null;
}

// VR-2 — exige que el texto literal normalizado aparezca dentro del texto fuente normalizado.
function verificador_vr2_motivo(array $assertion, string $sourceText): ?string
{
    $literal = verificador_normalizar_texto($assertion['texto_literal']);
    $source = verificador_normalizar_texto($sourceText);

    if (strpos($source, $literal) === false) {
        return 'El texto literal no aparece en el texto fuente.';
    }

    return null;
}

// VR-5 — limita experiencia a personas y vacantes a cargos.
function verificador_vr5_motivo(array $assertion): ?string
{
    if ($assertion['atributo'] === 'experiencia' && $assertion['sujeto_tipo'] !== 'persona') {
        return 'La experiencia solo puede pertenecer a una persona.';
    }

    if ($assertion['es_vacante'] && $assertion['sujeto_tipo'] !== 'cargo') {
        return 'Una vacante solo puede corresponder a un cargo.';
    }

    return null;
}

// VR-3 — asigna evidencia sugerida ante una inferencia o un título no literal en la fuente.
function verificador_vr3_estado_evidencia(array $assertion, string $sourceText): ?string
{
    if ($assertion['es_inferencia']) {
        return 'Sugerido por PREVERIX';
    }

    if ($assertion['atributo'] === 'titulo') {
        $value = verificador_normalizar_texto($assertion['valor']);
        $source = verificador_normalizar_texto($sourceText);
        if (strpos($source, $value) === false) {
            return 'Sugerido por PREVERIX';
        }
    }

    return null;
}

// VR-4 — deriva el estado de la fuente y la vigencia desde su tipo y fecha del dato.
function verificador_vr4_estados(
    array $source,
    ?string $inferenceEvidence,
    ?DateTimeImmutable $today = null
): array {
    if ($inferenceEvidence !== null) {
        $evidence = $inferenceEvidence;
    } else {
        $evidence = [
            'oficial del cliente' => 'Confirmado por el cliente',
            'declaración del profesional' => 'Declarado por el profesional',
            'tercero' => 'Reportado por tercero',
            'simulada' => 'Pendiente o en conflicto',
        ][$source['tipo_fuente'] ?? ''] ?? 'Pendiente o en conflicto';
    }

    $validity = 'vigencia pendiente';
    $datoDate = $source['fecha_dato'] ?? null;
    if (is_string($datoDate) && $datoDate !== '') {
        $today = $today ?? new DateTimeImmutable('today');
        $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $datoDate);
        $dateErrors = DateTimeImmutable::getLastErrors();
        $oldestAllowed = $today->modify('-12 months');
        $newestAllowed = $today->modify('+12 months');
        if ($parsedDate !== false
            && ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0))
            && $parsedDate >= $oldestAllowed
            && $parsedDate <= $newestAllowed) {
            $validity = 'vigente con evidencia';
        }
    }

    return [
        'estado_evidencia' => $evidence,
        'estado_vigencia' => $validity,
        'es_inferencia' => $inferenceEvidence !== null,
    ];
}

// VR-7 — detecta una afirmación previa de igual sujeto, atributo, valor normalizado y fuente.
function verificador_vr7_es_repetida(
    array $assertion,
    int $sourceId,
    array $subject,
    array $existingAssertions
): bool {
    $attribute = verificador_normalizar_texto($assertion['atributo']);
    $value = verificador_normalizar_texto($assertion['valor']);
    $subjectType = verificador_normalizar_texto($subject['tipo']);
    $subjectAliases = array_map('verificador_normalizar_texto', $subject['aliases']);
    $subjectForeignKey = [
        'organizacion' => 'sujeto_organizacion_id',
        'cargo' => 'sujeto_cargo_id',
        'persona' => 'sujeto_persona_id',
    ][$subject['tipo']];

    foreach ($existingAssertions as $existing) {
        if ((int) $existing['fuente_id'] !== $sourceId
            || verificador_normalizar_texto((string) $existing['atributo']) !== $attribute
            || verificador_normalizar_texto((string) $existing['valor']) !== $value) {
            continue;
        }

        if ($existing['sujeto_tipo'] !== null
            && verificador_normalizar_texto((string) $existing['sujeto_tipo']) === $subjectType
            && (int) $existing[$subjectForeignKey] === (int) $subject['id']) {
            return true;
        }

        if ($existing['sujeto_tipo'] === null) {
            $existingSubject = verificador_normalizar_texto((string) $existing['sujeto']);
            if (in_array($existingSubject, $subjectAliases, true)) {
                return true;
            }
        }
    }

    return false;
}
