<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/error_handler.php';

start_app_session();

$pageTitle = 'Detalle con evidencia';
$activePage = 'detalle';
$flashSuccess = take_flash('success');
$errorMessage = null;
$record = null;
$assertionGroups = [];
$type = $_GET['tipo'] ?? null;
$idValue = $_GET['id'] ?? null;

if (!is_string($type) || !in_array($type, ['cargo', 'persona', 'organizacion'], true)) {
    http_response_code(400);
    $errorMessage = 'Tipo no válido. Selecciona una organización, cargo o persona.';
} elseif (!is_string($idValue) || !ctype_digit($idValue) || (int) $idValue < 1) {
    http_response_code(400);
    $errorMessage = 'Identificador no válido. Abre el detalle desde el directorio.';
} else {
    try {
        $pdo = database_connection();
        $id = (int) $idValue;

        if ($type === 'cargo') {
            $recordStatement = $pdo->prepare(
                'SELECT cargo_id, codigo, es_simulada, titulo_original, idioma, traduccion
                 FROM cargo
                 WHERE cargo_id = :record_id'
            );
        } elseif ($type === 'persona') {
            $recordStatement = $pdo->prepare(
                'SELECT persona_id, identificador, nombre_ficticio, es_simulada
                 FROM persona
                 WHERE persona_id = :record_id'
            );
        } else {
            $recordStatement = $pdo->prepare(
                'SELECT organizacion_id, razon_social, nombre_comercial, dominio_oficial
                 FROM organizacion
                 WHERE organizacion_id = :record_id'
            );
        }

        $recordStatement->execute(['record_id' => $id]);
        $record = $recordStatement->fetch();

        if ($record === false) {
            http_response_code(404);
            $errorMessage = [
                'cargo' => 'No existe el cargo solicitado.',
                'persona' => 'No existe la persona solicitada.',
                'organizacion' => 'No existe la organización solicitada.',
            ][$type];
        } else {
            if ($type === 'cargo') {
                $subject = $record['codigo'] ?? 'CARGO:' . $record['cargo_id'];
            } elseif ($type === 'persona') {
                $subject = $record['identificador'];
            } else {
                $subject = $record['razon_social'];
            }
            $assertionStatement = $pdo->prepare(
                'SELECT a.afirmacion_id, a.afirmacion_padre_id, a.atributo, a.valor,
                        a.texto_literal, a.idioma, a.traduccion_es, a.es_inferencia,
                        a.es_vacante, a.clave_logica, a.estado_evidencia, a.estado_vigencia,
                        a.version, a.es_historico,
                        f.fuente_id, f.codigo AS fuente_codigo, f.es_simulada AS fuente_es_simulada,
                        f.enlace AS fuente_enlace,
                        f.documento AS fuente_documento, f.fecha_dato,
                        f.fecha_consulta
                 FROM afirmacion a
                 INNER JOIN fuente f ON f.fuente_id = a.fuente_id
                 WHERE (
                        (:filter_organization = 1 AND a.sujeto_organizacion_id = :organization_id)
                        OR (:filter_cargo = 1 AND a.sujeto_cargo_id = :cargo_id)
                        OR (:filter_person = 1 AND a.sujeto_persona_id = :person_id)
                        OR (a.sujeto_tipo IS NULL AND a.sujeto = :legacy_subject)
                 )
                 ORDER BY a.atributo, a.clave_logica, a.version, a.afirmacion_id'
            );
            $assertionStatement->execute([
                'filter_organization' => $type === 'organizacion' ? 1 : 0,
                'organization_id' => $type === 'organizacion' ? $id : 0,
                'filter_cargo' => $type === 'cargo' ? 1 : 0,
                'cargo_id' => $type === 'cargo' ? $id : 0,
                'filter_person' => $type === 'persona' ? 1 : 0,
                'person_id' => $type === 'persona' ? $id : 0,
                'legacy_subject' => $subject,
            ]);

            foreach ($assertionStatement->fetchAll() as $assertion) {
                $groupKey = $assertion['atributo'] . ':' . $assertion['clave_logica'];
                $assertionGroups[$groupKey][] = $assertion;
            }
        }
    } catch (PDOException $exception) {
        error_log('PREVERIX: no se pudo cargar el detalle: ' . $exception->getMessage());
        http_response_code(500);
        $errorMessage = 'No fue posible cargar el detalle. Revisa la conexión local a la base de datos.';
    } catch (RuntimeException $exception) {
        error_log('PREVERIX: configuración de base inválida: ' . $exception->getMessage());
        http_response_code(500);
        $errorMessage = ERROR_GENERICO_HTML;
    }
}

require __DIR__ . '/includes/header.php';
?>

<?php if ($errorMessage !== null): ?>
    <section class="panel" role="alert">
        <p class="alert-error"><?= h($errorMessage) ?></p>
        <p><a href="directorio.php">Volver al directorio</a></p>
    </section>
<?php else: ?>
    <?php if ($flashSuccess !== null): ?>
        <p class="alert-success" role="status"><?= h($flashSuccess) ?></p>
    <?php endif; ?>
    <section class="panel detail-record">
        <?php if ($type === 'cargo'): ?>
            <?php if ($record['codigo'] !== null): ?>
                <p class="record-code"><?= h($record['codigo']) ?></p>
            <?php endif; ?>
            <div class="detail-title-grid">
                <div>
                    <h2>Título original</h2>
                    <p><?= h($record['titulo_original']) ?></p>
                </div>
                <div>
                    <h2>Traducción</h2>
                    <p><?= $record['traduccion'] === null ? 'No disponible' : h($record['traduccion']) ?></p>
                </div>
            </div>
            <p>Idioma del título: <?= h($record['idioma']) ?></p>
            <?php if ((int) $record['es_simulada'] === 1): ?>
                <span class="simulation-badge">Simulado</span>
            <?php endif; ?>
        <?php elseif ($type === 'persona'): ?>
            <p class="record-code"><?= h($record['identificador']) ?></p>
            <h2><?= h($record['nombre_ficticio'] ?? 'Persona sin nombre registrado') ?></h2>
            <?php if ((int) $record['es_simulada'] === 1): ?>
                <span class="simulation-badge">Simulado</span>
            <?php endif; ?>
        <?php else: ?>
            <p class="record-code">Organización #<?= h($record['organizacion_id']) ?></p>
            <h2><?= h($record['nombre_comercial']) ?></h2>
            <p>Razón social: <?= h($record['razon_social']) ?></p>
            <?php if ($record['dominio_oficial'] !== null): ?>
                <p>Dominio oficial: <?= h($record['dominio_oficial']) ?></p>
            <?php endif; ?>
        <?php endif; ?>
    </section>

    <section class="detail-assertions" aria-labelledby="assertions-heading">
        <h2 id="assertions-heading">Afirmaciones por atributo</h2>
        <?php if ($assertionGroups === []): ?>
            <p class="empty-state">Este registro todavía no tiene afirmaciones.</p>
        <?php else: ?>
            <?php foreach ($assertionGroups as $versions): ?>
                <?php
                $attribute = (string) $versions[0]['atributo'];
                $correctionId = null;
                foreach ($versions as $versionRow) {
                    if ((int) $versionRow['es_historico'] === 0) {
                        $correctionId = (int) $versionRow['afirmacion_id'];
                    }
                }
                if ($correctionId === null) {
                    $latestVersion = end($versions);
                    $correctionId = (int) $latestVersion['afirmacion_id'];
                    reset($versions);
                }
                ?>
                <article class="panel assertion-group">
                    <h3><?= h($attribute) ?></h3>
                    <?php foreach ($versions as $versionRow): ?>
                        <?php
                        $isSimulatedSource = (int) $versionRow['fuente_es_simulada'] === 1;
                        $sourceLabel = $versionRow['fuente_documento']
                            ?: $versionRow['fuente_codigo']
                            ?: 'Fuente #' . $versionRow['fuente_id'];
                        $sourceUrl = $versionRow['fuente_enlace'];
                        $urlParts = is_string($sourceUrl) ? parse_url($sourceUrl) : false;
                        $safeSourceUrl = is_array($urlParts)
                            && isset($urlParts['scheme'])
                            && in_array(strtolower($urlParts['scheme']), ['http', 'https'], true);
                        ?>
                        <section class="assertion-version">
                            <h4><span class="record-code"><?= h(format_assertion_code((int) $versionRow['afirmacion_id'])) ?></span> · Versión <?= h($versionRow['version']) ?> · <?= (int) $versionRow['es_historico'] === 1 ? 'Histórica' : 'Vigente' ?></h4>
                            <dl class="detail-fields">
                                <dt>Atributo</dt>
                                <dd><?= h($attribute) ?></dd>
                                <dt>Valor</dt>
                                <dd><?= nl2br(h($versionRow['valor'])) ?></dd>
                                <dt>Texto literal</dt>
                                <dd><?= nl2br(h($versionRow['texto_literal'])) ?></dd>
                                <?php if ($versionRow['idioma'] !== null): ?>
                                    <dt>Idioma</dt>
                                    <dd><?= h($versionRow['idioma']) ?></dd>
                                <?php endif; ?>
                                <?php if ($versionRow['traduccion_es'] !== null): ?>
                                    <dt>Traducción al español</dt>
                                    <dd><?= h($versionRow['traduccion_es']) ?></dd>
                                <?php endif; ?>
                                <?php if ($versionRow['es_vacante'] !== null): ?>
                                    <dt>Vacante</dt>
                                    <dd><?= (int) $versionRow['es_vacante'] === 1 ? 'Sí' : 'No' ?></dd>
                                <?php endif; ?>
                                <dt>Estado de evidencia</dt>
                                <dd><?= h($versionRow['estado_evidencia']) ?></dd>
                                <dt>Vigencia</dt>
                                <dd><?= h($versionRow['estado_vigencia']) ?></dd>
                                <dt>Fuente</dt>
                                <dd>
                                    <?php if ($isSimulatedSource): ?>
                                        <span class="simulation-badge">Simulado</span>
                                        <?= h($sourceLabel) ?>
                                    <?php elseif ($safeSourceUrl): ?>
                                        <a href="<?= h($sourceUrl) ?>" target="_blank" rel="noopener noreferrer">
                                            <?= h($sourceLabel) ?>
                                        </a>
                                    <?php else: ?>
                                        <?= h($sourceLabel) ?>
                                        <span class="muted">(enlace no disponible)</span>
                                    <?php endif; ?>
                                    <?php if ($versionRow['fuente_codigo'] !== null): ?>
                                        <span class="record-code"><?= h($versionRow['fuente_codigo']) ?></span>
                                    <?php endif; ?>
                                </dd>
                                <dt>Fecha del dato</dt>
                                <dd><?= $versionRow['fecha_dato'] === null ? 'No declarada' : h($versionRow['fecha_dato']) ?></dd>
                                <dt>Fecha de consulta</dt>
                                <dd><?= h($versionRow['fecha_consulta']) ?></dd>
                            </dl>
                        </section>
                    <?php endforeach; ?>
                    <p class="detail-actions">
                        <a class="button" href="afirmacion.php?<?= h(http_build_query([
                            'accion' => 'corregir',
                            'id' => $correctionId,
                        ])) ?>">Corregir</a>
                    </p>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
        <p class="detail-actions">
            <a class="button" href="afirmacion.php?nueva=1">Registrar afirmación nueva</a>
        </p>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
