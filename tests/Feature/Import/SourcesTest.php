<?php

namespace Tests\Feature\Import;

use App\Services\Sources\Exceptions\RateLimited;
use App\Services\Sources\GetOnBoardSource;
use App\Services\Sources\HimalayasSource;
use App\Services\Sources\RemotiveSource;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SourcesTest extends TestCase
{
    public static function fixture(string $name): array
    {
        return json_decode(file_get_contents(base_path("tests/Fixtures/sources/{$name}.json")), true);
    }

    public static function fakeApis(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'www.getonbrd.com/api/v0/search/jobs*' => Http::response(self::fixture('getonbrd')),
            'remotive.com/api/remote-jobs*' => Http::response(self::fixture('remotive')),
            'himalayas.app/jobs/api/search*' => Http::response(self::fixture('himalayas')),
        ]);
    }

    public function test_get_on_board_normaliza_salario_modalidad_y_beneficios(): void
    {
        self::fakeApis();
        $jobs = iterator_to_array(app(GetOnBoardSource::class)->fetch(), false);

        $this->assertCount(3, $jobs); // las mismas vacantes en varias búsquedas no se repiten
        [$backend, $onsite, $local] = $jobs;

        $this->assertSame('Backend Developer Jr (PHP/Laravel)', $backend->title);
        $this->assertSame('Empresa Ficticia S.A.S.', $backend->company);
        $this->assertSame('remote', $backend->workMode);
        $this->assertSame([900.0, 1200.0, 'USD', 'month'], [$backend->salaryMin, $backend->salaryMax, $backend->currency, $backend->salaryPeriod]);
        $this->assertSame('junior', $backend->seniority);
        $this->assertSame('full_time', $backend->jobType);
        $this->assertEqualsCanonicalizing(['horario_flexible', 'salud'], $backend->benefits);
        $this->assertStringStartsWith('https://www.getonbrd.com/jobs/', $backend->url);
        $this->assertStringNotContainsString('<li>', $backend->description);

        $this->assertSame('onsite', $onsite->workMode);
        $this->assertSame('remote', $local->workMode);
        $this->assertSame(['Colombia'], $local->countryRestriction);
    }

    public function test_remotive_lee_el_salario_en_texto(): void
    {
        self::fakeApis();
        $jobs = iterator_to_array(app(RemotiveSource::class)->fetch(), false);

        $this->assertCount(3, $jobs);
        $this->assertSame([3500.0, 5000.0, 'USD', 'month'], [$jobs[0]->salaryMin, $jobs[0]->salaryMax, $jobs[0]->currency, $jobs[0]->salaryPeriod]);
        $this->assertSame('year', $jobs[1]->salaryPeriod);
        $this->assertTrue($jobs[1]->salaryPeriodInferred);
        $this->assertNull($jobs[2]->salaryMin); // sin salario: no se inventa

        Http::assertSentCount(1); // Remotive: máximo 4 al día, hacemos 1
    }

    public function test_himalayas_mapea_periodo_y_restriccion_de_pais(): void
    {
        self::fakeApis();
        $jobs = iterator_to_array(app(HimalayasSource::class)->fetch(), false);

        $this->assertCount(2, $jobs);
        $this->assertSame('year', $jobs[0]->salaryPeriod);
        $this->assertSame(['United States'], $jobs[0]->countryRestriction);
        $this->assertSame('hour', $jobs[1]->salaryPeriod);
        $this->assertSame('contract', $jobs[1]->jobType);
        $this->assertSame('https://himalayas.app/companies/otra-ficticia/jobs/junior-full-stack-web-developer?utm_source=api', $jobs[1]->url);
    }

    public function test_si_la_api_responde_429_no_insiste(): void
    {
        Http::fake(['remotive.com/*' => Http::response('Too Many Requests', 429)]);

        $this->expectException(RateLimited::class);
        iterator_to_array(app(RemotiveSource::class)->fetch());
    }
}
