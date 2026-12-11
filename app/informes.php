<?php
/**
 * Informes — Lista los registros de informe_n8n del más reciente al más antiguo.
 * Muestra: fecha, expediente, total_vacios, resumen y payload desplegable.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/error_handler.php';

start_app_session();

$pageTitle  = 'Informes n8n';
$activePage = 'informes';

$informes  = [];
$pageError = null;

try {
    $pdo = database_connection();

    /* Verificar que las columnas total_vacios y payload existan
       (pueden no estar si migrate_dia6.sql no se ejecutó aún). */
    $cols = $pdo->query(
        "SELECT COLUMN_NAME
           FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME   = 'informe_n8n'"
    )->fetchAll(\PDO::FETCH_COLUMN);

    $hasTotalVacios = in_array('total_vacios', $cols, true);
    $hasPayload     = in_array('payload', $cols, true);

    $selectExtra  = '';
    if ($hasTotalVacios) {
        $selectExtra .= ', i.total_vacios';
    }
    if ($hasPayload) {
        $selectExtra .= ', i.payload';
    }

    $stmt = $pdo->query(
        "SELECT i.informe_id, i.expediente_id, i.fecha, i.resumen{$selectExtra},
                e.oferta, o.razon_social
           FROM informe_n8n i
           LEFT JOIN expediente e USING (expediente_id)
           LEFT JOIN organizacion o USING (organizacion_id)
          ORDER BY i.fecha DESC"
    );
    $informes = $stmt->fetchAll();

} catch (Throwable $e) {
    error_log('PREVERIX [informes]: ' . $e->getMessage());
    $pageError = ERROR_GENERICO_HTML;
}

require __DIR__ . '/includes/header.php';
?>

<?php if ($pageError !== null): ?>
<section class="panel" role="alert">
    <p class="alert-error"><?= h($pageError) ?></p>
</section>
<?php elseif (empty($informes)): ?>
<section class="panel">
    <p class="empty-state">
        No hay informes registrados todavía.
        Los informes se crean automáticamente cuando n8n llama a
        <code>POST /app/api/informe.php</code>.
    </p>
</section>
<?php else: ?>
<section class="panel" aria-labelledby="heading-informes">
    <h2 id="heading-informes" style="margin-top:0;">
        <?= h((string) count($informes)) ?> informe<?= count($informes) !== 1 ? 's' : '' ?> recibido<?= count($informes) !== 1 ? 's' : '' ?>
    </h2>

    <div class="table-scroll">
        <table class="extraction-table" style="min-width:760px;">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Fecha</th>
                    <th>Expediente</th>
                    <th>Organización / oferta</th>
                    <th>Vacíos</th>
                    <th>Resumen</th>
                    <th>Payload</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($informes as $inf): ?>
                <?php
                    $payloadRaw = $inf['payload'] ?? null;
                    $payloadPretty = '';
                    if ($payloadRaw !== null && $payloadRaw !== '') {
                        $decoded = json_decode($payloadRaw, true);
                        $payloadPretty = $decoded !== null
                            ? json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                            : $payloadRaw;
                    }
                ?>
                <tr>
                    <td><?= h((string) $inf['informe_id']) ?></td>
                    <td style="white-space:nowrap;"><?= h($inf['fecha']) ?></td>
                    <td>
                        <?php if ($inf['expediente_id'] !== null): ?>
                            <span class="record-code">#<?= h((string) $inf['expediente_id']) ?></span>
                        <?php else: ?>
                            <span class="muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($inf['razon_social']): ?>
                            <?= h($inf['razon_social']) ?>
                            <?php if ($inf['oferta']): ?>
                                <br><span class="muted" style="font-size:.88rem;"><?= h($inf['oferta']) ?></span>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="muted">Sin expediente</span>
                        <?php endif; ?>
                    </td>
                    <td style="text-align:center;">
                        <?php if (isset($inf['total_vacios']) && $inf['total_vacios'] !== null): ?>
                            <strong style="color:<?= (int)$inf['total_vacios'] > 0 ? '#a01818' : '#155d2b' ?>;">
                                <?= h((string) $inf['total_vacios']) ?>
                            </strong>
                        <?php else: ?>
                            <span class="muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td><?= h($inf['resumen']) ?></td>
                    <td>
                        <?php if ($payloadPretty !== ''): ?>
                        <details>
                            <summary style="cursor:pointer;color:#145b77;font-size:.88rem;">Ver JSON</summary>
                            <pre style="
                                margin-top:.5rem;
                                white-space:pre-wrap;
                                word-break:break-word;
                                background:#f7f9fb;
                                border:1px solid #d6e0e5;
                                border-radius:.3rem;
                                padding:.65rem;
                                font-size:.8rem;
                                max-height:280px;
                                overflow-y:auto;
                            "><?= h($payloadPretty) ?></pre>
                        </details>
                        <?php else: ?>
                        <span class="muted">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
