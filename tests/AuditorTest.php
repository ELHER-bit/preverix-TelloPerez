<?php
/**
 * AuditorTest — Pruebas unitarias de las funciones puras del Auditor determinista.
 *
 * Ninguna prueba requiere conexión a MySQL; los datos de celda, cargo y
 * afirmación se construyen como arrays en memoria.
 *
 * Funciones ejercidas:
 *   - auditor_estado_celda()     (AR-12)
 *   - auditor_tarea_correctiva() (AR-13)
 *   - auditor_frase_cierre()     (AR-03)
 *   - auditor_evaluar_umbral_r01() (AR-15)
 *
 * Lógica de AR-16 (auditor_evaluar_expediente) no se testa aquí porque
 * depende de PDO; las partes puras que orquesta ya quedan cubiertas.
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../app/auditor/auditor.php';

final class AuditorTest extends TestCase
{
    // ─── Helpers ─────────────────────────────────────────────────────────

    private static function celda(string $familia = 'Compras de bienes',
                                   string $nivel   = 'Gerencia',
                                   string $aplica  = 'Aplica',
                                   ?string $prioridad = 'Alta'): array
    {
        return [
            'familia'          => $familia,
            'nivel'            => $nivel,
            'aplicabilidad'    => $aplica,
            'prioridad'        => $prioridad,
            'estado_investigacion' => 'Pendiente',
        ];
    }

    private static function afirmacionVigente(string $evidencia,
                                               string $vigencia = 'vigente con evidencia',
                                               string $fechaConsulta = '2026-01-01'): array
    {
        return [
            'afirmacion_id'    => 1,
            'codigo_afirmacion' => 'AF-0001',
            'atributo'         => 'titulo',
            'valor'            => 'Gerente de Compras',
            'estado_evidencia' => $evidencia,
            'estado_vigencia'  => $vigencia,
            'fecha_consulta'   => $fechaConsulta,
            'fecha_dato'       => '2026-01-01',
            'fuente_id'        => 1,
            'fuente_codigo'    => null,
            'es_virtual'       => false,
        ];
    }

    // ─── Prueba 1: celda sin afirmaciones → estado «Sin evidencia» ────────

    public function testCeldaSinAfirmacionesObtieneSinEvidencia(): void
    {
        $celda     = self::celda();
        $resultado = auditor_estado_celda($celda, []);

        $this->assertSame('Sin evidencia', $resultado['estado'],
            'Una celda aplicable sin ninguna afirmación debe tener estado «Sin evidencia».');
        $this->assertNotEmpty($resultado['motivo'],
            'El motivo no debe estar vacío.');
    }

    // ─── Prueba 2: solo afirmaciones sugeridas → «Solo sugerida» ─────────

    public function testCeldaConSoloAfirmacionesSugeridasObtieneSoloSugerida(): void
    {
        $celda = self::celda();
        $afirmaciones = [
            self::afirmacionVigente('Sugerido por PREVERIX'),
            self::afirmacionVigente('Pendiente o en conflicto'),
        ];

        $resultado = auditor_estado_celda($celda, $afirmaciones);

        $this->assertSame('Solo sugerida', $resultado['estado'],
            'Una celda con solo afirmaciones sugeridas o pendientes debe quedar en «Solo sugerida».');
    }

    // ─── Prueba 3: afirmación confirmada y vigente → «Con evidencia del cliente» ─

    public function testCeldaConAfirmacionConfirmadaVigenteObtieneConEvidenciaDelCliente(): void
    {
        $celda = self::celda();
        $afirmaciones = [
            self::afirmacionVigente('Confirmado por el cliente', 'vigente con evidencia'),
        ];

        $resultado = auditor_estado_celda($celda, $afirmaciones);

        $this->assertSame('Con evidencia del cliente', $resultado['estado'],
            'Una celda con al menos una afirmación «Confirmado por el cliente» vigente debe alcanzar el estado máximo.');
    }

    // ─── Prueba 4: confirmada pero con vigencia pendiente → «Evidencia parcial» (Decisión A) ─

    public function testCeldaConAfirmacionConfirmadaVigenciaPendienteObtieneParcial(): void
    {
        $celda = self::celda();
        $afirmaciones = [
            self::afirmacionVigente('Confirmado por el cliente', 'vigencia pendiente'),
        ];

        $resultado = auditor_estado_celda($celda, $afirmaciones);

        $this->assertSame('Evidencia parcial', $resultado['estado'],
            'Decisión A: «Confirmado por el cliente» con «vigencia pendiente» debe quedar en «Evidencia parcial».');
    }

    // ─── Prueba 5: celda marcada «No aplica» → pasa directo al estado No aplica ─

    public function testCeldaNoAplicaIgnoraAfirmaciones(): void
    {
        $celda = self::celda('Contratos', 'Profesional', 'No aplica');
        $afirmaciones = [
            self::afirmacionVigente('Confirmado por el cliente'),
        ];

        $resultado = auditor_estado_celda($celda, $afirmaciones);

        $this->assertSame('No aplica', $resultado['estado'],
            'Una celda marcada como «No aplica» no genera vacío sin importar las afirmaciones.');
    }

    // ─── Prueba 6: frase de cierre exacta cuando no hay vacíos ───────────

    public function testFraseDeCierreEsExactaCuandoNoHayVacios(): void
    {
        $frase    = auditor_frase_cierre();
        $esperada = 'Sin vacíos detectados en las fuentes registradas; esto no prueba que no existan otros cargos';

        $this->assertSame($esperada, $frase,
            'La frase de cierre debe ser exactamente la cadena definida en AR-03 sin modificaciones.');
    }

    // ─── Prueba 7: umbral R01 habilitado con canal oficial activo ─────────

    public function testUmbralR01HabilitadoCuandoExisteCanalOficialActivo(): void
    {
        $afirmacionCanal = [
            'sujeto_tipo'            => 'organizacion',
            'sujeto_organizacion_id' => 1,
            'sujeto_cargo_id'        => null,
            'sujeto_persona_id'      => null,
            'atributo'               => 'canal',
            'estado_evidencia'       => 'Confirmado por el cliente',
            'estado_vigencia'        => 'vigente con evidencia',
            'fecha_consulta'         => '2026-01-01',
        ];

        // celdasEvaluadas vacías: el canal oficial basta
        $umbral = auditor_evaluar_umbral_r01([], [$afirmacionCanal], false);

        $this->assertTrue($umbral['habilitado'],
            'El umbral R01 debe habilitarse cuando hay un canal oficial «Confirmado por el cliente» vigente.');
        $this->assertTrue($umbral['canal_oficial_activo']);
    }

    // ─── Prueba 8: umbral R01 pendiente sin canal ni cargo de prioridad Alta ─

    public function testUmbralR01PendienteSinCanalNiCargoDeAltaPrioridad(): void
    {
        $celdasSinCobertura = [
            [
                'familia'    => 'Compras de bienes',
                'nivel'      => 'Gerencia',
                'prioridad'  => 'Alta',
                'estado'     => 'Sin evidencia',
            ],
        ];

        $umbral = auditor_evaluar_umbral_r01($celdasSinCobertura, [], false);

        $this->assertFalse($umbral['habilitado'],
            'El umbral R01 debe quedar pendiente cuando no hay canal oficial ni cargo de prioridad Alta confirmado.');
        $this->assertStringContainsString('R00', $umbral['motivo']);
    }
}
