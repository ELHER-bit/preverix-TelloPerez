<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/error_handler.php';
require_once __DIR__ . '/auditor/auditor.php';

start_app_session();

$pageTitle = 'Auditoría';
$activePage = 'auditoria';
$pageError = null;
$auditoria = null;
$simular = false;

function auditoria_estado_clase(string $estado): string
{
    return [
        'No aplica' => 'state-na',
        'Sin evidencia' => 'state-empty',
        'Solo sugerida' => 'state-suggested',
        'Evidencia parcial' => 'state-partial',
        'Con evidencia del cliente' => 'state-confirmed',
    ][$estado] ?? 'state-empty';
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!hash_equals(csrf_token(), posted_string('csrf_token'))) {
        $pageError = 'La sesión del formulario venció. Recarga la página e inténtalo de nuevo.';
    } elseif (posted_string('accion') === 'simular') {
        $simular = true;
    }
}

$expedienteId = null;
if (isset($_GET['expediente_id'])) {
    $rawId = $_GET['expediente_id'];
    if (!is_string($rawId) || !ctype_digit($rawId) || (int) $rawId < 1) {
        http_response_code(400);
        $pageError = 'El identificador de expediente no es válido.';
    } else {
        $expedienteId = (int) $rawId;
    }
}

try {
    if ($pageError === null) {
        $pdo = database_connection();
        $auditoria = auditor_evaluar_expediente($pdo, $expedienteId, $simular);
        if ($auditoria === null) {
            http_response_code(404);
            $pageError = 'No se encontró el expediente solicitado para auditar.';
        }
    }
} catch (PDOException $exception) {
    error_log('PREVERIX: error al ejecutar el auditor: ' . $exception->getMessage());
    http_response_code(500);
    $pageError = 'No fue posible ejecutar la auditoría. Revisa la conexión local a la base de datos.';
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
        <p><a href="index.php">Volver al inicio</a></p>
    </section>
<?php elseif ($auditoria !== null): ?>
    <?php if ($auditoria['simulacion']): ?>
        <section class="simulation-banner" role="status">
            <strong>SIMULACIÓN</strong>
            <span>Se inyectaron afirmaciones virtuales «Confirmado por el cliente» con vigencia «vigente con evidencia» en todas las celdas aplicables. No se modificó la base de datos.</span>
        </section>
    <?php endif; ?>

    <section class="panel">
        <div class="audit-header">
            <div>
                <p class="record-code">Expediente #<?= h($auditoria['expediente_id']) ?> · <?= h($auditoria['organizacion']['razon_social']) ?></p>
                <p class="muted">Resultado no exhaustivo · Vacíos detectados: <strong><?= h($auditoria['total_vacios']) ?></strong></p>
            </div>
            <div class="actions">
                <form method="post" action="auditoria.php<?= $expedienteId !== null ? '?' . h(http_build_query(['expediente_id' => $expedienteId])) : '' ?>">
                    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                    <input type="hidden" name="accion" value="simular">
                    <button type="submit">Simular cobertura completa (no modifica la base)</button>
                </form>
                <?php if ($auditoria['simulacion']): ?>
                    <a class="button button-secondary" href="auditoria.php<?= $expedienteId !== null ? '?' . h(http_build_query(['expediente_id' => $expedienteId])) : '' ?>">Ver datos reales</a>
                <?php endif; ?>
                <a class="button button-secondary" href="mapa.php<?= $expedienteId !== null ? '?' . h(http_build_query(['expediente_id' => $expedienteId])) : '' ?>">Ver mapa 3 × 3</a>
            </div>
        </div>

        <div class="notice">
            <strong>Umbral R00 → R01 (R-17):</strong>
            <?= $auditoria['umbral_r01']['habilitado'] ? 'Habilitado' : 'Pendiente (R00 activo)' ?> —
            <?= h($auditoria['umbral_r01']['motivo']) ?>
        </div>

        <?php if ($auditoria['total_vacios'] === 0 && isset($auditoria['frase_cierre'])): ?>
            <p class="alert-success" role="status"><?= h($auditoria['frase_cierre']) ?></p>
        <?php endif; ?>
    </section>

    <section class="panel" aria-labelledby="celdas-heading">
        <h2 id="celdas-heading">Matriz de nueve celdas (familia × nivel)</h2>
        <div class="table-scroll">
            <table class="verification-table audit-table">
                <thead>
                    <tr>
                        <th scope="col">Familia</th>
                        <th scope="col">Nivel</th>
                        <th scope="col">Aplicabilidad</th>
                        <th scope="col">Prioridad</th>
                        <th scope="col">Cargos</th>
                        <th scope="col">Afirmaciones</th>
                        <th scope="col">Estado</th>
                        <th scope="col">Motivo</th>
                        <th scope="col">Tarea correctiva</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($auditoria['celdas'] as $celda): ?>
                        <tr>
                            <td><?= h($celda['familia']) ?></td>
                            <td><?= h($celda['nivel']) ?></td>
                            <td><?= h($celda['aplicabilidad']) ?></td>
                            <td><?= h($celda['prioridad'] ?? '—') ?></td>
                            <td><?= h($celda['total_cargos']) ?></td>
                            <td><?= h($celda['total_afirmaciones']) ?></td>
                            <td>
                                <span class="state-badge <?= h(auditoria_estado_clase($celda['estado'])) ?>">
                                    <?= h($celda['estado']) ?>
                                </span>
                            </td>
                            <td><?= h($celda['motivo']) ?></td>
                            <td><?= $celda['tarea_correctiva'] === null ? '—' : h($celda['tarea_correctiva']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel" aria-labelledby="sin-clasificar-heading">
        <h2 id="sin-clasificar-heading">Cargos sin clasificar (<?= h(count($auditoria['cargos_sin_clasificar'])) ?>)</h2>
        <?php if ($auditoria['cargos_sin_clasificar'] === []): ?>
            <p class="muted">Todos los cargos registrados tienen familia funcional y nivel asignados.</p>
        <?php else: ?>
            <div class="table-scroll">
                <table class="verification-table">
                    <thead>
                        <tr>
                            <th scope="col">Cargo</th>
                            <th scope="col">Familia actual</th>
                            <th scope="col">Nivel actual</th>
                            <th scope="col">Afirmaciones</th>
                            <th scope="col">Motivo</th>
                            <th scope="col">Tarea correctiva</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($auditoria['cargos_sin_clasificar'] as $cargo): ?>
                            <tr>
                                <td>
                                    <a href="detalle.php?<?= h(http_build_query(['tipo' => 'cargo', 'id' => $cargo['cargo_id']])) ?>">
                                        <?= h($cargo['titulo_original']) ?>
                                    </a>
                                    <?php if ($cargo['es_simulada']): ?>
                                        <span class="simulation-badge">Simulado</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= h($cargo['familia_funcional'] ?? 'Nula') ?></td>
                                <td><?= h($cargo['nivel'] ?? 'Nulo') ?></td>
                                <td>
                                    <?php if ($cargo['afirmaciones'] === []): ?>
                                        <span class="muted">Sin afirmaciones</span>
                                    <?php else: ?>
                                        <?= h(implode(', ', array_column($cargo['afirmaciones'], 'codigo_afirmacion'))) ?>
                                    <?php endif; ?>
                                </td>
                                <td><?= h($cargo['motivo']) ?></td>
                                <td><?= h($cargo['tarea_correctiva']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="panel" aria-labelledby="conflictos-heading">
        <h2 id="conflictos-heading">Conflictos y evidencias pendientes (<?= h(count($auditoria['conflictos'])) ?>)</h2>
        <?php if ($auditoria['conflictos'] === []): ?>
            <p class="muted">No se detectaron conflictos abiertos entre fuentes ni afirmaciones en conflicto.</p>
        <?php else: ?>
            <div class="table-scroll">
                <table class="verification-table">
                    <thead>
                        <tr>
                            <th scope="col">Código</th>
                            <th scope="col">Sujeto</th>
                            <th scope="col">Atributo</th>
                            <th scope="col">Motivo</th>
                            <th scope="col">Tarea correctiva</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($auditoria['conflictos'] as $conflicto): ?>
                            <tr>
                                <td><span class="record-code"><?= h($conflicto['codigo_afirmacion']) ?></span></td>
                                <td><?= h($conflicto['sujeto']) ?></td>
                                <td><?= h($conflicto['atributo']) ?></td>
                                <td><?= h($conflicto['motivo']) ?></td>
                                <td><?= h($conflicto['tarea_correctiva']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
