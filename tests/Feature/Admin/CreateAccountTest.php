<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * RF-02: el administrador crea las cuentas (no hay registro público).
 */
class CreateAccountTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Datos válidos para crear una cuenta; cada prueba cambia solo lo que le interesa.
     *
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function validData(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Rosa Contreras',
            'email' => 'rosa.contreras@example.com',
            'role' => Role::Teacher->value,
            'password' => 'bosque2026nativo',
            'password_confirmation' => 'bosque2026nativo',
        ], $overrides);
    }

    public function test_administrators_see_the_form(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get('/admin/usuarios/crear')
            ->assertOk()
            ->assertSee('<title>Crear cuenta | ', false)
            ->assertSeeInOrder(['Nombre', 'Correo electrónico', 'Rol', 'Docente', 'Autoridad', 'Administrador', 'Contraseña inicial', 'Repite la contraseña'])
            ->assertSee('Crear cuenta');
    }

    public function test_the_account_list_links_to_the_form(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get('/admin/usuarios')
            ->assertSee('href="'.url('/admin/usuarios/crear').'"', false);
    }

    /**
     * Docente y autoridad reciben 403 tanto al abrir el formulario como al enviarlo
     * directamente, y no se crea nada.
     */
    #[DataProvider('nonAdminRoles')]
    public function test_only_administrators_can_create_accounts(Role $role): void
    {
        $user = User::factory()->create(['role' => $role]);

        $this->actingAs($user)->get('/admin/usuarios/crear')->assertForbidden();
        $this->actingAs($user)->post('/admin/usuarios', $this->validData())->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'rosa.contreras@example.com']);
    }

    /**
     * @return array<string, array{Role}>
     */
    public static function nonAdminRoles(): array
    {
        return [
            'autoridad' => [Role::Authority],
            'docente' => [Role::Teacher],
        ];
    }

    public function test_an_administrator_creates_an_active_account_with_the_chosen_role(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->post('/admin/usuarios', $this->validData(['role' => Role::Authority->value]))
            ->assertRedirect('/admin/usuarios')
            ->assertSessionHas('status', 'Cuenta creada: Rosa Contreras.');

        $account = User::firstWhere('email', 'rosa.contreras@example.com');

        $this->assertNotNull($account);
        $this->assertSame('Rosa Contreras', $account->name);
        $this->assertSame(Role::Authority, $account->role);
        $this->assertTrue($account->is_active);
    }

    /**
     * RNF-01 (revisión del paso 8.4): la cuenta nace activa aunque alguien agregue a mano otro
     * estado al enviar el formulario.
     */
    public function test_a_new_account_is_active_even_with_a_status_added_by_hand(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->post('/admin/usuarios', $this->validData(['is_active' => '0']))
            ->assertRedirect('/admin/usuarios');

        $this->assertTrue(User::firstWhere('email', 'rosa.contreras@example.com')->is_active);
    }

    /**
     * RNF-01: la contraseña se guarda cifrada (hash), nunca como se escribió.
     */
    public function test_the_password_is_stored_hashed(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->post('/admin/usuarios', $this->validData());

        $stored = User::firstWhere('email', 'rosa.contreras@example.com')->getAttributes()['password'];

        $this->assertNotSame('bosque2026nativo', $stored);
        $this->assertTrue(Hash::check('bosque2026nativo', $stored));
    }

    /**
     * La persona puede entrar de inmediato con la contraseña inicial.
     */
    public function test_the_new_account_can_log_in(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->post('/admin/usuarios', $this->validData());

        $this->post('/logout');

        $this->post('/login', ['email' => 'rosa.contreras@example.com', 'password' => 'bosque2026nativo'])
            ->assertRedirect('/');

        $this->assertAuthenticatedAs(User::firstWhere('email', 'rosa.contreras@example.com'));
    }

    /**
     * El correo se guarda sin espacios y en minúsculas, como en el login.
     */
    public function test_the_email_is_trimmed_and_lowercased(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->post('/admin/usuarios', $this->validData(['email' => '  Rosa.Contreras@Example.COM ']));

        $this->assertDatabaseHas('users', ['email' => 'rosa.contreras@example.com']);
    }

    public function test_the_new_account_appears_in_the_list_with_a_confirmation(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->followingRedirects()
            ->post('/admin/usuarios', $this->validData())
            ->assertSee('Cuenta creada: Rosa Contreras.')
            ->assertSee('rosa.contreras@example.com');
    }

    public function test_all_fields_are_required(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->from('/admin/usuarios/crear')
            ->post('/admin/usuarios', [])
            ->assertRedirect('/admin/usuarios/crear')
            ->assertSessionHasErrors([
                'name' => 'El campo nombre es obligatorio.',
                'email' => 'El campo correo electrónico es obligatorio.',
                'role' => 'El campo rol es obligatorio.',
                'password' => 'El campo contraseña es obligatorio.',
            ]);

        $this->assertDatabaseCount('users', 1);
    }

    /**
     * El correo identifica la cuenta: no puede repetirse, aunque cambien las mayúsculas.
     */
    public function test_the_email_must_be_unique(): void
    {
        User::factory()->create(['email' => 'rosa.contreras@example.com']);

        $this->actingAs(User::factory()->admin()->create())
            ->post('/admin/usuarios', $this->validData(['email' => 'ROSA.CONTRERAS@example.com']))
            ->assertSessionHasErrors(['email' => 'Ya existe una cuenta con este correo electrónico.']);
    }

    public function test_the_email_must_be_valid(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->post('/admin/usuarios', $this->validData(['email' => 'rosa.contreras']))
            ->assertSessionHasErrors(['email' => 'El campo correo electrónico debe ser un correo electrónico válido.']);
    }

    /**
     * Solo se aceptan los tres roles del sistema, aunque alguien manipule el formulario.
     */
    public function test_the_role_must_be_one_of_the_system_roles(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->post('/admin/usuarios', $this->validData(['role' => 'superadmin']))
            ->assertSessionHasErrors(['role' => 'El valor seleccionado en rol no es válido.']);
    }

    /**
     * La misma política que el comando del administrador: 10 caracteres, letras y números.
     */
    public function test_the_password_follows_the_password_policy(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post('/admin/usuarios', $this->validData(['password' => 'corta1', 'password_confirmation' => 'corta1']))
            ->assertSessionHasErrors(['password' => 'El campo contraseña debe tener al menos 10 caracteres.']);

        $this->actingAs($admin)
            ->post('/admin/usuarios', $this->validData(['password' => 'solamenteletras', 'password_confirmation' => 'solamenteletras']))
            ->assertSessionHasErrors(['password' => 'El campo contraseña debe contener al menos un número.']);
    }

    public function test_the_password_must_be_repeated(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->post('/admin/usuarios', $this->validData(['password_confirmation' => 'otra2026distinta']))
            ->assertSessionHasErrors(['password' => 'La confirmación del campo contraseña no coincide.']);
    }

    /**
     * Si hay un error, lo escrito se conserva, salvo las contraseñas.
     */
    public function test_the_form_keeps_the_input_after_an_error_except_passwords(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->from('/admin/usuarios/crear')
            ->post('/admin/usuarios', $this->validData(['email' => 'no-es-correo', 'role' => Role::Authority->value]));

        $this->actingAs($admin)
            ->get('/admin/usuarios/crear')
            ->assertSee('value="Rosa Contreras"', false)
            ->assertSee('value="no-es-correo"', false)
            ->assertSee('value="authority" checked', false)
            ->assertDontSee('bosque2026nativo');
    }
}
