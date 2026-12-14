<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Crea una cuenta de administrador pidiendo los datos por la terminal, para que
 * ninguna contraseña quede escrita en el código ni en el historial de comandos.
 */
class CreateAdminCommand extends Command
{
    protected $signature = 'users:create-admin';

    protected $description = 'Crea una cuenta de administrador (pide nombre, correo y contraseña)';

    public function handle(): int
    {
        $name = text(
            label: 'Nombre',
            validate: ['name' => 'required|string|max:255'],
        );

        $email = text(
            label: 'Correo electrónico',
            validate: ['email' => 'required|email|max:255|unique:users,email'],
        );

        $password = $this->askPassword();

        $admin = User::create([
            'name' => trim($name),
            'email' => Str::lower(trim($email)),
            'password' => $password,
            'role' => Role::Admin,
            'is_active' => true,
        ]);

        $this->components->info("Administrador creado: {$admin->email}. Ya puede iniciar sesión.");

        return self::SUCCESS;
    }

    /**
     * Pide la contraseña dos veces; si no coinciden, vuelve a pedir ambas.
     */
    private function askPassword(): string
    {
        while (true) {
            $password = password(
                label: 'Contraseña',
                hint: 'Al menos 10 caracteres, con letras y números.',
                validate: ['password' => ['required', Password::defaults()]],
            );

            $confirmation = password(label: 'Repite la contraseña');

            if ($password === $confirmation) {
                return $password;
            }

            $this->components->error('Las contraseñas no coinciden. Escríbelas de nuevo.');
        }
    }
}
