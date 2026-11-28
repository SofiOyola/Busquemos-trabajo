<?php

namespace Database\Seeders;

use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        // Usuaria de prueba local (datos ficticios; nunca usar en producción).
        User::factory()->create([
            'name' => 'Sofía Demo',
            'email' => 'demo@example.test',
        ]);
    }
}
