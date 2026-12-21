<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class CreateAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'bosque-nativo-2026';

    /**
     * El comando pide los datos y crea un administrador activo, con la contraseña
     * guardada como hash y el correo en minúsculas.
     */
    public function test_command_creates_an_active_admin(): void
    {
        $this->artisan('users:create-admin')
            ->expectsQuestion('Nombre', 'Ana Pérez')
            ->expectsQuestion('Correo electrónico', 'Ana.Perez@Example.com')
            ->expectsQuestion('Contraseña', self::PASSWORD)
            ->expectsQuestion('Repite la contraseña', self::PASSWORD)
            ->expectsOutputToContain('Administrador creado: ana.perez@example.com')
            ->assertSuccessful();

        $admin = User::firstWhere('email', 'ana.perez@example.com');

        $this->assertSame('Ana Pérez', $admin->name);
        $this->assertSame(Role::Admin, $admin->role);
        $this->assertTrue($admin->is_active);
        $this->assertNotSame(self::PASSWORD, $admin->password);
        $this->assertTrue(Hash::check(self::PASSWORD, $admin->password));
    }

    /**
     * El administrador recién creado puede iniciar sesión.
     */
    public function test_created_admin_can_log_in(): void
    {
        $this->artisan('users:create-admin')
            ->expectsQuestion('Nombre', 'Ana Pérez')
            ->expectsQuestion('Correo electrónico', 'ana.perez@example.com')
            ->expectsQuestion('Contraseña', self::PASSWORD)
            ->expectsQuestion('Repite la contraseña', self::PASSWORD)
            ->assertSuccessful();

        $this->post('/login', ['email' => 'ana.perez@example.com', 'password' => self::PASSWORD])
            ->assertRedirect('/');

        $this->assertAuthenticated();
    }

    public function test_email_must_not_be_in_use(): void
    {
        User::factory()->create(['email' => 'ana.perez@example.com']);

        $this->artisan('users:create-admin')
            ->expectsQuestion('Nombre', 'Ana Pérez')
            ->expectsQuestion('Correo electrónico', 'ana.perez@example.com')
            ->expectsOutputToContain('Ya existe una cuenta con este correo electrónico.')
            ->assertFailed();

        $this->assertDatabaseCount('users', 1);
    }

    /**
     * La contraseña debe cumplir la política: al menos 10 caracteres, con letras
     * y números.
     */
    public function test_password_must_follow_the_policy(): void
    {
        $this->artisan('users:create-admin')
            ->expectsQuestion('Nombre', 'Ana Pérez')
            ->expectsQuestion('Correo electrónico', 'ana.perez@example.com')
            ->expectsQuestion('Contraseña', 'corta1')
            ->expectsOutputToContain('El campo contraseña debe tener al menos 10 caracteres.')
            ->assertFailed();

        $this->artisan('users:create-admin')
            ->expectsQuestion('Nombre', 'Ana Pérez')
            ->expectsQuestion('Correo electrónico', 'ana.perez@example.com')
            ->expectsQuestion('Contraseña', 'solamente-letras')
            ->expectsOutputToContain('El campo contraseña debe contener al menos un número.')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    /**
     * Si la confirmación no coincide, se vuelven a pedir ambas contraseñas.
     */
    public function test_passwords_must_match(): void
    {
        $this->artisan('users:create-admin')
            ->expectsQuestion('Nombre', 'Ana Pérez')
            ->expectsQuestion('Correo electrónico', 'ana.perez@example.com')
            ->expectsQuestion('Contraseña', self::PASSWORD)
            ->expectsQuestion('Repite la contraseña', 'otra-clave-2026')
            ->expectsOutputToContain('Las contraseñas no coinciden.')
            ->expectsQuestion('Contraseña', self::PASSWORD)
            ->expectsQuestion('Repite la contraseña', self::PASSWORD)
            ->assertSuccessful();

        $this->assertTrue(Hash::check(self::PASSWORD, User::sole()->password));
    }

    /**
     * Paso 9.4: el servidor no tiene consola, así que el comando puede escribir el SQL de la cuenta
     * para importarlo en phpMyAdmin. La contraseña se escribe aquí y en el archivo va cifrada.
     */
    public function test_with_sql_it_writes_the_account_to_a_file_instead_of_creating_it(): void
    {
        $file = $this->sqlFile();

        $this->artisan('users:create-admin', ['--sql' => $file])
            ->expectsQuestion('Nombre', "Ana Pérez O'Higgins")
            ->expectsQuestion('Correo electrónico', 'Ana.Perez@Example.com')
            ->expectsQuestion('Contraseña', self::PASSWORD)
            ->expectsQuestion('Repite la contraseña', self::PASSWORD)
            ->expectsOutputToContain("SQL de la cuenta escrito en {$file}")
            ->assertSuccessful();

        // Aquí no se creó nada.
        $this->assertDatabaseCount('users', 0);

        $sql = File::get($file);
        $this->assertStringNotContainsString(self::PASSWORD, $sql);
        $this->assertStringContainsString('ana.perez@example.com', $sql);
        // Solo agrega una cuenta: no borra ni cambia nada.
        $this->assertSame(1, preg_match_all('/^\s*(INSERT|UPDATE|DELETE|DROP|REPLACE|TRUNCATE|ALTER)\b/im', $sql, $statements));
        $this->assertSame(['INSERT'], $statements[1]);

        // Importado en una base, como en phpMyAdmin, deja un administrador activo que puede entrar.
        DB::unprepared($sql);

        $admin = User::sole();
        $this->assertSame("Ana Pérez O'Higgins", $admin->name);
        $this->assertSame('ana.perez@example.com', $admin->email);
        $this->assertSame(Role::Admin, $admin->role);
        $this->assertTrue($admin->is_active);
        $this->assertNotNull($admin->created_at);

        $this->post('/login', ['email' => 'ana.perez@example.com', 'password' => self::PASSWORD])
            ->assertRedirect('/');
        $this->assertAuthenticatedAs($admin);
    }

    public function test_with_sql_an_email_used_here_is_allowed_but_the_import_never_overwrites(): void
    {
        // La base de este computador no es la del servidor: aquí el correo puede existir.
        $local = User::factory()->teacher()->create(['email' => 'ana.perez@example.com']);
        $file = $this->sqlFile();

        $this->artisan('users:create-admin', ['--sql' => $file])
            ->expectsQuestion('Nombre', 'Ana Pérez')
            ->expectsQuestion('Correo electrónico', 'ana.perez@example.com')
            ->expectsQuestion('Contraseña', self::PASSWORD)
            ->expectsQuestion('Repite la contraseña', self::PASSWORD)
            ->assertSuccessful();

        // En una base donde el correo ya existe, la importación se detiene sin cambiar la cuenta.
        try {
            DB::unprepared(File::get($file));
            $this->fail('La importación debió detenerse.');
        } catch (QueryException) {
        }

        $this->assertSame(Role::Teacher, $local->fresh()->role);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_with_sql_an_existing_file_is_never_overwritten(): void
    {
        $file = $this->sqlFile();
        File::ensureDirectoryExists(dirname($file));
        File::put($file, 'contenido anterior');

        $this->artisan('users:create-admin', ['--sql' => $file])
            ->expectsOutputToContain('Ya existe el archivo')
            ->assertFailed();

        $this->assertSame('contenido anterior', File::get($file));
    }

    public function test_with_sql_the_password_still_follows_the_policy(): void
    {
        $file = $this->sqlFile();

        $this->artisan('users:create-admin', ['--sql' => $file])
            ->expectsQuestion('Nombre', 'Ana Pérez')
            ->expectsQuestion('Correo electrónico', 'ana.perez@example.com')
            ->expectsQuestion('Contraseña', 'corta1')
            ->expectsOutputToContain('El campo contraseña debe tener al menos 10 caracteres.')
            ->assertFailed();

        $this->assertFileDoesNotExist($file);
    }

    /**
     * Los datos de ejemplo no crean cuentas: ninguna contraseña queda escrita en
     * el código.
     */
    public function test_seeder_creates_no_accounts(): void
    {
        $this->seed();

        $this->assertDatabaseCount('users', 0);
    }

    private function sqlFile(): string
    {
        $dir = sys_get_temp_dir().'/visitas-admin-'.Str::random(8);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($dir));

        return $dir.'/administrador.sql';
    }
}
