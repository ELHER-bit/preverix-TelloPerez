<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/error_handler.php';

start_app_session();

$pageTitle = 'Ficha de expediente';
$activePage = 'expediente';
$flashSuccess = take_flash('success');
$errors = [];
$pageError = null;
$databaseReady = false;
$organizations = [];
$organizationsById = [];
$existingRecord = null;
$isNew = false;
$recordId = null;
$duplicateRecordId = null;
$values = [
    'organizacion_id' => '',
    'pais' => '',
    'sector' => '',
    'oferta' => '',
    'ruta_activa' => '',
    'hito_exito' => '',
    'profundidad' => 'Estándar',
    'modo' => 'Desde cero',
    'formato_entrega' => 'PDF estructurado descargable (y vista web HTML/JSON auditable)',
];
$routes = ['R00', 'R01', 'R00 y luego R01'];
$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$requestedNew = isset($_GET['new']) && $_GET['new'] === '1';

try {
    $pdo = database_connection();
    $organizationStatement = $pdo->prepare(
        'SELECT organizacion_id, razon_social, nombre_comercial
         FROM organizacion
         ORDER BY razon_social'
    );
    $organizationStatement->execute();
    $organizations = $organizationStatement->fetchAll();
    foreach ($organizations as $organization) {
        $organizationsById[(string) $organization['organizacion_id']] = $organization;
    }
    $databaseReady = true;
} catch (PDOException $exception) {
    error_log('PREVERIX: conexión o lectura inicial de la base falló: ' . $exception->getMessage());
    $pageError = 'No fue posible cargar los datos de la ficha. Revisa la conexión local a la base de datos.';
} catch (RuntimeException $exception) {
    error_log('PREVERIX: configuración de base inválida: ' . $exception->getMessage());
    $pageError = ERROR_GENERICO_HTML;
}

if ($databaseReady && $isPost) {
    $postedId = posted_string('expediente_id');
    if ($postedId === '') {
        $isNew = true;
        try {
            $existingIdStatement = $pdo->prepare(
                'SELECT expediente_id
                 FROM expediente
                 ORDER BY expediente_id
                 LIMIT 1'
            );
            $existingIdStatement->execute();
            $existingId = $existingIdStatement->fetchColumn();
            if ($existingId !== false) {
                $recordId = (int) $existingId;
                $duplicateRecordId = $recordId;
                $pageError = 'Ya existe una ficha de expediente. Edita la ficha existente en lugar de crear otra.';
            }
        } catch (PDOException $exception) {
            error_log('PREVERIX: no se pudo comprobar si ya existe un expediente: ' . $exception->getMessage());
            $pageError = 'No fue posible comprobar si ya existe una ficha.';
        }
    } elseif (ctype_digit($postedId) && (int) $postedId > 0) {
        $recordId = (int) $postedId;
        try {
            $recordStatement = $pdo->prepare(
                'SELECT expediente_id, organizacion_id, pais, sector, oferta, ruta_activa,
                        hito_exito, profundidad, modo, formato_entrega
                 FROM expediente
                 WHERE expediente_id = :expediente_id'
            );
            $recordStatement->execute(['expediente_id' => $recordId]);
            $existingRecord = $recordStatement->fetch() ?: null;
            if ($existingRecord === null) {
                $pageError = 'No se encontró el expediente que intentas editar.';
            }
        } catch (PDOException $exception) {
            error_log('PREVERIX: no se pudo leer el expediente solicitado: ' . $exception->getMessage());
            $pageError = 'No fue posible cargar el expediente solicitado.';
        }
    } else {
        $pageError = 'El identificador del expediente no es válido.';
    }

    if (!hash_equals(csrf_token(), posted_string('csrf_token'))) {
        $pageError = 'La solicitud venció o no es válida. Recarga la ficha e inténtalo nuevamente.';
    }

    $values = [
        'organizacion_id' => posted_string('organizacion_id'),
        'pais' => posted_string('pais'),
        'sector' => posted_string('sector'),
        'oferta' => posted_string('oferta'),
        'ruta_activa' => posted_string('ruta_activa'),
        'hito_exito' => posted_string('hito_exito'),
        'profundidad' => $isNew ? posted_string('profundidad') : (string) ($existingRecord['profundidad'] ?? ''),
        'modo' => $isNew ? posted_string('modo') : (string) ($existingRecord['modo'] ?? ''),
        'formato_entrega' => $isNew ? posted_string('formato_entrega') : (string) ($existingRecord['formato_entrega'] ?? ''),
    ];

    if ($pageError === null) {
        $organizationId = filter_var($values['organizacion_id'], FILTER_VALIDATE_INT);
        if ($organizationId === false || $organizationId < 1 || !isset($organizationsById[(string) $organizationId])) {
            $errors['organizacion_id'] = 'Selecciona un cliente válido.';
        } else {
            $values['organizacion_id'] = (string) $organizationId;
        }

        $requiredFields = [
            'pais' => ['País', 100],
            'sector' => ['Sector', 100],
            'oferta' => ['Oferta', 255],
            'hito_exito' => ['Objetivo', 255],
            'ruta_activa' => ['Ruta activa', 20],
        ];
        if ($isNew) {
            $requiredFields['profundidad'] = ['Profundidad', 30];
            $requiredFields['modo'] = ['Modo', 30];
            $requiredFields['formato_entrega'] = ['Formato de entrega', 255];
        }

        foreach ($requiredFields as $field => [$label, $maximumLength]) {
            if ($values[$field] === '') {
                $errors[$field] = 'El campo ' . $label . ' es obligatorio.';
            } elseif (text_length($values[$field]) > $maximumLength) {
                $errors[$field] = 'El campo ' . $label . ' no puede superar ' . $maximumLength . ' caracteres.';
            }
        }

        if ($values['ruta_activa'] !== '' && !in_array($values['ruta_activa'], $routes, true)) {
            $errors['ruta_activa'] = 'Selecciona una ruta válida.';
        }
    }

    if ($pageError === null && $errors === []) {
        try {
            if ($isNew) {
                $saveStatement = $pdo->prepare(
                    'INSERT INTO expediente
                        (organizacion_id, pais, sector, oferta, ruta_activa, hito_exito,
                         profundidad, modo, formato_entrega)
                     VALUES
                        (:organizacion_id, :pais, :sector, :oferta, :ruta_activa, :hito_exito,
                         :profundidad, :modo, :formato_entrega)'
                );
                $saveStatement->execute([
                    'organizacion_id' => (int) $values['organizacion_id'],
                    'pais' => $values['pais'],
                    'sector' => $values['sector'],
                    'oferta' => $values['oferta'],
                    'ruta_activa' => $values['ruta_activa'],
                    'hito_exito' => $values['hito_exito'],
                    'profundidad' => $values['profundidad'],
                    'modo' => $values['modo'],
                    'formato_entrega' => $values['formato_entrega'],
                ]);
                $recordId = (int) $pdo->lastInsertId();
            } else {
                $saveStatement = $pdo->prepare(
                    'UPDATE expediente
                     SET organizacion_id = :organizacion_id,
                         pais = :pais,
                         sector = :sector,
                         oferta = :oferta,
                         ruta_activa = :ruta_activa,
                         hito_exito = :hito_exito
                     WHERE expediente_id = :expediente_id'
                );
                $saveStatement->execute([
                    'organizacion_id' => (int) $values['organizacion_id'],
                    'pais' => $values['pais'],
                    'sector' => $values['sector'],
                    'oferta' => $values['oferta'],
                    'ruta_activa' => $values['ruta_activa'],
                    'hito_exito' => $values['hito_exito'],
                    'expediente_id' => $recordId,
                ]);
            }

            set_flash('success', 'La ficha del expediente se guardó correctamente.');
            header('Location: expediente.php?' . http_build_query(['id' => $recordId]));
            exit;
        } catch (PDOException $exception) {
            error_log('PREVERIX: no se pudo guardar el expediente: ' . $exception->getMessage());
            $pageError = 'No se pudo guardar la ficha. Revisa los datos e inténtalo nuevamente.';
        }
    }
} elseif ($databaseReady) {
    if ($requestedNew) {
        $isNew = true;
        try {
            $existingIdStatement = $pdo->prepare(
                'SELECT expediente_id
                 FROM expediente
                 ORDER BY expediente_id
                 LIMIT 1'
            );
            $existingIdStatement->execute();
            $existingId = $existingIdStatement->fetchColumn();
            if ($existingId !== false) {
                $recordId = (int) $existingId;
                $duplicateRecordId = $recordId;
                $pageError = 'Ya existe una ficha de expediente. Edita la ficha existente en lugar de crear otra.';
            }
        } catch (PDOException $exception) {
            error_log('PREVERIX: no se pudo comprobar si ya existe un expediente: ' . $exception->getMessage());
            $pageError = 'No fue posible comprobar si ya existe una ficha.';
        }
    } elseif (isset($_GET['id'])) {
        $requestedIdValue = $_GET['id'];
        $requestedId = is_string($requestedIdValue)
            ? filter_var($requestedIdValue, FILTER_VALIDATE_INT)
            : false;
        if ($requestedId === false || $requestedId < 1) {
            $pageError = 'El identificador del expediente no es válido.';
        } else {
            $recordId = $requestedId;
        }
    }

    if ($pageError === null && !$isNew) {
        try {
            $sql = $recordId === null
                ? 'SELECT expediente_id, organizacion_id, pais, sector, oferta, ruta_activa,
                          hito_exito, profundidad, modo, formato_entrega
                   FROM expediente
                   ORDER BY expediente_id
                   LIMIT 1'
                : 'SELECT expediente_id, organizacion_id, pais, sector, oferta, ruta_activa,
                          hito_exito, profundidad, modo, formato_entrega
                   FROM expediente
                   WHERE expediente_id = :expediente_id';
            $recordStatement = $pdo->prepare($sql);
            if ($recordId !== null) {
                $recordStatement->execute(['expediente_id' => $recordId]);
            } else {
                $recordStatement->execute();
            }
            $existingRecord = $recordStatement->fetch() ?: null;

            if ($recordId !== null && $existingRecord === null) {
                $pageError = 'No se encontró el expediente solicitado.';
            } elseif ($existingRecord === null) {
                $isNew = true;
            } else {
                $recordId = (int) $existingRecord['expediente_id'];
            }
        } catch (PDOException $exception) {
            error_log('PREVERIX: no se pudo leer el expediente: ' . $exception->getMessage());
            $pageError = 'No fue posible cargar el expediente solicitado.';
        }
    }

    if ($existingRecord !== null) {
        foreach ($values as $field => $unused) {
            $values[$field] = (string) ($existingRecord[$field] ?? '');
        }
    }
}

require __DIR__ . '/includes/header.php';

if ($flashSuccess !== null) {
    echo '<p class="alert-success" role="status">' . h($flashSuccess) . '</p>';
}
if ($pageError !== null) {
    echo '<p class="alert-error" role="alert">' . h($pageError) . '</p>';
}
if ($duplicateRecordId !== null) {
    echo '<p><a href="expediente.php?id=' . h($duplicateRecordId) . '">Abrir la ficha existente</a></p>';
}
?>

<?php if ($databaseReady && $pageError === null): ?>
    <div class="actions">
        <?php if ($recordId !== null): ?>
            <span>Expediente #<?= h($recordId) ?></span>
        <?php else: ?>
            <span>Nuevo expediente</span>
        <?php endif; ?>
    </div>

    <?php if (!$isNew): ?>
        <p class="notice">
            Profundidad, modo y formato de entrega se conservan al editar. Su cambio con historial queda pendiente (R-10 parcial en P1).
        </p>
    <?php endif; ?>

    <form class="form-card" method="post" action="expediente.php<?= $recordId !== null ? '?id=' . h($recordId) : '?new=1' ?>">
        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="expediente_id" value="<?= $recordId !== null ? h($recordId) : '' ?>">

        <div class="form-grid">
            <div class="field">
                <label for="organizacion_id">Cliente <span aria-hidden="true">*</span></label>
                <select id="organizacion_id" name="organizacion_id" required<?= isset($errors['organizacion_id']) ? ' aria-invalid="true"' : '' ?>>
                    <option value="">Selecciona un cliente</option>
                    <?php foreach ($organizations as $organization): ?>
                        <?php $organizationId = (string) $organization['organizacion_id']; ?>
                        <option value="<?= h($organizationId) ?>"<?= $values['organizacion_id'] === $organizationId ? ' selected' : '' ?>>
                            <?= h($organization['razon_social']) ?> — <?= h($organization['nombre_comercial']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['organizacion_id'])): ?>
                    <p class="field-error" role="alert"><?= h($errors['organizacion_id']) ?></p>
                <?php endif; ?>
            </div>

            <div class="field">
                <label for="pais">País <span aria-hidden="true">*</span></label>
                <input id="pais" name="pais" maxlength="100" required value="<?= h($values['pais']) ?>"<?= isset($errors['pais']) ? ' aria-invalid="true"' : '' ?>>
                <?php if (isset($errors['pais'])): ?>
                    <p class="field-error" role="alert"><?= h($errors['pais']) ?></p>
                <?php endif; ?>
            </div>

            <div class="field">
                <label for="sector">Sector <span aria-hidden="true">*</span></label>
                <input id="sector" name="sector" maxlength="100" required value="<?= h($values['sector']) ?>"<?= isset($errors['sector']) ? ' aria-invalid="true"' : '' ?>>
                <?php if (isset($errors['sector'])): ?>
                    <p class="field-error" role="alert"><?= h($errors['sector']) ?></p>
                <?php endif; ?>
            </div>

            <div class="field">
                <label for="ruta_activa">Ruta activa <span aria-hidden="true">*</span></label>
                <select id="ruta_activa" name="ruta_activa" required<?= isset($errors['ruta_activa']) ? ' aria-invalid="true"' : '' ?>>
                    <option value="">Selecciona una ruta</option>
                    <?php foreach ($routes as $route): ?>
                        <option value="<?= h($route) ?>"<?= $values['ruta_activa'] === $route ? ' selected' : '' ?>><?= h($route) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['ruta_activa'])): ?>
                    <p class="field-error" role="alert"><?= h($errors['ruta_activa']) ?></p>
                <?php endif; ?>
            </div>

            <div class="field field-wide">
                <label for="oferta">Oferta <span aria-hidden="true">*</span></label>
                <input id="oferta" name="oferta" maxlength="255" required value="<?= h($values['oferta']) ?>"<?= isset($errors['oferta']) ? ' aria-invalid="true"' : '' ?>>
                <?php if (isset($errors['oferta'])): ?>
                    <p class="field-error" role="alert"><?= h($errors['oferta']) ?></p>
                <?php endif; ?>
            </div>

            <div class="field field-wide">
                <label for="hito_exito">Objetivo <span aria-hidden="true">*</span></label>
                <textarea id="hito_exito" name="hito_exito" maxlength="255" required<?= isset($errors['hito_exito']) ? ' aria-invalid="true"' : '' ?>><?= h($values['hito_exito']) ?></textarea>
                <?php if (isset($errors['hito_exito'])): ?>
                    <p class="field-error" role="alert"><?= h($errors['hito_exito']) ?></p>
                <?php endif; ?>
            </div>

            <div class="field">
                <label for="profundidad">Profundidad <span aria-hidden="true">*</span></label>
                <input id="profundidad" name="profundidad" maxlength="30" required value="<?= h($values['profundidad']) ?>"<?= $isNew ? '' : ' readonly' ?><?= isset($errors['profundidad']) ? ' aria-invalid="true"' : '' ?>>
                <?php if (isset($errors['profundidad'])): ?>
                    <p class="field-error" role="alert"><?= h($errors['profundidad']) ?></p>
                <?php endif; ?>
            </div>

            <div class="field">
                <label for="modo">Modo <span aria-hidden="true">*</span></label>
                <input id="modo" name="modo" maxlength="30" required value="<?= h($values['modo']) ?>"<?= $isNew ? '' : ' readonly' ?><?= isset($errors['modo']) ? ' aria-invalid="true"' : '' ?>>
                <?php if (isset($errors['modo'])): ?>
                    <p class="field-error" role="alert"><?= h($errors['modo']) ?></p>
                <?php endif; ?>
            </div>

            <div class="field field-wide">
                <label for="formato_entrega">Formato de entrega <span aria-hidden="true">*</span></label>
                <input id="formato_entrega" name="formato_entrega" maxlength="255" required value="<?= h($values['formato_entrega']) ?>"<?= $isNew ? '' : ' readonly' ?><?= isset($errors['formato_entrega']) ? ' aria-invalid="true"' : '' ?>>
                <?php if (isset($errors['formato_entrega'])): ?>
                    <p class="field-error" role="alert"><?= h($errors['formato_entrega']) ?></p>
                <?php endif; ?>
            </div>
        </div>

        <div class="actions">
            <button type="submit"><?= $isNew ? 'Crear expediente' : 'Guardar cambios' ?></button>
        </div>
    </form>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
