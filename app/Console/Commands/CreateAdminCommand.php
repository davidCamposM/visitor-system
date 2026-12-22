<?php

namespace App\Console\Commands;

use App\Actions\CreateAccount;
use App\Console\AccountSql;
use App\Domain\AccountData;
use App\Enums\Role;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Crea una cuenta de administrador pidiendo los datos por la terminal, para que
 * ninguna contraseña quede escrita en el código ni en el historial de comandos.
 *
 * Con --sql no crea la cuenta aquí: escribe el SQL para importarla en la base del
 * servidor de la Facultad, que no tiene consola (phpMyAdmin → Importar, paso 9.4).
 */
class CreateAdminCommand extends Command
{
    protected $signature = 'users:create-admin
        {--sql= : En vez de crear la cuenta aquí, escribe en este archivo el SQL para importarla en phpMyAdmin}';

    protected $description = 'Crea una cuenta de administrador (pide nombre, correo y contraseña)';

    public function handle(CreateAccount $createAccount): int
    {
        $sqlFile = $this->option('sql');

        if ($sqlFile !== null && File::exists($sqlFile)) {
            $this->components->error("Ya existe el archivo {$sqlFile}. Bórralo o elige otro nombre.");

            return self::FAILURE;
        }

        $name = text(
            label: 'Nombre',
            validate: ['name' => 'required|string|max:255'],
        );

        // El correo no puede repetirse en la base donde queda la cuenta. Con --sql esa base es la
        // del servidor: allí, si el correo ya existe, la importación se detiene sin cambiar nada.
        $email = text(
            label: 'Correo electrónico',
            validate: ['email' => $sqlFile === null
                ? 'required|email|max:255|unique:users,email'
                : 'required|email|max:255'],
        );

        $password = $this->askPassword();

        $data = new AccountData(trim($name), Str::lower(trim($email)), Role::Admin);

        if ($sqlFile !== null) {
            File::ensureDirectoryExists(dirname($sqlFile));
            File::put($sqlFile, AccountSql::insert($data, $password));

            $this->components->info("SQL de la cuenta escrito en {$sqlFile}. Impórtalo una sola vez en phpMyAdmin y después borra el archivo.");

            return self::SUCCESS;
        }

        $admin = $createAccount->handle($data, $password);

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
