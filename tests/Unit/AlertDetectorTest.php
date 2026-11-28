<?php

namespace Tests\Unit;

use App\Data\VacancyData;
use App\Services\Scoring\AlertDetector;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class AlertDetectorTest extends TestCase
{
    private function vacancy(array $overrides = []): VacancyData
    {
        return new VacancyData(...array_merge([
            'source' => 'test', 'sourceMethod' => 'api', 'externalId' => '1', 'title' => 'Junior Dev',
            'company' => 'Ficticia', 'url' => 'https://example.test/1', 'workMode' => 'remote',
            'salaryMin' => 1000.0, 'currency' => 'USD', 'salaryPeriod' => 'month',
            'publishedAt' => CarbonImmutable::parse('2026-11-25'),
            'description' => str_repeat('Descripción larga de la vacante. ', 20),
        ], $overrides));
    }

    private function detect(array $overrides = [], ?float $cop = 4_000_000): array
    {
        return AlertDetector::fromConfig()->detect($this->vacancy($overrides), $cop, false, CarbonImmutable::parse('2026-11-28'));
    }

    public function test_vacante_completa_no_tiene_alertas(): void
    {
        $this->assertSame([], $this->detect());
    }

    public function test_sin_salario_pide_preguntarlo(): void
    {
        $this->assertContains(AlertDetector::ASK_SALARY, $this->detect(['salaryMin' => null, 'currency' => null, 'salaryPeriod' => null], null));
    }

    public function test_remoto_limitado_a_otro_pais(): void
    {
        $this->assertContains(AlertDetector::COUNTRY_RESTRICTED, $this->detect(['countryRestriction' => ['USA', 'Canada']]));
        $this->assertNotContains(AlertDetector::COUNTRY_RESTRICTED, $this->detect(['countryRestriction' => ['Colombia']]));
        $this->assertNotContains(AlertDetector::COUNTRY_RESTRICTED, $this->detect(['countryRestriction' => ['LATAM', 'Europe']]));
        $this->assertNotContains(AlertDetector::COUNTRY_RESTRICTED, $this->detect(['countryRestriction' => ['Worldwide']]));
    }

    public function test_pide_mucha_experiencia(): void
    {
        $d = AlertDetector::fromConfig();
        $this->assertSame(3, $d->yearsRequested('Junior role, 3+ years of experience'));
        $this->assertSame(2, $d->yearsRequested('<li>2 años o más de experiencia</li>'));
        $this->assertSame(1, $d->yearsRequested('1-2 years'));
        $this->assertContains(AlertDetector::MUCH_EXPERIENCE, $this->detect(['description' => str_repeat('x ', 200).' Requires 4 years of PHP.']));
    }

    public function test_publicacion_antigua_y_descripcion_corta(): void
    {
        $alerts = $this->detect(['publishedAt' => CarbonImmutable::parse('2026-10-01'), 'description' => 'Corta']);
        $this->assertContains(AlertDetector::OLD_POST, $alerts);
        $this->assertContains(AlertDetector::PARTIAL, $alerts);
    }
}
