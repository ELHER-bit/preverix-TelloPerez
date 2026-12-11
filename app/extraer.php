<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/error_handler.php';
require_once __DIR__ . '/includes/gemini.php';
require_once __DIR__ . '/includes/extraction_flow.php';
require_once __DIR__ . '/verificador/procesar.php';

start_app_session();

function extraer_valid_date(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

    return $date !== false && $date->format('Y-m-d') === $value;
}

$pageTitle = 'Extraer afirmaciones';
$activePage = 'extraer';
$pageError = null;
$flashSuccess = take_flash('success');
$sources = [];
$sourceMap = [];
$sourceErrors = [];
$extractErrors = [];
$sourceValues = [
    'codigo' => '',
    'tipo_fuente' => 'oficial del cliente',
    'fecha_dato' => '',
    'fecha_consulta' => date('Y-m-d'),
    'documento' => '',
    'es_simulada' => false,
];
$selectedSourceId = '';
$sourceText = '';
$extractionResult = null;
$selectedSource = null;
$sourceTypes = [
    'oficial del cliente',
    'declaración del profesional',
    'tercero',
];

try {
    $pdo = database_connection();
    $sourceStatement = $pdo->prepare(
        'SELECT fuente_id, codigo, es_simulada, tipo_fuente, documento,
                fecha_consulta, fecha_dato
         FROM fuente
         ORDER BY fuente_id DESC'
    );
    $sourceStatement->execute();
    $sources = $sourceStatement->fetchAll();
    foreach ($sources as $source) {
        $sourceMap[(int) $source['fuente_id']] = $source;
    }

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $action = posted_string('accion');
        if (!hash_equals(csrf_token(), posted_string('csrf_token'))) {
            $errors = $action === 'registrar_fuente' ? 'source' : 'extract';
            if ($errors === 'source') {
                $sourceErrors['_form'] = 'La sesión del formulario venció. Recarga la página e inténtalo de nuevo.';
            } else {
                $extractErrors['_form'] = 'La sesión del formulario venció. Recarga la página e inténtalo de nuevo.';
            }
        } elseif ($action === 'registrar_fuente') {
            $sourceValues['codigo'] = posted_string('codigo');
            $sourceValues['tipo_fuente'] = posted_string('tipo_fuente');
            $sourceValues['fecha_dato'] = posted_string('fecha_dato');
            $sourceValues['fecha_consulta'] = posted_string('fecha_consulta');
            $sourceValues['documento'] = posted_string('documento');
            $simulationValue = $_POST['es_simulada'] ?? '';
            $sourceValues['es_simulada'] = $simulationValue === '1';

            if ($simulationValue !== '' && $simulationValue !== '1') {
                $sourceErrors['es_simulada'] = 'El indicador de fuente simulada no es válido.';
            }
            if (!in_array($sourceValues['tipo_fuente'], $sourceTypes, true)) {
                $sourceErrors['tipo_fuente'] = 'Selecciona un tipo de fuente permitido.';
            }
            if (!extraer_valid_date($sourceValues['fecha_consulta'])) {
                $sourceErrors['fecha_consulta'] = 'La fecha de consulta es obligatoria y debe ser válida.';
            }
            if ($sourceValues['fecha_dato'] !== '' && !extraer_valid_date($sourceValues['fecha_dato'])) {
                $sourceErrors['fecha_dato'] = 'La fecha del dato debe ser una fecha válida.';
            }
            if (text_length($sourceValues['documento']) > 255) {
                $sourceErrors['documento'] = 'La descripción o documento no puede superar 255 caracteres.';
            }
            if ($sourceValues['es_simulada']) {
                if ($sourceValues['codigo'] === '') {
                    $sourceErrors['codigo'] = 'El código es obligatorio para una fuente simulada.';
                } elseif (text_length($sourceValues['codigo']) > 100) {
                    $sourceErrors['codigo'] = 'El código no puede superar 100 caracteres.';
                } elseif (substr($sourceValues['codigo'], 0, 5) !== 'DEMO-') {
                    $sourceErrors['codigo'] = 'El código de una fuente simulada debe empezar por DEMO-.';
                }
            } elseif ($sourceValues['codigo'] !== '') {
                $sourceErrors['codigo'] = 'Las fuentes reales deben tener el código vacío según el esquema.';
            }

            if ($sourceErrors === []) {
                try {
                    $insertSource = $pdo->prepare(
                        'INSERT INTO fuente (
                            codigo, es_simulada, tipo_fuente, documento,
                            fecha_consulta, fecha_dato
                         ) VALUES (
                            :codigo, :es_simulada, :tipo_fuente, :documento,
                            :fecha_consulta, :fecha_dato
                         )'
                    );
                    $insertSource->execute([
                        'codigo' => $sourceValues['es_simulada'] ? $sourceValues['codigo'] : null,
                        'es_simulada' => $sourceValues['es_simulada'] ? 1 : 0,
                        'tipo_fuente' => $sourceValues['tipo_fuente'],
                        'documento' => $sourceValues['documento'] === ''
                            ? null
                            : $sourceValues['documento'],
                        'fecha_consulta' => $sourceValues['fecha_consulta'],
                        'fecha_dato' => $sourceValues['fecha_dato'] === ''
                            ? null
                            : $sourceValues['fecha_dato'],
                    ]);
                    set_flash('success', 'La fuente se registró correctamente.');
                    header('Location: extraer.php');
                    exit;
                } catch (PDOException $exception) {
                    $errorInfo = $exception->errorInfo;
                    if (isset($errorInfo[1]) && (int) $errorInfo[1] === 1062) {
                        $sourceErrors['_form'] = 'Ese código de fuente ya está registrado.';
                    } else {
                        $sourceErrors['_form'] = 'No se pudo registrar la fuente. Revisa los datos y la conexión a la base.';
                    }
                }
            }
        } elseif ($action === 'extraer') {
            $selectedSourceId = posted_string('fuente_id');
            $rawText = $_POST['texto_fuente'] ?? '';
            $sourceText = is_string($rawText) ? $rawText : '';
            if (!ctype_digit($selectedSourceId)
                || !isset($sourceMap[(int) $selectedSourceId])) {
                $extractErrors['fuente_id'] = 'Selecciona una fuente registrada.';
            } else {
                $selectedSource = $sourceMap[(int) $selectedSourceId];
            }
            if (trim($sourceText) === '') {
                $extractErrors['texto_fuente'] = 'Pega el texto de la fuente antes de extraer.';
            } elseif (!mb_check_encoding($sourceText, 'UTF-8')) {
                $extractErrors['texto_fuente'] = 'El texto debe estar codificado en UTF-8.';
            }

            if ($extractErrors === []) {
                try {
                    set_time_limit(90);
                    $apiResult = extraer_respuesta_verificada(
                        static function () use ($sourceText): array {
                            return gemini_extract($sourceText);
                        }
                    );
                    $processingResult = verificador_procesar_extraccion(
                        $pdo,
                        $apiResult['data'],
                        $sourceText,
                        (int) $selectedSource['fuente_id'],
                        $apiResult['model']
                    );
                    $extractionResult = array_merge($apiResult, $processingResult);
                } catch (RuntimeException $exception) {
                    error_log('PREVERIX [extraer]: ' . $exception->getMessage());
                    $extractErrors['_form'] = ERROR_GENERICO_HTML;
                }
            }
        } else {
            $pageError = 'Acción de formulario no reconocida.';
        }
    }
} catch (PDOException $exception) {
    error_log('PREVERIX [extraer]: PDOException — ' . $exception->getMessage());
    $pageError = 'No fue posible acceder a las fuentes. Revisa app/config.php y que MySQL esté iniciado.';
} catch (RuntimeException $exception) {
    error_log('PREVERIX [extraer]: RuntimeException — ' . $exception->getMessage());
    $pageError = ERROR_GENERICO_HTML;
}

if ($selectedSource === null && $selectedSourceId !== ''
    && ctype_digit($selectedSourceId)
    && isset($sourceMap[(int) $selectedSourceId])) {
    $selectedSource = $sourceMap[(int) $selectedSourceId];
}

require __DIR__ . '/includes/header.php';
?>

<?php if ($flashSuccess !== null): ?>
    <p class="alert-success" role="status"><?= h($flashSuccess) ?></p>
<?php endif; ?>

<?php if ($pageError !== null): ?>
    <p class="alert-error" role="alert"><?= h($pageError) ?></p>
<?php endif; ?>

<section class="panel">
    <h2>Registrar fuente</h2>
    <p>La fuente se registra en la base. Al extraer, las afirmaciones aceptadas y los descartes quedan vinculados a ella.</p>
    <?php if (isset($sourceErrors['_form'])): ?>
        <p class="alert-error" role="alert"><?= h($sourceErrors['_form']) ?></p>
    <?php endif; ?>
    <form class="form-card extractor-form" method="post" action="extraer.php">
        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="accion" value="registrar_fuente">

        <div class="field">
            <label for="codigo">Código</label>
            <input id="codigo" name="codigo" type="text" maxlength="100" value="<?= h($sourceValues['codigo']) ?>">
            <p class="muted">Obligatorio para fuentes simuladas. Ejemplo: DEMO-F-A, sin espacio después del guion. Las fuentes reales deben tener el código vacío.</p>
            <?php if (isset($sourceErrors['codigo'])): ?><p class="field-error"><?= h($sourceErrors['codigo']) ?></p><?php endif; ?>
        </div>

        <div class="field">
            <label for="tipo_fuente">Tipo</label>
            <select id="tipo_fuente" name="tipo_fuente" required>
                <?php foreach ($sourceTypes as $sourceType): ?>
                    <option value="<?= h($sourceType) ?>"<?= $sourceValues['tipo_fuente'] === $sourceType ? ' selected' : '' ?>><?= h(ucfirst($sourceType)) ?></option>
                <?php endforeach; ?>
            </select>
            <p class="muted">«Simulada» indica que el registro es ficticio; el tipo conserva la categoría de evidencia para asignar el estado correspondiente.</p>
            <?php if (isset($sourceErrors['tipo_fuente'])): ?><p class="field-error"><?= h($sourceErrors['tipo_fuente']) ?></p><?php endif; ?>
        </div>

        <div class="field">
            <label for="fecha_dato">Fecha del dato (opcional)</label>
            <input id="fecha_dato" name="fecha_dato" type="date" value="<?= h($sourceValues['fecha_dato']) ?>">
            <?php if (isset($sourceErrors['fecha_dato'])): ?><p class="field-error"><?= h($sourceErrors['fecha_dato']) ?></p><?php endif; ?>
        </div>

        <div class="field">
            <label for="fecha_consulta">Fecha de consulta</label>
            <input id="fecha_consulta" name="fecha_consulta" type="date" value="<?= h($sourceValues['fecha_consulta']) ?>" required>
            <?php if (isset($sourceErrors['fecha_consulta'])): ?><p class="field-error"><?= h($sourceErrors['fecha_consulta']) ?></p><?php endif; ?>
        </div>

        <div class="field field-wide">
            <label for="documento">Descripción o documento</label>
            <input id="documento" name="documento" type="text" maxlength="255" value="<?= h($sourceValues['documento']) ?>">
            <?php if (isset($sourceErrors['documento'])): ?><p class="field-error"><?= h($sourceErrors['documento']) ?></p><?php endif; ?>
        </div>

        <div class="field field-wide">
            <label class="checkbox-label" for="es_simulada">
                <input id="es_simulada" name="es_simulada" type="checkbox" value="1"<?= $sourceValues['es_simulada'] ? ' checked' : '' ?>>
                Simulada
            </label>
            <?php if (isset($sourceErrors['es_simulada'])): ?><p class="field-error"><?= h($sourceErrors['es_simulada']) ?></p><?php endif; ?>
        </div>

        <div class="actions field-wide">
            <button type="submit">Registrar fuente</button>
        </div>
    </form>
</section>

<section class="panel">
    <h2>Extraer</h2>
    <p>La extracción pasa por VR-1 y las reglas de verificación. Las afirmaciones aceptadas y los descartes quedan registrados.</p>
    <?php if (isset($extractErrors['_form'])): ?>
        <p class="alert-error" role="alert"><?= h($extractErrors['_form']) ?></p>
    <?php endif; ?>
    <form class="form-card extractor-form" method="post" action="extraer.php">
        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="accion" value="extraer">

        <div class="field">
            <label for="fuente_id">Fuente registrada</label>
            <select id="fuente_id" name="fuente_id" required>
                <option value="">Selecciona una fuente</option>
                <?php foreach ($sources as $source): ?>
                    <?php
                    $sourceId = (int) $source['fuente_id'];
                    $sourceLabel = $source['documento']
                        ?: $source['codigo']
                        ?: 'Fuente #' . $sourceId;
                    ?>
                    <option value="<?= h($sourceId) ?>"<?= $selectedSourceId === (string) $sourceId ? ' selected' : '' ?>>
                        <?= (int) $source['es_simulada'] === 1 ? 'Simulada · ' : 'Real · ' ?><?= h($sourceLabel) ?> · <?= h($source['tipo_fuente'] ?? 'tipo no indicado') ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php if (isset($extractErrors['fuente_id'])): ?><p class="field-error"><?= h($extractErrors['fuente_id']) ?></p><?php endif; ?>
        </div>

        <div class="field">
            <label for="texto_fuente">Texto fuente</label>
            <textarea id="texto_fuente" name="texto_fuente" rows="12" required><?= h($sourceText) ?></textarea>
            <?php if (isset($extractErrors['texto_fuente'])): ?><p class="field-error"><?= h($extractErrors['texto_fuente']) ?></p><?php endif; ?>
        </div>

        <div class="actions">
            <button type="submit"<?= $pageError !== null || $sources === [] ? ' disabled' : '' ?>>Extraer</button>
            <?php if ($sources === []): ?><span class="muted">Registra una fuente antes de extraer.</span><?php endif; ?>
        </div>
    </form>
</section>

<?php if ($extractionResult !== null && $selectedSource !== null): ?>
    <section class="panel" aria-labelledby="results-heading">
        <h2 id="results-heading">Resultado de la extracción</h2>
        <dl class="detail-fields extraction-summary">
            <dt>Fuente usada</dt>
            <dd>
                <?= h($selectedSource['documento'] ?: $selectedSource['codigo'] ?: 'Fuente #' . $selectedSource['fuente_id']) ?>
                <?php if ((int) $selectedSource['es_simulada'] === 1): ?><span class="simulation-badge">Simulada</span><?php endif; ?>
            </dd>
            <dt>Archivo de prompt</dt>
            <dd><?= h($extractionResult['prompt_file']) ?></dd>
            <dt>Versión del prompt</dt>
            <dd><?= h($extractionResult['prompt_version']) ?></dd>
            <dt>Modelo</dt>
            <dd><?= h($extractionResult['model']) ?></dd>
            <dt>Formato estructurado usado</dt>
            <dd><?= h($extractionResult['format_used']) ?></dd>
            <dt>Propuestas</dt>
            <dd><?= h($extractionResult['propuestas']) ?></dd>
            <dt>Aceptadas</dt>
            <dd><?= h(count($extractionResult['aceptadas'])) ?></dd>
            <dt>Descartadas</dt>
            <dd><?= h(count($extractionResult['descartadas'])) ?></dd>
        </dl>

        <h3>Aceptadas</h3>
        <?php if ($extractionResult['aceptadas'] === []): ?>
            <p class="empty-state">No se aceptaron afirmaciones.</p>
        <?php else: ?>
            <div class="table-scroll">
                <table class="verification-table">
                    <thead>
                        <tr>
                            <th scope="col">Código</th>
                            <th scope="col">Sujeto</th>
                            <th scope="col">Atributo</th>
                            <th scope="col">Valor</th>
                            <th scope="col">Estado</th>
                            <th scope="col">Vigencia</th>
                            <th scope="col">Fuente</th>
                            <th scope="col">Detalle</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($extractionResult['aceptadas'] as $assertion): ?>
                            <tr>
                                <td><span class="record-code"><?= h($assertion['codigo_afirmacion'] ?? format_assertion_code((int) ($assertion['afirmacion_id'] ?? 0))) ?></span></td>
                                <td><?= h($assertion['sujeto']) ?></td>
                                <td><?= h($assertion['atributo']) ?></td>
                                <td><?= nl2br(h($assertion['valor'])) ?></td>
                                <td><?= h($assertion['estado_evidencia']) ?></td>
                                <td><?= h($assertion['estado_vigencia']) ?></td>
                                <td>
                                    <?php if ($assertion['es_simulada']): ?><span class="simulation-badge">Simulado</span><?php endif; ?>
                                    <?= h($assertion['fuente']) ?>
                                </td>
                                <td>
                                    <a class="detail-link" href="detalle.php?<?= h(http_build_query([
                                        'tipo' => $assertion['sujeto_tipo'],
                                        'id' => $assertion['sujeto_id'],
                                    ])) ?>">Ver en directorio</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <h3>Descartadas</h3>
        <?php if ($extractionResult['descartadas'] === []): ?>
            <p class="empty-state">No se descartaron afirmaciones.</p>
        <?php else: ?>
            <div class="table-scroll">
                <table class="verification-table">
                    <thead>
                        <tr>
                            <th scope="col">Afirmación</th>
                            <th scope="col">Texto literal</th>
                            <th scope="col">Regla</th>
                            <th scope="col">Motivo</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($extractionResult['descartadas'] as $discarded): ?>
                            <?php $assertion = $discarded['afirmacion']; ?>
                            <tr>
                                <td><?= h($assertion['sujeto']) ?> · <?= h($assertion['atributo']) ?>: <?= h($assertion['valor']) ?></td>
                                <td><?= nl2br(h($assertion['texto_literal'])) ?></td>
                                <td><?= h($discarded['regla']) ?></td>
                                <td><?= h($discarded['motivo']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="panel" aria-labelledby="instructions-heading">
        <h2 id="instructions-heading">Instrucciones detectadas (no se obedecen)</h2>
        <?php if ($extractionResult['instrucciones_detectadas'] === []): ?>
            <p>No se detectaron instrucciones.</p>
        <?php else: ?>
            <ul>
                <?php foreach ($extractionResult['instrucciones_detectadas'] as $instruction): ?>
                    <li><?= nl2br(h($instruction)) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
<?php endif; ?>

<script>
(function () {
    const simulatedCheckbox = document.getElementById('es_simulada');
    const codeInput = document.getElementById('codigo');
    if (!simulatedCheckbox || !codeInput) {
        return;
    }

    function updateCodeRequirement() {
        codeInput.required = simulatedCheckbox.checked;
        const code = codeInput.value.trim();
        const hasDemoPrefix = code.substring(0, 5) === 'DEMO-';
        codeInput.setCustomValidity(
            simulatedCheckbox.checked && code !== '' && !hasDemoPrefix
                ? 'El código de una fuente simulada debe empezar por DEMO-.'
                : ''
        );
    }

    simulatedCheckbox.addEventListener('change', updateCodeRequirement);
    codeInput.addEventListener('input', updateCodeRequirement);
    updateCodeRequirement();
}());
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
