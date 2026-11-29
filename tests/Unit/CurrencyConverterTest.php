<?php

namespace Tests\Unit;

use App\Services\Scoring\CurrencyConverter;
use PHPUnit\Framework\TestCase;

class CurrencyConverterTest extends TestCase
{
    private CurrencyConverter $fx;

    protected function setUp(): void
    {
        $this->fx = new CurrencyConverter(['COP' => 1, 'USD' => 4000], ['full_time' => 160, 'part_time' => 80]);
    }

    public function test_mensual_en_usd(): void
    {
        $this->assertSame(3_600_000.0, $this->fx->toCopMonthly(900, 'USD', 'month'));
    }

    public function test_anual_se_divide_entre_12(): void
    {
        $this->assertSame(20_000_000.0, $this->fx->toCopMonthly(60_000, 'USD', 'year'));
        $this->assertSame(3_500_000.0, $this->fx->toCopMonthly(42_000_000, 'COP', 'year'));
    }

    public function test_por_hora_usa_la_jornada(): void
    {
        $this->assertSame(3_840_000.0, $this->fx->toCopMonthly(6, 'USD', 'hour', 'full_time'));
        $this->assertSame(1_920_000.0, $this->fx->toCopMonthly(6, 'USD', 'hour', 'part_time'));
    }

    public function test_sin_periodo_o_moneda_desconocida_no_se_adivina(): void
    {
        $this->assertNull($this->fx->toCopMonthly(900, 'USD', null));
        $this->assertNull($this->fx->toCopMonthly(900, null, 'month'));
        $this->assertNull($this->fx->toCopMonthly(900, 'EUR', 'month')); // sin tasa configurada
        $this->assertNull($this->fx->toCopMonthly(null, 'USD', 'month'));
    }

    public function test_un_rango_usa_el_minimo(): void
    {
        $this->assertSame(3_600_000.0, $this->fx->rangeToCopMonthly(900, 1200, 'USD', 'month'));
        $this->assertSame(4_800_000.0, $this->fx->rangeToCopMonthly(null, 1200, 'USD', 'month'));
    }
}
