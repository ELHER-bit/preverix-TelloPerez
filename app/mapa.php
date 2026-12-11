<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/error_handler.php';
require_once __DIR__ . '/auditor/auditor.php';

start_app_session();

$pageTitle = 'Mapa';
$activePage = 'mapa';
$pageError = null;
$auditoria = null;
$familias = auditor_familias_validas();
$niveles = auditor_niveles_validos();
$celdasPorClave = [];

function mapa_estado_clase(string $estado): string
{
    return [
        'No aplica' => 'state-na',
        'Sin evidencia' => 'state-empty',
        'Solo sugerida' => 'state-suggested',
        'Evidencia parcial' => 'state-partial',
        'Con evidencia del cliente' => 'state-confirmed',
    ][$estado] ?? 'state-empty';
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
        $auditoria = auditor_evaluar_expediente($pdo, $expedienteId, false);
        if ($auditoria === null) {
            http_response_code(404);
            $pageError = 'No se encontró el expediente solicitado.';
        } else {
            foreach ($auditoria['celdas'] as $celda) {
                $celdasPorClave[$celda['familia'] . '|' . $celda['nivel']] = $celda;
            }
        }
    }
} catch (PDOException $exception) {
    error_log('PREVERIX: no se pudo cargar el mapa: ' . $exception->getMessage());
    http_response_code(500);
    $pageError = 'No fue posible cargar el mapa. Revisa la conexión local a la base de datos.';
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
    <section class="panel">
        <div class="audit-header">
            <div>
                <p class="record-code">Expediente #<?= h($auditoria['expediente_id']) ?> · <?= h($auditoria['organizacion']['razon_social']) ?></p>
                <p class="muted">Resultado no exhaustivo · Vacíos: <strong><?= h($auditoria['total_vacios']) ?></strong> · Cargos sin clasificar (sin familia o nivel): <strong><?= h(count($auditoria['cargos_sin_clasificar'])) ?></strong></p>
            </div>
            <div class="actions">
                <a class="button" href="auditoria.php<?= $expedienteId !== null ? '?' . h(http_build_query(['expediente_id' => $expedienteId])) : '' ?>">Abrir auditoría detallada</a>
            </div>
        </div>

        <ul class="map-legend" aria-label="Leyenda de estados de celda">
            <li><span class="state-badge state-confirmed">Con evidencia del cliente</span> Confirmada o corroborada vigente</li>
            <li><span class="state-badge state-partial">Evidencia parcial</span> Tercero, profesional, usuario o vigencia pendiente</li>
            <li><span class="state-badge state-suggested">Solo sugerida</span> Solo «Sugerido por PREVERIX» o «Pendiente o en conflicto»</li>
            <li><span class="state-badge state-empty">Sin evidencia</span> Ninguna afirmación vigente en la celda</li>
            <li><span class="state-badge state-na">No aplica</span> Excluida por la ficha del expediente</li>
        </ul>
    </section>

    <section class="panel" aria-labelledby="mapa-matriz-heading">
        <h2 id="mapa-matriz-heading">Matriz familia × nivel</h2>
        <div class="table-scroll">
            <table class="matrix-table">
                <thead>
                    <tr>
                        <th scope="col">Familia funcional \ Nivel</th>
                        <?php foreach ($niveles as $nivel): ?>
                            <th scope="col"><?= h($nivel) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($familias as $familia): ?>
                        <tr>
                            <th scope="row"><?= h($familia) ?></th>
                            <?php foreach ($niveles as $nivel): ?>
                                <?php
                                $celda = $celdasPorClave[$familia . '|' . $nivel] ?? null;
                                $estado = $celda ? (string) $celda['estado'] : 'Sin evidencia';
                                $claseEstado = mapa_estado_clase($estado);
                                ?>
                                <td class="matrix-cell <?= h($claseEstado) ?>">
                                    <?php if ($celda === null): ?>
                                        <p class="muted">Celda no registrada</p>
                                    <?php else: ?>
                                        <div class="matrix-cell-top">
                                            <span class="state-badge <?= h($claseEstado) ?>"><?= h($estado) ?></span>
                                            <?php if ($celda['prioridad'] !== null): ?>
                                                <span class="muted"><?= h($celda['prioridad']) ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <p class="matrix-counts">
                                            Cargos: <strong><?= h($celda['total_cargos']) ?></strong> ·
                                            Afirmaciones: <strong><?= h($celda['total_afirmaciones']) ?></strong>
                                        </p>
                                        <details class="matrix-details">
                                            <summary>Ver cargos (<?= h(count($celda['cargos'])) ?>)</summary>
                                            <?php if ($celda['cargos'] === []): ?>
                                                <p class="muted">Sin cargos registrados en esta celda.</p>
                                            <?php else: ?>
                                                <ul class="matrix-cargo-list">
                                                    <?php foreach ($celda['cargos'] as $cargo): ?>
                                                        <li>
                                                            <div class="matrix-cargo-title">
                                                                <a href="detalle.php?<?= h(http_build_query(['tipo' => 'cargo', 'id' => $cargo['cargo_id']])) ?>">
                                                                    <?= h($cargo['titulo_original']) ?>
                                                                </a>
                                                                <?php if ($cargo['es_simulada']): ?>
                                                                    <span class="simulation-badge">Simulado</span>
                                                                <?php endif; ?>
                                                            </div>
                                                            <?php if ($cargo['codigo'] !== null): ?>
                                                                <span class="record-code"><?= h($cargo['codigo']) ?></span>
                                                            <?php endif; ?>
                                                            <?php if ($cargo['afirmaciones'] === []): ?>
                                                                <p class="muted">Sin afirmaciones vigentes.</p>
                                                            <?php else: ?>
                                                                <ul class="assertion-list">
                                                                    <?php foreach ($cargo['afirmaciones'] as $af): ?>
                                                                        <?php $esSugerida = $af['estado_evidencia'] === 'Sugerido por PREVERIX'; ?>
                                                                        <li class="claim-badge<?= $esSugerida ? ' claim-suggested' : '' ?>">
                                                                            <span class="record-code"><?= h($af['codigo_afirmacion']) ?></span> ·
                                                                            <?= h($af['atributo']) ?>: <?= h($af['estado_evidencia']) ?> (<?= h($af['estado_vigencia']) ?>)
                                                                        </li>
                                                                    <?php endforeach; ?>
                                                                </ul>
                                                            <?php endif; ?>
                                                        </li>
                                                    <?php endforeach; ?>
                                                </ul>
                                            <?php endif; ?>
                                        </details>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel" aria-labelledby="mapa-sin-clasificar-heading">
        <h2 id="mapa-sin-clasificar-heading">Cargos sin familia o nivel asignado (<?= h(count($auditoria['cargos_sin_clasificar'])) ?>)</h2>
        <?php if ($auditoria['cargos_sin_clasificar'] === []): ?>
            <p class="muted">0 cargos pendientes de clasificación.</p>
        <?php else: ?>
            <ul class="matrix-cargo-list">
                <?php foreach ($auditoria['cargos_sin_clasificar'] as $cargo): ?>
                    <li>
                        <a href="detalle.php?<?= h(http_build_query(['tipo' => 'cargo', 'id' => $cargo['cargo_id']])) ?>">
                            <?= h($cargo['titulo_original']) ?>
                        </a>
                        <?php if ($cargo['es_simulada']): ?>
                            <span class="simulation-badge">Simulado</span>
                        <?php endif; ?>
                        — <?= h($cargo['motivo']) ?>
                        <?php if ($cargo['afirmaciones'] !== []): ?>
                            (<span class="record-code"><?= h(implode(', ', array_column($cargo['afirmaciones'], 'codigo_afirmacion'))) ?></span>)
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
