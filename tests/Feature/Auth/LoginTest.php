<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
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

    /**
     * RNF-01: tras 5 intentos fallidos se bloquea el acceso, incluso con la contraseña correcta
     * (protección contra fuerza bruta). Antes del quinto todavía se entra.
     */
    public function test_login_is_locked_after_five_failed_attempts(): void
    {
        $user = User::factory()->create();

        $this->failToLogIn($user->email, times: 5);
        $this->logIn($user->email)->assertRedirect('/login')->assertSessionHasInput('email', $user->email);

        $this->assertGuest();
        $this->assertStringStartsWith('Demasiados intentos de inicio de sesión.', session('errors')->first('email'));

        $another = User::factory()->create();
        $this->failToLogIn($another->email, times: 4);
        $this->logIn($another->email);

        $this->assertAuthenticatedAs($another);
    }

    /**
     * El bloqueo dura un minuto, dice cuánto falta y no se alarga por seguir intentando; después se
     * puede volver a entrar.
     */
    public function test_lock_expires_after_one_minute(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create();
        $this->failToLogIn($user->email, times: 5);

        $this->travel(20)->seconds();
        $this->logIn($user->email)->assertSessionHasErrors([
            'email' => 'Demasiados intentos de inicio de sesión. Inténtalo de nuevo en 40 segundos.',
        ]);
        $this->assertGuest();

        $this->travel(41)->seconds();
        $this->logIn($user->email);

        $this->assertAuthenticatedAs($user);
    }

    /**
     * Los intentos se cuentan por correo y dirección de internet: no dejan fuera a otra cuenta, ni a la
     * misma persona en otro lugar.
     */
    public function test_the_lock_is_only_for_that_email_from_that_address(): void
    {
        [$user, $another] = User::factory()->count(2)->create();
        $this->failToLogIn($user->email, times: 5);

        $this->logIn($another->email);
        $this->assertAuthenticatedAs($another);
        $this->post('/logout');

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])->logIn($user->email);
        $this->assertAuthenticatedAs($user);
    }

    /**
     * El mismo correo escrito con mayúsculas, tildes o letras de otro ancho (la ａ de los teclados
     * japoneses) es la misma cuenta para la base de datos: no da más intentos.
     */
    public function test_writing_the_email_another_way_does_not_give_more_attempts(): void
    {
        User::factory()->create(['email' => 'ana@example.com']);

        $ways = ['ana@example.com', 'ANA@example.com', 'aná@example.com', 'ａna@example.com', 'ＡＮＡ@Example.com'];
        $this->assertCount(5, array_filter($ways, fn (string $email) => User::where('email', $email)->exists()));

        foreach ($ways as $email) {
            $this->failToLogIn($email);
        }
        $this->logIn('ana@example.com');

        $this->assertGuest();
    }

    /**
     * Al entrar, la cuenta de intentos vuelve a cero.
     */
    public function test_logging_in_forgets_the_failed_attempts(): void
    {
        $user = User::factory()->create();

        for ($round = 1; $round <= 2; $round++) {
            $this->failToLogIn($user->email, times: 4);
            $this->logIn($user->email);
            $this->assertAuthenticatedAs($user);
            $this->post('/logout');
        }
    }

    public function test_logged_in_users_are_redirected_away_from_the_login_screen(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/login')
            ->assertRedirect('/');
    }

    private function logIn(string $email, string $password = 'password'): TestResponse
    {
        return $this->from('/login')->post('/login', ['email' => $email, 'password' => $password]);
    }

    private function failToLogIn(string $email, int $times = 1): void
    {
        for ($attempt = 1; $attempt <= $times; $attempt++) {
            $this->logIn($email, 'incorrecta')->assertSessionHasErrors(['email' => 'Estas credenciales no coinciden con nuestros registros.']);
        }
    }
}
