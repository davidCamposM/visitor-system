<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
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

    public function handle(): int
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

        $name = trim($name);
        $email = Str::lower(trim($email));

        if ($sqlFile !== null) {
            File::ensureDirectoryExists(dirname($sqlFile));
            File::put($sqlFile, $this->insertSql($name, $email, $password));

            $this->components->info("SQL de la cuenta escrito en {$sqlFile}. Impórtalo una sola vez en phpMyAdmin y después borra el archivo.");

            return self::SUCCESS;
        }

        $admin = User::create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'role' => Role::Admin,
            'is_active' => true,
        ]);

        $this->components->info("Administrador creado: {$admin->email}. Ya puede iniciar sesión.");

        return self::SUCCESS;
    }

    /**
     * El INSERT de la cuenta, con la contraseña ya cifrada. El nombre y el correo van en
     * hexadecimal: así ningún carácter (un apóstrofo, una tilde) cambia el sentido del SQL, sea
     * cual sea la configuración del servidor. El comentario los muestra legibles.
     */
    private function insertSql(string $name, string $email, string $password): string
    {
        $text = fn (string $value) => "CONVERT(X'".bin2hex($value)."' USING utf8mb4)";
        $now = now()->format('Y-m-d H:i:s');
        $hash = Hash::make($password);

        return implode("\n", [
            "-- Cuenta de administrador del Sistema de Visitas: {$name} <{$email}>.",
            '-- Generada el '.now()->format('d-m-Y H:i').'. La contraseña va cifrada: no se puede leer.',
            '-- En phpMyAdmin: elegir la base del sistema -> Importar. Una sola vez; después, borrar',
            '-- este archivo. Si ya existe una cuenta con este correo, se detiene sin cambiar nada.',
            'INSERT INTO `users` (`name`, `email`, `role`, `is_active`, `password`, `created_at`, `updated_at`)',
            "VALUES ({$text($name)}, {$text($email)}, '".Role::Admin->value."', 1, '{$hash}', '{$now}', '{$now}');",
            '',
        ]);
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
