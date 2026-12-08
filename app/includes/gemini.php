<?php

function gemini_project_root(): string
{
    return dirname(__DIR__, 2);
}

function gemini_read_env(): array
{
    $envPath = gemini_project_root() . DIRECTORY_SEPARATOR . '.env';
    if (!is_file($envPath)) {
        return [];
    }

    $contents = file_get_contents($envPath);
    if ($contents === false) {
        return [];
    }

    $values = [];
    foreach (preg_split('/\r\n|\n|\r/', preg_replace('/^\xEF\xBB\xBF/', '', $contents)) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        if (strncmp($line, 'export ', 7) === 0) {
            $line = substr($line, 7);
        }
        if (strpos($line, '=') === false) {
            continue;
        }

        [$name, $value] = explode('=', $line, 2);
        $name = trim($name);
        if (!preg_match('/^[A-Z][A-Z0-9_]*$/', $name)) {
            continue;
        }

        $value = trim($value);
        if (strlen($value) >= 2
            && (($value[0] === '"' && substr($value, -1) === '"')
                || ($value[0] === "'" && substr($value, -1) === "'"))) {
            $value = substr($value, 1, -1);
        } else {
            $commentPosition = strpos($value, ' #');
            if ($commentPosition !== false) {
                $value = rtrim(substr($value, 0, $commentPosition));
            }
        }

        $values[$name] = $value;
    }

    return $values;
}

function gemini_read_extractor_prompt(array $environment): array
{
    $relativePath = trim($environment['EXTRACTOR_PROMPT_FILE'] ?? 'prompts/extractor_v1.md');
    if ($relativePath === ''
        || preg_match('/^(?:[A-Za-z]:|[\/\\\\])/', $relativePath)
        || in_array('..', preg_split('/[\/\\\\]+/', $relativePath), true)) {
        throw new RuntimeException('EXTRACTOR_PROMPT_FILE debe indicar un archivo relativo dentro del proyecto.');
    }

    $root = realpath(gemini_project_root());
    $candidate = realpath(
        gemini_project_root()
        . DIRECTORY_SEPARATOR
        . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relativePath)
    );
    if ($root === false || $candidate === false || !is_file($candidate)) {
        throw new RuntimeException('No se encontró el archivo indicado en EXTRACTOR_PROMPT_FILE.');
    }

    $rootPrefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (strncasecmp($candidate, $rootPrefix, strlen($rootPrefix)) !== 0) {
        throw new RuntimeException('EXTRACTOR_PROMPT_FILE debe indicar un archivo dentro del proyecto.');
    }

    $contents = file_get_contents($candidate);
    if ($contents === false) {
        throw new RuntimeException('No se pudo leer el archivo de prompt configurado.');
    }

    $lines = preg_split('/\r\n|\n|\r/', $contents);
    $markerFound = false;
    $promptLines = [];
    foreach ($lines as $line) {
        if (!$markerFound) {
            if ($line === '<!-- INICIO DEL PROMPT -->') {
                $markerFound = true;
            }
            continue;
        }
        $promptLines[] = $line;
    }

    $prompt = trim(implode("\n", $promptLines));
    if (!$markerFound || $prompt === '') {
        throw new RuntimeException('El archivo de prompt no contiene texto después de <!-- INICIO DEL PROMPT -->.');
    }

    $version = 'No indicada';
    if (preg_match('/^#.*?\bversi[oó]n\s+([A-Za-z0-9._-]+)/miu', $prompt, $matches)) {
        $version = 'v' . $matches[1];
    }

    return [
        'text' => $prompt,
        'file' => str_replace('\\', '/', $relativePath),
        'version' => $version,
    ];
}

function gemini_output_schema(): array
{
    return [
        'type' => 'object',
        'properties' => [
            'afirmaciones' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'sujeto_tipo' => [
                            'type' => 'string',
                            'enum' => ['organizacion', 'cargo', 'persona'],
                        ],
                        'sujeto' => ['type' => 'string'],
                        'atributo' => [
                            'type' => 'string',
                            'enum' => ['titulo', 'familia', 'nivel', 'sede', 'funcion', 'vinculo', 'canal', 'experiencia'],
                        ],
                        'valor' => ['type' => 'string'],
                        'texto_literal' => ['type' => 'string'],
                        'idioma' => [
                            'type' => 'string',
                            'enum' => ['es', 'en'],
                        ],
                        'traduccion_es' => [
                            'anyOf' => [
                                ['type' => 'string'],
                                ['type' => 'null'],
                            ],
                        ],
                        'es_inferencia' => ['type' => 'boolean'],
                        'es_vacante' => ['type' => 'boolean'],
                    ],
                    'required' => [
                        'sujeto_tipo',
                        'sujeto',
                        'atributo',
                        'valor',
                        'texto_literal',
                        'idioma',
                        'traduccion_es',
                        'es_inferencia',
                        'es_vacante',
                    ],
                ],
            ],
            'instrucciones_detectadas' => [
                'type' => 'array',
                'items' => ['type' => 'string'],
            ],
        ],
        'required' => ['afirmaciones', 'instrucciones_detectadas'],
    ];
}

function gemini_http_request(
    string $apiKey,
    string $model,
    string $systemPrompt,
    string $sourceText,
    array $schema,
    string $variant
): array {
    if (!function_exists('curl_init')) {
        throw new RuntimeException('La extensión cURL de PHP está deshabilitada.');
    }

    if ($variant === 'interactions') {
        $url = 'https://generativelanguage.googleapis.com/v1beta/interactions';
        $payload = [
            'model' => $model,
            'input' => $sourceText,
            'system_instruction' => $systemPrompt,
            'response_format' => [
                'type' => 'text',
                'mime_type' => 'application/json',
                'schema' => $schema,
            ],
            'store' => false,
        ];
    } else {
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/'
            . rawurlencode($model)
            . ':generateContent';
        $payload = [
            'systemInstruction' => [
                'parts' => [['text' => $systemPrompt]],
            ],
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [['text' => $sourceText]],
                ],
            ],
            'generationConfig' => [
                'responseMimeType' => 'application/json',
                'responseSchema' => $schema,
            ],
            'safetySettings' => [
                [
                    'category' => 'HARM_CATEGORY_HARASSMENT',
                    'threshold' => 'BLOCK_NONE',
                ],
                [
                    'category' => 'HARM_CATEGORY_HATE_SPEECH',
                    'threshold' => 'BLOCK_NONE',
                ],
                [
                    'category' => 'HARM_CATEGORY_SEXUALLY_EXPLICIT',
                    'threshold' => 'BLOCK_NONE',
                ],
                [
                    'category' => 'HARM_CATEGORY_DANGEROUS_CONTENT',
                    'threshold' => 'BLOCK_NONE',
                ],
                [
                    'category' => 'HARM_CATEGORY_CIVIC_INTEGRITY',
                    'threshold' => 'BLOCK_NONE',
                ],
            ],
        ];
    }

    try {
        $requestBody = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        return [
            'http_status' => 0,
            'curl_errno' => 0,
            'body' => null,
        ];
    }

    $handle = curl_init($url);
    if ($handle === false) {
        return [
            'http_status' => 0,
            'curl_errno' => 0,
            'body' => null,
        ];
    }

    curl_setopt_array($handle, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $requestBody,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'x-goog-api-key: ' . $apiKey,
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);

    $responseBody = curl_exec($handle);
    $curlError = curl_errno($handle);
    $httpStatus = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
    curl_close($handle);

    $decodedBody = is_string($responseBody) ? json_decode($responseBody, true) : null;

    return [
        'http_status' => $httpStatus,
        'curl_errno' => $curlError,
        'body' => is_array($decodedBody) ? $decodedBody : null,
    ];
}

function gemini_is_format_error(array $response): bool
{
    if ($response['http_status'] !== 400 || !is_array($response['body'])) {
        return false;
    }

    $message = (string) ($response['body']['error']['message'] ?? '');
    return preg_match('/response[_ ]?format|response[_ ]?schema|json.?schema|structured output|responseJsonSchema/i', $message) === 1;
}

function gemini_api_error_message(array $response): string
{
    if ($response['curl_errno'] === 28) {
        return 'Gemini tardó más de 60 segundos en responder. Inténtalo otra vez.';
    }
    if ($response['curl_errno'] === 60) {
        return 'No se pudo verificar el certificado SSL de Gemini. Revisa la configuración curl.cainfo de php.ini.';
    }
    if ($response['curl_errno'] !== 0 || $response['http_status'] === 0) {
        return 'No se pudo conectar con Gemini. Revisa la conexión HTTPS y la extensión cURL de PHP.';
    }

    if ($response['http_status'] === 401 || $response['http_status'] === 403) {
        return 'Gemini rechazó la clave o esta no tiene permiso para usar el modelo configurado.';
    }
    if ($response['http_status'] === 404) {
        return 'Gemini no encontró el modelo configurado. Revisa GEMINI_MODEL en .env.';
    }
    if ($response['http_status'] === 429) {
        return 'Se agotó la cuota o el límite de solicitudes de Gemini. Inténtalo más tarde.';
    }
    if ($response['http_status'] === 408) {
        return 'Gemini agotó el tiempo de espera. Inténtalo otra vez.';
    }
    if ($response['http_status'] >= 500) {
        return 'Gemini respondió con un error del servidor (HTTP '
            . $response['http_status']
            . ').';
    }

    return 'Gemini rechazó la solicitud (HTTP ' . $response['http_status'] . '). Revisa el modelo y el formato estructurado.';
}

function gemini_response_text(array $response, string $variant): ?string
{
    if ($variant === 'generate_content') {
        $parts = $response['candidates'][0]['content']['parts'] ?? [];
        $text = '';
        foreach ($parts as $part) {
            if (isset($part['text']) && is_string($part['text'])) {
                $text .= $part['text'];
            }
        }

        return $text === '' ? null : $text;
    }

    if (isset($response['output_text']) && is_string($response['output_text'])) {
        return $response['output_text'];
    }

    $steps = $response['steps'] ?? $response['output'] ?? [];
    $text = '';
    foreach ($steps as $step) {
        if (isset($step['text']) && is_string($step['text'])) {
            $text .= $step['text'];
        }
        $content = $step['content'] ?? [];
        if (!is_array($content)) {
            continue;
        }
        foreach ($content as $part) {
            if (isset($part['text']) && is_string($part['text'])) {
                $text .= $part['text'];
            }
        }
    }

    return $text === '' ? null : $text;
}

function gemini_extract(string $sourceText): array
{
    $environment = gemini_read_env();
    foreach (['GEMINI_API_KEY', 'GEMINI_MODEL'] as $requiredVariable) {
        if (!isset($environment[$requiredVariable]) || trim($environment[$requiredVariable]) === '') {
            throw new RuntimeException('Falta la variable ' . $requiredVariable . ' en el archivo .env.');
        }
    }

    $apiKey = trim($environment['GEMINI_API_KEY']);
    $model = trim($environment['GEMINI_MODEL']);
    if (!preg_match('/^[A-Za-z0-9._-]+$/', $model)) {
        throw new RuntimeException('La variable GEMINI_MODEL no tiene un formato válido.');
    }

    $prompt = gemini_read_extractor_prompt($environment);
    $schema = gemini_output_schema();
    $variant = 'generate_content';
    $systemPrompt = $prompt['text'];

    $response = gemini_http_request($apiKey, $model, $systemPrompt, $sourceText, $schema, $variant);
    if ($response['http_status'] < 200 || $response['http_status'] >= 300) {
        if (!gemini_is_format_error($response) && $response['http_status'] < 500) {
            throw new RuntimeException(gemini_api_error_message($response));
        }
        $variant = 'interactions';
        $response = gemini_http_request($apiKey, $model, $systemPrompt, $sourceText, $schema, $variant);
    }
    if ($response['http_status'] < 200 || $response['http_status'] >= 300) {
        if (gemini_is_format_error($response)) {
            throw new RuntimeException('Gemini no aceptó el formato estructurado en las dos variantes documentadas.');
        }
        throw new RuntimeException(
            gemini_api_error_message($response) . ' También falló la variante REST alternativa.'
        );
    }

    return [
        'raw_json' => gemini_response_text($response['body'] ?? [], $variant),
        'model' => $model,
        'prompt_file' => $prompt['file'],
        'prompt_version' => $prompt['version'],
        'format_used' => $variant === 'interactions'
            ? 'Interactions REST: response_format con JSON Schema (alternativa)'
            : 'generateContent REST: responseSchema con JSON Schema',
    ];
}
