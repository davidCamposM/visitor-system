<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * La dirección principal (/) lleva a cada persona a su pantalla principal (RF-04).
 */
class HomeTest extends TestCase
{
    use RefreshDatabase;

    /**
     * RF-01: sin iniciar sesión no se ve nada del sistema.
     */
    public function test_guests_are_redirected_to_the_login_screen(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    /**
     * Docentes y autoridades llegan a "Mis visitas", su entorno propio.
     */
    #[DataProvider('accountsWithOwnList')]
    public function test_teachers_and_authorities_land_on_their_visits(Role $role): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]))
            ->get('/')
            ->assertRedirect('/mis-visitas');
    }

    /**
     * @return array<string, array{Role}>
     */
    public static function accountsWithOwnList(): array
    {
        return [
            'docente' => [Role::Teacher],
            'autoridad' => [Role::Authority],
        ];
    }

    /**
     * El administrador no tiene visitas a su cargo: por ahora ve la bienvenida, con el botón
     * para registrar visitas, hasta que exista "Todas las visitas".
     */
    public function test_administrators_see_the_welcome_page(): void
    {
        $this->actingAs(User::factory()->admin()->create(['name' => 'Alba Administradora']))
            ->get('/')
            ->assertOk()
            ->assertSee('Hola, Alba Administradora')
            ->assertSee('Registrar visita');
    }

    /**
     * Quien inicia sesión ve su nombre y su rol, y el botón para salir.
     */
    public function test_logged_in_users_see_their_name_role_and_logout_button(): void
    {
        $user = User::factory()->authority()->create(['name' => 'Ana Pérez']);

        $this->actingAs($user)
            ->followingRedirects()
            ->get('/')
            ->assertOk()
            ->assertSee('Ana Pérez')
            ->assertSee('Autoridad')
            ->assertSee('Cerrar sesión');
    }

    /**
     * Recorrido completo: el invitado es enviado al formulario y, al entrar, llega a su pantalla.
     */
    public function test_guests_reach_their_main_screen_after_logging_in(): void
    {
        $user = User::factory()->teacher()->create();

        $this->get('/')->assertRedirect('/login');

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/');

        $this->followingRedirects()
            ->get('/')
            ->assertOk()
            ->assertSee('<title>Mis visitas | ', false)
            ->assertSee($user->name);
    }

    public function test_guests_do_not_see_the_logout_button(): void
    {
        $this->get('/login')->assertDontSee('Cerrar sesión');
    }
}
