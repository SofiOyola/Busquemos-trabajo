<?php

namespace Tests\Feature;

use App\Models\Vacancy;
use App\Services\Support\UrlNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Import\SourcesTest;
use Tests\TestCase;

class DeduplicationTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_misma_vacante_en_dos_fuentes_se_muestra_una_vez_con_los_dos_links(): void
    {
        $gob = SourcesTest::fixture('getonbrd');
        $remotive = SourcesTest::fixture('remotive');
        // Remotive publica la misma vacante de Get on Board, con otro título casi igual.
        $remotive['jobs'][] = [
            'id' => 9000099, 'url' => 'https://remotive.com/remote-jobs/software-development/backend-dev-jr-9000099',
            'title' => 'Backend Developer Jr. (PHP / Laravel)', 'company_name' => 'Empresa Ficticia S.A.S.',
            'category' => 'Software Development', 'tags' => [], 'job_type' => 'full_time',
            'publication_date' => '2026-11-26T10:00:00', 'candidate_required_location' => 'LATAM',
            'salary' => '', 'description' => '<p>Igual que en Get on Board.</p>',
        ];
        Http::fake([
            'www.getonbrd.com/*' => Http::response($gob),
            'remotive.com/*' => Http::response($remotive),
            'himalayas.app/*' => Http::response(SourcesTest::fixture('himalayas')),
        ]);

        $this->artisan('jobs:import', ['--show' => 0])->assertSuccessful();

        $original = Vacancy::where('external_id', 'backend-developer-jr-ficticia-remote-0001')->firstOrFail();
        $copy = Vacancy::where('external_id', '9000099')->firstOrFail();

        $this->assertSame($original->id, $copy->duplicate_of_id);
        $this->assertNull($original->duplicate_of_id);
        $this->assertEqualsCanonicalizing(['getonbrd', 'remotive'], $original->links()->with('source')->get()->pluck('source.key')->all());
        $this->assertSame(0, Vacancy::active()->where('external_id', '9000099')->count());
        $this->assertSame(5, Vacancy::active()->count());
    }

    public function test_url_con_parametros_de_seguimiento_cuenta_como_la_misma(): void
    {
        $this->assertSame(
            UrlNormalizer::normalize('https://www.linkedin.com/jobs/view/123/?trk=eml&refId=abc&utm_source=x'),
            UrlNormalizer::normalize('https://linkedin.com/jobs/view/123'),
        );
    }

    public function test_empresas_distintas_no_se_agrupan(): void
    {
        SourcesTest::fakeApis();
        $this->artisan('jobs:import', ['--show' => 0]);
        // "Junior Full-Stack Developer" (Demo Corp) y "Junior Full-Stack Web Developer" (Otra Ficticia)
        $this->assertSame(0, Vacancy::whereNotNull('duplicate_of_id')->count());
    }
}
