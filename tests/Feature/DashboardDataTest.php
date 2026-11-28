<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_dashboard_muestra_tarjetas_y_top_5_ordenado_por_puntaje(): void
    {
        $this->seed(DemoSeeder::class);

        $this->actingAs(User::factory()->create())
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard', false)
                ->has('cards', 6)
                ->has('top', 5)
                ->where('totals.active', 5)
                ->where('totals.discarded', 3)
                ->where('agent.status', 'ok')
                ->where('top.0.title', 'Junior Full-Stack Developer')
                ->where('top.0.source', 'Remotive')
            );
    }

    public function test_el_dashboard_requiere_iniciar_sesion(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }
}
