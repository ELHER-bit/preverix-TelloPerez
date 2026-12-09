<?php
/**
 * Plan R01 — Importar, validar, previsualizar y aceptar el plan del Agente estratega.
 *
 * Flujo:
 *   GET  /plan.php              → muestra prompt, formulario de pegado y planes guardados.
 *   POST action=validar         → valida JSON sin escribir; devuelve vista previa o errores.
 *   POST action=aceptar         → re-valida + inserta plan_r01 + inserta acciones pendientes.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/db.php';

start_app_session();

$pageTitle  = 'Plan R01';
$activePage = 'plan';

/* ─── Cargar el prompt del agente estratega ─────────────────────────────── */
$promptFile = dirname(__DIR__) . '/prompts/estratega_v1.md';
$promptRaw  = is_file($promptFile) ? file_get_contents($promptFile) : '';

/* Extraer solo el bloque entre <!-- INICIO DEL PROMPT --> y el final */
$markerPos   = strpos($promptRaw, '<!-- INICIO DEL PROMPT -->');
$promptTexto = ($markerPos !== false)
    ? trim(substr($promptRaw, $markerPos + strlen('<!-- INICIO DEL PROMPT -->')))
    : trim($promptRaw);

/* ─── Estado de la página ───────────────────────────────────────────────── */
$errores      = [];          // lista de strings con errores de validación
$preview      = null;        // array con datos de previsualización (tras validar OK)
$rawJson      = '';          // texto pegado por el usuario (preservar entre requests)
$flashSuccess = take_flash('plan_success');

/* ═══════════════════════════════════════════════════════════════════════════
   FUNCIONES DE VALIDACIÓN
   ═══════════════════════════════════════════════════════════════════════════ */

/**
 * Limpia cercas de código Markdown (```json … ```) y retorna JSON puro.
 */
function strip_json_fences(string $text): string
{
    $text = trim($text);
    // Eliminar ``` json / ```json al inicio y ``` al final
    if (preg_match('/^```(?:json)?\s*([\s\S]*?)\s*```$/i', $text, $m)) {
        return trim($m[1]);
    }
    return $text;
}

/**
 * Valida la estructura del plan y la coherencia con la BD.
 * Retorna [] si todo está bien, o un array de mensajes de error.
 *
 * @param array  $plan   Array decodificado del JSON
 * @param PDO    $pdo    Conexión a la base de datos
 * @param array &$resolvedRows  Se rellena con filas enriquecidas para la vista previa
 */
function validate_plan(array $plan, PDO $pdo, array &$resolvedRows): array
{
    $errors = [];

    /* 1. Claves raíz obligatorias */
    $rootRequired = ['expediente_id', 'objetivo_r01', 'resumen_vacios', 'pasos'];
    foreach ($rootRequired as $key) {
        if (!array_key_exists($key, $plan)) {
            $errors[] = "Falta la clave obligatoria «{$key}».";
        }
    }
    if (!empty($errors)) {
        return $errors;   // No tiene sentido continuar
    }

    /* 2. expediente_id: entero positivo que existe en BD */
    $expId = $plan['expediente_id'];
    if (!is_int($expId) || $expId <= 0) {
        $errors[] = "«expediente_id» debe ser un entero positivo (recibido: " . json_encode($expId) . ").";
        return $errors;
    }

    $stmtExp = $pdo->prepare(
        'SELECT e.expediente_id, o.razon_social, o.organizacion_id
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

    /* 3. pasos: lista de 3 a 6 objetos */
    $pasos = $plan['pasos'];
    if (!is_array($pasos) || array_keys($pasos) !== range(0, count($pasos) - 1)) {
        $errors[] = "«pasos» debe ser una lista (array JSON).";
        return $errors;
    }
    $numPasos = count($pasos);
    if ($numPasos < 3 || $numPasos > 6) {
        $errors[] = "«pasos» debe tener entre 3 y 6 elementos (tiene {$numPasos}).";
    }

    /* 4. Validar cada paso */
    $pasoRequired = ['orden', 'celda', 'accion', 'responsable', 'canal', 'criterio_cierre', 'afirmaciones'];

    // Consulta reutilizable para verificar AF-NNNN
    $stmtAf = $pdo->prepare(
        'SELECT afirmacion_id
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

        /* 4a. Claves obligatorias del paso */
        foreach ($pasoRequired as $key) {
            if (!array_key_exists($key, $paso)) {
                $errors[] = "Paso #{$num}: falta la clave «{$key}».";
            }
        }
        if (count($errors) > 0 && end($errors) !== '') {
            // Si faltan claves, no podemos seguir con este paso
            continue;
        }

        /* 4b. celda formato "Familia | Nivel" */
        if (!is_string($paso['celda']) || !preg_match('/^.+\s*\|\s*.+$/', $paso['celda'])) {
            $errors[] = "Paso #{$num}: «celda» debe tener formato \"Familia | Nivel\" (recibido: " . json_encode($paso['celda']) . ").";
        }

        /* 4c. Límites de longitud (255 caracteres) */
        foreach (['accion', 'responsable', 'canal'] as $campo) {
            if (isset($paso[$campo]) && is_string($paso[$campo]) && mb_strlen($paso[$campo], 'UTF-8') > 255) {
                $errors[] = "Paso #{$num}: «{$campo}» supera los 255 caracteres.";
            }
        }

        /* 4d. afirmaciones: lista no vacía, cada código AF-NNNN existe en BD */
        $afirmaciones = $paso['afirmaciones'] ?? null;
        if (!is_array($afirmaciones) || count($afirmaciones) === 0) {
            $errors[] = "Paso #{$num}: «afirmaciones» debe ser una lista no vacía.";
            $resolvedRows[] = $paso + ['_af_resueltas' => []];
            continue;
        }

        $afResueltas = [];
        foreach ($afirmaciones as $codigo) {
            if (!is_string($codigo) || !preg_match('/^AF-\d{4}$/', $codigo)) {
                $errors[] = "Paso #{$num}: el código «" . json_encode($codigo) . "» no tiene el formato AF-NNNN.";
                continue;
            }
            $afId = (int) substr($codigo, 3); // AF-0042 → 42
            $stmtAf->execute([$afId, $orgId]);
            $afRow = $stmtAf->fetch();
            if (!$afRow) {
                $errors[] = "Paso #{$num}: el código {$codigo} no existe (o no pertenece al expediente/organización, o está marcado como histórico).";
            } else {
                $afResueltas[] = [
                    'codigo'   => $codigo,
                    'af_id'    => $afId,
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

$action = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action  = posted_string('action');
    $rawJson = posted_string('plan_json');

    /* Verificar CSRF */
    $csrfOk = isset($_POST['csrf_token']) && hash_equals(csrf_token(), $_POST['csrf_token']);
    if (!$csrfOk) {
        $errores[] = 'Token de sesión inválido. Recarga la página e intenta de nuevo.';
        $action    = '';
    }
}

if (in_array($action, ['validar', 'aceptar'], true) && empty($errores)) {

    /* ── 1. Limpiar cercas y validar JSON sintácticamente ─────────────────── */
    $jsonPuro = strip_json_fences($rawJson);
    $decoded  = json_decode($jsonPuro, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        $errores[] = 'El texto no es JSON válido: ' . json_last_error_msg() . '.';
    } else {
        /* ── 2. Validar estructura y coherencia con BD ─────────────────────── */
        try {
            $pdo          = database_connection();
            $resolvedRows = [];
            $validErrors  = validate_plan($decoded, $pdo, $resolvedRows);

            if (!empty($validErrors)) {
                $errores = $validErrors;
            } else {
                /* Validación OK: preparar vista previa */
                $preview = [
                    'expediente_id'  => $decoded['expediente_id'],
                    'objetivo_r01'   => $decoded['objetivo_r01'],
                    'resumen_vacios' => $decoded['resumen_vacios'],
                    'pasos'          => $resolvedRows,
                    'json_puro'      => $jsonPuro,
                ];

                /* ── 3. Si la acción es «aceptar», persistir ───────────────── */
                if ($action === 'aceptar') {
                    try {
                        $pdo->beginTransaction();

                        /* Insertar plan_r01 */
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

                        /* Insertar cada paso como acción pendiente */
                        $stmtAccion = $pdo->prepare(
                            'INSERT INTO accion (expediente_id, plan_id, paso, responsable, canal, estado)
                             VALUES (?, ?, ?, ?, ?, ?)'
                        );
                        foreach ($resolvedRows as $paso) {
                            $stmtAccion->execute([
                                $decoded['expediente_id'],
                                $planId,
                                (string) ($paso['accion']      ?? ''),
                                (string) ($paso['responsable'] ?? ''),
                                (string) ($paso['canal']       ?? ''),
                                'pendiente',
                            ]);
                        }

                        $pdo->commit();
                        set_flash('plan_success', 'Plan R01 aceptado y guardado con ' . count($resolvedRows) . ' acciones pendientes.');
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

/* ─── Cargar planes guardados y acciones (siempre, para mostrar al final) ── */
$planesGuardados = [];
$accionesBase    = [];
$accionesPlan    = [];

try {
    $pdo = database_connection();

    /* Planes R01 aceptados */
    $stmtPlanes = $pdo->query(
        'SELECT p.plan_id, p.expediente_id, p.resultado, p.creado_en,
                o.razon_social
           FROM plan_r01 p
           JOIN expediente e USING (expediente_id)
           JOIN organizacion o USING (organizacion_id)
          ORDER BY p.creado_en DESC'
    );
    $planesGuardados = $stmtPlanes->fetchAll();

    /* Acciones del expediente (si hay un expediente_id en contexto) */
    $ctxExpId = isset($decoded['expediente_id']) ? (int) $decoded['expediente_id'] : null;
    if (!$ctxExpId && !empty($planesGuardados)) {
        $ctxExpId = (int) $planesGuardados[0]['expediente_id'];
    }

    if ($ctxExpId) {
        $stmtAcc = $pdo->prepare(
            'SELECT a.accion_id, a.plan_id, a.paso, a.responsable, a.canal, a.estado
               FROM accion a
              WHERE a.expediente_id = ?
              ORDER BY a.plan_id IS NULL DESC, a.accion_id ASC'
        );
        $stmtAcc->execute([$ctxExpId]);
        $todasAcciones = $stmtAcc->fetchAll();

        foreach ($todasAcciones as $acc) {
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
<div class="alert-success" role="status">
    <?= h($flashSuccess) ?>
</div>
<?php endif; ?>

<!-- ═══════════════════════════════════════════
     BLOQUE 1: PROMPT DEL AGENTE ESTRATEGA
     ═══════════════════════════════════════════ -->
<section class="panel" aria-labelledby="heading-prompt">
    <h2 id="heading-prompt">Prompt del agente estratega (Ruta B)</h2>
    <p class="muted">
        Copia este prompt y pégalo en el chat del editor con el servidor MCP
        <code>preverix-mapa-cargos</code> activo. El agente consultará la base de datos
        y devolverá un JSON que puedes pegar en el formulario de abajo.
    </p>

    <details>
        <summary style="cursor:pointer;font-weight:700;color:#145b77;margin-bottom:0.75rem;">
            Ver texto del prompt (estratega_v1.md)
        </summary>
        <div style="position:relative;margin-top:0.75rem;">
            <pre id="prompt-texto" style="
                white-space:pre-wrap;
                word-break:break-word;
                background:#f7f9fb;
                border:1px solid #d6e0e5;
                border-radius:0.4rem;
                padding:1rem;
                font-size:0.88rem;
                max-height:400px;
                overflow-y:auto;
            "><?= h($promptTexto) ?></pre>
            <button
                type="button"
                id="btn-copiar-prompt"
                onclick="copiarPrompt()"
                style="margin-top:0.65rem;"
                aria-label="Copiar prompt al portapapeles"
            >Copiar prompt</button>
            <span id="copiar-confirmacion" style="margin-left:0.75rem;color:#155d2b;display:none;" aria-live="polite">
                ✓ Copiado
            </span>
        </div>
    </details>
</section>

<!-- ═══════════════════════════════════════════
     BLOQUE 2: FORMULARIO — PEGAR JSON
     ═══════════════════════════════════════════ -->
<section class="panel" aria-labelledby="heading-form" style="margin-top:1rem;">
    <h2 id="heading-form">Pegar y validar el JSON del plan</h2>
    <p class="muted">
        Pega aquí el JSON devuelto por el agente estratega. El sistema verificará
        su estructura y que cada código <code>AF-NNNN</code> exista en la base de datos.
        No se escribe nada hasta que aceptes el plan.
    </p>

    <?php if (!empty($errores)): ?>
    <div class="alert-error" role="alert" aria-label="Errores de validación">
        <p style="margin:0 0 0.5rem;font-weight:700;">
            El plan contiene <?= count($errores) === 1 ? 'un error' : count($errores) . ' errores' ?>.
            Corrige el JSON y vuelve a validar:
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

        <div class="field" style="margin-top:0.75rem;">
            <label for="plan_json">JSON del plan R01</label>
            <textarea
                id="plan_json"
                name="plan_json"
                rows="14"
                placeholder='{ "expediente_id": 1, "objetivo_r01": "...", "resumen_vacios": "...", "pasos": [ ... ] }'
                spellcheck="false"
                autocomplete="off"
                style="font-family:Consolas,'Courier New',monospace;font-size:0.88rem;"
            ><?= h($rawJson) ?></textarea>
        </div>

        <div class="actions">
            <button type="submit">Validar plan JSON</button>
        </div>
    </form>
</section>

<!-- ═══════════════════════════════════════════
     BLOQUE 3: VISTA PREVIA (solo si validó OK)
     ═══════════════════════════════════════════ -->
<?php if ($preview !== null && empty($errores)): ?>
<section class="panel" aria-labelledby="heading-preview" style="margin-top:1rem;">
    <h2 id="heading-preview">Vista previa del plan</h2>

    <div style="display:grid;gap:0.5rem 1.5rem;grid-template-columns:max-content 1fr;margin-bottom:1rem;">
        <strong>Expediente ID:</strong>
        <span><?= h((string) $preview['expediente_id']) ?></span>

        <strong>Objetivo R01:</strong>
        <span><?= h($preview['objetivo_r01']) ?></span>

        <strong>Resumen de vacíos:</strong>
        <span><?= h($preview['resumen_vacios']) ?></span>
    </div>

    <div class="table-scroll">
        <table class="extraction-table" style="min-width:900px;">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Celda (Familia | Nivel)</th>
                    <th>Acción</th>
                    <th>Responsable</th>
                    <th>Canal</th>
                    <th>Criterio de cierre</th>
                    <th>Afirmaciones</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($preview['pasos'] as $paso): ?>
                <tr>
                    <td><?= h((string) ($paso['orden'] ?? '')) ?></td>
                    <td><code><?= h((string) ($paso['celda'] ?? '')) ?></code></td>
                    <td><?= h((string) ($paso['accion'] ?? '')) ?></td>
                    <td><?= h((string) ($paso['responsable'] ?? '')) ?></td>
                    <td><?= h((string) ($paso['canal'] ?? '')) ?></td>
                    <td><?= h((string) ($paso['criterio_cierre'] ?? '')) ?></td>
                    <td>
                        <?php
                        $codigos = $paso['afirmaciones'] ?? [];
                        if (!empty($codigos)) {
                            foreach ($codigos as $cod) {
                                echo '<span class="record-code">' . h(is_string($cod) ? $cod : json_encode($cod)) . '</span> ';
                            }
                        } else {
                            echo '<span class="muted">—</span>';
                        }
                        ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Formulario de aceptación (JSON ya validado se reenvía oculto) -->
    <form method="post" action="plan.php" novalidate style="margin-top:1.25rem;">
        <input type="hidden" name="csrf_token"  value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action"      value="aceptar">
        <input type="hidden" name="plan_json"   value="<?= h($preview['json_puro']) ?>">

        <div class="actions">
            <button type="submit" style="background:#155d2b;">
                Aceptar y guardar plan R01 en expediente
            </button>
            <span class="muted" style="font-size:0.9rem;">
                Se insertarán <?= count($preview['pasos']) ?> acciones con estado <em>pendiente</em>.
            </span>
        </div>
    </form>
</section>
<?php endif; ?>

<!-- ═══════════════════════════════════════════
     BLOQUE 4: PLANES R01 GUARDADOS
     ═══════════════════════════════════════════ -->
<section class="panel" aria-labelledby="heading-planes" style="margin-top:1rem;">
    <h2 id="heading-planes">Planes R01 aceptados</h2>

    <?php if (empty($planesGuardados)): ?>
    <p class="empty-state">No hay planes R01 guardados todavía.</p>
    <?php else: ?>
    <div class="table-scroll">
        <table class="extraction-table">
            <thead>
                <tr>
                    <th>ID plan</th>
                    <th>Expediente</th>
                    <th>Organización</th>
                    <th>Resultado</th>
                    <th>Fecha</th>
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

<!-- ═══════════════════════════════════════════
     BLOQUE 5: ACCIONES DEL EXPEDIENTE
     ═══════════════════════════════════════════ -->
<?php if (!empty($accionesBase) || !empty($accionesPlan)): ?>
<section class="panel" aria-labelledby="heading-acciones" style="margin-top:1rem;">
    <h2 id="heading-acciones">Acciones del expediente</h2>

    <?php if (!empty($accionesBase)): ?>
    <h3 style="margin-top:0;font-size:1rem;">Acciones base (anteriores al plan)</h3>
    <div class="table-scroll">
        <table class="extraction-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Paso / acción</th>
                    <th>Responsable</th>
                    <th>Canal</th>
                    <th>Estado</th>
                </tr>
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
                <tr>
                    <th>ID</th>
                    <th>Plan ID</th>
                    <th>Paso / acción</th>
                    <th>Responsable</th>
                    <th>Canal</th>
                    <th>Estado</th>
                </tr>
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
        /* Fallback para navegadores sin Clipboard API */
        var ta = document.createElement('textarea');
        ta.value = texto;
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        document.execCommand('copy');
        document.body.removeChild(ta);
        mostrarConfirmacion();
        return;
    }
    navigator.clipboard.writeText(texto).then(function() {
        mostrarConfirmacion();
    }).catch(function() {
        alert('No se pudo copiar al portapapeles. Selecciona el texto manualmente.');
    });
}

function mostrarConfirmacion() {
    var el = document.getElementById('copiar-confirmacion');
    el.style.display = 'inline';
    setTimeout(function() { el.style.display = 'none'; }, 2500);
}
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
