<?php

namespace Tests\Unit;

use App\Services\Scoring\Filters;
use Tests\TestCase;

class FiltersTest extends TestCase
{
    public function test_f1_descarta_salarios_bajo_el_minimo(): void
    {
        $r = Filters::fromConfig()->apply(2_999_999, 'remote');
        $this->assertArrayHasKey('F1', $r->reasons);
        $this->assertStringContainsString('2.999.999', $r->reasonText());
    }

    public function test_f1_no_descarta_si_no_hay_salario(): void
    {
        $this->assertTrue(Filters::fromConfig()->apply(null, 'remote')->passed());
    }

    public function test_f2_hibrido_solo_en_bucaramanga_sin_importar_tildes_o_mayusculas(): void
    {
        $f = Filters::fromConfig();
        $this->assertTrue($f->apply(3_500_000, 'hybrid', 'BUCARAMANGA, Colombia')->passed());
        $this->assertFalse($f->apply(3_500_000, 'hybrid', 'Medellín')->passed());
        $this->assertFalse($f->apply(3_500_000, 'hybrid', null)->passed());
    }

    public function test_los_dos_filtros_pueden_fallar_a_la_vez(): void
    {
        $r = Filters::fromConfig()->apply(1_000_000, 'onsite', 'Cali');
        $this->assertSame(['F1', 'F2'], array_keys($r->reasons));
    }
}
