<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Iniciar sesión')
            ->assertSee('Correo electrónico')
            ->assertSee('Contraseña');
    }

    /**
     * RF-01: una cuenta registrada entra con su correo y contraseña.
     */
    public function test_users_can_log_in_with_valid_credentials(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect('/');
    }

    /**
     * Quien quiso abrir una página sin haber entrado llega a ella después de entrar.
     */
    public function test_after_logging_in_people_reach_the_page_they_asked_for(): void
    {
        $user = User::factory()->teacher()->create();

        $this->get('/mis-visitas')->assertRedirect('/login');

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/mis-visitas');
    }

    /**
     * Seguridad: al entrar, la sesión cambia de identificador y de token. Uno que alguien haya puesto o
     * copiado antes no sirve para usar la cuenta (fijación de sesión).
     */
    public function test_logging_in_changes_the_session_id(): void
    {
        $user = User::factory()->create();
        $this->get('/login');
        [$id, $token] = [session()->getId(), session()->token()];

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($id, session()->getId());
        $this->assertNotSame($token, session()->token());
    }

    /**
     * Con una contraseña incorrecta no se entra, se conserva el correo escrito y el
     * error aparece junto al campo del correo.
     */
    public function test_users_cannot_log_in_with_a_wrong_password(): void
    {
        $user = User::factory()->create();

        $this->from('/login')
            ->post('/login', ['email' => $user->email, 'password' => 'incorrecta'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => 'Estas credenciales no coinciden con nuestros registros.'])
            ->assertSessionHasInput('email', $user->email);

        $this->assertGuest();
    }

    /**
     * Un correo que no existe recibe el mismo mensaje, para no revelar qué cuentas existen.
     */
    public function test_unknown_email_gets_the_same_message(): void
    {
        $this->post('/login', ['email' => 'nadie@example.com', 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Estas credenciales no coinciden con nuestros registros.']);

        $this->assertGuest();
    }

    public function test_email_and_password_are_required(): void
    {
        $this->post('/login', [])
            ->assertSessionHasErrors([
                'email' => 'El campo correo electrónico es obligatorio.',
                'password' => 'El campo contraseña es obligatorio.',
            ]);
        $this->post('/login', ['email' => 'no es un correo', 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'El campo correo electrónico debe ser un correo electrónico válido.']);

        $this->assertGuest();
    }

    public function test_logged_in_users_are_redirected_away_from_the_login_screen(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/login')
            ->assertRedirect('/');
    }
}
