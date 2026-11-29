<?php

namespace Tests\Unit;

use App\Services\Scoring\SalaryTextParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SalaryTextParserTest extends TestCase
{
    public static function samples(): array
    {
        // Formatos reales vistos en Remotive (27-nov-2026).
        return [
            'rango anual con K' => ['$57K - $67K', 57000, 67000, 'USD', 'year', true],
            'por hora' => ['$14/hour', 14, null, 'USD', 'hour', false],
            'rango por hora' => ['$14 - $20/hour', 14, 20, 'USD', 'hour', false],
            'mensual con decimales' => ['$3.5k–$5k/month', 3500, 5000, 'USD', 'month', false],
            'coma decimal' => ['$35,3k- $52k', 35300, 52000, 'USD', 'year', true],
            'separador de miles' => ['USD 57,000 per year', 57000, null, 'USD', 'year', false],
            'pesos mensuales' => ['COP 3.500.000 mensual', 3500000, null, 'COP', 'month', false],
            'sin periodo y monto bajo' => ['$900', 900, null, 'USD', null, false],
            'pesos con decimales (Computrabajo)' => ['$ 3.200.000,00 (Mensual)', 3200000, null, 'USD', 'month', false],
            'decimales en ingles' => ['USD 1,250.50 per month', 1250.5, null, 'USD', 'month', false],
        ];
    }

    #[DataProvider('samples')]
    public function test_lee_formatos_comunes(string $text, float $min, ?float $max, ?string $cur, ?string $period, bool $inferred): void
    {
        $r = (new SalaryTextParser)->parse($text);

        $this->assertEquals($min, $r['min']);
        $this->assertEquals($max, $r['max']);
        $this->assertSame($cur, $r['currency']);
        $this->assertSame($period, $r['period']);
        $this->assertSame($inferred, $r['period_inferred']);
    }

    public function test_texto_vacio_o_sin_numeros(): void
    {
        $p = new SalaryTextParser;
        $this->assertNull($p->parse(''));
        $this->assertNull($p->parse(null));
        $this->assertNull($p->parse('Competitive'));
    }
}
