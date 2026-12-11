<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/error_handler.php';

start_app_session();

$pageTitle = 'Directorio';
$activePage = 'directorio';
$families = ['Compras de bienes', 'Contratos', 'Materiales y almacenes'];
$levels = ['Gerencia', 'Jefatura/Superintendencia', 'Profesional'];
$evidenceStates = [
    'Confirmado por el cliente',
    'Declarado por el profesional',
    'Corroborado por fuentes independientes',
    'Reportado por tercero',
    'Sugerido por PREVERIX',
    'Pendiente o en conflicto',
    'Validado por el usuario',
];
$validityStates = ['vigente con evidencia', 'vigencia pendiente', 'histórico'];
$filterErrors = [];
$pageError = null;
$organizaciones = [];
$cargos = [];
$personas = [];

function directory_filter(string $key, array $allowed, array &$errors): ?string
{
    if (!array_key_exists($key, $_GET)) {
        return null;
    }

    $value = $_GET[$key];
    if (!is_string($value) || ($value !== '' && !in_array($value, $allowed, true))) {
        $errors[$key] = 'Selecciona un valor permitido.';
        return null;
    }

    return $value === '' ? null : $value;
}

function render_directory_assertions(array $assertions): void
{
    if ($assertions === []) {
        echo '<p class="muted">Sin afirmaciones vigentes.</p>';
        return;
    }

    echo '<ul class="assertion-list">';
    foreach ($assertions as $assertion) {
        $suggested = $assertion['estado_evidencia'] === 'Sugerido por PREVERIX';
        $class = $suggested ? 'claim-badge claim-suggested' : 'claim-badge';
        $code = format_assertion_code((int) $assertion['afirmacion_id']);
        echo '<li class="' . h($class) . '">'
            . '<span class="record-code">' . h($code) . '</span> · '
            . h($assertion['atributo']) . ': '
            . h($assertion['estado_evidencia']) . ' · '
            . h($assertion['estado_vigencia'])
            . '</li>';
    }
    echo '</ul>';
}

$filters = [
    'familia' => directory_filter('familia', $families, $filterErrors),
    'nivel' => directory_filter('nivel', $levels, $filterErrors),
    'estado_evidencia' => directory_filter('estado_evidencia', $evidenceStates, $filterErrors),
    'estado_vigencia' => directory_filter('estado_vigencia', $validityStates, $filterErrors),
];

$hasAssertionFilter = $filters['estado_evidencia'] !== null || $filters['estado_vigencia'] !== null;

try {
    $pdo = database_connection();

    $organizationStatement = $pdo->prepare(
        'SELECT organizacion_id, razon_social, nombre_comercial, dominio_oficial
         FROM organizacion
         ORDER BY razon_social'
    );
    $organizationStatement->execute();
    $organizaciones = $organizationStatement->fetchAll();

    $organizationAssertionsStatement = $pdo->prepare(
        'SELECT afirmacion_id, atributo, estado_evidencia, estado_vigencia
         FROM afirmacion
         WHERE (
                (sujeto_tipo = :organization_subject_type
                 AND sujeto_organizacion_id = :organization_subject_id)
                OR (sujeto_tipo IS NULL AND sujeto = :organization_legacy_subject)
           )
           AND es_historico = 0
           AND estado_vigencia <> :organization_historical_status
           AND (:organization_filter_evidence = 0 OR estado_evidencia = :organization_evidence)
           AND (:organization_filter_validity = 0 OR estado_vigencia = :organization_validity)
         ORDER BY atributo, version DESC, afirmacion_id DESC'
    );
    foreach ($organizaciones as &$organizacion) {
        $organizationAssertionsStatement->execute([
            'organization_subject_type' => 'organizacion',
            'organization_subject_id' => (int) $organizacion['organizacion_id'],
            'organization_legacy_subject' => $organizacion['razon_social'],
            'organization_historical_status' => 'histórico',
            'organization_filter_evidence' => $filters['estado_evidencia'] === null ? 0 : 1,
            'organization_evidence' => $filters['estado_evidencia'] ?? '',
            'organization_filter_validity' => $filters['estado_vigencia'] === null ? 0 : 1,
            'organization_validity' => $filters['estado_vigencia'] ?? '',
        ]);
        $organizacion['afirmaciones'] = $organizationAssertionsStatement->fetchAll();
    }
    unset($organizacion);

    $cargoStatement = $pdo->prepare(
        'SELECT c.cargo_id, c.codigo, c.es_simulada, c.titulo_original, c.idioma, c.traduccion,
                c.familia_funcional, c.nivel,
                p.persona_id, p.identificador, p.nombre_ficticio
         FROM cargo c
         LEFT JOIN vinculo v
           ON v.cargo_id = c.cargo_id
          AND v.estado = :cargo_link_status
         LEFT JOIN persona p ON p.persona_id = v.persona_id
         WHERE (:cargo_filter_family = 0 OR c.familia_funcional = :cargo_family)
           AND (:cargo_filter_level = 0 OR c.nivel = :cargo_level)
           AND (
                :cargo_filter_assertions = 0
                OR EXISTS (
                    SELECT 1
                    FROM afirmacion a
                    WHERE (
                            (a.sujeto_tipo = \'cargo\' AND a.sujeto_cargo_id = c.cargo_id)
                            OR (a.sujeto_tipo IS NULL AND a.sujeto = CASE
                                WHEN c.codigo IS NULL THEN CONCAT(\'CARGO:\', c.cargo_id)
                                ELSE c.codigo
                            END)
                    )
                      AND a.es_historico = 0
                      AND a.estado_vigencia <> :cargo_historical_status
                      AND (:cargo_filter_evidence = 0 OR a.estado_evidencia = :cargo_evidence)
                      AND (:cargo_filter_validity = 0 OR a.estado_vigencia = :cargo_validity)
                )
           )
         ORDER BY c.titulo_original, p.nombre_ficticio, c.cargo_id'
    );
    $cargoStatement->execute([
        'cargo_link_status' => 'vigente',
        'cargo_filter_family' => $filters['familia'] === null ? 0 : 1,
        'cargo_family' => $filters['familia'] ?? '',
        'cargo_filter_level' => $filters['nivel'] === null ? 0 : 1,
        'cargo_level' => $filters['nivel'] ?? '',
        'cargo_filter_assertions' => $hasAssertionFilter ? 1 : 0,
        'cargo_historical_status' => 'histórico',
        'cargo_filter_evidence' => $filters['estado_evidencia'] === null ? 0 : 1,
        'cargo_evidence' => $filters['estado_evidencia'] ?? '',
        'cargo_filter_validity' => $filters['estado_vigencia'] === null ? 0 : 1,
        'cargo_validity' => $filters['estado_vigencia'] ?? '',
    ]);

    foreach ($cargoStatement->fetchAll() as $row) {
        $cargoId = (int) $row['cargo_id'];
        if (!isset($cargos[$cargoId])) {
            $cargos[$cargoId] = [
                'cargo_id' => $cargoId,
                'codigo' => $row['codigo'],
                'sujeto' => $row['codigo'] ?? 'CARGO:' . $cargoId,
                'es_simulada' => (int) $row['es_simulada'],
                'titulo_original' => (string) $row['titulo_original'],
                'idioma' => (string) $row['idioma'],
                'traduccion' => $row['traduccion'],
                'familia_funcional' => $row['familia_funcional'],
                'nivel' => $row['nivel'],
                'titulares' => [],
                'afirmaciones' => [],
            ];
        }

        if ($row['persona_id'] !== null) {
            $personId = (int) $row['persona_id'];
            $holderName = trim((string) $row['nombre_ficticio']);
            if ($holderName === '') {
                $holderName = (string) $row['identificador'];
            }
            $cargos[$cargoId]['titulares'][$personId] = $holderName;
        }
    }

    $personStatement = $pdo->prepare(
        'SELECT p.persona_id, p.identificador, p.nombre_ficticio, p.es_simulada,
                c.cargo_id, c.codigo AS cargo_codigo, c.titulo_original AS cargo_titulo
         FROM persona p
         LEFT JOIN vinculo v
           ON v.persona_id = p.persona_id
          AND v.estado = :person_link_status
         LEFT JOIN cargo c ON c.cargo_id = v.cargo_id
         WHERE (
                (:person_filter_family = 0 AND :person_filter_level = 0)
                OR EXISTS (
                    SELECT 1
                    FROM vinculo vf
                    INNER JOIN cargo cf ON cf.cargo_id = vf.cargo_id
                    WHERE vf.persona_id = p.persona_id
                      AND vf.estado = :person_filter_link_status
                      AND (:person_family_applies = 0 OR cf.familia_funcional = :person_family)
                      AND (:person_level_applies = 0 OR cf.nivel = :person_level)
                )
           )
           AND (
                :person_filter_assertions = 0
                OR EXISTS (
                    SELECT 1
                    FROM afirmacion a
                    WHERE (
                            (a.sujeto_tipo = \'persona\' AND a.sujeto_persona_id = p.persona_id)
                            OR (a.sujeto_tipo IS NULL AND a.sujeto = p.identificador)
                    )
                      AND a.es_historico = 0
                      AND a.estado_vigencia <> :person_historical_status
                      AND (:person_filter_evidence = 0 OR a.estado_evidencia = :person_evidence)
                      AND (:person_filter_validity = 0 OR a.estado_vigencia = :person_validity)
                )
           )
         ORDER BY p.nombre_ficticio, p.persona_id, c.titulo_original'
    );
    $personStatement->execute([
        'person_link_status' => 'vigente',
        'person_filter_family' => $filters['familia'] === null ? 0 : 1,
        'person_filter_link_status' => 'vigente',
        'person_family_applies' => $filters['familia'] === null ? 0 : 1,
        'person_family' => $filters['familia'] ?? '',
        'person_filter_level' => $filters['nivel'] === null ? 0 : 1,
        'person_level_applies' => $filters['nivel'] === null ? 0 : 1,
        'person_level' => $filters['nivel'] ?? '',
        'person_filter_assertions' => $hasAssertionFilter ? 1 : 0,
        'person_historical_status' => 'histórico',
        'person_filter_evidence' => $filters['estado_evidencia'] === null ? 0 : 1,
        'person_evidence' => $filters['estado_evidencia'] ?? '',
        'person_filter_validity' => $filters['estado_vigencia'] === null ? 0 : 1,
        'person_validity' => $filters['estado_vigencia'] ?? '',
    ]);

    foreach ($personStatement->fetchAll() as $row) {
        $personId = (int) $row['persona_id'];
        if (!isset($personas[$personId])) {
            $personas[$personId] = [
                'persona_id' => $personId,
                'identificador' => (string) $row['identificador'],
                'nombre_ficticio' => $row['nombre_ficticio'],
                'es_simulada' => (int) $row['es_simulada'],
                'cargos' => [],
                'afirmaciones' => [],
            ];
        }

        if ($row['cargo_id'] !== null) {
            $cargoId = (int) $row['cargo_id'];
            $personas[$personId]['cargos'][$cargoId] = [
                'codigo' => (string) $row['cargo_codigo'],
                'titulo_original' => (string) $row['cargo_titulo'],
            ];
        }
    }

    $assertionFilter = $pdo->prepare(
        'SELECT afirmacion_id, atributo, estado_evidencia, estado_vigencia
         FROM afirmacion
         WHERE (
                (:filter_cargo = 1 AND sujeto_tipo = \'cargo\' AND sujeto_cargo_id = :cargo_id)
                OR (:filter_persona = 1 AND sujeto_tipo = \'persona\' AND sujeto_persona_id = :persona_id)
                OR (sujeto_tipo IS NULL AND sujeto = :legacy_subject)
           )
           AND es_historico = 0
           AND estado_vigencia <> :historical_status
           AND (:filter_evidence = 0 OR estado_evidencia = :evidence_value)
           AND (:filter_validity = 0 OR estado_vigencia = :validity_value)
         ORDER BY version DESC, afirmacion_id DESC'
    );

    foreach ($cargos as &$cargo) {
        $assertionFilter->execute([
            'filter_cargo' => 1,
            'cargo_id' => $cargo['cargo_id'],
            'filter_persona' => 0,
            'persona_id' => 0,
            'legacy_subject' => $cargo['sujeto'],
            'historical_status' => 'histórico',
            'filter_evidence' => $filters['estado_evidencia'] === null ? 0 : 1,
            'evidence_value' => $filters['estado_evidencia'] ?? '',
            'filter_validity' => $filters['estado_vigencia'] === null ? 0 : 1,
            'validity_value' => $filters['estado_vigencia'] ?? '',
        ]);
        $cargo['afirmaciones'] = $assertionFilter->fetchAll();
    }
    unset($cargo);

    foreach ($personas as &$persona) {
        $assertionFilter->execute([
            'filter_cargo' => 0,
            'cargo_id' => 0,
            'filter_persona' => 1,
            'persona_id' => $persona['persona_id'],
            'legacy_subject' => $persona['identificador'],
            'historical_status' => 'histórico',
            'filter_evidence' => $filters['estado_evidencia'] === null ? 0 : 1,
            'evidence_value' => $filters['estado_evidencia'] ?? '',
            'filter_validity' => $filters['estado_vigencia'] === null ? 0 : 1,
            'validity_value' => $filters['estado_vigencia'] ?? '',
        ]);
        $persona['afirmaciones'] = $assertionFilter->fetchAll();
    }
    unset($persona);
} catch (PDOException $exception) {
    error_log('PREVERIX: no se pudo cargar el directorio: ' . $exception->getMessage());
    $pageError = 'No fue posible cargar el directorio. Revisa la conexión local a la base de datos.';
} catch (RuntimeException $exception) {
    error_log('PREVERIX: configuración de base inválida: ' . $exception->getMessage());
    $pageError = ERROR_GENERICO_HTML;
}

require __DIR__ . '/includes/header.php';
?>

<section class="directory-legend" aria-label="Leyenda de evidencia">
    <p><span class="claim-badge">Afirmación con evidencia</span> Estado de evidencia y vigencia registrados.</p>
    <p><span class="claim-badge claim-suggested">Sugerido por PREVERIX</span> Inferencia del sistema; no se presenta como un hecho.</p>
</section>

<?php if ($pageError !== null): ?>
    <p class="alert-error" role="alert"><?= h($pageError) ?></p>
<?php endif; ?>

<?php if ($filterErrors !== []): ?>
    <div class="alert-error" role="alert">
        <p>Uno o más filtros no eran válidos. Se omitieron; usa las opciones de la lista.</p>
        <?php foreach ($filterErrors as $field => $message): ?>
            <p><?= h($message) ?></p>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<form class="directory-filters" method="get" action="directorio.php">
    <div class="field">
        <label for="familia">Familia</label>
        <select id="familia" name="familia">
            <option value="">Todas</option>
            <?php foreach ($families as $family): ?>
                <option value="<?= h($family) ?>"<?= $filters['familia'] === $family ? ' selected' : '' ?>><?= h($family) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="nivel">Nivel</label>
        <select id="nivel" name="nivel">
            <option value="">Todos</option>
            <?php foreach ($levels as $level): ?>
                <option value="<?= h($level) ?>"<?= $filters['nivel'] === $level ? ' selected' : '' ?>><?= h($level) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="estado_evidencia">Estado de evidencia</label>
        <select id="estado_evidencia" name="estado_evidencia">
            <option value="">Todos</option>
            <?php foreach ($evidenceStates as $state): ?>
                <option value="<?= h($state) ?>"<?= $filters['estado_evidencia'] === $state ? ' selected' : '' ?>><?= h($state) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="estado_vigencia">Vigencia</label>
        <select id="estado_vigencia" name="estado_vigencia">
            <option value="">Todas</option>
            <?php foreach ($validityStates as $state): ?>
                <option value="<?= h($state) ?>"<?= $filters['estado_vigencia'] === $state ? ' selected' : '' ?>><?= h($state) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="actions field-wide">
        <button type="submit">Aplicar filtros</button>
        <a href="directorio.php">Limpiar filtros</a>
    </div>
</form>

<?php if ($pageError === null): ?>
    <section class="directory-section" aria-labelledby="organizacion-heading">
        <h2 id="organizacion-heading">Organización</h2>
        <?php if ($organizaciones === []): ?>
            <p class="empty-state">Sin resultados</p>
        <?php else: ?>
            <div class="directory-grid">
                <?php foreach ($organizaciones as $organizacion): ?>
                    <article class="directory-card">
                        <div class="directory-card-heading">
                            <h3><?= h($organizacion['nombre_comercial']) ?></h3>
                        </div>
                        <p><?= h($organizacion['razon_social']) ?></p>
                        <?php if ($organizacion['dominio_oficial'] !== null): ?>
                            <p>Dominio oficial: <?= h($organizacion['dominio_oficial']) ?></p>
                        <?php endif; ?>
                        <h4>Afirmaciones vigentes</h4>
                        <?php render_directory_assertions($organizacion['afirmaciones']); ?>
                        <a class="detail-link" href="detalle.php?<?= h(http_build_query([
                            'tipo' => 'organizacion',
                            'id' => $organizacion['organizacion_id'],
                        ])) ?>">Ver detalle</a>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="directory-section" aria-labelledby="cargos-heading">
        <h2 id="cargos-heading">Cargos</h2>
        <?php if ($cargos === []): ?>
            <p class="empty-state">Sin resultados</p>
        <?php else: ?>
            <div class="directory-grid">
                <?php foreach ($cargos as $cargo): ?>
                    <article class="directory-card">
                        <div class="directory-card-heading">
                            <h3><?= h($cargo['titulo_original']) ?></h3>
                            <?php if ($cargo['es_simulada'] === 1): ?>
                                <span class="simulation-badge">Simulado</span>
                            <?php endif; ?>
                        </div>
                        <?php if ($cargo['codigo'] !== null): ?>
                            <p class="record-code"><?= h($cargo['codigo']) ?></p>
                        <?php endif; ?>
                        <p>
                            Familia: <?= h($cargo['familia_funcional'] ?? '') ?> ·
                            Nivel: <?= h($cargo['nivel'] ?? '') ?>
                        </p>
                        <?php if ($cargo['traduccion'] !== null): ?>
                            <p>Traducción: <?= h($cargo['traduccion']) ?> (<?= h($cargo['idioma']) ?>)</p>
                        <?php endif; ?>
                        <p>
                            Titular:
                            <?= $cargo['titulares'] === [] ? 'Sin titular' : h(implode(', ', array_values($cargo['titulares']))) ?>
                        </p>
                        <h4>Afirmaciones vigentes</h4>
                        <?php render_directory_assertions($cargo['afirmaciones']); ?>
                        <a class="detail-link" href="detalle.php?<?= h(http_build_query(['tipo' => 'cargo', 'id' => $cargo['cargo_id']])) ?>">Ver detalle</a>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="directory-section" aria-labelledby="personas-heading">
        <h2 id="personas-heading">Personas</h2>
        <?php if ($personas === []): ?>
            <p class="empty-state">Sin resultados</p>
        <?php else: ?>
            <div class="directory-grid">
                <?php foreach ($personas as $persona): ?>
                    <article class="directory-card">
                        <div class="directory-card-heading">
                            <h3><?= h($persona['nombre_ficticio'] ?? 'Persona sin nombre registrado') ?></h3>
                            <?php if ($persona['es_simulada'] === 1): ?>
                                <span class="simulation-badge">Simulado</span>
                            <?php endif; ?>
                        </div>
                        <p class="record-code"><?= h($persona['identificador']) ?></p>
                        <p>
                            Cargo:
                            <?php if ($persona['cargos'] === []): ?>
                                Sin cargo conocido
                            <?php else: ?>
                                <?= h(implode(', ', array_map(
                                    static function (array $cargo): string {
                                        return $cargo['titulo_original'];
                                    },
                                    array_values($persona['cargos'])
                                ))) ?>
                            <?php endif; ?>
                        </p>
                        <h4>Afirmaciones vigentes</h4>
                        <?php render_directory_assertions($persona['afirmaciones']); ?>
                        <a class="detail-link" href="detalle.php?<?= h(http_build_query(['tipo' => 'persona', 'id' => $persona['persona_id']])) ?>">Ver detalle</a>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
