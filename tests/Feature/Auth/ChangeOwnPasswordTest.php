<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * "Mi contraseña": cada persona cambia la suya, sabiendo la actual (RNF-01).
 */
class ChangeOwnPasswordTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function validData(array $overrides = []): array
    {
        return array_merge([
            'current_password' => 'password',
            'password' => 'nueva2026segura',
            'password_confirmation' => 'nueva2026segura',
        ], $overrides);
    }

    public function test_guests_are_redirected_to_the_login_screen(): void
    {
        $this->get('/mi-contrasena')->assertRedirect('/login');
    }

    #[DataProvider('roles')]
    public function test_every_role_can_open_the_form(Role $role): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]))
            ->get('/mi-contrasena')
            ->assertOk()
            ->assertSee('<title>Mi contraseña | ', false)
            ->assertSeeInOrder(['Contraseña actual', 'Nueva contraseña', 'Repite la nueva contraseña'])
            ->assertSee('Cambiar contraseña');
    }

    #[DataProvider('roles')]
    public function test_every_role_sees_the_link_in_the_header(Role $role): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]))
            ->followingRedirects()
            ->get('/')
            ->assertSee('href="'.url('/mi-contrasena').'"', false);
    }

    /**
     * @return array<string, array{Role}>
     */
    public static function roles(): array
    {
        return [
            'administrador' => [Role::Admin],
            'autoridad' => [Role::Authority],
            'docente' => [Role::Teacher],
        ];
    }

    /**
     * La anterior deja de funcionar, la nueva funciona y la sesión actual sigue abierta.
     */
    public function test_users_change_their_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->put('/mi-contrasena', $this->validData())
            ->assertRedirect('/mi-contrasena')
            ->assertSessionHas('status', 'Tu contraseña se cambió. Si tenías la sesión abierta en otro equipo, allí se cerró.');

        $this->followingRedirects()->get('/')->assertOk();

        $user->refresh();
        $this->assertTrue(Hash::check('nueva2026segura', $user->password));
        $this->assertFalse(Hash::check('password', $user->password));
    }

    /**
     * RNF-01 (revisión del paso 8.4): solo cambia la contraseña. Otros datos agregados a mano al
     * enviar el formulario (rol, estado, nombre, correo) no cambian nada: nadie se da a sí mismo el
     * rol de administrador.
     */
    public function test_only_the_password_changes_even_with_other_data_added_by_hand(): void
    {
        $user = User::factory()->teacher()->create(['name' => 'Ana Rojas', 'email' => 'ana.rojas@example.com']);

        $this->actingAs($user)
            ->put('/mi-contrasena', $this->validData([
                'role' => Role::Admin->value,
                'is_active' => '0',
                'name' => 'Otro Nombre',
                'email' => 'otro.correo@example.com',
            ]))
            ->assertRedirect('/mi-contrasena');

        $user->refresh();
        $this->assertTrue(Hash::check('nueva2026segura', $user->password));
        $this->assertSame(Role::Teacher, $user->role);
        $this->assertTrue($user->is_active);
        $this->assertSame('Ana Rojas', $user->name);
        $this->assertSame('ana.rojas@example.com', $user->email);
    }

    public function test_the_current_password_must_be_correct(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put('/mi-contrasena', $this->validData(['current_password' => 'incorrecta']))
            ->assertSessionHasErrors(['current_password' => 'La contraseña actual no es correcta.']);

        $this->assertTrue(Hash::check('password', $user->refresh()->password));
    }

    public function test_all_fields_are_required(): void
    {
        $this->actingAs(User::factory()->create())
            ->put('/mi-contrasena', [])
            ->assertSessionHasErrors([
                'current_password' => 'El campo contraseña actual es obligatorio.',
                'password' => 'El campo nueva contraseña es obligatorio.',
            ]);
    }

    public function test_the_new_password_follows_the_password_policy(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put('/mi-contrasena', $this->validData(['password' => 'solamenteletras', 'password_confirmation' => 'solamenteletras']))
            ->assertSessionHasErrors(['password' => 'El campo nueva contraseña debe contener al menos un número.']);

        $this->actingAs($user)
            ->put('/mi-contrasena', $this->validData(['password_confirmation' => 'otra2026distinta']))
            ->assertSessionHasErrors(['password' => 'La confirmación del campo nueva contraseña no coincide.']);
    }

    public function test_the_new_password_must_be_different_from_the_current_one(): void
    {
        $user = User::factory()->create(['password' => 'actual2026clave']);

        $this->actingAs($user)
            ->put('/mi-contrasena', $this->validData([
                'current_password' => 'actual2026clave',
                'password' => 'actual2026clave',
                'password_confirmation' => 'actual2026clave',
            ]))
            ->assertSessionHasErrors(['password' => 'La nueva contraseña debe ser distinta de la actual.']);
    }

    /**
     * Si la contraseña cambia (aquí o porque la restableció el administrador), las
     * sesiones abiertas en otros equipos se cierran en su siguiente visita.
     */
    public function test_other_open_sessions_are_closed_when_the_password_changes(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->followingRedirects()->get('/')->assertOk();

        // La contraseña cambia desde otra sesión.
        User::whereKey($user->id)->update(['password' => Hash::make('nueva2026segura')]);

        // Como en una visita real, la cuenta se vuelve a leer de la base de datos.
        $this->app['auth']->forgetGuards();

        $this->get('/')->assertRedirect('/login');
        $this->assertGuest();
    }

    /**
     * Límite de intentos: nadie puede adivinar la contraseña actual probando sin fin
     * desde una sesión abierta ajena.
     */
    public function test_attempts_are_limited(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($user)
                ->put('/mi-contrasena', $this->validData(['current_password' => "incorrecta{$i}"]))
                ->assertSessionHasErrors('current_password');
        }

        $this->actingAs($user)
            ->put('/mi-contrasena', $this->validData())
            ->assertTooManyRequests();
    }
}
