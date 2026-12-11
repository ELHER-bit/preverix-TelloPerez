<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/error_handler.php';

start_app_session();

$isCorrection = array_key_exists('accion', $_GET);
$correctionId = null;
$pageError = null;
$formErrors = [];
$targets = [];
$organizations = [];
$sources = [];
$sourceMap = [];
$currentAssertion = null;
$target = null;
$targetKind = null;
$selectedOrganizationId = '';
$pageTitle = $isCorrection ? 'Corregir afirmación' : 'Registrar afirmación';
$activePage = 'afirmacion';
$evidenceStates = [
    'Confirmado por el cliente',
    'Declarado por el profesional',
    'Corroborado por fuentes independientes',
    'Reportado por tercero',
    'Sugerido por PREVERIX',
    'Pendiente o en conflicto',
    'Validado por el usuario',
];
$validityStates = $isCorrection
    ? ['vigente con evidencia', 'vigencia pendiente']
    : ['vigente con evidencia', 'vigencia pendiente', 'histórico'];
$claimAttributes = ['titulo', 'familia', 'nivel', 'sede', 'funcion', 'vinculo', 'canal', 'experiencia'];
$formValues = [
    'sujeto_ref' => '',
    'atributo' => '',
    'valor' => '',
    'texto_literal' => '',
    'fuente_id' => '',
    'idioma' => '',
    'traduccion_es' => '',
    'es_vacante' => '',
    'estado_evidencia' => 'Pendiente o en conflicto',
    'estado_vigencia' => 'vigencia pendiente',
];

if ($isCorrection) {
    if (!is_string($_GET['accion']) || $_GET['accion'] !== 'corregir') {
        http_response_code(400);
        $pageError = 'Acción no válida. Usa Registrar afirmación o Corregir desde el detalle.';
    } elseif (!isset($_GET['id']) || !is_string($_GET['id']) || !ctype_digit($_GET['id']) || (int) $_GET['id'] < 1) {
        http_response_code(400);
        $pageError = 'Identificador de afirmación no válido.';
    } else {
        $correctionId = (int) $_GET['id'];
    }
}

try {
    if ($pageError === null) {
        $pdo = database_connection();

        $organizationStatement = $pdo->prepare(
            'SELECT organizacion_id, razon_social, nombre_comercial
             FROM organizacion
             ORDER BY razon_social'
        );
        $organizationStatement->execute();
        $organizations = $organizationStatement->fetchAll();

        $cargoStatement = $pdo->prepare(
            'SELECT cargo_id, organizacion_id, codigo, es_simulada, titulo_original
             FROM cargo
             ORDER BY titulo_original, cargo_id'
        );
        $cargoStatement->execute();
        $cargos = $cargoStatement->fetchAll();

        $personaStatement = $pdo->prepare(
            'SELECT persona_id, identificador, nombre_ficticio, es_simulada
             FROM persona
             ORDER BY nombre_ficticio, persona_id'
        );
        $personaStatement->execute();
        $personas = $personaStatement->fetchAll();

        $sourceStatement = $pdo->prepare(
            'SELECT fuente_id, codigo, es_simulada, tipo_fuente, enlace, documento
             FROM fuente
             ORDER BY codigo, fuente_id'
        );
        $sourceStatement->execute();
        $sources = $sourceStatement->fetchAll();

        foreach ($organizations as $organization) {
            $id = (int) $organization['organizacion_id'];
            $targets['organizacion:' . $id] = [
                'tipo' => 'organizacion',
                'id' => $id,
                'sujeto' => (string) $organization['razon_social'],
                'sujeto_tipo' => 'organizacion',
                'sujeto_organizacion_id' => $id,
                'sujeto_cargo_id' => null,
                'sujeto_persona_id' => null,
                'etiqueta' => (string) $organization['nombre_comercial'] . ' (' . $organization['razon_social'] . ')',
                'organizacion_id' => $id,
                'source_kind' => 'real',
            ];
        }

        foreach ($cargos as $cargo) {
            $id = (int) $cargo['cargo_id'];
            $simulated = (int) $cargo['es_simulada'] === 1;
            $targets['cargo:' . $id] = [
                'tipo' => 'cargo',
                'id' => $id,
                'sujeto' => $cargo['codigo'] ?? 'CARGO:' . $id,
                'sujeto_tipo' => 'cargo',
                'sujeto_organizacion_id' => null,
                'sujeto_cargo_id' => $id,
                'sujeto_persona_id' => null,
                'etiqueta' => (string) $cargo['titulo_original']
                    . ($cargo['codigo'] === null ? '' : ' (' . $cargo['codigo'] . ')'),
                'organizacion_id' => (int) $cargo['organizacion_id'],
                'source_kind' => $simulated ? 'simulada' : 'real',
            ];
        }

        foreach ($personas as $persona) {
            $id = (int) $persona['persona_id'];
            $simulated = (int) $persona['es_simulada'] === 1;
            $targets['persona:' . $id] = [
                'tipo' => 'persona',
                'id' => $id,
                'sujeto' => (string) $persona['identificador'],
                'sujeto_tipo' => 'persona',
                'sujeto_organizacion_id' => null,
                'sujeto_cargo_id' => null,
                'sujeto_persona_id' => $id,
                'etiqueta' => (string) ($persona['nombre_ficticio'] ?: $persona['identificador']),
                'organizacion_id' => null,
                'source_kind' => $simulated ? 'simulada' : 'real',
            ];
        }

        foreach ($sources as $source) {
            $sourceId = (int) $source['fuente_id'];
            $source['source_kind'] = (int) $source['es_simulada'] === 1 ? 'simulada' : 'real';
            $sourceMap[$sourceId] = $source;
        }

        if ($isCorrection) {
            $existingStatement = $pdo->prepare(
                'SELECT afirmacion_id, afirmacion_padre_id, organizacion_id, fuente_id,
                        extraccion_id, sujeto_tipo, sujeto_organizacion_id,
                        sujeto_cargo_id, sujeto_persona_id, sujeto, atributo,
                        clave_logica, valor, texto_literal, idioma, traduccion_es,
                        es_vacante, estado_evidencia, estado_vigencia, version, es_historico
                 FROM afirmacion
                 WHERE afirmacion_id = :afirmacion_id'
            );
            $existingStatement->execute(['afirmacion_id' => $correctionId]);
            $currentAssertion = $existingStatement->fetch();

            if ($currentAssertion === false) {
                http_response_code(404);
                $pageError = 'No existe la afirmación que quieres corregir.';
            } elseif ((int) $currentAssertion['es_historico'] !== 0) {
                http_response_code(409);
                $pageError = 'Esta versión ya es histórica. Abre el detalle y corrige la versión vigente.';
            } else {
                $targetId = null;
                if ($currentAssertion['sujeto_tipo'] === 'organizacion') {
                    $targetId = $currentAssertion['sujeto_organizacion_id'];
                } elseif ($currentAssertion['sujeto_tipo'] === 'cargo') {
                    $targetId = $currentAssertion['sujeto_cargo_id'];
                } elseif ($currentAssertion['sujeto_tipo'] === 'persona') {
                    $targetId = $currentAssertion['sujeto_persona_id'];
                }
                $targetRef = $targetId === null
                    ? ''
                    : $currentAssertion['sujeto_tipo'] . ':' . (int) $targetId;
                $target = $targets[$targetRef] ?? null;

                if ($target === null) {
                    http_response_code(409);
                    $pageError = 'El sujeto de esta afirmación no corresponde a una organización, cargo o persona registrada.';
                } else {
                    $targetKind = $target['source_kind'];
                    $selectedOrganizationId = (string) $currentAssertion['organizacion_id'];
                    $formValues = [
                        'sujeto_ref' => $target['tipo'] . ':' . $target['id'],
                        'atributo' => (string) $currentAssertion['atributo'],
                        'valor' => (string) $currentAssertion['valor'],
                        'texto_literal' => (string) $currentAssertion['texto_literal'],
                        'fuente_id' => (string) $currentAssertion['fuente_id'],
                        'idioma' => (string) ($currentAssertion['idioma'] ?? ''),
                        'traduccion_es' => (string) ($currentAssertion['traduccion_es'] ?? ''),
                        'es_vacante' => $currentAssertion['es_vacante'] === null
                            ? ''
                            : (string) (int) $currentAssertion['es_vacante'],
                        'estado_evidencia' => (string) $currentAssertion['estado_evidencia'],
                        'estado_vigencia' => (string) $currentAssertion['estado_vigencia'],
                    ];
                }
            }
        } elseif ($organizations !== []) {
            $selectedOrganizationId = (string) $organizations[0]['organizacion_id'];
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $pageError === null) {
            if (!hash_equals(csrf_token(), posted_string('csrf_token'))) {
                $formErrors['_form'] = 'La sesión del formulario venció. Recarga la página e inténtalo de nuevo.';
            }

            if (!$isCorrection) {
                $formValues['sujeto_ref'] = posted_string('sujeto_ref');
                $formValues['atributo'] = posted_string('atributo');
            }
            $formValues['valor'] = posted_string('valor');
            $formValues['texto_literal'] = posted_string('texto_literal');
            $formValues['fuente_id'] = posted_string('fuente_id');
            $formValues['idioma'] = posted_string('idioma');
            $formValues['traduccion_es'] = posted_string('traduccion_es');
            $formValues['es_vacante'] = posted_string('es_vacante');
            $formValues['estado_evidencia'] = posted_string('estado_evidencia');
            $formValues['estado_vigencia'] = posted_string('estado_vigencia');

            if (!$isCorrection) {
                $selectedOrganizationId = posted_string('organizacion_id');
                $target = $targets[$formValues['sujeto_ref']] ?? null;
                if ($target === null) {
                    $formErrors['sujeto_ref'] = 'Selecciona un sujeto existente.';
                } else {
                    $targetKind = $target['source_kind'];
                }
            }

            $organizationIds = [];
            foreach ($organizations as $organization) {
                $organizationIds[(int) $organization['organizacion_id']] = true;
            }
            if (!$isCorrection && (
                !ctype_digit($selectedOrganizationId)
                || !isset($organizationIds[(int) $selectedOrganizationId])
            )) {
                $formErrors['organizacion_id'] = 'Selecciona una organización existente.';
            }

            $attribute = $formValues['atributo'];
            if (!$isCorrection && !in_array($attribute, $claimAttributes, true)) {
                $formErrors['atributo'] = 'Selecciona un atributo permitido.';
            }
            if ($formValues['valor'] === '') {
                $formErrors['valor'] = 'El valor es obligatorio.';
            }
            if ($formValues['texto_literal'] === '') {
                $formErrors['texto_literal'] = 'El texto literal es obligatorio.';
            }
            if ($formValues['idioma'] !== '' && !in_array($formValues['idioma'], ['es', 'en'], true)) {
                $formErrors['idioma'] = 'Selecciona un idioma permitido.';
            }
            if (text_length($formValues['traduccion_es']) > 255) {
                $formErrors['traduccion_es'] = 'La traducción no puede superar 255 caracteres.';
            }
            if (!in_array($formValues['es_vacante'], ['', '0', '1'], true)) {
                $formErrors['es_vacante'] = 'Selecciona un valor permitido para vacante.';
            }
            if (!in_array($formValues['estado_evidencia'], $evidenceStates, true)) {
                $formErrors['estado_evidencia'] = 'Selecciona un estado de evidencia permitido.';
            }
            if (!in_array($formValues['estado_vigencia'], $validityStates, true)) {
                $formErrors['estado_vigencia'] = $isCorrection
                    ? 'Selecciona una vigencia permitida. La versión corregida debe quedar vigente.'
                    : 'Selecciona una vigencia permitida.';
            }

            $sourceId = ctype_digit($formValues['fuente_id']) ? (int) $formValues['fuente_id'] : 0;
            if ($sourceId < 1 || !isset($sourceMap[$sourceId])) {
                $formErrors['fuente_id'] = 'Selecciona una fuente existente.';
            } elseif ($targetKind === null
                || ($sourceMap[$sourceId]['source_kind'] === 'simulada' && $targetKind !== 'simulada')) {
                $formErrors['fuente_id'] = 'Una fuente simulada solo puede respaldar sujetos simulados.';
            }

            if (!$isCorrection && $target !== null && ctype_digit($selectedOrganizationId)) {
                $organizationId = (int) $selectedOrganizationId;
                if ($target['tipo'] === 'organizacion' && $organizationId !== $target['id']) {
                    $formErrors['organizacion_id'] = 'La organización de contexto debe coincidir con el sujeto.';
                } elseif ($target['tipo'] === 'cargo' && $organizationId !== $target['organizacion_id']) {
                    $formErrors['organizacion_id'] = 'La organización de contexto no corresponde al cargo.';
                }
            }

            if ($formErrors === []) {
                try {
                    $pdo->beginTransaction();

                    if ($isCorrection) {
                        $lockStatement = $pdo->prepare(
                            'SELECT afirmacion_id, organizacion_id, sujeto, atributo,
                                    sujeto_tipo, sujeto_organizacion_id, sujeto_cargo_id,
                                    sujeto_persona_id, clave_logica, extraccion_id,
                                    version, es_historico
                             FROM afirmacion
                             WHERE afirmacion_id = :afirmacion_id
                             FOR UPDATE'
                        );
                        $lockStatement->execute(['afirmacion_id' => $correctionId]);
                        $lockedAssertion = $lockStatement->fetch();
                        if ($lockedAssertion === false || (int) $lockedAssertion['es_historico'] !== 0) {
                            throw new RuntimeException('La afirmación ya fue corregida. Recarga el detalle y vuelve a intentarlo.');
                        }

                        $latestStatement = $pdo->prepare(
                            'SELECT afirmacion_id, version
                             FROM afirmacion
                             WHERE clave_logica = :clave_logica
                             ORDER BY version DESC
                             LIMIT 1
                             FOR UPDATE'
                        );
                        $latestStatement->execute([
                            'clave_logica' => $lockedAssertion['clave_logica'],
                        ]);
                        $latestAssertion = $latestStatement->fetch();
                        if (
                            $latestAssertion === false
                            || (int) $latestAssertion['afirmacion_id'] !== $correctionId
                            || (int) $latestAssertion['version'] !== (int) $lockedAssertion['version']
                        ) {
                            throw new RuntimeException('La afirmación ya fue corregida. Recarga el detalle y vuelve a intentarlo.');
                        }

                        $historyStatement = $pdo->prepare(
                            'UPDATE afirmacion
                             SET estado_vigencia = :historical_status, es_historico = 1
                             WHERE afirmacion_id = :afirmacion_id AND es_historico = 0'
                        );
                        $historyStatement->execute([
                            'historical_status' => 'histórico',
                            'afirmacion_id' => $correctionId,
                        ]);
                        if ($historyStatement->rowCount() !== 1) {
                            throw new RuntimeException('No se pudo marcar la versión anterior como histórica.');
                        }

                        $insertStatement = $pdo->prepare(
                            'INSERT INTO afirmacion (
                                afirmacion_padre_id, organizacion_id, fuente_id, extraccion_id,
                                sujeto_tipo, sujeto_organizacion_id, sujeto_cargo_id,
                                sujeto_persona_id, sujeto, atributo, clave_logica,
                                valor, texto_literal, idioma, traduccion_es, es_inferencia,
                                es_vacante, estado_evidencia,
                                estado_vigencia, version, es_historico
                             ) VALUES (
                                :afirmacion_padre_id, :organizacion_id, :fuente_id, :extraccion_id,
                                :sujeto_tipo, :sujeto_organizacion_id, :sujeto_cargo_id,
                                :sujeto_persona_id, :sujeto, :atributo, :clave_logica,
                                :valor, :texto_literal, :idioma, :traduccion_es, :es_inferencia,
                                :es_vacante, :estado_evidencia,
                                :estado_vigencia, :version, 0
                             )'
                        );
                        $insertStatement->execute([
                            'afirmacion_padre_id' => $correctionId,
                            'organizacion_id' => (int) $lockedAssertion['organizacion_id'],
                            'fuente_id' => $sourceId,
                            'extraccion_id' => $lockedAssertion['extraccion_id'],
                            'sujeto_tipo' => $lockedAssertion['sujeto_tipo'],
                            'sujeto_organizacion_id' => $lockedAssertion['sujeto_organizacion_id'],
                            'sujeto_cargo_id' => $lockedAssertion['sujeto_cargo_id'],
                            'sujeto_persona_id' => $lockedAssertion['sujeto_persona_id'],
                            'sujeto' => $lockedAssertion['sujeto'],
                            'atributo' => $lockedAssertion['atributo'],
                            'clave_logica' => $lockedAssertion['clave_logica'],
                            'valor' => $formValues['valor'],
                            'texto_literal' => $formValues['texto_literal'],
                            'idioma' => $formValues['idioma'] === '' ? null : $formValues['idioma'],
                            'traduccion_es' => $formValues['traduccion_es'] === '' ? null : $formValues['traduccion_es'],
                            'es_inferencia' => $formValues['estado_evidencia'] === 'Sugerido por PREVERIX' ? 1 : 0,
                            'es_vacante' => $formValues['es_vacante'] === '' ? null : (int) $formValues['es_vacante'],
                            'estado_evidencia' => $formValues['estado_evidencia'],
                            'estado_vigencia' => $formValues['estado_vigencia'],
                            'version' => (int) $lockedAssertion['version'] + 1,
                        ]);
                        $newAssertionId = (int) $pdo->lastInsertId();
                    } else {
                        $organizationId = $target['tipo'] === 'persona'
                            ? (int) $selectedOrganizationId
                            : (int) $target['organizacion_id'];
                        $insertStatement = $pdo->prepare(
                            'INSERT INTO afirmacion (
                                afirmacion_padre_id, organizacion_id, fuente_id, extraccion_id,
                                sujeto_tipo, sujeto_organizacion_id, sujeto_cargo_id,
                                sujeto_persona_id, sujeto, atributo, clave_logica,
                                valor, texto_literal, idioma, traduccion_es, es_inferencia,
                                es_vacante, estado_evidencia,
                                estado_vigencia, version, es_historico
                             ) VALUES (
                                NULL, :organizacion_id, :fuente_id, NULL,
                                :sujeto_tipo, :sujeto_organizacion_id, :sujeto_cargo_id,
                                :sujeto_persona_id, :sujeto, :atributo, NULL,
                                :valor, :texto_literal, :idioma, :traduccion_es, :es_inferencia,
                                :es_vacante, :estado_evidencia,
                                :estado_vigencia, 1, :es_historico
                             )'
                        );
                        $insertStatement->execute([
                            'organizacion_id' => $organizationId,
                            'fuente_id' => $sourceId,
                            'sujeto_tipo' => $target['sujeto_tipo'],
                            'sujeto_organizacion_id' => $target['sujeto_organizacion_id'],
                            'sujeto_cargo_id' => $target['sujeto_cargo_id'],
                            'sujeto_persona_id' => $target['sujeto_persona_id'],
                            'sujeto' => $target['sujeto'],
                            'atributo' => $formValues['atributo'],
                            'valor' => $formValues['valor'],
                            'texto_literal' => $formValues['texto_literal'],
                            'idioma' => $formValues['idioma'] === '' ? null : $formValues['idioma'],
                            'traduccion_es' => $formValues['traduccion_es'] === '' ? null : $formValues['traduccion_es'],
                            'es_inferencia' => $formValues['estado_evidencia'] === 'Sugerido por PREVERIX' ? 1 : 0,
                            'es_vacante' => $formValues['es_vacante'] === '' ? null : (int) $formValues['es_vacante'],
                            'estado_evidencia' => $formValues['estado_evidencia'],
                            'estado_vigencia' => $formValues['estado_vigencia'],
                            'es_historico' => $formValues['estado_vigencia'] === 'histórico' ? 1 : 0,
                        ]);
                        $newAssertionId = (int) $pdo->lastInsertId();
                    }

                    $pdo->commit();
                    $newCode = format_assertion_code($newAssertionId);
                    set_flash(
                        'success',
                        $isCorrection
                            ? 'La corrección se guardó como una nueva versión (' . $newCode . ').'
                            : 'La afirmación se registró correctamente (' . $newCode . ').'
                    );
                    header('Location: detalle.php?' . http_build_query([
                        'tipo' => $target['tipo'],
                        'id' => $target['id'],
                    ]));
                    exit;
                } catch (PDOException $exception) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('PREVERIX: no se pudo guardar la afirmación: ' . $exception->getMessage());
                    $formErrors['_form'] = 'No se guardó la afirmación. No se modificaron sus versiones; verifica los datos e inténtalo de nuevo.';
                } catch (RuntimeException $exception) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('PREVERIX [afirmacion]: RuntimeException — ' . $exception->getMessage());
                    $formErrors['_form'] = ERROR_GENERICO_HTML;
                }
            }
        }
    }
} catch (PDOException $exception) {
    error_log('PREVERIX: no se pudo cargar el formulario de afirmaciones: ' . $exception->getMessage());
    http_response_code(500);
    $pageError = 'No fue posible cargar el formulario. Revisa la conexión local a la base de datos.';
} catch (RuntimeException $exception) {
    error_log('PREVERIX: configuración de base inválida: ' . $exception->getMessage());
    http_response_code(500);
    $pageError = ERROR_GENERICO_HTML;
}

require __DIR__ . '/includes/header.php';
?>

<?php if ($pageError !== null): ?>
    <section class="panel" role="alert">
        <p class="alert-error"><?= h($pageError) ?></p>
        <p><a href="directorio.php">Volver al directorio</a></p>
    </section>
<?php else: ?>
    <form class="form-card assertion-form" method="post" action="afirmacion.php<?= $isCorrection ? '?' . h(http_build_query(['accion' => 'corregir', 'id' => $correctionId])) : '?nueva=1' ?>" data-source-kind="<?= h($targetKind ?? '') ?>">
        <?php if (isset($formErrors['_form'])): ?>
            <p class="alert-error" role="alert"><?= h($formErrors['_form']) ?></p>
        <?php endif; ?>
        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">

        <?php if ($isCorrection): ?>
            <section class="notice">
                <p>La corrección conservará sujeto y atributo. La versión anterior se marcará como histórica y se insertará una nueva versión.</p>
                <p><strong>Afirmación a corregir:</strong> <span class="record-code"><?= h(format_assertion_code((int) $currentAssertion['afirmacion_id'])) ?></span> (versión <?= h($currentAssertion['version']) ?>)</p>
                <p><strong>Sujeto:</strong> <?= h($target['etiqueta']) ?></p>
                <p><strong>Atributo:</strong> <?= h($formValues['atributo']) ?></p>
                <p><strong>Organización del registro:</strong>
                    <?php
                    $organizationLabel = '';
                    foreach ($organizations as $organization) {
                        if ((int) $organization['organizacion_id'] === (int) $selectedOrganizationId) {
                            $organizationLabel = (string) $organization['razon_social'];
                            break;
                        }
                    }
                    ?>
                    <?= h($organizationLabel) ?>
                </p>
            </section>
        <?php else: ?>
            <div class="field">
                <label for="sujeto_ref">Sujeto</label>
                <select id="sujeto_ref" name="sujeto_ref" required>
                    <option value="">Selecciona un sujeto existente</option>
                    <?php foreach ($organizations as $organization): ?>
                        <?php $ref = 'organizacion:' . (int) $organization['organizacion_id']; ?>
                        <option value="<?= h($ref) ?>" data-source-kind="real" data-org-id="<?= h($organization['organizacion_id']) ?>"<?= $formValues['sujeto_ref'] === $ref ? ' selected' : '' ?>>
                            Organización: <?= h($organization['razon_social']) ?>
                        </option>
                    <?php endforeach; ?>
                    <?php foreach ($cargos as $cargo): ?>
                        <?php
                        $ref = 'cargo:' . (int) $cargo['cargo_id'];
                        $cargoSourceKind = (int) $cargo['es_simulada'] === 1 ? 'simulada' : 'real';
                        $cargoLabel = (string) $cargo['titulo_original']
                            . ($cargo['codigo'] === null ? '' : ' (' . $cargo['codigo'] . ')');
                        ?>
                        <option value="<?= h($ref) ?>" data-source-kind="<?= h($cargoSourceKind) ?>" data-org-id="<?= h($cargo['organizacion_id']) ?>"<?= $formValues['sujeto_ref'] === $ref ? ' selected' : '' ?>>
                            <?= $cargoSourceKind === 'simulada' ? 'Simulado: ' : 'Real: ' ?>Cargo: <?= h($cargoLabel) ?>
                        </option>
                    <?php endforeach; ?>
                    <?php foreach ($personas as $persona): ?>
                        <?php
                        $ref = 'persona:' . (int) $persona['persona_id'];
                        $personaSourceKind = (int) $persona['es_simulada'] === 1 ? 'simulada' : 'real';
                        ?>
                        <option value="<?= h($ref) ?>" data-source-kind="<?= h($personaSourceKind) ?>"<?= $formValues['sujeto_ref'] === $ref ? ' selected' : '' ?>>
                            Persona: <?= h($persona['nombre_ficticio'] ?: $persona['identificador']) ?> (<?= h($persona['identificador']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($formErrors['sujeto_ref'])): ?><p class="field-error"><?= h($formErrors['sujeto_ref']) ?></p><?php endif; ?>
            </div>

            <div class="field">
                <label for="organizacion_id">Organización del registro</label>
                <select id="organizacion_id" name="organizacion_id" required>
                    <option value="">Selecciona una organización</option>
                    <?php foreach ($organizations as $organization): ?>
                        <option value="<?= h($organization['organizacion_id']) ?>"<?= $selectedOrganizationId === (string) $organization['organizacion_id'] ? ' selected' : '' ?>>
                            <?= h($organization['razon_social']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($formErrors['organizacion_id'])): ?><p class="field-error"><?= h($formErrors['organizacion_id']) ?></p><?php endif; ?>
            </div>

            <div class="field">
                <label for="atributo">Atributo</label>
                <select id="atributo" name="atributo" required>
                    <option value="">Selecciona un atributo</option>
                    <?php foreach ($claimAttributes as $claimAttribute): ?>
                        <option value="<?= h($claimAttribute) ?>"<?= $formValues['atributo'] === $claimAttribute ? ' selected' : '' ?>><?= h($claimAttribute) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($formErrors['atributo'])): ?><p class="field-error"><?= h($formErrors['atributo']) ?></p><?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="field">
            <label for="valor">Valor</label>
            <textarea id="valor" name="valor" required><?= h($formValues['valor']) ?></textarea>
            <?php if (isset($formErrors['valor'])): ?><p class="field-error"><?= h($formErrors['valor']) ?></p><?php endif; ?>
        </div>

        <div class="field">
            <label for="texto_literal">Texto literal</label>
            <textarea id="texto_literal" name="texto_literal" required><?= h($formValues['texto_literal']) ?></textarea>
            <?php if (isset($formErrors['texto_literal'])): ?><p class="field-error"><?= h($formErrors['texto_literal']) ?></p><?php endif; ?>
        </div>

        <div class="field">
            <label for="idioma">Idioma del texto original</label>
            <select id="idioma" name="idioma">
                <option value="">No indicado</option>
                <option value="es"<?= $formValues['idioma'] === 'es' ? ' selected' : '' ?>>Español</option>
                <option value="en"<?= $formValues['idioma'] === 'en' ? ' selected' : '' ?>>Inglés</option>
            </select>
            <?php if (isset($formErrors['idioma'])): ?><p class="field-error"><?= h($formErrors['idioma']) ?></p><?php endif; ?>
        </div>

        <div class="field">
            <label for="traduccion_es">Traducción al español</label>
            <input id="traduccion_es" name="traduccion_es" type="text" maxlength="255" value="<?= h($formValues['traduccion_es']) ?>">
            <?php if (isset($formErrors['traduccion_es'])): ?><p class="field-error"><?= h($formErrors['traduccion_es']) ?></p><?php endif; ?>
        </div>

        <div class="field">
            <label for="es_vacante">¿Es vacante?</label>
            <select id="es_vacante" name="es_vacante">
                <option value="">No informado</option>
                <option value="0"<?= $formValues['es_vacante'] === '0' ? ' selected' : '' ?>>No</option>
                <option value="1"<?= $formValues['es_vacante'] === '1' ? ' selected' : '' ?>>Sí</option>
            </select>
            <?php if (isset($formErrors['es_vacante'])): ?><p class="field-error"><?= h($formErrors['es_vacante']) ?></p><?php endif; ?>
        </div>

        <div class="field">
            <label for="fuente_id">Fuente</label>
            <select id="fuente_id" name="fuente_id" required>
                <option value="">Selecciona una fuente existente</option>
                <?php foreach ($sources as $source): ?>
                    <?php
                    $sourceId = (int) $source['fuente_id'];
                    $sourceKind = $sourceMap[$sourceId]['source_kind'];
                    $hideSource = $targetKind !== null
                        && $sourceKind === 'simulada'
                        && $targetKind !== 'simulada';
                    $sourceLabel = $source['documento']
                        ?: $source['codigo']
                        ?: $source['enlace']
                        ?: 'Fuente #' . $sourceId;
                    $sourceTypeLabel = $source['tipo_fuente'] ?? 'tipo no indicado';
                    ?>
                    <option value="<?= h($sourceId) ?>" data-source-kind="<?= h($sourceKind) ?>"<?= $hideSource ? ' hidden disabled' : '' ?><?= $formValues['fuente_id'] === (string) $sourceId ? ' selected' : '' ?>>
                        <?= $sourceKind === 'simulada' ? 'Simulado · ' : 'Real · ' ?><?= h($sourceTypeLabel) ?> · <?= h($sourceLabel) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <p class="muted" id="source-help">Se muestran fuentes existentes; las que no correspondan al sujeto serán rechazadas al guardar.</p>
            <?php if (isset($formErrors['fuente_id'])): ?><p class="field-error"><?= h($formErrors['fuente_id']) ?></p><?php endif; ?>
        </div>

        <div class="field">
            <label for="estado_evidencia">Estado de evidencia</label>
            <select id="estado_evidencia" name="estado_evidencia" required>
                <?php foreach ($evidenceStates as $state): ?>
                    <option value="<?= h($state) ?>"<?= $formValues['estado_evidencia'] === $state ? ' selected' : '' ?>><?= h($state) ?></option>
                <?php endforeach; ?>
            </select>
            <?php if (isset($formErrors['estado_evidencia'])): ?><p class="field-error"><?= h($formErrors['estado_evidencia']) ?></p><?php endif; ?>
        </div>

        <div class="field">
            <label for="estado_vigencia">Vigencia</label>
            <select id="estado_vigencia" name="estado_vigencia" required>
                <?php foreach ($validityStates as $state): ?>
                    <option value="<?= h($state) ?>"<?= $formValues['estado_vigencia'] === $state ? ' selected' : '' ?>><?= h($state) ?></option>
                <?php endforeach; ?>
            </select>
            <p class="muted"><?= $isCorrection ? 'La versión corregida debe quedar vigente; «histórico» se aplica a la versión anterior.' : 'Elige el estado correspondiente; una afirmación nueva puede registrarse como histórica.' ?></p>
            <?php if (isset($formErrors['estado_vigencia'])): ?><p class="field-error"><?= h($formErrors['estado_vigencia']) ?></p><?php endif; ?>
        </div>

        <div class="actions field-wide">
            <button type="submit"><?= $isCorrection ? 'Guardar corrección' : 'Registrar afirmación' ?></button>
            <?php if ($target !== null): ?>
                <a href="detalle.php?<?= h(http_build_query(['tipo' => $target['tipo'], 'id' => $target['id']])) ?>">Cancelar</a>
            <?php endif; ?>
        </div>
    </form>

    <?php if (!$isCorrection): ?>
        <script>
        (function () {
            const subjectSelect = document.getElementById('sujeto_ref');
            const organizationSelect = document.getElementById('organizacion_id');
            const sourceSelect = document.getElementById('fuente_id');
            if (!subjectSelect || !organizationSelect || !sourceSelect) {
                return;
            }

            function updateEligibleSources() {
                const subjectOption = subjectSelect.options[subjectSelect.selectedIndex];
                const sourceKind = subjectOption ? subjectOption.dataset.sourceKind : '';
                const organizationId = subjectOption ? subjectOption.dataset.orgId : '';
                let selectedSourceIsAllowed = false;

                Array.from(sourceSelect.options).forEach(function (option) {
                    if (option.value === '') {
                        return;
                    }
                    const allowed = sourceKind !== ''
                        && (option.dataset.sourceKind !== 'simulada' || sourceKind === 'simulada');
                    option.hidden = !allowed;
                    option.disabled = !allowed;
                    if (allowed && option.selected) {
                        selectedSourceIsAllowed = true;
                    }
                });

                if (!selectedSourceIsAllowed) {
                    sourceSelect.value = '';
                }
                if (organizationId !== '') {
                    organizationSelect.value = organizationId;
                }
            }

            subjectSelect.addEventListener('change', updateEligibleSources);
            updateEligibleSources();
        }());
        </script>
    <?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
