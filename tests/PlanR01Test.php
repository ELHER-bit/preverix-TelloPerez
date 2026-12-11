<?php
/**
 * PlanR01Test — Pruebas unitarias del validador estructural del plan R01.
 *
 * Ninguna prueba requiere conexión a MySQL; se usa plan_validar_estructura()
 * que opera completamente en memoria.
 *
 * PV-1  Plan válido con 5 pasos → sin errores.
 * PV-2  Plan con un paso sin afirmaciones_citadas → rechazado.
 * PV-3  Plan que mezcla pertinencia y confianza → rechazado.
 * PV-4  Advertencia incorrecta → rechazado.
 * PV-5  Menos de 5 pasos → rechazado.
 * PV-6  Más de 8 pasos → rechazado.
 * PV-7  Código AF con formato inválido (AF-99999 ≠ AF-NNNN) → rechazado.
 * PV-8  Falta clave raíz «plan_r01» → rechazado con mensaje.
 * PV-9  Campo es_verificacion con string en lugar de bool → rechazado.
 * PV-10 Limpieza de cercas Markdown → JSON puro extraído correctamente.
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../app/plan/validar_plan.php';

final class PlanR01Test extends TestCase
{
    // ─── Helper: paso válido completo ─────────────────────────────────────

    private static function pasoValido(int $n = 1, string $af = 'AF-0001'): array
    {
        return [
            'paso'                => $n,
            'accion'              => "Acción de prueba número {$n}.",
            'cargo_o_canal'       => 'Jefe de Compras',
            'pertinencia'         => 'alta',
            'confianza'           => 'Confirmado por el cliente',
            'afirmaciones_citadas' => [$af],
            'es_verificacion'     => false,
            'simulado'            => false,
        ];
    }

    /** Genera un plan completo con $n pasos válidos. */
    private static function planValido(int $n = 5): array
    {
        $pasos = [];
        for ($i = 1; $i <= $n; $i++) {
            $pasos[] = self::pasoValido($i, sprintf('AF-%04d', $i));
        }

        return [
            'expediente_id'              => 1,
            'plan_r01'                   => $pasos,
            'vacios_que_limitan_el_plan' => [],
            'advertencia'                => PLAN_ADVERTENCIA_EXACTA,
        ];
    }

    // ─── PV-1: plan válido con 5 pasos debe pasar sin errores ─────────────

    public function testPV1PlanValidoCon5PasosNoProduceErrores(): void
    {
        $errores = plan_validar_estructura(self::planValido(5));

        $this->assertEmpty($errores,
            'PV-1: un plan con 5 pasos correctamente formados no debe producir ningún error.');
    }

    // ─── PV-2: paso sin afirmaciones_citadas → rechazado ─────────────────

    public function testPV2PasoConListaAfirmacionesVaciaEsRechazado(): void
    {
        $plan = self::planValido(5);
        $plan['plan_r01'][2]['afirmaciones_citadas'] = [];   // lista vacía

        $errores = plan_validar_estructura($plan);

        $this->assertNotEmpty($errores,
            'PV-2: un paso con «afirmaciones_citadas» vacía debe producir al menos un error.');
        $this->assertStringContainsString('afirmaciones_citadas',
            implode(' ', $errores));
    }

    // ─── PV-3: pertinencia y confianza mezclados → rechazado ─────────────

    public function testPV3CamposPertinenciaYConfianzaMezclados_SonRechazados(): void
    {
        $plan = self::planValido(5);
        // Se intercambian los valores: pertinencia recibe un estado de evidencia
        // y confianza recibe un valor de pertinencia.
        $plan['plan_r01'][0]['pertinencia'] = 'Confirmado por el cliente';
        $plan['plan_r01'][0]['confianza']   = 'alta';

        $errores = plan_validar_estructura($plan);

        $this->assertNotEmpty($errores,
            'PV-3: intercambiar los valores de pertinencia y confianza debe producir errores de mezcla.');

        $mensajesConcatenados = implode(' ', $errores);
        $this->assertStringContainsString('mezclados', $mensajesConcatenados,
            'PV-3: el mensaje debe indicar explícitamente que los campos están mezclados.');
    }

    // ─── PV-4: advertencia incorrecta → rechazado ─────────────────────────

    public function testPV4AdvertenciaModificadaEsRechazada(): void
    {
        $plan = self::planValido(5);
        $plan['advertencia'] = 'El plan podría garantizar una cotización.';  // texto alterado

        $errores = plan_validar_estructura($plan);

        $this->assertNotEmpty($errores,
            'PV-4: una advertencia distinta a la cadena exacta debe ser rechazada.');
        $this->assertStringContainsString('advertencia', implode(' ', $errores));
    }

    // ─── PV-5: menos de 5 pasos → rechazado ──────────────────────────────

    public function testPV5PlanConMenosDe5PasosEsRechazado(): void
    {
        $plan = self::planValido(4);   // solo 4 pasos

        $errores = plan_validar_estructura($plan);

        $this->assertNotEmpty($errores,
            'PV-5: un plan con menos de 5 pasos debe ser rechazado.');
        $this->assertStringContainsString('5', implode(' ', $errores));
    }

    // ─── PV-6: más de 8 pasos → rechazado ────────────────────────────────

    public function testPV6PlanConMasDe8PasosEsRechazado(): void
    {
        $plan = self::planValido(9);   // 9 pasos

        $errores = plan_validar_estructura($plan);

        $this->assertNotEmpty($errores,
            'PV-6: un plan con más de 8 pasos debe ser rechazado.');
        $this->assertStringContainsString('8', implode(' ', $errores));
    }

    // ─── PV-7: código AF con demasiados dígitos → rechazado ──────────────

    public function testPV7CodigoAfirmacionConFormatoInvalidoEsRechazado(): void
    {
        $plan = self::planValido(5);
        $plan['plan_r01'][0]['afirmaciones_citadas'] = ['AF-99999'];  // 5 dígitos, inválido

        $errores = plan_validar_estructura($plan);

        $this->assertNotEmpty($errores,
            'PV-7: un código AF con más de 4 dígitos no cumple el formato AF-NNNN y debe rechazarse.');
        $this->assertStringContainsString('AF-99999', implode(' ', $errores));
    }

    // ─── PV-8: falta clave raíz → error descriptivo ───────────────────────

    public function testPV8FaltaClaveRaizPlanR01ProduceErrorDescriptivo(): void
    {
        $plan = self::planValido(5);
        unset($plan['plan_r01']);

        $errores = plan_validar_estructura($plan);

        $this->assertNotEmpty($errores,
            'PV-8: la ausencia de la clave «plan_r01» debe producir un error.');
        $this->assertStringContainsString('plan_r01', implode(' ', $errores),
            'PV-8: el mensaje debe mencionar la clave ausente.');
    }

    // ─── PV-9: es_verificacion con string en lugar de bool → rechazado ───

    public function testPV9EsVerificacionConStringEsRechazado(): void
    {
        $plan = self::planValido(5);
        $plan['plan_r01'][1]['es_verificacion'] = 'true';   // string, no bool

        $errores = plan_validar_estructura($plan);

        $this->assertNotEmpty($errores,
            'PV-9: «es_verificacion» con valor string debe ser rechazado por no ser booleano.');
        $this->assertStringContainsString('es_verificacion', implode(' ', $errores));
    }

    // ─── PV-10: limpiar cercas Markdown antes de decodificar ─────────────

    public function testPV10LimpiaCercasMarkdownYDevuelveJsonPuro(): void
    {
        $jsonPuro = '{"expediente_id":1,"clave":"valor"}';
        $conCercas = "```json\n{$jsonPuro}\n```";

        $limpio = plan_limpiar_cercas($conCercas);

        $this->assertSame($jsonPuro, $limpio,
            'PV-10: plan_limpiar_cercas debe extraer exactamente el JSON entre las cercas Markdown.');
    }
}
