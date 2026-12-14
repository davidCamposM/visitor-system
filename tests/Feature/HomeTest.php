<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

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
     * Quien inicia sesión ve su nombre y su rol, y el botón para salir.
     */
    public function test_logged_in_users_see_their_name_role_and_logout_button(): void
    {
        $user = User::factory()->authority()->create(['name' => 'Ana Pérez']);

        $this->actingAs($user)
            ->get('/')
            ->assertOk()
            ->assertSee('Ana Pérez')
            ->assertSee('Autoridad')
            ->assertSee('Cerrar sesión');
    }

    /**
     * Recorrido completo: el invitado es enviado al formulario y, al entrar, llega al inicio.
     */
    public function test_guests_reach_the_home_page_after_logging_in(): void
    {
        $user = User::factory()->create();

        $this->get('/')->assertRedirect('/login');

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/');

        $this->get('/')->assertOk()->assertSee($user->name);
    }

    public function test_guests_do_not_see_the_logout_button(): void
    {
        $this->get('/login')->assertDontSee('Cerrar sesión');
    }
}
