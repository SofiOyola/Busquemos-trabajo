<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** La app es privada: no hay registro público. */
class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_hay_registro_publico(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', ['name' => 'X', 'email' => 'x@example.test', 'password' => 'password', 'password_confirmation' => 'password'])->assertNotFound();
        $this->assertSame(0, User::count());
    }

    public function test_la_cuenta_se_crea_por_consola(): void
    {
        $this->artisan('app:crear-usuaria', ['email' => 'demo@example.test', '--name' => 'Demo'])
            ->expectsQuestion('Contraseña (mínimo 12 caracteres)', 'una-clave-larga-123')
            ->assertSuccessful();

        $this->assertSame('Demo', User::where('email', 'demo@example.test')->value('name'));
    }
}
