<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * RF-02: solo el administrador gestiona las cuentas.
 */
class AccountAdministrationAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_screen(): void
    {
        $this->get('/admin/usuarios')->assertRedirect('/login');
    }

    /**
     * El permiso se comprueba en el servidor: aunque alguien escriba la URL a mano,
     * un docente o una autoridad recibe 403 (acceso denegado).
     */
    #[DataProvider('accessByRole')]
    public function test_only_administrators_can_open_account_administration(Role $role, int $expectedStatus): void
    {
        $user = User::factory()->create(['role' => $role]);

        $this->actingAs($user)
            ->get('/admin/usuarios')
            ->assertStatus($expectedStatus);
    }

    /**
     * @return array<string, array{Role, int}>
     */
    public static function accessByRole(): array
    {
        return [
            'administrador' => [Role::Admin, 200],
            'autoridad' => [Role::Authority, 403],
            'docente' => [Role::Teacher, 403],
        ];
    }

    public function test_the_page_has_a_spanish_title(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get('/admin/usuarios')
            ->assertSee('<title>Cuentas | ', false)
            ->assertSee('<h1', false)
            ->assertSee('Cuentas de usuario');
    }

    /**
     * El enlace del encabezado solo aparece a quien tiene permiso. Ocultarlo no es la
     * protección (esa es la prueba anterior); solo evita mostrar algo que no se puede usar.
     */
    public function test_only_administrators_see_the_link_in_the_header(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->followingRedirects()
            ->get('/')
            ->assertSee('href="'.url('/admin/usuarios').'"', false);

        foreach ([Role::Authority, Role::Teacher] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))
                ->followingRedirects()
                ->get('/')
                ->assertOk()
                ->assertDontSee('/admin/usuarios');
        }
    }

    /**
     * En la propia página de cuentas, el enlace indica que es la página actual.
     */
    public function test_the_header_link_marks_the_current_page(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get('/admin/usuarios')
            ->assertSee('aria-current="page"', false);
    }
}
