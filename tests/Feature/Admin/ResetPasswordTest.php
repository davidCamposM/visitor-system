<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * RF-02: si alguien olvida su contraseña, el administrador le pone una nueva
 * (decisión del 14-12-2026: sin recuperación por correo).
 */
class ResetPasswordTest extends TestCase
{
    use RefreshDatabase;

    private function resetUrl(User $account): string
    {
        return "/admin/usuarios/{$account->id}/contrasena";
    }

    /**
     * @return array<string, string>
     */
    private function newPassword(string $password = 'nueva2026segura'): array
    {
        return ['password' => $password, 'password_confirmation' => $password];
    }

    public function test_an_administrator_resets_the_password_of_an_account(): void
    {
        $account = User::factory()->create(['name' => 'Bruno Díaz']);

        $this->actingAs(User::factory()->admin()->create())
            ->put($this->resetUrl($account), $this->newPassword())
            ->assertRedirect('/admin/usuarios')
            ->assertSessionHas('status', 'Contraseña restablecida: Bruno Díaz. Entrégale la nueva de forma segura.');

        $this->assertTrue(Hash::check('nueva2026segura', $account->refresh()->password));
    }

    /**
     * RNF-01 (revisión del paso 8.4): restablecer cambia solo la contraseña. Un rol, un estado o un
     * nombre agregados a mano al enviar el formulario no cambian nada.
     */
    public function test_resetting_changes_only_the_password_even_with_other_data_added_by_hand(): void
    {
        $account = User::factory()->teacher()->inactive()->create(['name' => 'Bruno Díaz']);

        $this->actingAs(User::factory()->admin()->create())
            ->put($this->resetUrl($account), [
                ...$this->newPassword(),
                'role' => Role::Admin->value,
                'is_active' => '1',
                'name' => 'Otro Nombre',
            ])
            ->assertRedirect('/admin/usuarios');

        $account->refresh();
        $this->assertTrue(Hash::check('nueva2026segura', $account->password));
        $this->assertSame(Role::Teacher, $account->role);
        $this->assertFalse($account->is_active);
        $this->assertSame('Bruno Díaz', $account->name);
    }

    /**
     * La contraseña anterior deja de funcionar y la nueva sí funciona.
     */
    public function test_the_old_password_stops_working(): void
    {
        $account = User::factory()->create(['password' => 'antigua2026clave']);

        $this->actingAs(User::factory()->admin()->create())
            ->put($this->resetUrl($account), $this->newPassword());
        $this->post('/logout');

        $this->post('/login', ['email' => $account->email, 'password' => 'antigua2026clave'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/login', ['email' => $account->email, 'password' => 'nueva2026segura'])
            ->assertRedirect('/');
        $this->assertAuthenticatedAs($account);
    }

    public function test_the_new_password_follows_the_password_policy(): void
    {
        $admin = User::factory()->admin()->create();
        $account = User::factory()->create();

        $this->actingAs($admin)
            ->put($this->resetUrl($account), $this->newPassword('corta1'))
            ->assertSessionHasErrors(['password' => 'El campo nueva contraseña debe tener al menos 10 caracteres.']);

        $this->actingAs($admin)
            ->put($this->resetUrl($account), ['password' => 'nueva2026segura', 'password_confirmation' => 'otra2026distinta'])
            ->assertSessionHasErrors(['password' => 'La confirmación del campo nueva contraseña no coincide.']);

        $this->assertTrue(Hash::check('password', $account->refresh()->password));
    }

    #[DataProvider('nonAdminRoles')]
    public function test_only_administrators_can_reset_passwords(Role $role): void
    {
        $account = User::factory()->create();

        $this->actingAs(User::factory()->create(['role' => $role]))
            ->put($this->resetUrl($account), $this->newPassword())
            ->assertForbidden();

        $this->assertTrue(Hash::check('password', $account->refresh()->password));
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
     * Para su propia cuenta, el administrador usa "Mi contraseña", que pide la actual.
     * Así, quien encuentre su sesión abierta no puede cambiarle la contraseña sin saberla.
     */
    public function test_administrators_cannot_reset_their_own_password_here(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->put($this->resetUrl($admin), $this->newPassword())
            ->assertForbidden()
            ->assertSee('Para tu propia cuenta usa «Mi contraseña».');

        $this->assertTrue(Hash::check('password', $admin->refresh()->password));
    }

    public function test_the_edit_page_offers_to_reset_the_password(): void
    {
        $account = User::factory()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->get("/admin/usuarios/{$account->id}/editar")
            ->assertSee('action="'.url($this->resetUrl($account)).'"', false)
            ->assertSee('Nueva contraseña')
            ->assertSee('Restablecer contraseña');
    }

    public function test_the_own_edit_page_points_to_my_password(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get("/admin/usuarios/{$admin->id}/editar")
            ->assertDontSee($this->resetUrl($admin))
            ->assertSee('href="'.url('/mi-contrasena').'"', false);
    }
}
