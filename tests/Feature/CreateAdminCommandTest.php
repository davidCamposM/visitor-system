<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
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
            ->expectsOutputToContain('El valor del campo correo electrónico ya está en uso.')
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
     * Los datos de ejemplo no crean cuentas: ninguna contraseña queda escrita en
     * el código.
     */
    public function test_seeder_creates_no_accounts(): void
    {
        $this->seed();

        $this->assertDatabaseCount('users', 0);
    }
}
