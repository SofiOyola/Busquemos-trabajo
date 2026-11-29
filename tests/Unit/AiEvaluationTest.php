<?php

namespace Tests\Unit;

use App\Services\Ai\AiEvaluation;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeAiProvider;

class AiEvaluationTest extends TestCase
{
    public function test_normaliza_la_respuesta(): void
    {
        $e = AiEvaluation::fromArray(array_merge(FakeAiProvider::base(), [
            'currency' => 'usd', 'salary_min' => 900, 'salary_period' => 'month',
            'benefits' => ['salud', 'gimnasio'], 'work_mode' => 'teletrabajo',
        ]));

        $this->assertSame('USD', $e->currency);
        $this->assertSame(900.0, $e->salaryMin);
        $this->assertSame(['salud'], $e->benefits);   // solo beneficios conocidos
        $this->assertNull($e->workMode);              // valor fuera del enum = no informado
    }

    public function test_rechaza_notas_fuera_de_rango_o_sin_evidencia(): void
    {
        $this->expectException(InvalidArgumentException::class);
        AiEvaluation::fromArray(array_merge(FakeAiProvider::base(), ['grade_role' => 5]));
    }

    public function test_rechaza_evidencia_vacia(): void
    {
        $this->expectException(InvalidArgumentException::class);
        AiEvaluation::fromArray(array_merge(FakeAiProvider::base(), ['evidence_level' => ' ']));
    }

    public function test_el_esquema_exige_todos_los_campos(): void
    {
        $s = AiEvaluation::jsonSchema();
        $this->assertFalse($s['additionalProperties']);
        $this->assertSame(array_keys($s['properties']), $s['required']);
        $this->assertSame([0, 1, 2, 3, 4], $s['properties']['grade_growth']['enum']);
    }
}
