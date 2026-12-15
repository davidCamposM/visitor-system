<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InactiveAccountTest extends TestCase
{
    use RefreshDatabase;

    private const INACTIVE_MESSAGE = 'Tu cuenta está desactivada. Si crees que es un error, contacta a la administración del sistema.';

    /**
     * Una cuenta desactivada no entra, aunque la contraseña sea correcta, y se le
     * explica por qué.
     */
    public function test_inactive_accounts_cannot_log_in(): void
    {
        $user = User::factory()->inactive()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => self::INACTIVE_MESSAGE]);

        $this->assertGuest();
    }

    /**
     * Con una contraseña incorrecta recibe el mensaje de siempre: solo quien sabe la
     * contraseña se entera de que la cuenta está desactivada.
     */
    public function test_inactive_account_with_wrong_password_gets_the_usual_message(): void
    {
        $user = User::factory()->inactive()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'incorrecta'])
            ->assertSessionHasErrors(['email' => 'Estas credenciales no coinciden con nuestros registros.']);

        $this->assertGuest();
    }

    /**
     * Si la cuenta se desactiva mientras su sesión está abierta, en su siguiente
     * visita se cierra la sesión y vuelve al formulario de entrada.
     */
    public function test_open_sessions_are_closed_when_the_account_is_deactivated(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->followingRedirects()->get('/')->assertOk();

        // La administración desactiva la cuenta desde otra sesión.
        User::whereKey($user->id)->update(['is_active' => false]);

        // Como en una visita real, la cuenta se vuelve a leer de la base de datos.
        $this->app['auth']->forgetGuards();

        $this->get('/')
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => self::INACTIVE_MESSAGE]);

        $this->assertGuest();
    }
}
