<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * RF-02: el administrador activa y desactiva cuentas, pero nunca la suya.
 */
class AccountStatusTest extends TestCase
{
    use RefreshDatabase;

    private function deactivateUrl(User $account): string
    {
        return "/admin/usuarios/{$account->id}/desactivar";
    }

    private function activateUrl(User $account): string
    {
        return "/admin/usuarios/{$account->id}/activar";
    }

    public function test_an_administrator_deactivates_an_account(): void
    {
        $account = User::factory()->create(['name' => 'Bruno Díaz']);

        $this->actingAs(User::factory()->admin()->create())
            ->patch($this->deactivateUrl($account))
            ->assertRedirect('/admin/usuarios')
            ->assertSessionHas('status', 'Cuenta desactivada: Bruno Díaz. Ya no puede iniciar sesión.');

        $this->assertFalse($account->refresh()->is_active);
    }

    public function test_an_administrator_activates_an_account(): void
    {
        $account = User::factory()->inactive()->create(['name' => 'Bruno Díaz']);

        $this->actingAs(User::factory()->admin()->create())
            ->patch($this->activateUrl($account))
            ->assertRedirect('/admin/usuarios')
            ->assertSessionHas('status', 'Cuenta activada: Bruno Díaz. Ya puede iniciar sesión.');

        $this->assertTrue($account->refresh()->is_active);
    }

    /**
     * Recorrido completo: desactivada no entra; reactivada entra de nuevo.
     */
    public function test_the_status_decides_whether_the_person_can_log_in(): void
    {
        $admin = User::factory()->admin()->create();
        $account = User::factory()->create();

        $this->actingAs($admin)->patch($this->deactivateUrl($account));
        $this->post('/logout');

        $this->post('/login', ['email' => $account->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($admin)->patch($this->activateUrl($account));
        $this->post('/logout');

        $this->post('/login', ['email' => $account->email, 'password' => 'password'])
            ->assertRedirect('/');
        $this->assertAuthenticatedAs($account);
    }

    /**
     * Desactivar no borra nada: nombre, correo, rol y contraseña se conservan.
     */
    public function test_deactivating_keeps_the_account_data(): void
    {
        $account = User::factory()->authority()->create(['name' => 'Bruno Díaz', 'email' => 'bruno@example.com']);

        $this->actingAs(User::factory()->admin()->create())->patch($this->deactivateUrl($account));

        $this->assertDatabaseHas('users', [
            'id' => $account->id,
            'name' => 'Bruno Díaz',
            'email' => 'bruno@example.com',
            'role' => Role::Authority->value,
            'is_active' => false,
        ]);
    }

    /**
     * El administrador no puede desactivarse a sí mismo: se quedaría fuera del
     * sistema y, si es el único, nadie podría volver a administrarlo.
     */
    public function test_administrators_cannot_deactivate_themselves(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->patch($this->deactivateUrl($admin))
            ->assertForbidden()
            ->assertSee('No puedes desactivar tu propia cuenta.');

        $this->assertTrue($admin->refresh()->is_active);
    }

    /**
     * Sí puede desactivar a otro administrador: siempre queda al menos él mismo.
     */
    public function test_administrators_can_deactivate_another_administrator(): void
    {
        $otherAdmin = User::factory()->admin()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->patch($this->deactivateUrl($otherAdmin))
            ->assertRedirect('/admin/usuarios');

        $this->assertFalse($otherAdmin->refresh()->is_active);
    }

    #[DataProvider('nonAdminRoles')]
    public function test_only_administrators_can_change_the_status(Role $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        $active = User::factory()->create();
        $inactive = User::factory()->inactive()->create();

        $this->actingAs($user)->patch($this->deactivateUrl($active))->assertForbidden();
        $this->actingAs($user)->patch($this->activateUrl($inactive))->assertForbidden();

        $this->assertTrue($active->refresh()->is_active);
        $this->assertFalse($inactive->refresh()->is_active);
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

    /**
     * Cambiar el estado modifica datos: no se puede hacer con un simple enlace (GET).
     */
    public function test_the_status_cannot_be_changed_with_a_get_request(): void
    {
        $account = User::factory()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->get($this->deactivateUrl($account))
            ->assertMethodNotAllowed();

        $this->assertTrue($account->refresh()->is_active);
    }

    public function test_the_edit_page_offers_to_deactivate_an_active_account(): void
    {
        $account = User::factory()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->get("/admin/usuarios/{$account->id}/editar")
            ->assertSee('Estado de la cuenta')
            ->assertSee('action="'.url($this->deactivateUrl($account)).'"', false)
            ->assertSee('Desactivar cuenta')
            ->assertDontSee('Activar cuenta');
    }

    public function test_the_edit_page_offers_to_activate_an_inactive_account(): void
    {
        $account = User::factory()->inactive()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->get("/admin/usuarios/{$account->id}/editar")
            ->assertSee('action="'.url($this->activateUrl($account)).'"', false)
            ->assertSee('Activar cuenta')
            ->assertDontSee('Desactivar cuenta');
    }

    public function test_the_own_edit_page_does_not_offer_to_deactivate(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get("/admin/usuarios/{$admin->id}/editar")
            ->assertSee('No puedes desactivar tu propia cuenta.')
            ->assertDontSee('Desactivar cuenta')
            ->assertDontSee($this->deactivateUrl($admin));
    }
}
