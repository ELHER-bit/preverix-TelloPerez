<?php
/**
 * Reporte R01 — Informe ejecutivo listo para imprimir o guardar como PDF.
 *
 * Reúne:
 *   a) Ficha del expediente y organización (con etiquetas Simulado / Real).
 *   b) Cobertura del auditor determinista: tabla 9 celdas, conteo de vacíos,
 *      conflictos, cargos sin clasificar, estado del umbral R00 → R01.
 *   c) Cargos con afirmaciones vigentes (AF-NNNN + fuente).
 *   d) Último plan R01 aceptado y sus acciones, más las acciones base.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/error_handler.php';
require_once __DIR__ . '/auditor/auditor.php';

start_app_session();

$pageTitle  = 'Reporte R01';
$activePage = 'reporte';

/* ─── Parámetro opcional expediente_id ─────────────────────────────────── */
$expedienteId = null;
$pageError    = null;

if (isset($_GET['expediente_id'])) {
    $rawId = $_GET['expediente_id'];
    if (!is_string($rawId) || !ctype_digit($rawId) || (int) $rawId < 1) {
        $pageError = 'El identificador de expediente no es válido.';
    } else {
        $expedienteId = (int) $rawId;
    }
}

/* ─── Ejecutar auditor y cargar datos adicionales ───────────────────────── */
$auditoria      = null;
$cargosConAf    = [];
$ultimoPlan     = null;
$accionesBase   = [];
$accionesPlan   = [];
$expFicha       = null;

if ($pageError === null) {
    try {
        $pdo       = database_connection();
        $auditoria = auditor_evaluar_expediente($pdo, $expedienteId, false);

        if ($auditoria === null) {
            $pageError = 'No se encontró el expediente solicitado.';
        } else {
            $expId  = (int) $auditoria['expediente_id'];
            $orgId  = (int) $auditoria['organizacion']['organizacion_id'];

            /* Ficha completa del expediente */
            $stmtExp = $pdo->prepare(
                'SELECT e.*, o.razon_social, o.nombre_comercial, o.alias_es,
                        o.alias_en, o.dominio_oficial
                   FROM expediente e
                   JOIN organizacion o USING (organizacion_id)
                  WHERE e.expediente_id = ?'
            );
            $stmtExp->execute([$expId]);
            $expFicha = $stmtExp->fetch();

            /* Cargos con afirmaciones vigentes (ya calculados por el auditor) */
            foreach ($auditoria['celdas'] as $celda) {
                foreach ($celda['cargos'] as $cargo) {
                    $cid = (int) $cargo['cargo_id'];
                    if (!isset($cargosConAf[$cid])) {
                        $cargosConAf[$cid] = $cargo;
                    }
                }
            }
            /* Incluir también cargos sin clasificar que tengan afirmaciones */
            foreach ($auditoria['cargos_sin_clasificar'] as $cargo) {
                $cid = (int) $cargo['cargo_id'];
                if (!isset($cargosConAf[$cid])) {
                    $cargosConAf[$cid] = $cargo;
                }
            }

            /* Último plan R01 aceptado del expediente */
            $stmtPlan = $pdo->prepare(
                'SELECT * FROM plan_r01
                  WHERE expediente_id = ?
                  ORDER BY creado_en DESC
                  LIMIT 1'
            );
            $stmtPlan->execute([$expId]);
            $ultimoPlan = $stmtPlan->fetch() ?: null;

            /* Acciones del expediente */
            $stmtAcc = $pdo->prepare(
                'SELECT accion_id, plan_id, paso, responsable, fecha, canal, estado
                   FROM accion
                  WHERE expediente_id = ?
                  ORDER BY plan_id IS NULL DESC, accion_id ASC'
            );
            $stmtAcc->execute([$expId]);
            foreach ($stmtAcc->fetchAll() as $acc) {
                if ($acc['plan_id'] === null) {
                    $accionesBase[] = $acc;
                } else {
                    $accionesPlan[] = $acc;
                }
            }
        }
    } catch (Throwable $e) {
        error_log('PREVERIX [reporte]: ' . $e->getMessage());
        $pageError = ERROR_GENERICO_HTML;
    }
}

/* ─── Helpers de presentación ───────────────────────────────────────────── */
function estado_clase_reporte(string $estado): string
{
    return [
        'No aplica'               => 'state-na',
        'Sin evidencia'           => 'state-empty',
        'Solo sugerida'           => 'state-suggested',
        'Evidencia parcial'       => 'state-partial',
        'Con evidencia del cliente' => 'state-confirmed',
    ][$estado] ?? 'state-empty';
}

require __DIR__ . '/includes/header.php';
?>

<div class="actions no-print" style="margin-bottom:1rem;">
    <button type="button" onclick="window.print()">🖨 Imprimir / Guardar PDF</button>
</div>

<?php if ($pageError !== null): ?>
<section class="panel" role="alert">
    <p class="alert-error"><?= h($pageError) ?></p>
    <p><a href="index.php">Volver al inicio</a></p>
</section>
<?php else: ?>

<!-- ══════════════════════════════════════════════════
     A) FICHA DEL EXPEDIENTE Y LA ORGANIZACIÓN
     ══════════════════════════════════════════════════ -->
<section class="panel reporte-seccion" aria-labelledby="sec-ficha">
    <h2 id="sec-ficha">A. Ficha del expediente</h2>

    <div class="detail-fields">
        <dt>Expediente ID</dt>
        <dd><?= h((string) $expFicha['expediente_id']) ?></dd>

        <dt>Organización</dt>
        <dd>
            <?= h($expFicha['razon_social']) ?>
            <?php if ($expFicha['nombre_comercial'] !== $expFicha['razon_social']): ?>
                <span class="muted">(<?= h($expFicha['nombre_comercial']) ?>)</span>
            <?php endif; ?>
            <span class="state-badge state-confirmed" style="margin-left:.4rem;font-size:.8rem;">Real</span>
        </dd>

        <dt>Alias ES / EN</dt>
        <dd><?= h($expFicha['alias_es']) ?> / <?= h($expFicha['alias_en']) ?></dd>

        <dt>Dominio oficial</dt>
        <dd>
            <?php if ($expFicha['dominio_oficial']): ?>
                <a href="<?= h('https://' . $expFicha['dominio_oficial']) ?>" target="_blank" rel="noopener">
                    <?= h($expFicha['dominio_oficial']) ?>
                </a>
            <?php else: ?>
                <span class="muted">No registrado</span>
            <?php endif; ?>
        </dd>

        <dt>País / Sector</dt>
        <dd><?= h($expFicha['pais']) ?> / <?= h($expFicha['sector']) ?></dd>

        <dt>Oferta</dt>
        <dd><?= h($expFicha['oferta']) ?></dd>

        <dt>Ruta activa</dt>
        <dd><?= h($expFicha['ruta_activa']) ?></dd>

        <dt>Hito de éxito</dt>
        <dd><?= h($expFicha['hito_exito']) ?></dd>

        <dt>Profundidad / Modo</dt>
        <dd><?= h($expFicha['profundidad']) ?> / <?= h($expFicha['modo']) ?></dd>

        <dt>Formato de entrega</dt>
        <dd><?= h($expFicha['formato_entrega']) ?></dd>
    </div>

    <p class="notice" style="margin-top:1rem;padding:.6rem .9rem;">
        <strong>Alcance:</strong> Las personas registradas en este informe son simuladas
        (identificador <code>DEMO-</code>). La organización y sus cargos son reales según
        fuentes oficiales públicas. Resultado de auditoría no exhaustivo; un vacío
        detectado no prueba que no existan otros cargos.
    </p>
</section>

<!-- ══════════════════════════════════════════════════
     B) COBERTURA DEL AUDITOR
     ══════════════════════════════════════════════════ -->
<section class="panel reporte-seccion" aria-labelledby="sec-auditoria" style="margin-top:1rem;">
    <h2 id="sec-auditoria">B. Cobertura del auditor (resultado no exhaustivo)</h2>

    <!-- Resumen numérico -->
    <div style="display:flex;flex-wrap:wrap;gap:1rem;margin-bottom:1rem;">
        <div class="panel" style="flex:1;min-width:140px;text-align:center;padding:.75rem;">
            <div style="font-size:2rem;font-weight:700;color:#a01818;"><?= h((string) $auditoria['total_vacios']) ?></div>
            <div class="muted" style="font-size:.9rem;">Vacíos</div>
        </div>
        <div class="panel" style="flex:1;min-width:140px;text-align:center;padding:.75rem;">
            <div style="font-size:2rem;font-weight:700;color:#6b4c00;"><?= h((string) count($auditoria['conflictos'])) ?></div>
            <div class="muted" style="font-size:.9rem;">Conflictos</div>
        </div>
        <div class="panel" style="flex:1;min-width:140px;text-align:center;padding:.75rem;">
            <div style="font-size:2rem;font-weight:700;color:#43545e;"><?= h((string) count($auditoria['cargos_sin_clasificar'])) ?></div>
            <div class="muted" style="font-size:.9rem;">Sin clasificar</div>
        </div>
        <div class="panel" style="flex:1;min-width:140px;text-align:center;padding:.75rem;">
            <div style="font-size:2rem;font-weight:700;color:<?= $auditoria['umbral_r01']['habilitado'] ? '#155d2b' : '#a01818' ?>;">
                <?= $auditoria['umbral_r01']['habilitado'] ? '✓' : '✗' ?>
            </div>
            <div class="muted" style="font-size:.9rem;">Umbral R01</div>
        </div>
    </div>

    <!-- Estado umbral -->
    <div class="notice" style="margin-bottom:1rem;">
        <strong>Umbral R00 → R01:</strong>
        <?= $auditoria['umbral_r01']['habilitado'] ? 'Habilitado' : 'Pendiente (R00 activo)' ?> —
        <?= h($auditoria['umbral_r01']['motivo']) ?>
    </div>

    <?php if ($auditoria['total_vacios'] === 0 && isset($auditoria['frase_cierre'])): ?>
    <p class="alert-success" style="margin-bottom:1rem;"><?= h($auditoria['frase_cierre']) ?></p>
    <?php endif; ?>

    <!-- Tabla 9 celdas -->
    <h3 style="font-size:1rem;margin-top:0;">Matriz familia × nivel (9 celdas)</h3>
    <div class="table-scroll">
        <table class="extraction-table audit-table">
            <thead>
                <tr>
                    <th>Familia</th>
                    <th>Nivel</th>
                    <th>Aplica</th>
                    <th>Prioridad</th>
                    <th>Cargos</th>
                    <th>Afirm.</th>
                    <th>Estado</th>
                    <th>Motivo</th>
                    <th class="no-print">Tarea correctiva</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($auditoria['celdas'] as $celda): ?>
                <tr>
                    <td><?= h($celda['familia']) ?></td>
                    <td><?= h($celda['nivel']) ?></td>
                    <td><?= h($celda['aplicabilidad']) ?></td>
                    <td><?= h($celda['prioridad'] ?? '—') ?></td>
                    <td><?= h((string) $celda['total_cargos']) ?></td>
                    <td><?= h((string) $celda['total_afirmaciones']) ?></td>
                    <td>
                        <span class="state-badge <?= h(estado_clase_reporte($celda['estado'])) ?>">
                            <?= h($celda['estado']) ?>
                        </span>
                    </td>
                    <td><?= h($celda['motivo']) ?></td>
                    <td class="no-print"><?= $celda['tarea_correctiva'] !== null ? h($celda['tarea_correctiva']) : '—' ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Cargos sin clasificar -->
    <?php if (!empty($auditoria['cargos_sin_clasificar'])): ?>
    <h3 style="font-size:1rem;margin-top:1.25rem;">Cargos sin clasificar (<?= h((string) count($auditoria['cargos_sin_clasificar'])) ?>)</h3>
    <div class="table-scroll">
        <table class="extraction-table">
            <thead>
                <tr><th>Título</th><th>Simulado</th><th>Familia actual</th><th>Nivel actual</th><th>Motivo</th></tr>
            </thead>
            <tbody>
                <?php foreach ($auditoria['cargos_sin_clasificar'] as $csc): ?>
                <tr>
                    <td><?= h($csc['titulo_original']) ?></td>
                    <td><?= $csc['es_simulada'] ? '<span class="simulation-badge">Simulado</span>' : 'Real' ?></td>
                    <td><?= h($csc['familia_funcional'] ?? 'Nula') ?></td>
                    <td><?= h($csc['nivel'] ?? 'Nulo') ?></td>
                    <td><?= h($csc['motivo']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <!-- Conflictos -->
    <?php if (!empty($auditoria['conflictos'])): ?>
    <h3 style="font-size:1rem;margin-top:1.25rem;">Conflictos y pendientes (<?= h((string) count($auditoria['conflictos'])) ?>)</h3>
    <div class="table-scroll">
        <table class="extraction-table">
            <thead>
                <tr><th>Código</th><th>Sujeto</th><th>Atributo</th><th>Motivo</th></tr>
            </thead>
            <tbody>
                <?php foreach ($auditoria['conflictos'] as $conf): ?>
                <tr>
                    <td><span class="record-code"><?= h($conf['codigo_afirmacion']) ?></span></td>
                    <td><?= h($conf['sujeto']) ?></td>
                    <td><?= h($conf['atributo']) ?></td>
                    <td><?= h($conf['motivo']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>

<!-- ══════════════════════════════════════════════════
     C) CARGOS Y AFIRMACIONES VIGENTES
     ══════════════════════════════════════════════════ -->
<section class="panel reporte-seccion" aria-labelledby="sec-cargos" style="margin-top:1rem;">
    <h2 id="sec-cargos">C. Cargos con afirmaciones vigentes</h2>

    <?php if (empty($cargosConAf)): ?>
    <p class="empty-state">No hay cargos con afirmaciones vigentes registrados.</p>
    <?php else: ?>
    <div class="table-scroll">
        <table class="extraction-table">
            <thead>
                <tr>
                    <th>Título original</th>
                    <th>Familia</th>
                    <th>Nivel</th>
                    <th>Tipo</th>
                    <th>Afirmaciones vigentes (AF-NNNN · fuente)</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($cargosConAf as $cargo): ?>
                <tr>
                    <td>
                        <?= h($cargo['titulo_original']) ?>
                        <?php if ($cargo['es_simulada']): ?>
                            <span class="simulation-badge">Simulado</span>
                        <?php endif; ?>
                    </td>
                    <td><?= h($cargo['familia_funcional'] ?? '—') ?></td>
                    <td><?= h($cargo['nivel'] ?? '—') ?></td>
                    <td><?= $cargo['es_simulada'] ? 'Simulado' : 'Real' ?></td>
                    <td>
                        <?php if (empty($cargo['afirmaciones'])): ?>
                            <span class="muted">Sin afirmaciones</span>
                        <?php else: ?>
                            <ul style="margin:0;padding-left:1.1rem;">
                                <?php foreach ($cargo['afirmaciones'] as $af): ?>
                                <li>
                                    <span class="record-code"><?= h($af['codigo_afirmacion']) ?></span>
                                    <?= h($af['atributo']) ?>:
                                    <em><?= h(mb_strimwidth($af['valor'], 0, 120, '…', 'UTF-8')) ?></em>
                                    <span class="muted">
                                        [<?= h($af['estado_evidencia']) ?> · <?= h($af['estado_vigencia']) ?>
                                        <?php if ($af['fuente_codigo']): ?>
                                            · fuente <?= h($af['fuente_codigo']) ?>
                                        <?php endif; ?>
                                        · consultado <?= h($af['fecha_consulta']) ?>]
                                    </span>
                                </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>

<!-- ══════════════════════════════════════════════════
     D) ÚLTIMO PLAN R01 Y ACCIONES
     ══════════════════════════════════════════════════ -->
<section class="panel reporte-seccion" aria-labelledby="sec-plan" style="margin-top:1rem;">
    <h2 id="sec-plan">D. Plan R01 y acciones</h2>

    <?php if ($ultimoPlan === null): ?>
    <p class="empty-state">No hay planes R01 guardados para este expediente.</p>
    <?php else: ?>
        <?php
        $planDecoded  = json_decode((string) $ultimoPlan['plan_json'], true) ?? [];
        $objetivoR01  = $planDecoded['objetivo_r01']   ?? '—';
        $resumenVacios = $planDecoded['resumen_vacios'] ?? '—';
        ?>
        <div class="detail-fields" style="margin-bottom:1rem;">
            <dt>Plan ID</dt>       <dd><?= h((string) $ultimoPlan['plan_id']) ?></dd>
            <dt>Resultado</dt>     <dd><?= h($ultimoPlan['resultado']) ?></dd>
            <dt>Guardado el</dt>   <dd><?= h($ultimoPlan['creado_en']) ?></dd>
            <dt>Objetivo R01</dt>  <dd><?= h($objetivoR01) ?></dd>
            <dt>Resumen vacíos</dt><dd><?= h($resumenVacios) ?></dd>
        </div>

        <?php if (!empty($accionesPlan)): ?>
        <h3 style="font-size:1rem;margin-top:.5rem;">Acciones del plan R01</h3>
        <div class="table-scroll">
            <table class="extraction-table">
                <thead>
                    <tr><th>#</th><th>Paso / acción</th><th>Responsable</th><th>Canal</th><th>Estado</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($accionesPlan as $i => $acc): ?>
                    <tr>
                        <td><?= h((string) ($i + 1)) ?></td>
                        <td><?= h($acc['paso']) ?></td>
                        <td><?= h((string) $acc['responsable']) ?></td>
                        <td><?= h((string) $acc['canal']) ?></td>
                        <td><span class="state-badge state-partial"><?= h($acc['estado']) ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <p class="muted">No hay acciones vinculadas al plan aceptado.</p>
        <?php endif; ?>
    <?php endif; ?>

    <?php if (!empty($accionesBase)): ?>
    <h3 style="font-size:1rem;margin-top:1.25rem;">Acciones base (anteriores al plan)</h3>
    <div class="table-scroll">
        <table class="extraction-table">
            <thead>
                <tr><th>#</th><th>Paso / acción</th><th>Responsable</th><th>Canal</th><th>Estado</th></tr>
            </thead>
            <tbody>
                <?php foreach ($accionesBase as $i => $acc): ?>
                <tr>
                    <td><?= h((string) ($i + 1)) ?></td>
                    <td><?= h($acc['paso']) ?></td>
                    <td><?= h((string) $acc['responsable']) ?></td>
                    <td><?= h((string) $acc['canal']) ?></td>
                    <td><span class="state-badge state-partial"><?= h($acc['estado']) ?></span></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php elseif ($ultimoPlan !== null): ?>
    <p class="muted" style="margin-top:.75rem;">No hay acciones base registradas.</p>
    <?php endif; ?>
</section>

<!-- Pie de informe -->
<p class="muted" style="margin-top:1.5rem;font-size:.85rem;text-align:right;">
    Generado por PREVERIX el <?= h(date('d/m/Y H:i')) ?> ·
    Expediente #<?= h((string) ($expFicha['expediente_id'] ?? '—')) ?> ·
    <?= h($auditoria['organizacion']['razon_social'] ?? '—') ?>
</p>

<?php endif; ?>

<style>
@media print {
    .site-header,
    .site-footer,
    .no-print,
    nav,
    button {
        display: none !important;
    }

    body {
        font-size: 11pt;
        background: #fff;
        color: #000;
    }

    .container {
        width: 100%;
        margin: 0;
    }

    .panel,
    .reporte-seccion {
        box-shadow: none;
        border: 1px solid #ccc;
        page-break-inside: avoid;
    }

    .reporte-seccion {
        margin-top: .6rem !important;
    }

    a[href]::after {
        content: ' (' attr(href) ')';
        font-size: .85em;
        color: #555;
    }

    .state-badge {
        border: 1px solid #999;
        background: none !important;
        color: #000 !important;
    }

    .table-scroll {
        overflow: visible;
    }
}
</style>

<?php require __DIR__ . '/includes/footer.php'; ?>
