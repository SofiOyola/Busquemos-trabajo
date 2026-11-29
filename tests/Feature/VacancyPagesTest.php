<?php

namespace Tests\Feature;

use App\Jobs\EvaluateVacancyWithAi;
use App\Jobs\RunDailySearch;
use App\Models\User;
use App\Models\Vacancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Import\SourcesTest;
use Tests\TestCase;

class VacancyPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        SourcesTest::fakeApis();
        $this->artisan('jobs:import', ['--show' => 0])->assertSuccessful();
        $this->actingAs(User::factory()->create());
    }

    private function backend(): Vacancy
    {
        return Vacancy::where('external_id', 'backend-developer-jr-ficticia-remote-0001')->firstOrFail();
    }

    public function test_pide_iniciar_sesion(): void
    {
        auth()->logout();
        $this->get('/vacantes')->assertRedirect('/login');
    }

    public function test_lista_activas_ordenadas_por_puntaje(): void
    {
        $this->get('/vacantes')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('vacancies/index', false)
            ->where('filters.tab', 'activas')
            ->where('counts.activas', 5)
            ->where('counts.descartadas', 3)
            ->has('vacancies.data', 5)
            ->where('vacancies.data', fn ($data) => collect($data)->pluck('score')->all() === collect($data)->pluck('score')->sortDesc()->values()->all())
        );
    }

    public function test_pestana_descartadas_muestra_el_motivo(): void
    {
        $this->get('/vacantes?tab=descartadas')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('vacancies.data', 3)
            ->where('vacancies.data.0.discard_reason', fn ($r) => filled($r))
        );
    }

    public function test_filtros_de_fuente_busqueda_y_modalidad(): void
    {
        $this->get('/vacantes?fuente=getonbrd')->assertInertia(fn (Assert $page) => $page
            ->where('vacancies.data', fn ($data) => collect($data)->isNotEmpty()
                && collect($data)->every(fn ($v) => collect($v['links'])->contains('source', 'Get on Board')))
        );

        $this->get('/vacantes?q=Backend')->assertInertia(fn (Assert $page) => $page
            ->where('vacancies.data', fn ($data) => collect($data)->every(fn ($v) => str_contains(mb_strtolower($v['title'].$v['company']), 'backend')))
        );

        $this->get('/vacantes?modalidad=hybrid')->assertInertia(fn (Assert $page) => $page
            ->where('vacancies.data', fn ($data) => collect($data)->every(fn ($v) => $v['work_mode'] === 'hybrid'))
        );

        $this->get('/vacantes?decision=pending')->assertInertia(fn (Assert $page) => $page->has('vacancies.data', 5));

        $this->get('/vacantes?modalidad=onsite')->assertSessionHasErrors('modalidad');
    }

    public function test_detalle_con_desglose_a_f_y_enlaces(): void
    {
        $v = $this->backend();

        $this->get("/vacantes/{$v->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('vacancies/show', false)
            ->where('vacancy.id', $v->id)
            ->where('vacancy.url', $v->url)
            ->has('vacancy.links', 1)
            ->has('evaluation.criteria', 6)
            ->where('evaluation.criteria.0.key', 'A')
            ->where('evaluation.criteria.5.key', 'F')
            ->where('evaluation.complete', false)
        );
    }

    public function test_corregir_notas_recalcula_el_puntaje(): void
    {
        $v = $this->backend();

        $this->put("/vacantes/{$v->id}/notas", ['role' => 4, 'level' => 4, 'growth' => 3, 'note' => 'Revisada a mano'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $e = $v->fresh()->evaluation;
        $this->assertSame('manual', $e->provider);
        $this->assertSame(85.25, $e->total);
        $this->assertTrue($e->complete);

        $this->put("/vacantes/{$v->id}/notas", ['role' => 7, 'level' => 4, 'growth' => 3])->assertSessionHasErrors('role');
    }

    public function test_pegar_descripcion_la_vuelve_a_evaluar(): void
    {
        Queue::fake();
        $v = $this->backend();
        $text = str_repeat('Buscamos desarrolladora backend junior con Laravel, SQL y ganas de aprender. ', 3);

        $this->put("/vacantes/{$v->id}/descripcion", ['description' => '<p>'.$text.'</p>'])->assertRedirect()->assertSessionHas('success');

        $this->assertSame(trim($text), $v->fresh()->description);
        $this->assertFalse($v->fresh()->partial);
        Queue::assertPushed(EvaluateVacancyWithAi::class);

        $this->put("/vacantes/{$v->id}/descripcion", ['description' => 'muy corta'])->assertSessionHasErrors('description');
    }

    public function test_buscar_ahora_encola_la_busqueda_y_tiene_limite(): void
    {
        Queue::fake();

        $this->post('/buscar-ahora')->assertRedirect()->assertSessionHas('success');
        Queue::assertPushed(RunDailySearch::class);

        $this->post('/buscar-ahora');
        $this->post('/buscar-ahora');
        $this->post('/buscar-ahora')->assertStatus(429);
    }

    public function test_remotive_no_se_consulta_dos_veces_en_seis_horas(): void
    {
        $this->artisan('jobs:import', ['--source' => ['remotive'], '--show' => 0])
            ->expectsOutputToContain('límite de la API')
            ->assertSuccessful();

        $this->artisan('jobs:import', ['--source' => ['remotive'], '--show' => 0, '--force' => true])
            ->doesntExpectOutputToContain('límite de la API')
            ->assertSuccessful();
    }
}
