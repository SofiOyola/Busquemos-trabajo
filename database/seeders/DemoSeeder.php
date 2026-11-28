<?php

namespace Database\Seeders;

use App\Services\Import\SourceRegistry;
use App\Services\Import\VacancyImporter;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Http;

/**
 * Datos de demostración (ficticios) para ver el dashboard sin llamar a las APIs:
 * php artisan db:seed --class=DemoSeeder
 */
class DemoSeeder extends Seeder
{
    public function run(SourceRegistry $registry, VacancyImporter $importer): void
    {
        $fixture = fn (string $name) => json_decode(file_get_contents(base_path("tests/Fixtures/sources/{$name}.json")), true);

        Http::fake([
            'www.getonbrd.com/*' => Http::response($fixture('getonbrd')),
            'remotive.com/*' => Http::response($fixture('remotive')),
            'himalayas.app/*' => Http::response($fixture('himalayas')),
        ]);

        foreach ($registry->keys() as $key) {
            $importer->import($registry->make($key));
        }
    }
}
