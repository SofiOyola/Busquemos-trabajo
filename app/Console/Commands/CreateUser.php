<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class CreateUser extends Command
{
    protected $signature = 'app:crear-usuaria {email} {--name=Sofía}';

    protected $description = 'Crea (o actualiza la contraseña de) la cuenta que puede entrar a la app';

    public function handle(): int
    {
        $password = (string) $this->secret('Contraseña (mínimo 12 caracteres)');

        $v = Validator::make(['email' => $this->argument('email'), 'password' => $password], [
            'email' => ['required', 'email'],
            'password' => ['required', 'min:12'],
        ]);
        if ($v->fails()) {
            $this->error($v->errors()->first());

            return self::FAILURE;
        }

        User::updateOrCreate(
            ['email' => $this->argument('email')],
            ['name' => $this->option('name'), 'password' => Hash::make($password), 'email_verified_at' => now()],
        );
        $this->info('Listo. Ya puedes iniciar sesión.');

        return self::SUCCESS;
    }
}
