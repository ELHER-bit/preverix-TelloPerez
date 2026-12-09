<?php
require_once dirname(__DIR__) . '/includes/functions.php';

// AR-01 — devuelve las tres familias funcionales válidas de la matriz 3 × 3.
function auditor_familias_validas(): array
{
    return [
        'Compras de bienes',
        'Contratos',
        'Materiales y almacenes',
    ];
}

// AR-02 — devuelve los tres niveles organizacionales válidos de la matriz 3 × 3.
function auditor_niveles_validos(): array
{
    return [
        'Gerencia',
        'Jefatura/Superintendencia',
        'Profesional',
    ];
}

// AR-03 — devuelve la frase textual obligatoria de cierre cuando no hay vacíos detectados.
function auditor_frase_cierre(): string
{
    return 'Sin vacíos detectados en las fuentes registradas; esto no prueba que no existan otros cargos';
}

// AR-04 — carga el expediente solicitado o el primero registrado junto con su organización.
function auditor_cargar_expediente(PDO $pdo, ?int $expedienteId = null): ?array
{
    if ($expedienteId === null) {
        $statement = $pdo->prepare(
            'SELECT e.expediente_id, e.organizacion_id, e.pais, e.sector, e.oferta,
                    e.ruta_activa, o.razon_social, o.nombre_comercial, o.dominio_oficial
             FROM expediente e
             INNER JOIN organizacion o ON o.organizacion_id = e.organizacion_id
             ORDER BY e.expediente_id
             LIMIT 1'
        );
        $statement->execute();
    } else {
        $statement = $pdo->prepare(
            'SELECT e.expediente_id, e.organizacion_id, e.pais, e.sector, e.oferta,
                    e.ruta_activa, o.razon_social, o.nombre_comercial, o.dominio_oficial
             FROM expediente e
             INNER JOIN organizacion o ON o.organizacion_id = e.organizacion_id
             WHERE e.expediente_id = :expediente_id
             LIMIT 1'
        );
        $statement->execute(['expediente_id' => $expedienteId]);
    }

    $row = $statement->fetch();

    return $row === false ? null : $row;
}

// AR-05 — carga las celdas de la matriz del expediente ordenadas por familia y nivel.
function auditor_cargar_celdas(PDO $pdo, int $expedienteId): array
{
    $statement = $pdo->prepare(
        'SELECT celda_id, expediente_id, familia, nivel, aplicabilidad, prioridad, estado_investigacion
         FROM celda_matriz
         WHERE expediente_id = :expediente_id
         ORDER BY FIELD(familia, \'Compras de bienes\', \'Contratos\', \'Materiales y almacenes\'),
                  FIELD(nivel, \'Gerencia\', \'Jefatura/Superintendencia\', \'Profesional\'),
                  celda_id'
    );
    $statement->execute(['expediente_id' => $expedienteId]);

    return $statement->fetchAll();
}

// AR-06 — carga los cargos de la organización y su indicador de titular vigente.
function auditor_cargar_cargos(PDO $pdo, int $organizacionId): array
{
    $statement = $pdo->prepare(
        'SELECT c.cargo_id, c.organizacion_id, c.codigo, c.es_simulada, c.titulo_original,
                c.idioma, c.traduccion, c.familia_funcional, c.nivel,
                EXISTS (
                    SELECT 1
                    FROM vinculo v
                    WHERE v.cargo_id = c.cargo_id
                      AND v.estado = :vinculo_estado
                ) AS tiene_titular
         FROM cargo c
         WHERE c.organizacion_id = :organizacion_id
         ORDER BY c.titulo_original, c.cargo_id'
    );
    $statement->execute([
        'vinculo_estado' => 'vigente',
        'organizacion_id' => $organizacionId,
    ]);

    return $statement->fetchAll();
}

// AR-07 — carga las afirmaciones vigentes (no históricas) de la organización con los datos de su fuente.
function auditor_cargar_afirmaciones_vigentes(PDO $pdo, int $organizacionId): array
{
    $statement = $pdo->prepare(
        'SELECT a.afirmacion_id, a.organizacion_id, a.fuente_id, a.sujeto_tipo,
                a.sujeto_organizacion_id, a.sujeto_cargo_id, a.sujeto_persona_id,
                a.sujeto, a.atributo, a.clave_logica, a.valor, a.es_inferencia,
                a.es_vacante, a.estado_evidencia, a.estado_vigencia, a.version, a.es_historico,
                f.codigo AS fuente_codigo, f.es_simulada AS fuente_es_simulada,
                f.tipo_fuente, f.enlace AS fuente_enlace, f.documento AS fuente_documento,
                f.fecha_consulta, f.fecha_dato
         FROM afirmacion a
         INNER JOIN fuente f ON f.fuente_id = a.fuente_id
         WHERE a.organizacion_id = :organizacion_id
           AND a.es_historico = 0
           AND a.estado_vigencia <> :estado_historico
         ORDER BY a.afirmacion_id'
    );
    $statement->execute([
        'organizacion_id' => $organizacionId,
        'estado_historico' => 'histórico',
    ]);

    $rows = $statement->fetchAll();
    foreach ($rows as &$row) {
        $row['afirmacion_id'] = (int) $row['afirmacion_id'];
        $row['codigo_afirmacion'] = format_assertion_code($row['afirmacion_id']);
    }
    unset($row);

    return $rows;
}

// AR-08 — normaliza un texto para comparaciones deterministas de valores y sujetos.
function auditor_normalizar_texto(string $texto): string
{
    $normalizado = preg_replace('/[\p{Z}\t\r\n\f\v]+/u', ' ', $texto);
    if ($normalizado === null) {
        return mb_strtolower(trim($texto), 'UTF-8');
    }

    return mb_strtolower(trim($normalizado), 'UTF-8');
}

// AR-09 — asocia afirmaciones vigentes de sujeto cargo a cada cargo registrado y excluye fuentes sin fecha de consulta.
function auditor_asignar_afirmaciones_a_cargos(array $cargos, array $afirmaciones): array
{
    $cargosPorId = [];
    $cargosPorSujetoLegado = [];

    foreach ($cargos as $cargo) {
        $cargoId = (int) $cargo['cargo_id'];
        $claveLegada = $cargo['codigo'] !== null && $cargo['codigo'] !== ''
            ? (string) $cargo['codigo']
            : 'CARGO:' . $cargoId;
        $cargosPorSujetoLegado[$claveLegada] = $cargoId;

        $cargosPorId[$cargoId] = [
            'cargo_id' => $cargoId,
            'codigo' => $cargo['codigo'],
            'es_simulada' => (int) $cargo['es_simulada'] === 1,
            'titulo_original' => (string) $cargo['titulo_original'],
            'idioma' => (string) $cargo['idioma'],
            'traduccion' => $cargo['traduccion'],
            'familia_funcional' => $cargo['familia_funcional'],
            'nivel' => $cargo['nivel'],
            'tiene_titular' => (int) ($cargo['tiene_titular'] ?? 0) === 1,
            'es_virtual' => false,
            'afirmaciones' => [],
        ];
    }

    foreach ($afirmaciones as $afirmacion) {
        if (empty($afirmacion['fecha_consulta'])) {
            continue;
        }

        $cargoId = null;
        if ($afirmacion['sujeto_tipo'] === 'cargo' && $afirmacion['sujeto_cargo_id'] !== null) {
            $cargoId = (int) $afirmacion['sujeto_cargo_id'];
        } elseif ($afirmacion['sujeto_tipo'] === null && isset($cargosPorSujetoLegado[(string) $afirmacion['sujeto']])) {
            $cargoId = $cargosPorSujetoLegado[(string) $afirmacion['sujeto']];
        }

        if ($cargoId === null || !isset($cargosPorId[$cargoId])) {
            continue;
        }

        $cargosPorId[$cargoId]['afirmaciones'][] = [
            'afirmacion_id' => (int) $afirmacion['afirmacion_id'],
            'codigo_afirmacion' => (string) $afirmacion['codigo_afirmacion'],
            'atributo' => (string) $afirmacion['atributo'],
            'valor' => (string) $afirmacion['valor'],
            'estado_evidencia' => (string) $afirmacion['estado_evidencia'],
            'estado_vigencia' => (string) $afirmacion['estado_vigencia'],
            'fecha_consulta' => (string) $afirmacion['fecha_consulta'],
            'fecha_dato' => $afirmacion['fecha_dato'] !== null ? (string) $afirmacion['fecha_dato'] : null,
            'fuente_id' => (int) $afirmacion['fuente_id'],
            'fuente_codigo' => $afirmacion['fuente_codigo'],
            'es_virtual' => false,
        ];
    }

    return $cargosPorId;
}

// AR-10 — identifica los cargos con familia funcional o nivel nulos o fuera de catálogo (Decisión C).
function auditor_detectar_cargos_sin_clasificar(array $cargosPorId): array
{
    $familiasValidas = auditor_familias_validas();
    $nivelesValidos = auditor_niveles_validos();
    $sinClasificar = [];

    foreach ($cargosPorId as $cargo) {
        $familia = $cargo['familia_funcional'];
        $nivel = $cargo['nivel'];
        $familiaValida = is_string($familia) && in_array($familia, $familiasValidas, true);
        $nivelValido = is_string($nivel) && in_array($nivel, $nivelesValidos, true);

        if (!$familiaValida || !$nivelValido) {
            $faltantes = [];
            if (!$familiaValida) {
                $faltantes[] = 'familia funcional';
            }
            if (!$nivelValido) {
                $faltantes[] = 'nivel';
            }
            $cargo['motivo'] = 'Cargo sin ' . implode(' ni ', $faltantes) . '; no puede asignarse a una celda de la matriz.';
            $cargo['tarea_correctiva'] = 'Clasificar ' . implode(' y ', $faltantes) . ' del cargo a partir de fuentes verificables.';
            $sinClasificar[] = $cargo;
        }
    }

    return $sinClasificar;
}

// AR-11 — inyecta afirmaciones virtuales en memoria para simular la cobertura sin modificar la base de datos.
function auditor_simular_afirmaciones_celdas(array $celdas, array $cargosPorId): array
{
    $virtualId = -1;
    $cargosSimulados = $cargosPorId;

    foreach ($celdas as $celda) {
        if ($celda['aplicabilidad'] === 'No aplica') {
            continue;
        }

        $familia = (string) $celda['familia'];
        $nivel = (string) $celda['nivel'];
        $primerCargoId = null;

        foreach ($cargosSimulados as $cargoId => $cargo) {
            if ($cargo['familia_funcional'] === $familia && $cargo['nivel'] === $nivel) {
                $primerCargoId = $cargoId;
                break;
            }
        }

        $afirmacionVirtual = [
            'afirmacion_id' => $virtualId,
            'codigo_afirmacion' => 'SIM-' . sprintf('%04d', abs($virtualId)),
            'atributo' => 'titulo',
            'valor' => 'Evidencia simulada de confirmación oficial',
            'estado_evidencia' => 'Confirmado por el cliente',
            'estado_vigencia' => 'vigente con evidencia',
            'fecha_consulta' => date('Y-m-d'),
            'fecha_dato' => date('Y-m-d'),
            'fuente_id' => 0,
            'fuente_codigo' => 'SIMULACION',
            'es_virtual' => true,
        ];

        if ($primerCargoId !== null) {
            $cargosSimulados[$primerCargoId]['afirmaciones'][] = $afirmacionVirtual;
        } else {
            $cargosSimulados[$virtualId] = [
                'cargo_id' => $virtualId,
                'codigo' => 'SIM-CARGO-' . sprintf('%02d', abs($virtualId)),
                'es_simulada' => true,
                'titulo_original' => 'Cargo virtual de simulación (' . $familia . ' · ' . $nivel . ')',
                'idioma' => 'es',
                'traduccion' => null,
                'familia_funcional' => $familia,
                'nivel' => $nivel,
                'tiene_titular' => false,
                'es_virtual' => true,
                'afirmaciones' => [$afirmacionVirtual],
            ];
        }

        $virtualId--;
    }

    return $cargosSimulados;
}

// AR-12 — determina el estado de una celda de la matriz y su motivo en español según las reglas y decisiones A y B.
function auditor_estado_celda(array $celda, array $afirmacionesCelda): array
{
    if ((string) $celda['aplicabilidad'] === 'No aplica') {
        return [
            'estado' => 'No aplica',
            'motivo' => 'La celda está marcada como no aplicable en la ficha del expediente; no genera vacío.',
        ];
    }

    if ($afirmacionesCelda === []) {
        return [
            'estado' => 'Sin evidencia',
            'motivo' => 'Ninguna afirmación vigente apunta a un cargo de esta familia y nivel.',
        ];
    }

    $soloSugeridaEstados = ['Sugerido por PREVERIX', 'Pendiente o en conflicto'];
    $tieneConfirmadaVigente = false;
    $tieneConfirmadaSinVigencia = false;
    $tieneValidadaUsuario = false;
    $tieneTerceroOProfesional = false;
    $todasSugeridasOPendientes = true;

    foreach ($afirmacionesCelda as $afirmacion) {
        $evidencia = (string) $afirmacion['estado_evidencia'];
        $vigencia = (string) $afirmacion['estado_vigencia'];

        if (!in_array($evidencia, $soloSugeridaEstados, true)) {
            $todasSugeridasOPendientes = false;
        }

        if (in_array($evidencia, ['Confirmado por el cliente', 'Corroborado por fuentes independientes'], true)) {
            if ($vigencia === 'vigente con evidencia') {
                $tieneConfirmadaVigente = true;
            } else {
                $tieneConfirmadaSinVigencia = true;
            }
        } elseif ($evidencia === 'Validado por el usuario') {
            $tieneValidadaUsuario = true;
        } elseif (in_array($evidencia, ['Declarado por el profesional', 'Reportado por tercero'], true)) {
            $tieneTerceroOProfesional = true;
        }
    }

    if ($tieneConfirmadaVigente) {
        return [
            'estado' => 'Con evidencia del cliente',
            'motivo' => 'Existe al menos una afirmación confirmada por el cliente o corroborada por fuentes independientes con vigencia activa.',
        ];
    }

    if ($todasSugeridasOPendientes) {
        return [
            'estado' => 'Solo sugerida',
            'motivo' => 'Todas las afirmaciones vigentes de la celda están en «Sugerido por PREVERIX» o «Pendiente o en conflicto».',
        ];
    }

    $razonesParcial = [];
    if ($tieneTerceroOProfesional) {
        $razonesParcial[] = 'declarada por profesional o reportada por tercero';
    }
    if ($tieneConfirmadaSinVigencia) {
        $razonesParcial[] = 'confirmada o corroborada pero con vigencia pendiente (Decisión A)';
    }
    if ($tieneValidadaUsuario) {
        $razonesParcial[] = 'validada únicamente por el usuario (Decisión B)';
    }

    return [
        'estado' => 'Evidencia parcial',
        'motivo' => 'La celda tiene evidencia ' . implode('; ', $razonesParcial) . ', sin confirmación vigente del cliente.',
    ];
}

// AR-13 — genera la tarea correctiva diferenciada por estado e incluye las consultas bilingües D0 en las tres celdas críticas.
function auditor_tarea_correctiva(string $familia, string $nivel, string $estado): ?string
{
    if ($estado === 'No aplica' || $estado === 'Con evidencia del cliente') {
        return null;
    }

    $consultasCriticas = [
        'Compras de bienes|Jefatura/Superintendencia' =>
            '"Minera Las Bambas" superintendencia compras abastecimiento proveedores / "Minera Las Bambas" procurement superintendent OR supply chain head',
        'Compras de bienes|Profesional' =>
            '"Minera Las Bambas" comprador materiales licitaciones proveedores / "Minera Las Bambas" buyer materials sourcing RFQ',
        'Contratos|Jefatura/Superintendencia' =>
            '"Minera Las Bambas" jefe contratos homologación registro proveedores / "Minera Las Bambas" contracts superintendent OR vendor registration',
    ];

    $basePorEstado = [
        'Sin evidencia' => 'Registrar una fuente oficial del cliente con fecha de consulta y extraer cargos o canales verificables para esta celda.',
        'Solo sugerida' => 'Reemplazar o respaldar las inferencias y pendientes mediante una fuente oficial o independiente con texto literal verificado.',
        'Evidencia parcial' => 'Confirmar el dato con una fuente oficial del cliente vigente (fecha del dato dentro de los últimos 12 meses).',
    ];

    $tarea = $basePorEstado[$estado] ?? 'Agregar una fuente oficial con fecha de consulta.';
    $clave = $familia . '|' . $nivel;
    if (isset($consultasCriticas[$clave])) {
        $tarea .= ' Consultas bilingües D0: ' . $consultasCriticas[$clave];
    }

    return $tarea;
}

// AR-14 — detecta conflictos entre validación del usuario y fuente oficial (R-19), valores contradictorios y afirmaciones en conflicto.
function auditor_detectar_conflictos(array $afirmaciones): array
{
    $conflictos = [];
    $porSujetoAtributo = [];

    foreach ($afirmaciones as $afirmacion) {
        $sujetoKey = $afirmacion['sujeto_tipo'] !== null
            ? (string) $afirmacion['sujeto_tipo'] . ':' . (string) (
                $afirmacion['sujeto_organizacion_id']
                ?? $afirmacion['sujeto_cargo_id']
                ?? $afirmacion['sujeto_persona_id']
            )
            : 'legado:' . (string) $afirmacion['sujeto'];
        $grupoKey = $sujetoKey . '|' . (string) $afirmacion['atributo'];
        $porSujetoAtributo[$grupoKey][] = $afirmacion;

        if ((string) $afirmacion['estado_evidencia'] === 'Pendiente o en conflicto') {
            $conflictos[] = [
                'tipo' => 'pendiente_o_en_conflicto',
                'codigo_afirmacion' => (string) $afirmacion['codigo_afirmacion'],
                'sujeto' => (string) $afirmacion['sujeto'],
                'atributo' => (string) $afirmacion['atributo'],
                'motivo' => 'Afirmación marcada como «Pendiente o en conflicto» que requiere verificación.',
                'tarea_correctiva' => 'Contrastar ' . $afirmacion['codigo_afirmacion'] . ' con una fuente oficial o fuente independiente válida.',
            ];
        }
    }

    foreach ($porSujetoAtributo as $grupo) {
        $oficiales = [];
        $usuario = [];

        foreach ($grupo as $item) {
            if (in_array($item['estado_evidencia'], ['Confirmado por el cliente', 'Corroborado por fuentes independientes'], true)) {
                $oficiales[] = $item;
            } elseif ($item['estado_evidencia'] === 'Validado por el usuario') {
                $usuario[] = $item;
            }
        }

        if ($oficiales !== [] && $usuario !== []) {
            foreach ($usuario as $itemUsuario) {
                $valorUsuario = auditor_normalizar_texto((string) $itemUsuario['valor']);
                foreach ($oficiales as $itemOficial) {
                    $valorOficial = auditor_normalizar_texto((string) $itemOficial['valor']);
                    if ($valorUsuario !== $valorOficial) {
                        $conflictos[] = [
                            'tipo' => 'contradiccion_usuario_oficial',
                            'codigo_afirmacion' => (string) $itemUsuario['codigo_afirmacion'] . ' vs ' . (string) $itemOficial['codigo_afirmacion'],
                            'sujeto' => (string) $itemOficial['sujeto'],
                            'atributo' => (string) $itemOficial['atributo'],
                            'motivo' => 'La validación del usuario (' . $itemUsuario['codigo_afirmacion'] . ') contradice la fuente oficial (' . $itemOficial['codigo_afirmacion'] . '); prevalece la fuente oficial en el reporte público (R-19).',
                            'tarea_correctiva' => 'Revisar ambas versiones sin sobrescribir la fuente oficial ni ocultar el testimonio del usuario.',
                        ];
                    }
                }
            }
        }
    }

    return $conflictos;
}

// AR-15 — evalúa el umbral de paso R00 -> R01 (R-17): canal oficial activo o cargo de prioridad Alta confirmado/corroborado vigente.
function auditor_evaluar_umbral_r01(array $celdasEvaluadas, array $afirmaciones, bool $simularCobertura = false): array
{
    $canalOficialActivo = false;
    $cargoAltaConfirmado = false;

    foreach ($afirmaciones as $afirmacion) {
        if (empty($afirmacion['fecha_consulta'])) {
            continue;
        }
        $esOrganizacion = $afirmacion['sujeto_tipo'] === 'organizacion'
            || ($afirmacion['sujeto_tipo'] === null && $afirmacion['sujeto_organizacion_id'] === null && $afirmacion['sujeto_cargo_id'] === null && $afirmacion['sujeto_persona_id'] === null);
        if ($esOrganizacion
            && (string) $afirmacion['atributo'] === 'canal'
            && in_array((string) $afirmacion['estado_evidencia'], ['Confirmado por el cliente', 'Corroborado por fuentes independientes'], true)
            && (string) $afirmacion['estado_vigencia'] === 'vigente con evidencia') {
            $canalOficialActivo = true;
            break;
        }
    }

    foreach ($celdasEvaluadas as $celda) {
        $prioridad = (string) ($celda['prioridad'] ?? '');
        $esPrioridadAlta = stripos($prioridad, 'Alta') === 0;
        if ($esPrioridadAlta && (string) $celda['estado'] === 'Con evidencia del cliente') {
            $cargoAltaConfirmado = true;
            break;
        }
    }

    $habilitado = $canalOficialActivo || $cargoAltaConfirmado;
    if ($habilitado) {
        $motivo = $simularCobertura
            ? 'Umbral R00 -> R01 habilitado en simulación mediante evidencia virtual confirmada y vigente.'
            : 'Umbral R00 -> R01 habilitado: existe al menos un canal oficial activo o un cargo de prioridad Alta con confirmación vigente.';
    } else {
        $motivo = 'R00 sigue activo: falta al menos un canal oficial de proveedores activo o un cargo de prioridad Alta confirmado/corroborado con vigencia activa.';
    }

    return [
        'habilitado' => $habilitado,
        'canal_oficial_activo' => $canalOficialActivo,
        'cargo_alta_confirmado' => $cargoAltaConfirmado,
        'motivo' => $motivo,
    ];
}

// AR-16 — ejecuta la auditoría determinista completa (sin IA) sobre un expediente y devuelve el resultado unificado.
function auditor_evaluar_expediente(PDO $pdo, ?int $expedienteId = null, bool $simularCobertura = false): ?array
{
    $expediente = auditor_cargar_expediente($pdo, $expedienteId);
    if ($expediente === null) {
        return null;
    }

    $idExpediente = (int) $expediente['expediente_id'];
    $idOrganizacion = (int) $expediente['organizacion_id'];
    $celdas = auditor_cargar_celdas($pdo, $idExpediente);
    $cargos = auditor_cargar_cargos($pdo, $idOrganizacion);
    $afirmaciones = auditor_cargar_afirmaciones_vigentes($pdo, $idOrganizacion);

    $cargosPorId = auditor_asignar_afirmaciones_a_cargos($cargos, $afirmaciones);
    $cargosSinClasificar = auditor_detectar_cargos_sin_clasificar($cargosPorId);

    if ($simularCobertura) {
        $cargosPorId = auditor_simular_afirmaciones_celdas($celdas, $cargosPorId);
    }

    $celdasEvaluadas = [];
    $vacios = [];

    foreach ($celdas as $celda) {
        $familia = (string) $celda['familia'];
        $nivel = (string) $celda['nivel'];
        $cargosCelda = [];
        $afirmacionesCelda = [];

        foreach ($cargosPorId as $cargo) {
            if ($cargo['familia_funcional'] === $familia && $cargo['nivel'] === $nivel) {
                $cargosCelda[] = $cargo;
                foreach ($cargo['afirmaciones'] as $afirmacionCargo) {
                    $afirmacionesCelda[] = $afirmacionCargo;
                }
            }
        }

        $evaluacion = auditor_estado_celda($celda, $afirmacionesCelda);
        $estado = $evaluacion['estado'];
        $motivo = $evaluacion['motivo'];
        $tareaCorrectiva = auditor_tarea_correctiva($familia, $nivel, $estado);

        $celdaResultado = [
            'celda_id' => (int) $celda['celda_id'],
            'familia' => $familia,
            'nivel' => $nivel,
            'aplicabilidad' => (string) $celda['aplicabilidad'],
            'prioridad' => $celda['prioridad'],
            'estado' => $estado,
            'total_cargos' => count($cargosCelda),
            'total_afirmaciones' => count($afirmacionesCelda),
            'motivo' => $motivo,
            'tarea_correctiva' => $tareaCorrectiva,
            'cargos' => $cargosCelda,
        ];

        $celdasEvaluadas[] = $celdaResultado;

        if ($tareaCorrectiva !== null) {
            $vacios[] = [
                'familia' => $familia,
                'nivel' => $nivel,
                'aplicabilidad' => (string) $celda['aplicabilidad'],
                'prioridad' => $celda['prioridad'],
                'estado' => $estado,
                'total_cargos' => count($cargosCelda),
                'total_afirmaciones' => count($afirmacionesCelda),
                'motivo' => $motivo,
                'tarea_correctiva' => $tareaCorrectiva,
            ];
        }
    }

    $totalVacios = count($vacios);
    $conflictos = auditor_detectar_conflictos($afirmaciones);
    $umbralR01 = auditor_evaluar_umbral_r01($celdasEvaluadas, $afirmaciones, $simularCobertura);

    $resultado = [
        'expediente_id' => $idExpediente,
        'organizacion' => [
            'organizacion_id' => $idOrganizacion,
            'razon_social' => (string) $expediente['razon_social'],
            'nombre_comercial' => (string) $expediente['nombre_comercial'],
            'dominio_oficial' => $expediente['dominio_oficial'],
        ],
        'simulacion' => $simularCobertura,
        'celdas' => $celdasEvaluadas,
        'vacios' => $vacios,
        'total_vacios' => $totalVacios,
        'conflictos' => $conflictos,
        'cargos_sin_clasificar' => $cargosSinClasificar,
        'umbral_r01' => $umbralR01,
        'cobertura' => 'no exhaustiva',
        'aviso' => 'resultado no exhaustivo',
    ];

    if ($totalVacios === 0) {
        $resultado['frase_cierre'] = auditor_frase_cierre();
    }

    return $resultado;
}
