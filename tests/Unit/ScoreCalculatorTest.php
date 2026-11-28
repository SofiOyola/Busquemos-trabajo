<?php

namespace Tests\Unit;

use App\Services\Scoring\CurrencyConverter;
use App\Services\Scoring\Filters;
use App\Services\Scoring\ScoreCalculator;
use App\Services\Scoring\ScoreInput;
use Tests\TestCase;

/**
 * El ejemplo resuelto de metodologia_puntuacion_ofertas.md es la prueba de aceptación:
 * A = 81,25 · B = 56,25 · C descartada por F2. Tasa de ejemplo: 1 USD = 4.000 COP.
 */
class ScoreCalculatorTest extends TestCase
{
    private ScoreCalculator $calc;

    private Filters $filters;

    private CurrencyConverter $fx;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calc = ScoreCalculator::fromConfig();
        $this->filters = Filters::fromConfig();
        $this->fx = new CurrencyConverter(['COP' => 1, 'USD' => 4000]);
    }

    public function test_oferta_a_backend_jr_remoto_da_81_25(): void
    {
        $salary = $this->fx->toCopMonthly(900, 'USD', 'month');
        $this->assertSame(3_600_000.0, $salary);
        $this->assertTrue($this->filters->apply($salary, 'remote')->passed());

        $r = $this->calc->score(new ScoreInput($salary, 'remote', 4, 4, 3, ['horario_flexible']));

        $this->assertSame(['A' => 28.0, 'B' => 20.0, 'C' => 15.0, 'D' => 11.25, 'E' => 2.0, 'F' => 5.0], $r['points']);
        $this->assertSame(81.25, $r['total']);
        $this->assertSame('apply_now', $r['decision']);
        $this->assertTrue($r['complete']);
    }

    public function test_oferta_b_full_stack_semi_senior_hibrida_bucaramanga_da_56_25(): void
    {
        $this->assertTrue($this->filters->apply(3_200_000, 'hybrid', 'Bucaramanga, Santander')->passed());

        $r = $this->calc->score(new ScoreInput(3_200_000, 'hybrid', 3, 1, 2, ['salud', 'vacaciones']));

        $this->assertSame(['A' => 21.0, 'B' => 15.0, 'C' => 3.75, 'D' => 7.5, 'E' => 6.0, 'F' => 3.0], $r['points']);
        $this->assertSame(56.25, $r['total']);
        $this->assertSame('maybe', $r['decision']);
    }

    public function test_oferta_c_presencial_en_bogota_se_descarta_por_f2(): void
    {
        $result = $this->filters->apply(5_000_000, 'onsite', 'Bogotá');

        $this->assertFalse($result->passed());
        $this->assertArrayHasKey('F2', $result->reasons);
        $this->assertArrayNotHasKey('F1', $result->reasons);
    }

    public function test_tabla_de_puntos_de_salario(): void
    {
        $this->assertSame(17.5, $this->calc->salaryPoints(3_000_000));
        $this->assertSame(21.88, $this->calc->salaryPoints(3_250_000));
        $this->assertSame(26.25, $this->calc->salaryPoints(3_500_000));
        $this->assertSame(30.63, $this->calc->salaryPoints(3_750_000));
        $this->assertSame(35.0, $this->calc->salaryPoints(4_000_000));
        $this->assertSame(35.0, $this->calc->salaryPoints(9_000_000)); // tope
    }

    public function test_sin_salario_se_puntua_con_el_minimo(): void
    {
        $r = $this->calc->score(new ScoreInput(null, 'remote'));

        $this->assertSame(17.5, $r['points']['A']);
        $this->assertTrue($r['salary_assumed']);
    }

    public function test_sin_notas_de_ia_queda_pendiente_y_sin_decision(): void
    {
        $r = $this->calc->score(new ScoreInput(4_000_000, 'remote', benefits: ['salud']));

        $this->assertFalse($r['complete']);
        $this->assertSame(['B', 'C', 'D'], $r['pending']);
        $this->assertNull($r['decision']);
        $this->assertSame(44.0, $r['total']);          // 35 + 4 + 5
        $this->assertSame(94.0, $r['max_possible']);   // + 20 + 15 + 15
    }

    public function test_beneficios_tienen_tope_de_10(): void
    {
        $this->assertSame(10.0, $this->calc->benefitPoints(['salud', 'vacaciones', 'horario_flexible', 'auxilio_internet', 'salud']));
    }

    public function test_umbrales_de_decision(): void
    {
        $this->assertSame('apply_now', $this->calc->decide(80)['key']);
        $this->assertSame('apply', $this->calc->decide(79.99)['key']);
        $this->assertSame('apply', $this->calc->decide(65)['key']);
        $this->assertSame('maybe', $this->calc->decide(50)['key']);
        $this->assertSame('skip', $this->calc->decide(49.9)['key']);
    }

    public function test_desempate_por_nota_de_crecimiento(): void
    {
        $a = ['total' => 72.0, 'grade_growth' => 2];
        $b = ['total' => 69.0, 'grade_growth' => 4];
        $c = ['total' => 60.0, 'grade_growth' => 4];

        $this->assertGreaterThan(0, $this->calc->compare($a, $b)); // b va primero (diferencia < 5)
        $this->assertLessThan(0, $this->calc->compare($a, $c));    // a va primero (diferencia ≥ 5)
    }

    public function test_nota_fuera_de_rango_falla(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->calc->gradePoints(5, 20);
    }
}
