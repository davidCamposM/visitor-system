<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * RF-02: el administrador edita el nombre, el correo y el rol de las cuentas.
 */
class EditAccountTest extends TestCase
{
    use RefreshDatabase;

    private function editUrl(User $account): string
    {
        return "/admin/usuarios/{$account->id}/editar";
    }

    private function updateUrl(User $account): string
    {
        return "/admin/usuarios/{$account->id}";
    }

    public function test_administrators_see_the_form_filled_with_the_current_data(): void
    {
        $account = User::factory()->authority()->create([
            'name' => 'Bruno Díaz',
            'email' => 'bruno@example.com',
        ]);

        $this->actingAs(User::factory()->admin()->create())
            ->get($this->editUrl($account))
            ->assertOk()
            ->assertSee('<title>Editar cuenta | ', false)
            ->assertSee('value="Bruno Díaz"', false)
            ->assertSee('value="bruno@example.com"', false)
            ->assertSee('value="authority" checked', false)
            ->assertSee('Guardar cambios');
    }

    public function test_the_account_list_links_to_each_edit_form(): void
    {
        $account = User::factory()->create(['name' => 'Bruno Díaz']);

        $this->actingAs(User::factory()->admin()->create())
            ->get('/admin/usuarios')
            ->assertSee('href="'.url($this->editUrl($account)).'"', false)
            ->assertSee('Editar <span class="sr-only">la cuenta de Bruno Díaz</span>', false);
    }

    #[DataProvider('nonAdminRoles')]
    public function test_only_administrators_can_edit_accounts(Role $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        $account = User::factory()->teacher()->create(['name' => 'Bruno Díaz']);

        $this->actingAs($user)->get($this->editUrl($account))->assertForbidden();

        $this->actingAs($user)
            ->put($this->updateUrl($account), [
                'name' => 'Cambiado',
                'email' => 'cambiado@example.com',
                'role' => Role::Admin->value,
            ])
            ->assertForbidden();

        $account->refresh();
        $this->assertSame('Bruno Díaz', $account->name);
        $this->assertSame(Role::Teacher, $account->role);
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

    public function test_editing_an_account_that_does_not_exist_gives_404(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get('/admin/usuarios/999/editar')
            ->assertNotFound();
    }

    public function test_an_administrator_updates_name_email_and_role(): void
    {
        $account = User::factory()->teacher()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->put($this->updateUrl($account), [
                'name' => 'Bruno Díaz Soto',
                'email' => 'bruno.diaz@example.com',
                'role' => Role::Authority->value,
            ])
            ->assertRedirect('/admin/usuarios')
            ->assertSessionHas('status', 'Cuenta actualizada: Bruno Díaz Soto.');

        $account->refresh();
        $this->assertSame('Bruno Díaz Soto', $account->name);
        $this->assertSame('bruno.diaz@example.com', $account->email);
        $this->assertSame(Role::Authority, $account->role);
    }

    /**
     * El cambio de rol se aplica de inmediato: un docente que pasa a autoridad ya ve
     * "Visitas de docentes".
     */
    public function test_a_role_change_takes_effect_immediately(): void
    {
        $account = User::factory()->teacher()->create();

        $this->actingAs($account)->get('/visitas-de-docentes')->assertForbidden();

        $this->actingAs(User::factory()->admin()->create())
            ->put($this->updateUrl($account), [
                'name' => $account->name,
                'email' => $account->email,
                'role' => Role::Authority->value,
            ]);

        $this->actingAs($account->refresh())->get('/visitas-de-docentes')->assertOk();
    }

    /**
     * Docente y autoridad se intercambian: una autoridad que deja el cargo vuelve a ser docente.
     */
    public function test_an_authority_can_go_back_to_teacher(): void
    {
        $account = User::factory()->authority()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->put($this->updateUrl($account), [
                'name' => $account->name,
                'email' => $account->email,
                'role' => Role::Teacher->value,
            ])
            ->assertRedirect('/admin/usuarios');

        $this->assertSame(Role::Teacher, $account->refresh()->role);
    }

    /**
     * El administrador es otro perfil (decidido el 21-12-2026): una cuenta de docente o de
     * autoridad nunca pasa a ser de administrador. El formulario no lo ofrece y, si alguien lo
     * envía a mano, se rechaza. Antes se permitía, y las visitas de la cuenta quedaban a cargo de
     * un administrador, algo que el sistema no admite (revisión de permisos del paso 8.4).
     */
    #[DataProvider('nonAdminRoles')]
    public function test_a_teacher_or_authority_never_becomes_an_administrator(Role $role): void
    {
        $account = User::factory()->create(['role' => $role]);
        Visit::factory()->create(['responsible_id' => $account->id]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get($this->editUrl($account))
            ->assertOk()
            ->assertSee('value="teacher"', false)
            ->assertSee('value="authority"', false)
            ->assertDontSee('value="admin"', false);

        $this->actingAs($admin)
            ->put($this->updateUrl($account), [
                'name' => $account->name,
                'email' => $account->email,
                'role' => Role::Admin->value,
            ])
            ->assertSessionHasErrors(['role' => 'Una cuenta de docente o autoridad no puede pasar a ser de administrador: es otro perfil. Si la persona administrará el sistema, crea una cuenta de administrador aparte.']);

        $this->assertSame($role, $account->refresh()->role);
    }

    /**
     * Tampoco al revés: una cuenta de administrador no pasa a docente ni a autoridad. El
     * formulario muestra el rol sin opciones para cambiarlo.
     */
    #[DataProvider('nonAdminRoles')]
    public function test_an_administrator_account_never_changes_its_role(Role $role): void
    {
        $account = User::factory()->admin()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get($this->editUrl($account))
            ->assertOk()
            ->assertDontSee('name="role"', false)
            ->assertSee('Una cuenta de administrador no cambia de rol: es otro perfil.');

        $this->actingAs($admin)
            ->put($this->updateUrl($account), [
                'name' => $account->name,
                'email' => $account->email,
                'role' => $role->value,
            ])
            ->assertSessionHasErrors(['role' => 'Una cuenta de administrador no cambia de rol: es otro perfil. Si la persona también registrará visitas, crea una cuenta de docente o autoridad aparte.']);

        $this->assertSame(Role::Admin, $account->refresh()->role);
    }

    /**
     * Editar no toca la contraseña ni el estado de la cuenta.
     */
    public function test_editing_keeps_the_password_and_status(): void
    {
        $account = User::factory()->inactive()->create(['password' => 'clave2026original']);

        $this->actingAs(User::factory()->admin()->create())
            ->put($this->updateUrl($account), [
                'name' => 'Otro Nombre',
                'email' => $account->email,
                'role' => Role::Teacher->value,
            ]);

        $account->refresh();
        $this->assertTrue(Hash::check('clave2026original', $account->password));
        $this->assertFalse($account->is_active);
    }

    /**
     * RNF-01 (revisión del paso 8.4): editar no cambia la contraseña ni el estado, aunque alguien
     * los agregue a mano al enviar el formulario. Para eso están "Restablecer contraseña" y
     * "Desactivar", cada uno con su permiso.
     */
    public function test_editing_ignores_a_password_or_status_added_by_hand(): void
    {
        $account = User::factory()->create(['password' => 'clave2026original']);

        $this->actingAs(User::factory()->admin()->create())
            ->put($this->updateUrl($account), [
                'name' => 'Otro Nombre',
                'email' => $account->email,
                'role' => Role::Teacher->value,
                'password' => 'otra2026clave',
                'password_confirmation' => 'otra2026clave',
                'is_active' => '0',
            ])
            ->assertRedirect('/admin/usuarios');

        $account->refresh();
        $this->assertSame('Otro Nombre', $account->name);
        $this->assertTrue(Hash::check('clave2026original', $account->password));
        $this->assertTrue($account->is_active);
    }

    /**
     * Guardar sin cambiar el correo no choca con el propio correo de la cuenta.
     */
    public function test_the_account_can_keep_its_own_email(): void
    {
        $account = User::factory()->create(['email' => 'bruno@example.com']);

        $this->actingAs(User::factory()->admin()->create())
            ->put($this->updateUrl($account), [
                'name' => 'Bruno Díaz',
                'email' => 'BRUNO@example.com',
                'role' => Role::Teacher->value,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('bruno@example.com', $account->refresh()->email);
    }

    public function test_the_email_cannot_belong_to_another_account(): void
    {
        User::factory()->create(['email' => 'carla@example.com']);
        $account = User::factory()->create(['email' => 'bruno@example.com']);

        $this->actingAs(User::factory()->admin()->create())
            ->put($this->updateUrl($account), [
                'name' => 'Bruno Díaz',
                'email' => 'carla@example.com',
                'role' => Role::Teacher->value,
            ])
            ->assertSessionHasErrors(['email' => 'Ya existe una cuenta con este correo electrónico.']);

        $this->assertSame('bruno@example.com', $account->refresh()->email);
    }

    public function test_name_email_and_role_are_validated(): void
    {
        $account = User::factory()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->put($this->updateUrl($account), ['name' => '', 'email' => 'no-es-correo', 'role' => 'superadmin'])
            ->assertSessionHasErrors([
                'name' => 'El campo nombre es obligatorio.',
                'email' => 'El campo correo electrónico debe ser un correo electrónico válido.',
                'role' => 'El valor seleccionado en rol no es válido.',
            ]);
    }

    /**
     * El administrador puede corregir su propio nombre y correo.
     */
    public function test_administrators_can_edit_their_own_name_and_email(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->put($this->updateUrl($admin), ['name' => 'Andrea Soto', 'email' => 'andrea@example.com'])
            ->assertRedirect('/admin/usuarios');

        $admin->refresh();
        $this->assertSame('Andrea Soto', $admin->name);
        $this->assertSame('andrea@example.com', $admin->email);
        $this->assertSame(Role::Admin, $admin->role);
    }

    /**
     * El formulario de un administrador no envía el rol. Si alguien lo agrega a mano y en blanco, la
     * cuenta conserva el suyo.
     */
    public function test_a_blank_role_added_by_hand_keeps_the_administrator(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->put($this->updateUrl($admin), ['name' => 'Andrea Soto', 'email' => 'andrea@example.com', 'role' => ''])
            ->assertRedirect('/admin/usuarios');

        $this->assertSame(Role::Admin, $admin->refresh()->role);
    }

    /**
     * Nadie cambia su propio rol (una cuenta de administrador no cambia de rol): así siempre
     * queda al menos un administrador. El formulario no ofrece el cambio y el servidor lo rechaza
     * si se fuerza.
     */
    public function test_administrators_cannot_change_their_own_role(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get($this->editUrl($admin))
            ->assertOk()
            ->assertDontSee('name="role"', false)
            ->assertSee('Una cuenta de administrador no cambia de rol: es otro perfil.');

        $this->actingAs($admin)
            ->put($this->updateUrl($admin), [
                'name' => $admin->name,
                'email' => $admin->email,
                'role' => Role::Teacher->value,
            ])
            ->assertSessionHasErrors('role');

        $this->assertSame(Role::Admin, $admin->refresh()->role);
    }
}
