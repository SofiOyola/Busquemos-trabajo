<?php

namespace Tests\Feature\Ai;

use App\Jobs\EvaluateVacancyWithAi;
use App\Models\Vacancy;
use App\Services\Ai\AiProvider;
use App\Services\Scoring\AlertDetector;
use App\Services\Scoring\VacancyScorer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Import\SourcesTest;
use Tests\Support\FakeAiProvider;
use Tests\TestCase;

class AiEvaluationFlowTest extends TestCase
{
    use RefreshDatabase;

    private FakeAiProvider $ai;

    protected function setUp(): void
    {
        parent::setUp();
        SourcesTest::fakeApis();
        $this->artisan('jobs:import', ['--show' => 0])->assertSuccessful();
        $this->useAi(FakeAiProvider::grades(4, 4, 3));
    }

    private function useAi(FakeAiProvider $ai): void
    {
        $this->ai = $ai;
        $this->app->instance(AiProvider::class, $ai);
    }

    private function backend(): Vacancy
    {
        return Vacancy::where('external_id', 'backend-developer-jr-ficticia-remote-0001')->firstOrFail();
    }

    public function test_la_ia_completa_b_c_d_y_el_codigo_suma(): void
    {
        $this->artisan('jobs:evaluate', ['--sync' => true, '--vacancy' => [$this->backend()->id]])->assertSuccessful();

        $e = $this->backend()->evaluation;
        $this->assertSame('fake', $e->provider);
        // A 28 (3,6 M) + B 20 + C 15 + D 11,25 + E 6 (horario flexible + salud) + F 5
        $this->assertSame([28.0, 20.0, 15.0, 11.25, 6.0, 5.0], [$e->points_a, $e->points_b, $e->points_c, $e->points_d, $e->points_e, $e->points_f]);
        $this->assertSame(85.25, $e->total);
        $this->assertTrue($e->complete);
        $this->assertSame('apply_now', $e->decision);
        $this->assertSame('mentoría', $e->evidence_growth);
        $this->assertSame(1, $this->backend()->evaluations()->where('is_current', true)->count());
    }

    public function test_solo_evalua_las_que_pasaron_filtros_y_nunca_dos_veces_el_mismo_texto(): void
    {
        $this->artisan('jobs:evaluate', ['--sync' => true])->assertSuccessful();
        $this->assertSame(5, $this->ai->calls); // 8 importadas − 3 descartadas

        $this->artisan('jobs:evaluate', ['--sync' => true])->assertSuccessful();
        $this->assertSame(5, $this->ai->calls); // ya no hay pendientes

        $this->artisan('jobs:evaluate', ['--sync' => true, '--vacancy' => [$this->backend()->id]])->assertSuccessful();
        $this->assertSame(5, $this->ai->calls); // mismo texto: no se repite

        foreach ($this->ai->texts as $text) {
            $this->assertStringNotContainsString('demo@example.test', $text); // nunca datos personales
        }
    }

    public function test_reimportar_conserva_las_notas_de_la_ia(): void
    {
        $this->artisan('jobs:evaluate', ['--sync' => true, '--vacancy' => [$this->backend()->id]]);
        $this->artisan('jobs:import', ['--source' => ['getonbrd'], '--show' => 0]);

        $this->assertSame('fake', $this->backend()->evaluation->provider);
        $this->assertSame(85.25, $this->backend()->evaluation->total);
    }

    public function test_la_ia_completa_el_salario_que_la_fuente_no_traia_y_puede_descartar_por_f1(): void
    {
        $qa = Vacancy::where('external_id', '9000003')->firstOrFail(); // Remotive, sin salario
        $this->useAi(FakeAiProvider::grades(2, 4, 2, [
            'salary_text' => 'USD 500 per month', 'salary_min' => 500, 'currency' => 'USD', 'salary_period' => 'month',
        ]));

        $this->artisan('jobs:evaluate', ['--sync' => true, '--vacancy' => [$qa->id]]);

        $qa->refresh();
        $this->assertSame(2_000_000.0, $qa->salary_cop_month);
        $this->assertFalse($qa->passed_filters);
        $this->assertStringContainsString('F1', $qa->discard_reason);
        $this->assertNotContains(AlertDetector::ASK_SALARY, $qa->alerts);
    }

    public function test_la_ia_no_reemplaza_un_salario_publicado(): void
    {
        $this->useAi(FakeAiProvider::grades(4, 4, 3, ['salary_min' => 100, 'currency' => 'USD', 'salary_period' => 'month']));
        $this->artisan('jobs:evaluate', ['--sync' => true, '--vacancy' => [$this->backend()->id]]);

        $this->assertSame(900.0, $this->backend()->salary_min);
    }

    public function test_si_pide_mas_de_2_anos_queda_la_alerta(): void
    {
        $this->useAi(FakeAiProvider::grades(4, 1, 3, ['years_experience_required' => 3]));
        $this->artisan('jobs:evaluate', ['--sync' => true, '--vacancy' => [$this->backend()->id]]);

        $this->assertContains(AlertDetector::MUCH_EXPERIENCE, $this->backend()->alerts);
    }

    public function test_corregir_una_nota_a_mano_recalcula_y_la_ia_no_la_pisa(): void
    {
        $this->artisan('jobs:evaluate', ['--sync' => true, '--vacancy' => [$this->backend()->id]]);

        app(VacancyScorer::class)->applyManual($this->backend(), ['role' => 4, 'level' => 4, 'growth' => 1], 'es soporte, no desarrollo');

        $e = $this->backend()->evaluation;
        $this->assertSame('manual', $e->provider);
        $this->assertSame(3.75, $e->points_d);
        $this->assertSame(77.75, $e->total);
        $this->assertSame('apply', $e->decision);
        $this->assertSame('PHP y Laravel', $e->evidence_role);               // nota igual: conserva la evidencia
        $this->assertStringContainsString('a mano', $e->evidence_growth);

        $this->artisan('jobs:evaluate', ['--sync' => true, '--vacancy' => [$this->backend()->id]]);
        $this->assertSame('manual', $this->backend()->evaluation->provider);
    }

    public function test_sin_sync_las_envia_a_la_cola(): void
    {
        Queue::fake();
        $this->artisan('jobs:evaluate')->assertSuccessful();
        Queue::assertPushed(EvaluateVacancyWithAi::class, 5);
    }
}
