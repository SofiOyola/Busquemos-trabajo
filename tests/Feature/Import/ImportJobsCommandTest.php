<?php

namespace Tests\Feature\Import;

use App\Models\AgentRun;
use App\Models\Source;
use App\Models\Vacancy;
use App\Models\VacancyEvaluation;
use App\Models\VacancyLink;
use App\Services\Scoring\AlertDetector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ImportJobsCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_importa_filtra_y_puntua_las_tres_fuentes(): void
    {
        SourcesTest::fakeApis();

        $this->artisan('jobs:import')->assertSuccessful();

        $this->assertSame(3, Source::count());
        $this->assertSame(8, Vacancy::count());
        $this->assertSame(3, AgentRun::where('status', 'ok')->count());

        // Get on Board: pasa la backend jr; la presencial cae por F2 y la de 500 USD por F1.
        $backend = Vacancy::where('external_id', 'backend-developer-jr-ficticia-remote-0001')->firstOrFail();
        $this->assertTrue($backend->passed_filters);
        $this->assertSame(3_600_000.0, $backend->salary_cop_month);
        $eval = $backend->evaluation;
        $this->assertSame('code', $eval->provider);
        $this->assertSame([28.0, 6.0, 5.0], [$eval->points_a, $eval->points_e, $eval->points_f]);
        $this->assertSame(39.0, $eval->total);
        $this->assertFalse($eval->complete);         // falta la IA (B, C, D)
        $this->assertNull($eval->decision);

        $this->assertStringContainsString('F2', Vacancy::where('external_id', 'qa-analyst-ficticia-santiago-0002')->value('discard_reason'));
        $this->assertStringContainsString('F1', Vacancy::where('external_id', 'soporte-ti-ficticia-remote-local-0003')->value('discard_reason'));

        // Remotive: el cargo senior cae por el filtro de relevancia y la QA sin salario pide preguntar.
        $this->assertStringContainsString('P1', Vacancy::where('external_id', '9000002')->value('discard_reason'));
        $qa = Vacancy::where('external_id', '9000003')->firstOrFail();
        $this->assertTrue($qa->passed_filters);
        $this->assertContains(AlertDetector::ASK_SALARY, $qa->alerts);
        $this->assertTrue($qa->evaluation->salary_assumed);

        // Himalayas: remoto solo en EE. UU. queda con alerta, no se descarta.
        $us = Vacancy::where('company', 'Ejemplo Labs')->firstOrFail();
        $this->assertTrue($us->passed_filters);
        $this->assertContains(AlertDetector::COUNTRY_RESTRICTED, $us->alerts);
        $this->assertSame('himalayas.app/companies/ejemplo-labs/jobs/junior-software-developer', $us->normalized_url);

        // Cada vacante tiene fuente y link original.
        $this->assertSame(0, Vacancy::whereNull('url')->count());
        $this->assertSame(8, VacancyLink::count());
    }

    public function test_reimportar_actualiza_y_marca_las_que_ya_no_estan(): void
    {
        config(['busquemos.sources.getonbrd.queries' => ['junior']]); // 1 consulta por ejecución
        $first = SourcesTest::fixture('getonbrd');
        $second = $first;
        array_pop($second['data']); // la tercera ya no está publicada
        Http::fake(['www.getonbrd.com/*' => Http::sequence()->push($first)->push($second)]);

        $this->artisan('jobs:import', ['--source' => ['getonbrd']])->assertSuccessful();

        $this->artisan('jobs:import', ['--source' => ['getonbrd']])->assertSuccessful();

        $this->assertSame(3, Vacancy::count());
        $this->assertNotNull(Vacancy::where('external_id', 'soporte-ti-ficticia-remote-local-0003')->value('removed_at'));
        $this->assertSame(2, Vacancy::whereNull('removed_at')->count());
        $this->assertSame(1, AgentRun::latest('id')->value('removed'));
        $this->assertSame(3, VacancyEvaluation::count()); // no se duplican evaluaciones
    }

    public function test_dry_run_no_guarda_nada(): void
    {
        SourcesTest::fakeApis();
        $this->artisan('jobs:import', ['--dry-run' => true])->assertSuccessful();

        $this->assertSame(0, Vacancy::count());
        $this->assertSame(0, AgentRun::count());
    }

    public function test_un_error_de_la_fuente_queda_registrado(): void
    {
        Http::fake(['remotive.com/*' => Http::response('Too Many Requests', 429)]);

        $this->artisan('jobs:import', ['--source' => ['remotive']])->assertFailed();

        $run = AgentRun::firstOrFail();
        $this->assertSame('failed', $run->status);
        $this->assertStringContainsString('429', $run->error);
        $this->assertStringContainsString('429', Source::where('key', 'remotive')->value('last_error'));
    }
}
