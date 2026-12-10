<?php
/**
 * Plan R01 — Importar, validar, previsualizar y aceptar el plan del Agente estratega.
 *
 * Esquema JSON oficial (sección 4.3):
 * {
 *   "expediente_id": 1,
 *   "plan_r01": [
 *     {
 *       "paso": 1,
 *       "accion": "...",
 *       "cargo_o_canal": "...",
 *       "pertinencia": "alta|media|baja",
 *       "confianza": "<estado de evidencia exacto>",
 *       "afirmaciones_citadas": ["AF-0031"],
 *       "es_verificacion": true,
 *       "simulado": false
 *     }
 *   ],
 *   "vacios_que_limitan_el_plan": ["..."],
 *   "advertencia": "El plan no garantiza una solicitud de cotización."
 * }
 *
 * Flujo:
 *   GET  /plan.php          → prompt, formulario, planes guardados.
 *   POST action=validar     → valida sin escribir; devuelve vista previa o errores.
 *   POST action=aceptar     → re-valida + INSERT plan_r01 + INSERT accion.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/db.php';

start_app_session();

$pageTitle  = 'Plan R01';
$activePage = 'plan';

/* ─── Cargar el prompt del agente estratega ─────────────────────────────── */
$promptFile  = dirname(__DIR__) . '/prompts/estratega_v1.md';
$promptRaw   = is_file($promptFile) ? file_get_contents($promptFile) : '';
$markerPos   = strpos($promptRaw, '<!-- INICIO DEL PROMPT -->');
$promptTexto = ($markerPos !== false)
    ? trim(substr($promptRaw, $markerPos + strlen('<!-- INICIO DEL PROMPT -->')))
    : trim($promptRaw);

/* ─── Estado de la página ───────────────────────────────────────────────── */
$errores      = [];
$preview      = null;
$rawJson      = '';
$flashSuccess = take_flash('plan_success');

/* ═══════════════════════════════════════════════════════════════════════════
   CONSTANTES DE VALIDACIÓN
   ═══════════════════════════════════════════════════════════════════════════ */

const PERTINENCIAS_VALIDAS = ['alta', 'media', 'baja'];

const CONFIANZAS_VALIDAS = [
    'Confirmado por el cliente',
    'Declarado por el profesional',
    'Corroborado por fuentes independientes',
    'Reportado por tercero',
    'Sugerido por PREVERIX',
    'Pendiente o en conflicto',
    'Validado por el usuario',
];

const ADVERTENCIA_EXACTA = 'El plan no garantiza una solicitud de cotización.';

const PASO_CLAVES = [
    'paso', 'accion', 'cargo_o_canal',
    'pertinencia', 'confianza',
    'afirmaciones_citadas', 'es_verificacion', 'simulado',
];

/* ═══════════════════════════════════════════════════════════════════════════
   FUNCIONES DE VALIDACIÓN
   ═══════════════════════════════════════════════════════════════════════════ */

function strip_json_fences(string $text): string
{
    $text = trim($text);
    if (preg_match('/^```(?:json)?\s*([\s\S]*?)\s*```$/i', $text, $m)) {
        return trim($m[1]);
    }
    return $text;
}

/**
 * Valida el plan con el esquema oficial (sección 4.3).
 * Devuelve [] si todo está bien; array de mensajes si hay errores.
 * Rellena $resolvedRows con los pasos enriquecidos para la vista previa.
 */
function validate_plan_oficial(array $plan, PDO $pdo, array &$resolvedRows): array
{
    $errors = [];

    /* ── 1. Claves raíz ──────────────────────────────────────────────────── */
    foreach (['expediente_id', 'plan_r01', 'vacios_que_limitan_el_plan', 'advertencia'] as $key) {
        if (!array_key_exists($key, $plan)) {
            $errors[] = "Falta la clave raíz obligatoria «{$key}».";
        }
    }
    if (!empty($errors)) {
        return $errors;
    }

    /* ── 2. expediente_id ────────────────────────────────────────────────── */
    $expId = $plan['expediente_id'];
    if (!is_int($expId) || $expId <= 0) {
        $errors[] = '«expediente_id» debe ser un entero positivo (recibido: ' . json_encode($expId) . ').';
        return $errors;
    }

    $stmtExp = $pdo->prepare(
        'SELECT e.expediente_id, o.organizacion_id, o.razon_social
           FROM expediente e
           JOIN organizacion o USING (organizacion_id)
          WHERE e.expediente_id = ?'
    );
    $stmtExp->execute([$expId]);
    $expRow = $stmtExp->fetch();
    if (!$expRow) {
        $errors[] = "El expediente_id {$expId} no existe en la base de datos.";
        return $errors;
    }
    $orgId = (int) $expRow['organizacion_id'];

    /* ── 3. advertencia exacta ───────────────────────────────────────────── */
    if ($plan['advertencia'] !== ADVERTENCIA_EXACTA) {
        $errors[] = '«advertencia» debe ser exactamente: "' . ADVERTENCIA_EXACTA . '" '
            . '(recibido: ' . json_encode($plan['advertencia']) . ').';
    }

    /* ── 4. vacios_que_limitan_el_plan: lista (puede ser vacía) ─────────── */
    if (!is_array($plan['vacios_que_limitan_el_plan'])) {
        $errors[] = '«vacios_que_limitan_el_plan» debe ser una lista (array JSON).';
    }

    /* ── 5. plan_r01: lista de 5 a 8 objetos ────────────────────────────── */
    $pasos = $plan['plan_r01'];
    if (!is_array($pasos) || array_keys($pasos) !== range(0, count($pasos) - 1)) {
        $errors[] = '«plan_r01» debe ser una lista (array JSON).';
        return $errors;
    }
    $numPasos = count($pasos);
    if ($numPasos < 5 || $numPasos > 8) {
        $errors[] = "«plan_r01» debe tener entre 5 y 8 pasos (tiene {$numPasos}).";
    }

    /* ── 6. Consulta reutilizable para AF-NNNN ───────────────────────────── */
    $stmtAf = $pdo->prepare(
        'SELECT afirmacion_id, estado_evidencia
           FROM afirmacion
          WHERE afirmacion_id = ?
            AND organizacion_id = ?
            AND es_historico = 0'
    );

    $resolvedRows = [];

    foreach ($pasos as $i => $paso) {
        $num = $i + 1;

        if (!is_array($paso)) {
            $errors[] = "El paso #{$num} no es un objeto.";
            continue;
        }

        /* 6a. Las 8 claves obligatorias */
        $clavesAusentes = [];
        foreach (PASO_CLAVES as $key) {
            if (!array_key_exists($key, $paso)) {
                $clavesAusentes[] = $key;
            }
        }
        if (!empty($clavesAusentes)) {
            $errors[] = "Paso #{$num}: faltan las claves «" . implode('», «', $clavesAusentes) . "».";
            $resolvedRows[] = $paso + ['_af_resueltas' => []];
            continue;
        }

        /* 6b. paso: entero positivo */
        if (!is_int($paso['paso']) || $paso['paso'] <= 0) {
            $errors[] = "Paso #{$num}: «paso» debe ser un entero positivo.";
        }

        /* 6c. accion ≤ 255 caracteres */
        if (!is_string($paso['accion']) || mb_strlen($paso['accion'], 'UTF-8') > 255) {
            $errors[] = "Paso #{$num}: «accion» debe ser una cadena de hasta 255 caracteres.";
        }

        /* 6d. cargo_o_canal: string no vacío */
        if (!is_string($paso['cargo_o_canal']) || trim($paso['cargo_o_canal']) === '') {
            $errors[] = "Paso #{$num}: «cargo_o_canal» debe ser una cadena no vacía.";
        }

        /* 6e. pertinencia: solo alta | media | baja */
        if (!in_array($paso['pertinencia'], PERTINENCIAS_VALIDAS, true)) {
            $errors[] = "Paso #{$num}: «pertinencia» debe ser \"alta\", \"media\" o \"baja\" "
                . '(recibido: ' . json_encode($paso['pertinencia']) . ').';
        }

        /* 6f. confianza: uno de los 7 estados de evidencia exactos */
        if (!in_array($paso['confianza'], CONFIANZAS_VALIDAS, true)) {
            $errors[] = "Paso #{$num}: «confianza» debe ser uno de los 7 estados de evidencia del sistema "
                . '(recibido: ' . json_encode($paso['confianza']) . ').';
        }

        /* 6g. pertinencia y confianza no deben contener el valor del otro campo */
        if (in_array($paso['pertinencia'], CONFIANZAS_VALIDAS, true)) {
            $errors[] = "Paso #{$num}: «pertinencia» contiene un estado de evidencia; los campos están mezclados.";
        }
        if (in_array($paso['confianza'], PERTINENCIAS_VALIDAS, true)) {
            $errors[] = "Paso #{$num}: «confianza» contiene un valor de pertinencia; los campos están mezclados.";
        }

        /* 6h. es_verificacion y simulado: booleanos */
        if (!is_bool($paso['es_verificacion'])) {
            $errors[] = "Paso #{$num}: «es_verificacion» debe ser un booleano (true o false).";
        }
        if (!is_bool($paso['simulado'])) {
            $errors[] = "Paso #{$num}: «simulado» debe ser un booleano (true o false).";
        }

        /* 6i. afirmaciones_citadas: lista no vacía, códigos AF-NNNN existentes en BD */
        $citadas = $paso['afirmaciones_citadas'];
        if (!is_array($citadas) || count($citadas) === 0) {
            $errors[] = "Paso #{$num}: «afirmaciones_citadas» debe ser una lista no vacía.";
            $resolvedRows[] = $paso + ['_af_resueltas' => []];
            continue;
        }

        $afResueltas = [];
        foreach ($citadas as $codigo) {
            if (!is_string($codigo) || !preg_match('/^AF-\d{4}$/', $codigo)) {
                $errors[] = "Paso #{$num}: el código " . json_encode($codigo) . " no tiene el formato AF-NNNN.";
                continue;
            }
            $afId = (int) substr($codigo, 3);
            $stmtAf->execute([$afId, $orgId]);
            $afRow = $stmtAf->fetch();
            if (!$afRow) {
                $errors[] = "Paso #{$num}: el código {$codigo} no existe en la base de datos "
                    . "(o no pertenece a esta organización, o está marcado como histórico).";
            } else {
                $afResueltas[] = [
                    'codigo'            => $codigo,
                    'af_id'             => $afId,
                    'estado_evidencia'  => $afRow['estado_evidencia'],
                ];
            }
        }

        $resolvedRows[] = $paso + ['_af_resueltas' => $afResueltas];
    }

    return $errors;
}

/* ═══════════════════════════════════════════════════════════════════════════
   MANEJO DE POST
   ═══════════════════════════════════════════════════════════════════════════ */

$action  = '';
$decoded = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action  = posted_string('action');
    $rawJson = posted_string('plan_json');

    $csrfOk = isset($_POST['csrf_token']) && hash_equals(csrf_token(), $_POST['csrf_token']);
    if (!$csrfOk) {
        $errores[] = 'Token de sesión inválido. Recarga la página e intenta de nuevo.';
        $action    = '';
    }
}

if (in_array($action, ['validar', 'aceptar'], true) && empty($errores)) {

    $jsonPuro = strip_json_fences($rawJson);
    $decoded  = json_decode($jsonPuro, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        $errores[] = 'El texto no es JSON válido: ' . json_last_error_msg() . '.';
    } else {
        try {
            $pdo          = database_connection();
            $resolvedRows = [];
            $validErrors  = validate_plan_oficial($decoded, $pdo, $resolvedRows);

            if (!empty($validErrors)) {
                $errores = $validErrors;
            } else {
                $preview = [
                    'expediente_id'              => $decoded['expediente_id'],
                    'vacios_que_limitan_el_plan' => $decoded['vacios_que_limitan_el_plan'],
                    'advertencia'                => $decoded['advertencia'],
                    'pasos'                      => $resolvedRows,
                    'json_puro'                  => $jsonPuro,
                ];

                /* ── Aceptar y persistir ─────────────────────────────────── */
                if ($action === 'aceptar') {
                    try {
                        $pdo->beginTransaction();

                        $stmtPlan = $pdo->prepare(
                            'INSERT INTO plan_r01 (expediente_id, plan_json, resultado)
                             VALUES (?, ?, ?)'
                        );
                        $stmtPlan->execute([
                            $decoded['expediente_id'],
                            $jsonPuro,
                            'completo',
                        ]);
                        $planId = (int) $pdo->lastInsertId();

                        /* Insertar cada paso en accion vinculado al plan */
                        $stmtAccion = $pdo->prepare(
                            'INSERT INTO accion (expediente_id, plan_id, paso, responsable, canal, estado)
                             VALUES (?, ?, ?, ?, ?, ?)'
                        );
                        foreach ($resolvedRows as $paso) {
                            $stmtAccion->execute([
                                $decoded['expediente_id'],
                                $planId,
                                mb_substr((string) ($paso['accion']       ?? ''), 0, 255, 'UTF-8'),
                                mb_substr((string) ($paso['cargo_o_canal'] ?? ''), 0, 255, 'UTF-8'),
                                mb_substr((string) ($paso['pertinencia']   ?? ''), 0, 255, 'UTF-8'),
                                'pendiente',
                            ]);
                        }

                        $pdo->commit();
                        set_flash('plan_success',
                            'Plan R01 aceptado y guardado con ' . count($resolvedRows) . ' acciones pendientes.');
                        header('Location: plan.php');
                        exit;

                    } catch (Throwable $e) {
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        $errores[] = 'Error al guardar en la base de datos: ' . $e->getMessage();
                        $preview   = null;
                    }
                }
            }
        } catch (Throwable $e) {
            $errores[] = 'Error de conexión a la base de datos: ' . $e->getMessage();
        }
    }
}

/* ─── Cargar planes guardados y acciones ────────────────────────────────── */
$planesGuardados = [];
$accionesBase    = [];
$accionesPlan    = [];

try {
    $pdo = database_connection();

    $stmtPlanes = $pdo->query(
        'SELECT p.plan_id, p.expediente_id, p.resultado, p.creado_en, o.razon_social
           FROM plan_r01 p
           JOIN expediente e USING (expediente_id)
           JOIN organizacion o USING (organizacion_id)
          ORDER BY p.creado_en DESC'
    );
    $planesGuardados = $stmtPlanes->fetchAll();

    $ctxExpId = (isset($decoded['expediente_id']) && is_int($decoded['expediente_id']))
        ? $decoded['expediente_id']
        : null;
    if (!$ctxExpId && !empty($planesGuardados)) {
        $ctxExpId = (int) $planesGuardados[0]['expediente_id'];
    }

    if ($ctxExpId) {
        $stmtAcc = $pdo->prepare(
            'SELECT accion_id, plan_id, paso, responsable, canal, estado
               FROM accion
              WHERE expediente_id = ?
              ORDER BY plan_id IS NULL DESC, accion_id ASC'
        );
        $stmtAcc->execute([$ctxExpId]);
        foreach ($stmtAcc->fetchAll() as $acc) {
            if ($acc['plan_id'] === null) {
                $accionesBase[] = $acc;
            } else {
                $accionesPlan[] = $acc;
            }
        }
    }
} catch (Throwable $e) {
    // No bloquear la página si hay problemas al leer
}

/* ─── Renderizar ────────────────────────────────────────────────────────── */
require __DIR__ . '/includes/header.php';
?>

<?php if ($flashSuccess): ?>
<div class="alert-success" role="status"><?= h($flashSuccess) ?></div>
<?php endif; ?>

<!-- ═══════════════════════════════════════
     BLOQUE 1: PROMPT DEL AGENTE ESTRATEGA
     ═══════════════════════════════════════ -->
<section class="panel" aria-labelledby="heading-prompt">
    <h2 id="heading-prompt">Prompt del agente estratega (Ruta B)</h2>
    <p class="muted">
        Copia este prompt y pégalo en el chat del editor con el servidor MCP
        <code>preverix-mapa-cargos</code> activo. El agente consultará la base de datos
        y devolverá un JSON en el <strong>esquema oficial (sección 4.3)</strong>
        que puedes pegar en el formulario de abajo.
    </p>
    <details>
        <summary style="cursor:pointer;font-weight:700;color:#145b77;margin-bottom:.75rem;">
            Ver texto del prompt (estratega_v1.md — v2)
        </summary>
        <div style="position:relative;margin-top:.75rem;">
            <pre id="prompt-texto" style="
                white-space:pre-wrap;word-break:break-word;
                background:#f7f9fb;border:1px solid #d6e0e5;border-radius:.4rem;
                padding:1rem;font-size:.88rem;max-height:400px;overflow-y:auto;"><?= h($promptTexto) ?></pre>
            <button type="button" onclick="copiarPrompt()" style="margin-top:.65rem;"
                    aria-label="Copiar prompt al portapapeles">Copiar prompt</button>
            <span id="copiar-confirmacion" style="margin-left:.75rem;color:#155d2b;display:none;"
                  aria-live="polite">✓ Copiado</span>
        </div>
    </details>
</section>

<!-- ═══════════════════════════════════════
     BLOQUE 2: FORMULARIO — PEGAR JSON
     ═══════════════════════════════════════ -->
<section class="panel" aria-labelledby="heading-form" style="margin-top:1rem;">
    <h2 id="heading-form">Pegar y validar el JSON del plan</h2>
    <p class="muted">
        Pega el JSON del agente con el esquema oficial:
        <code>expediente_id</code>, <code>plan_r01</code> (5–8 pasos),
        <code>vacios_que_limitan_el_plan</code> y
        <code>advertencia</code> exacta.
        No se escribe nada hasta que aceptes el plan.
    </p>

    <?php if (!empty($errores)): ?>
    <div class="alert-error" role="alert">
        <p style="margin:0 0 .5rem;font-weight:700;">
            <?= count($errores) === 1 ? 'Un error' : count($errores) . ' errores' ?> de validación:
        </p>
        <ul style="margin:0;padding-left:1.25rem;">
            <?php foreach ($errores as $err): ?>
            <li><?= h($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>

    <form method="post" action="plan.php" novalidate>
        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="validar">
        <div class="field" style="margin-top:.75rem;">
            <label for="plan_json">JSON del plan R01 (esquema oficial)</label>
            <textarea id="plan_json" name="plan_json" rows="16"
                placeholder='{"expediente_id":1,"plan_r01":[...],"vacios_que_limitan_el_plan":[],"advertencia":"El plan no garantiza una solicitud de cotización."}'
                spellcheck="false" autocomplete="off"
                style="font-family:Consolas,'Courier New',monospace;font-size:.87rem;"
            ><?= h($rawJson) ?></textarea>
        </div>
        <div class="actions">
            <button type="submit">Validar plan JSON</button>
        </div>
    </form>
</section>

<!-- ═══════════════════════════════════════
     BLOQUE 3: VISTA PREVIA
     ═══════════════════════════════════════ -->
<?php if ($preview !== null && empty($errores)): ?>
<section class="panel" aria-labelledby="heading-preview" style="margin-top:1rem;">
    <h2 id="heading-preview">Vista previa del plan</h2>

    <div style="display:grid;gap:.5rem 1.5rem;grid-template-columns:max-content 1fr;margin-bottom:1rem;">
        <strong>Expediente ID:</strong>
        <span><?= h((string) $preview['expediente_id']) ?></span>

        <strong>Advertencia:</strong>
        <span><?= h($preview['advertencia']) ?></span>

        <?php if (!empty($preview['vacios_que_limitan_el_plan'])): ?>
        <strong>Vacíos que limitan:</strong>
        <ul style="margin:0;padding-left:1.25rem;">
            <?php foreach ($preview['vacios_que_limitan_el_plan'] as $v): ?>
            <li><?= h((string) $v) ?></li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </div>

    <div class="table-scroll">
        <table class="extraction-table" style="min-width:980px;">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Acción</th>
                    <th>Cargo o canal</th>
                    <th>Pertinencia</th>
                    <th>Confianza</th>
                    <th>Verif.</th>
                    <th>Sim.</th>
                    <th>Afirmaciones citadas</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($preview['pasos'] as $paso): ?>
                <tr>
                    <td><?= h((string) ($paso['paso'] ?? '')) ?></td>
                    <td><?= h((string) ($paso['accion'] ?? '')) ?></td>
                    <td><?= h((string) ($paso['cargo_o_canal'] ?? '')) ?></td>
                    <td>
                        <?php
                        $pert = (string) ($paso['pertinencia'] ?? '');
                        $pertClass = ['alta' => 'state-confirmed', 'media' => 'state-partial', 'baja' => 'state-na'][$pert] ?? 'state-empty';
                        ?>
                        <span class="state-badge <?= h($pertClass) ?>"><?= h($pert) ?></span>
                    </td>
                    <td style="font-size:.85rem;"><?= h((string) ($paso['confianza'] ?? '')) ?></td>
                    <td><?= ($paso['es_verificacion'] ?? false) ? '✓' : '—' ?></td>
                    <td>
                        <?php if ($paso['simulado'] ?? false): ?>
                            <span class="simulation-badge">Sim</span>
                        <?php else: ?>
                            —
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php foreach (($paso['_af_resueltas'] ?? []) as $af): ?>
                            <span class="record-code"><?= h($af['codigo']) ?></span>
                            <span class="muted" style="font-size:.8rem;"><?= h($af['estado_evidencia']) ?></span>
                            <br>
                        <?php endforeach; ?>
                        <?php if (empty($paso['_af_resueltas'])): ?>
                            <span class="muted">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <form method="post" action="plan.php" novalidate style="margin-top:1.25rem;">
        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action"     value="aceptar">
        <input type="hidden" name="plan_json"  value="<?= h($preview['json_puro']) ?>">
        <div class="actions">
            <button type="submit" style="background:#155d2b;">
                Aceptar y guardar plan R01 en expediente
            </button>
            <span class="muted" style="font-size:.9rem;">
                Se insertarán <?= count($preview['pasos']) ?> acciones con estado <em>pendiente</em>.
            </span>
        </div>
    </form>
</section>
<?php endif; ?>

<!-- ═══════════════════════════════════════
     BLOQUE 4: PLANES R01 GUARDADOS
     ═══════════════════════════════════════ -->
<section class="panel" aria-labelledby="heading-planes" style="margin-top:1rem;">
    <h2 id="heading-planes">Planes R01 aceptados</h2>
    <?php if (empty($planesGuardados)): ?>
    <p class="empty-state">No hay planes R01 guardados todavía.</p>
    <?php else: ?>
    <div class="table-scroll">
        <table class="extraction-table">
            <thead>
                <tr>
                    <th>ID plan</th><th>Expediente</th><th>Organización</th>
                    <th>Resultado</th><th>Fecha</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($planesGuardados as $plan): ?>
                <tr>
                    <td><?= h((string) $plan['plan_id']) ?></td>
                    <td><?= h((string) $plan['expediente_id']) ?></td>
                    <td><?= h($plan['razon_social']) ?></td>
                    <td><?= h($plan['resultado']) ?></td>
                    <td><?= h($plan['creado_en']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>

<!-- ═══════════════════════════════════════
     BLOQUE 5: ACCIONES DEL EXPEDIENTE
     ═══════════════════════════════════════ -->
<?php if (!empty($accionesBase) || !empty($accionesPlan)): ?>
<section class="panel" aria-labelledby="heading-acciones" style="margin-top:1rem;">
    <h2 id="heading-acciones">Acciones del expediente</h2>

    <?php if (!empty($accionesBase)): ?>
    <h3 style="margin-top:0;font-size:1rem;">Acciones base (anteriores al plan)</h3>
    <div class="table-scroll">
        <table class="extraction-table">
            <thead>
                <tr><th>ID</th><th>Paso / acción</th><th>Responsable</th><th>Canal</th><th>Estado</th></tr>
            </thead>
            <tbody>
                <?php foreach ($accionesBase as $acc): ?>
                <tr>
                    <td><?= h((string) $acc['accion_id']) ?></td>
                    <td><?= h($acc['paso']) ?></td>
                    <td><?= h((string) $acc['responsable']) ?></td>
                    <td><?= h((string) $acc['canal']) ?></td>
                    <td><span class="state-badge state-partial"><?= h($acc['estado']) ?></span></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <?php if (!empty($accionesPlan)): ?>
    <h3 style="margin-top:1.5rem;font-size:1rem;">Acciones del plan R01 aceptado</h3>
    <div class="table-scroll">
        <table class="extraction-table">
            <thead>
                <tr><th>ID</th><th>Plan</th><th>Paso / acción</th><th>Responsable</th><th>Canal</th><th>Estado</th></tr>
            </thead>
            <tbody>
                <?php foreach ($accionesPlan as $acc): ?>
                <tr>
                    <td><?= h((string) $acc['accion_id']) ?></td>
                    <td><?= h((string) $acc['plan_id']) ?></td>
                    <td><?= h($acc['paso']) ?></td>
                    <td><?= h((string) $acc['responsable']) ?></td>
                    <td><?= h((string) $acc['canal']) ?></td>
                    <td><span class="state-badge state-confirmed"><?= h($acc['estado']) ?></span></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>
<?php endif; ?>

<script>
function copiarPrompt() {
    var texto = document.getElementById('prompt-texto').textContent;
    if (!navigator.clipboard) {
        var ta = document.createElement('textarea');
        ta.value = texto;
        ta.style.cssText = 'position:fixed;opacity:0';
        document.body.appendChild(ta);
        ta.select();
        document.execCommand('copy');
        document.body.removeChild(ta);
        mostrarConfirmacion();
        return;
    }
    navigator.clipboard.writeText(texto)
        .then(mostrarConfirmacion)
        .catch(function() { alert('No se pudo copiar. Selecciona el texto manualmente.'); });
}
function mostrarConfirmacion() {
    var el = document.getElementById('copiar-confirmacion');
    el.style.display = 'inline';
    setTimeout(function() { el.style.display = 'none'; }, 2500);
}
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
