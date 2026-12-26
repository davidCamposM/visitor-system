<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LogoutTest extends TestCase
{
    use RefreshDatabase;

    /**
     * RF-01: quien inició sesión puede cerrarla y vuelve al formulario de entrada.
     */
    public function test_users_can_log_out(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/logout')
            ->assertRedirect('/login')
            ->assertSessionHas('status', 'Cerraste tu sesión.');

        $this->assertGuest();
    }

    /**
     * Al salir se borran los datos de la sesión y se renueva su token: la sesión
     * anterior deja de servir aunque alguien la haya copiado.
     */
    public function test_logging_out_invalidates_the_session(): void
    {
        $this->actingAs(User::factory()->create())
            ->withSession(['_token' => 'token-anterior', 'dato' => 'de la sesión anterior'])
            ->post('/logout');

        $this->assertFalse(session()->has('dato'));
        $this->assertNotEmpty(session()->token());
        $this->assertNotSame('token-anterior', session()->token());
    }

    /**
     * Después de salir, las páginas protegidas vuelven a pedir el inicio de sesión.
     */
    public function test_protected_pages_are_closed_after_logging_out(): void
    {
        $this->actingAs(User::factory()->create())->post('/logout');

        $this->get('/')->assertRedirect('/login');
    }

    /**
     * Salir exige un formulario (POST con token CSRF): un simple enlace o una
     * imagen en otra página no puede cerrar la sesión de nadie.
     */
    public function test_logging_out_requires_a_post_request(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/logout')
            ->assertMethodNotAllowed();

        $this->assertAuthenticated();
    }
}
