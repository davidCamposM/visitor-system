<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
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

        $this->assertGuest();
    }

    /**
     * RNF-01: tras 5 intentos fallidos se bloquea el acceso, incluso con la
     * contraseña correcta (protección contra fuerza bruta).
     */
    public function test_login_is_locked_after_five_failed_attempts(): void
    {
        Event::fake([Lockout::class]);
        $user = User::factory()->create();

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'incorrecta']);
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertStringStartsWith('Demasiados intentos de inicio de sesión.', session('errors')->first('email'));
        Event::assertDispatched(Lockout::class);
    }

    /**
     * El bloqueo dura un minuto; después se puede volver a entrar.
     */
    public function test_lock_expires_after_one_minute(): void
    {
        $user = User::factory()->create();

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'incorrecta']);
        }

        $this->travel(61)->seconds();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertAuthenticatedAs($user);
    }

    public function test_logged_in_users_are_redirected_away_from_the_login_screen(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/login')
            ->assertRedirect('/');
    }
}
