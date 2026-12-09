<?php
require_once __DIR__ . '/reglas.php';

function verificador_cargar_fuente(PDO $pdo, int $sourceId): array
{
    $statement = $pdo->prepare(
        'SELECT fuente_id, codigo, es_simulada, tipo_fuente, documento,
                fecha_consulta, fecha_dato
         FROM fuente
         WHERE fuente_id = :fuente_id
         FOR UPDATE'
    );
    $statement->execute(['fuente_id' => $sourceId]);
    $source = $statement->fetch();
    if ($source === false) {
        throw new RuntimeException('La fuente seleccionada ya no existe.');
    }

    return $source;
}

function verificador_cargar_organizacion(PDO $pdo): array
{
    $statement = $pdo->prepare(
        'SELECT o.organizacion_id, o.razon_social, o.nombre_comercial
         FROM expediente e
         INNER JOIN organizacion o ON o.organizacion_id = e.organizacion_id
         ORDER BY e.expediente_id
         LIMIT 1
         FOR UPDATE'
    );
    $statement->execute();
    $organization = $statement->fetch();
    if ($organization === false) {
        throw new RuntimeException('El expediente no tiene una organización registrada.');
    }

    return $organization;
}

function verificador_generar_codigo(PDO $pdo, string $entityType): string
{
    if ($entityType === 'cargo') {
        $prefix = 'DEMO-CARGO-';
        $statement = $pdo->prepare(
            'SELECT codigo
             FROM cargo
             WHERE codigo LIKE :pattern
             FOR UPDATE'
        );
    } elseif ($entityType === 'persona') {
        $prefix = 'DEMO-PERSONA-';
        $statement = $pdo->prepare(
            'SELECT identificador AS codigo
             FROM persona
             WHERE identificador LIKE :pattern
             FOR UPDATE'
        );
    } else {
        throw new RuntimeException('Tipo de registro simulado no permitido.');
    }

    $statement->execute(['pattern' => $prefix . '%']);
    $highest = 0;
    foreach ($statement->fetchAll() as $row) {
        if (preg_match('/^' . preg_quote($prefix, '/') . '([0-9]+)$/D', (string) $row['codigo'], $matches) === 1) {
            $highest = max($highest, (int) $matches[1]);
        }
    }

    return $prefix . sprintf('%02d', $highest + 1);
}

function verificador_buscar_cargo(
    PDO $pdo,
    int $organizationId,
    bool $simulated,
    array $names
): ?array {
    $statement = $pdo->prepare(
        'SELECT cargo_id, codigo, es_simulada, titulo_original, idioma, traduccion
         FROM cargo
         WHERE organizacion_id = :organizacion_id
         ORDER BY cargo_id
         FOR UPDATE'
    );
    $statement->execute(['organizacion_id' => $organizationId]);

    $normalizedNames = array_map('verificador_normalizar_texto', $names);
    $fallback = null;
    foreach ($statement->fetchAll() as $cargo) {
        $candidates = [(string) $cargo['titulo_original']];
        if ($cargo['codigo'] !== null) {
            $candidates[] = (string) $cargo['codigo'];
        }
        foreach ($candidates as $candidate) {
            if (in_array(verificador_normalizar_texto($candidate), $normalizedNames, true)) {
                if ((int) $cargo['es_simulada'] === ($simulated ? 1 : 0)) {
                    return $cargo;
                }
                $fallback = $cargo;
            }
        }
    }

    return $simulated ? null : $fallback;
}

function verificador_buscar_persona(PDO $pdo, bool $simulated, string $name): ?array
{
    $statement = $pdo->prepare(
        'SELECT persona_id, identificador, nombre_ficticio, es_simulada
         FROM persona
         ORDER BY persona_id
         FOR UPDATE'
    );
    $statement->execute();
    $normalizedName = verificador_normalizar_texto($name);
    $fallback = null;

    foreach ($statement->fetchAll() as $persona) {
        $candidates = [(string) $persona['identificador']];
        if ($persona['nombre_ficticio'] !== null) {
            $candidates[] = (string) $persona['nombre_ficticio'];
        }
        foreach ($candidates as $candidate) {
            if (verificador_normalizar_texto($candidate) === $normalizedName) {
                if ((int) $persona['es_simulada'] === ($simulated ? 1 : 0)) {
                    return $persona;
                }
                $fallback = $persona;
            }
        }
    }

    return $simulated ? null : $fallback;
}

function verificador_buscar_sujeto(
    PDO $pdo,
    array $assertion,
    array $source,
    array $organization
): array {
    if ($assertion['sujeto_tipo'] === 'organizacion') {
        return [
            'tipo' => 'organizacion',
            'id' => (int) $organization['organizacion_id'],
            'identificador' => (string) $organization['razon_social'],
            'etiqueta' => (string) $organization['nombre_comercial'],
            'aliases' => [(string) $organization['razon_social'], $assertion['sujeto']],
            'registro' => $organization,
        ];
    }

    $simulated = (int) $source['es_simulada'] === 1;
    if ($assertion['sujeto_tipo'] === 'cargo') {
        $title = $assertion['atributo'] === 'titulo'
            ? $assertion['valor']
            : $assertion['sujeto'];
        $names = [$assertion['sujeto'], $title];
        $cargo = verificador_buscar_cargo(
            $pdo,
            (int) $organization['organizacion_id'],
            $simulated,
            $names
        );
        if ($cargo === null) {
            return [
                'tipo' => 'cargo',
                'id' => null,
                'identificador' => null,
                'etiqueta' => $title,
                'aliases' => $names,
                'registro' => null,
                'titulo_nuevo' => $title,
            ];
        }

        $id = (int) $cargo['cargo_id'];
        $identifier = $cargo['codigo'] ?? 'CARGO:' . $id;
        return [
            'tipo' => 'cargo',
            'id' => $id,
            'identificador' => (string) $identifier,
            'etiqueta' => (string) $cargo['titulo_original'],
            'aliases' => [
                (string) $cargo['titulo_original'],
                (string) $identifier,
                $assertion['sujeto'],
            ],
            'registro' => $cargo,
            'titulo_nuevo' => null,
        ];
    }

    $persona = verificador_buscar_persona($pdo, $simulated, $assertion['sujeto']);
    if ($persona === null) {
        return [
            'tipo' => 'persona',
            'id' => null,
            'identificador' => null,
            'etiqueta' => $assertion['sujeto'],
            'aliases' => [$assertion['sujeto']],
            'registro' => null,
        ];
    }

    return [
        'tipo' => 'persona',
        'id' => (int) $persona['persona_id'],
        'identificador' => (string) $persona['identificador'],
        'etiqueta' => (string) ($persona['nombre_ficticio'] ?? $persona['identificador']),
        'aliases' => [
            (string) $persona['identificador'],
            (string) ($persona['nombre_ficticio'] ?? ''),
            $assertion['sujeto'],
        ],
        'registro' => $persona,
    ];
}

function verificador_crear_cargo(
    PDO $pdo,
    int $organizationId,
    array $source,
    string $title,
    string $language,
    ?string $translation
): array {
    $simulated = (int) $source['es_simulada'] === 1;
    $code = $simulated ? verificador_generar_codigo($pdo, 'cargo') : null;
    $statement = $pdo->prepare(
        'INSERT INTO cargo (
            organizacion_id, codigo, es_simulada, titulo_original, idioma,
            traduccion, familia_funcional, nivel
         ) VALUES (
            :organizacion_id, :codigo, :es_simulada, :titulo_original, :idioma,
            :traduccion, NULL, NULL
         )'
    );
    $statement->execute([
        'organizacion_id' => $organizationId,
        'codigo' => $code,
        'es_simulada' => $simulated ? 1 : 0,
        'titulo_original' => $title,
        'idioma' => $language,
        'traduccion' => $translation,
    ]);
    $id = (int) $pdo->lastInsertId();

    return [
        'tipo' => 'cargo',
        'id' => $id,
        'identificador' => $code ?? 'CARGO:' . $id,
        'etiqueta' => $title,
        'aliases' => [$title, $code ?? 'CARGO:' . $id],
        'registro' => null,
    ];
}

function verificador_resolver_sujeto(
    PDO $pdo,
    array $subject,
    array $assertion,
    array $source,
    array $organization
): array {
    if ($subject['id'] !== null) {
        return $subject;
    }

    if ($subject['tipo'] === 'cargo') {
        return verificador_crear_cargo(
            $pdo,
            (int) $organization['organizacion_id'],
            $source,
            (string) $subject['titulo_nuevo'],
            $assertion['idioma'],
            $assertion['traduccion_es']
        );
    }

    $simulated = (int) $source['es_simulada'] === 1;
    $identifier = $simulated
        ? verificador_generar_codigo($pdo, 'persona')
        : (string) $assertion['sujeto'];
    $statement = $pdo->prepare(
        'INSERT INTO persona (
            fuente_id, identificador, nombre_ficticio, es_simulada
         ) VALUES (
            :fuente_id, :identificador, :nombre_ficticio, :es_simulada
         )'
    );
    $statement->execute([
        'fuente_id' => (int) $source['fuente_id'],
        'identificador' => $identifier,
        'nombre_ficticio' => $assertion['sujeto'],
        'es_simulada' => $simulated ? 1 : 0,
    ]);
    $id = (int) $pdo->lastInsertId();

    return [
        'tipo' => 'persona',
        'id' => $id,
        'identificador' => $identifier,
        'etiqueta' => $assertion['sujeto'],
        'aliases' => [$identifier, $assertion['sujeto']],
        'registro' => null,
    ];
}

function verificador_resolver_cargo_de_vinculo(
    PDO $pdo,
    array $assertion,
    array $source,
    array $organization
): array {
    $title = (string) $assertion['valor'];
    $cargo = verificador_buscar_cargo(
        $pdo,
        (int) $organization['organizacion_id'],
        (int) $source['es_simulada'] === 1,
        [$title]
    );
    if ($cargo !== null) {
        $id = (int) $cargo['cargo_id'];
        return [
            'tipo' => 'cargo',
            'id' => $id,
            'identificador' => (string) ($cargo['codigo'] ?? 'CARGO:' . $id),
            'etiqueta' => (string) $cargo['titulo_original'],
            'aliases' => [
                (string) $cargo['titulo_original'],
                (string) ($cargo['codigo'] ?? 'CARGO:' . $id),
            ],
            'registro' => $cargo,
        ];
    }

    return verificador_crear_cargo(
        $pdo,
        (int) $organization['organizacion_id'],
        $source,
        $title,
        $assertion['idioma'],
        $assertion['traduccion_es']
    );
}

function verificador_crear_vinculo_si_falta(
    PDO $pdo,
    int $personId,
    int $organizationId,
    int $cargoId,
    int $sourceId
): void {
    $findStatement = $pdo->prepare(
        'SELECT vinculo_id
         FROM vinculo
         WHERE persona_id = :persona_id
           AND organizacion_id = :organizacion_id
           AND cargo_id = :cargo_id
           AND estado = :estado
         LIMIT 1
         FOR UPDATE'
    );
    $findStatement->execute([
        'persona_id' => $personId,
        'organizacion_id' => $organizationId,
        'cargo_id' => $cargoId,
        'estado' => 'vigente',
    ]);
    if ($findStatement->fetch() !== false) {
        return;
    }

    $insertStatement = $pdo->prepare(
        'INSERT INTO vinculo (
            persona_id, organizacion_id, cargo_id, fuente_id,
            fecha_inicio, fecha_fin, estado
         ) VALUES (
            :persona_id, :organizacion_id, :cargo_id, :fuente_id,
            NULL, NULL, :estado
         )'
    );
    $insertStatement->execute([
        'persona_id' => $personId,
        'organizacion_id' => $organizationId,
        'cargo_id' => $cargoId,
        'fuente_id' => $sourceId,
        'estado' => 'vigente',
    ]);
}

// VR-8 — registra el candidato completo, la fuente, la regla y el motivo de cada descarte.
function verificador_vr8_registrar_descarte(
    PDO $pdo,
    int $extractionId,
    int $sourceId,
    array $assertion,
    string $rule,
    string $reason
): void {
    try {
        $candidateJson = json_encode(
            $assertion,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
    } catch (JsonException $exception) {
        throw new RuntimeException('No se pudo serializar una afirmación descartada.', 0, $exception);
    }

    $statement = $pdo->prepare(
        'INSERT INTO afirmacion_descartada (
            extraccion_id, fuente_id, candidato_json, regla_rechazo, motivo
         ) VALUES (
            :extraccion_id, :fuente_id, :candidato_json, :regla_rechazo, :motivo
         )'
    );
    $statement->execute([
        'extraccion_id' => $extractionId,
        'fuente_id' => $sourceId,
        'candidato_json' => $candidateJson,
        'regla_rechazo' => $rule,
        'motivo' => $reason,
    ]);
}

function verificador_rechazar_candidato(
    PDO $pdo,
    int $extractionId,
    int $sourceId,
    array $assertion,
    string $rule,
    string $reason,
    array &$discarded
): void {
    verificador_vr8_registrar_descarte(
        $pdo,
        $extractionId,
        $sourceId,
        $assertion,
        $rule,
        $reason
    );
    $discarded[] = [
        'afirmacion' => $assertion,
        'regla' => $rule,
        'motivo' => $reason,
    ];
}

function verificador_insertar_afirmacion(
    PDO $pdo,
    array $assertion,
    array $source,
    array $organization,
    array $subject,
    array $states,
    int $extractionId
): int {
    $subjectColumns = [
        'organizacion' => ['sujeto_organizacion_id', 'sujeto_cargo_id', 'sujeto_persona_id'],
        'cargo' => ['sujeto_cargo_id', 'sujeto_organizacion_id', 'sujeto_persona_id'],
        'persona' => ['sujeto_persona_id', 'sujeto_organizacion_id', 'sujeto_cargo_id'],
    ][$subject['tipo']];
    $references = [
        'sujeto_organizacion_id' => null,
        'sujeto_cargo_id' => null,
        'sujeto_persona_id' => null,
    ];
    $references[$subjectColumns[0]] = (int) $subject['id'];

    $statement = $pdo->prepare(
        'INSERT INTO afirmacion (
            afirmacion_padre_id, organizacion_id, fuente_id, extraccion_id,
            sujeto_tipo, sujeto_organizacion_id, sujeto_cargo_id, sujeto_persona_id,
            sujeto, atributo, clave_logica, valor, texto_literal, idioma,
            traduccion_es, es_inferencia, es_vacante, estado_evidencia,
            estado_vigencia, version, es_historico
         ) VALUES (
            NULL, :organizacion_id, :fuente_id, :extraccion_id,
            :sujeto_tipo, :sujeto_organizacion_id, :sujeto_cargo_id, :sujeto_persona_id,
            :sujeto, :atributo, NULL, :valor, :texto_literal, :idioma,
            :traduccion_es, :es_inferencia, :es_vacante, :estado_evidencia,
            :estado_vigencia, 1, 0
         )'
    );
    $statement->execute([
        'organizacion_id' => (int) $organization['organizacion_id'],
        'fuente_id' => (int) $source['fuente_id'],
        'extraccion_id' => $extractionId,
        'sujeto_tipo' => $subject['tipo'],
        'sujeto_organizacion_id' => $references['sujeto_organizacion_id'],
        'sujeto_cargo_id' => $references['sujeto_cargo_id'],
        'sujeto_persona_id' => $references['sujeto_persona_id'],
        'sujeto' => $subject['identificador'],
        'atributo' => $assertion['atributo'],
        'valor' => $assertion['valor'],
        'texto_literal' => $assertion['texto_literal'],
        'idioma' => $assertion['idioma'],
        'traduccion_es' => $assertion['traduccion_es'],
        'es_inferencia' => $states['es_inferencia'] ? 1 : 0,
        'es_vacante' => $assertion['es_vacante'] ? 1 : 0,
        'estado_evidencia' => $states['estado_evidencia'],
        'estado_vigencia' => $states['estado_vigencia'],
    ]);

    return (int) $pdo->lastInsertId();
}

function verificador_procesar_extraccion(
    PDO $pdo,
    array $data,
    string $sourceText,
    int $sourceId,
    string $model
): array {
    try {
        $pdo->beginTransaction();
        $source = verificador_cargar_fuente($pdo, $sourceId);
        $organization = verificador_cargar_organizacion($pdo);

        $insertExtraction = $pdo->prepare(
            'INSERT INTO extraccion (fuente_id, estado_resultado, modelo)
             VALUES (:fuente_id, :estado_resultado, :modelo)'
        );
        $insertExtraction->execute([
            'fuente_id' => $sourceId,
            'estado_resultado' => 'completo',
            'modelo' => $model,
        ]);
        $extractionId = (int) $pdo->lastInsertId();

        $insertInstruction = $pdo->prepare(
            'INSERT INTO instruccion_detectada (extraccion_id, texto_literal)
             VALUES (:extraccion_id, :texto_literal)'
        );
        foreach ($data['instrucciones_detectadas'] as $instruction) {
            $insertInstruction->execute([
                'extraccion_id' => $extractionId,
                'texto_literal' => $instruction,
            ]);
        }

        $existingStatement = $pdo->prepare(
            'SELECT afirmacion_id, fuente_id, sujeto_tipo, sujeto,
                    sujeto_organizacion_id, sujeto_cargo_id, sujeto_persona_id,
                    atributo, valor
             FROM afirmacion
             WHERE fuente_id = :fuente_id
             FOR UPDATE'
        );
        $existingStatement->execute(['fuente_id' => $sourceId]);
        $existingAssertions = $existingStatement->fetchAll();
        $accepted = [];
        $discarded = [];

        foreach ($data['afirmaciones'] as $assertion) {
            $reason = verificador_vr6_motivo($assertion, $data['instrucciones_detectadas']);
            if ($reason !== null) {
                verificador_rechazar_candidato($pdo, $extractionId, $sourceId, $assertion, 'VR-6', $reason, $discarded);
                continue;
            }

            $reason = verificador_vr2_motivo($assertion, $sourceText);
            if ($reason !== null) {
                verificador_rechazar_candidato($pdo, $extractionId, $sourceId, $assertion, 'VR-2', $reason, $discarded);
                continue;
            }

            $reason = verificador_vr5_motivo($assertion);
            if ($reason !== null) {
                verificador_rechazar_candidato($pdo, $extractionId, $sourceId, $assertion, 'VR-5', $reason, $discarded);
                continue;
            }

            $inferenceEvidence = verificador_vr3_estado_evidencia($assertion, $sourceText);
            $states = verificador_vr4_estados($source, $inferenceEvidence);
            $subject = verificador_buscar_sujeto($pdo, $assertion, $source, $organization);

            if (verificador_vr7_es_repetida($assertion, $sourceId, $subject, $existingAssertions)) {
                $reason = 'Ya existe una afirmación normalizada igual para el mismo sujeto y fuente.';
                verificador_rechazar_candidato($pdo, $extractionId, $sourceId, $assertion, 'VR-7', $reason, $discarded);
                continue;
            }

            $subject = verificador_resolver_sujeto($pdo, $subject, $assertion, $source, $organization);
            if ($assertion['sujeto_tipo'] === 'persona' && $assertion['atributo'] === 'vinculo') {
                $cargo = verificador_resolver_cargo_de_vinculo($pdo, $assertion, $source, $organization);
                verificador_crear_vinculo_si_falta(
                    $pdo,
                    (int) $subject['id'],
                    (int) $organization['organizacion_id'],
                    (int) $cargo['id'],
                    $sourceId
                );
            }

            $assertionId = verificador_insertar_afirmacion(
                $pdo,
                $assertion,
                $source,
                $organization,
                $subject,
                $states,
                $extractionId
            );
            $subjectForeignKey = [
                'organizacion' => 'sujeto_organizacion_id',
                'cargo' => 'sujeto_cargo_id',
                'persona' => 'sujeto_persona_id',
            ][$subject['tipo']];
            $newExisting = [
                'fuente_id' => $sourceId,
                'sujeto_tipo' => $subject['tipo'],
                'sujeto' => $subject['identificador'],
                'sujeto_organizacion_id' => null,
                'sujeto_cargo_id' => null,
                'sujeto_persona_id' => null,
                'atributo' => $assertion['atributo'],
                'valor' => $assertion['valor'],
            ];
            $newExisting[$subjectForeignKey] = (int) $subject['id'];
            $existingAssertions[] = $newExisting;

            $accepted[] = [
                'afirmacion_id' => $assertionId,
                'codigo_afirmacion' => sprintf('AF-%04d', $assertionId),
                'sujeto_tipo' => $subject['tipo'],
                'sujeto' => $subject['etiqueta'],
                'sujeto_id' => (int) $subject['id'],
                'atributo' => $assertion['atributo'],
                'valor' => $assertion['valor'],
                'estado_evidencia' => $states['estado_evidencia'],
                'estado_vigencia' => $states['estado_vigencia'],
                'fuente' => $source['documento']
                    ?: ($source['codigo'] ?? 'Fuente #' . $sourceId),
                'es_simulada' => (int) $source['es_simulada'] === 1,
            ];
        }

        $updateExtraction = $pdo->prepare(
            'UPDATE extraccion
             SET estado_resultado = :estado_resultado
             WHERE extraccion_id = :extraccion_id'
        );
        $updateExtraction->execute([
            'estado_resultado' => $discarded === [] ? 'completo' : 'parcial',
            'extraccion_id' => $extractionId,
        ]);
        $pdo->commit();

        return [
            'extraccion_id' => $extractionId,
            'propuestas' => count($data['afirmaciones']),
            'aceptadas' => $accepted,
            'descartadas' => $discarded,
            'instrucciones_detectadas' => $data['instrucciones_detectadas'],
        ];
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw new RuntimeException(
            'No se pudo guardar la extracción. Se revirtieron sus cambios; revisa el esquema de la base.',
            0,
            $exception
        );
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}
