<?php

namespace Tests\Feature\Auth;

use App\Http\Auth\LoginAttempts;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Auth\Events\Attempting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Límite de intentos de ingreso (RNF-01): 5 por cuenta, vengan de donde vengan, y una espera que crece si se
 * insiste. Un navegador donde esa persona ya entró lleva su propia cuenta: nadie la deja fuera fallando a
 * propósito.
 */
class LoginAttemptsTest extends TestCase
{
    use RefreshDatabase;

    private const COOKIE = 'known_browser';

    private const FAILED = 'Estas credenciales no coinciden con nuestros registros.';

    private const FORGOT = 'Si olvidaste tu contraseña, pide una nueva a la administración del sistema.';

    private User $ana;

    protected function setUp(): void
    {
        parent::setUp();

        // Laravel hace durar cada ingreso al menos 0,2 segundos, para no dar pistas. Aquí son cientos.
        config(['auth.timebox_duration' => 0]);

        $this->freezeSecond();
        $this->ana = User::factory()->teacher()->create(['email' => 'ana@example.com']);
    }

    /**
     * Son 5 por cuenta: cambiar de dirección de internet no da más.
     */
    public function test_an_account_gets_five_attempts_from_anywhere(): void
    {
        foreach (range(1, 5) as $number) {
            $this->fromAddress("203.0.113.{$number}")->failToLogIn();
        }

        $this->assertLocked($this->fromAddress('203.0.113.99')->logIn(), '1 minuto');
    }

    /**
     * Los dos últimos intentos avisan cuántos quedan; el quinto ya dice cuánto hay que esperar.
     */
    public function test_the_page_says_how_many_attempts_are_left(): void
    {
        $messages = [
            self::FAILED,
            self::FAILED,
            self::FAILED.' Te quedan 2 intentos.',
            self::FAILED.' Te queda 1 intento.',
            'Demasiados intentos fallidos. Vuelve a intentarlo en 1 minuto. '.self::FORGOT,
        ];

        foreach ($messages as $message) {
            $this->logIn(password: 'incorrecta')->assertSessionHasErrors(['email' => $message]);
        }
    }

    /**
     * La espera es de un minuto desde el quinto intento, aunque entre uno y otro pase tiempo. Insistir no la
     * alarga, y al terminar hay 5 intentos más.
     */
    public function test_after_five_attempts_the_wait_is_one_minute(): void
    {
        foreach (range(1, 5) as $number) {
            $this->travel(5)->minutes();
            $this->failToLogIn();
        }

        $this->travel(20)->seconds();
        $this->assertLocked($this->logIn(), '40 segundos');

        $this->travel(39)->seconds();
        $this->assertLocked($this->logIn(), '1 segundo');

        $this->travel(1)->seconds();
        $this->failToLogIn(4);
        $this->logIn();
        $this->assertAuthenticatedAs($this->ana);
    }

    /**
     * 15 intentos en una hora: hay que esperar a que se complete la hora desde el primero.
     */
    public function test_after_fifteen_attempts_the_wait_lasts_until_the_hour_is_over(): void
    {
        $this->failRounds(3);
        $this->assertLocked($this->logIn(), '57 minutos');

        $this->travel(56)->minutes();
        $this->assertLocked($this->logIn(), '57 segundos');

        $this->travel(57)->seconds();
        $this->logIn();
        $this->assertAuthenticatedAs($this->ana);
    }

    /**
     * 50 intentos en un día: hasta el día siguiente. Nunca para siempre.
     */
    public function test_after_fifty_attempts_the_wait_lasts_until_the_next_day(): void
    {
        foreach (range(1, 3) as $hour) {
            $this->failRounds(3);
            $this->travel(1)->hours();
        }
        $this->failRounds(1);
        $this->assertLocked($this->logIn(), '21 horas');

        $this->travel(20 * 60 - 10)->minutes();
        $this->assertLocked($this->logIn(), '1 hora');

        $this->travel(10)->minutes();
        $this->assertLocked($this->logIn(), '50 minutos');

        $this->travel(50)->minutes();
        $this->logIn();
        $this->assertAuthenticatedAs($this->ana);
    }

    /**
     * El intento se anota antes de revisar la contraseña: al llegar el quinto ya no queda lugar para otro que
     * venga en el mismo instante.
     */
    public function test_an_attempt_counts_before_the_password_is_checked(): void
    {
        $this->failToLogIn(4);
        $waits = [];

        Event::listen(function (Attempting $event) use (&$waits) {
            $waits[] = app(LoginAttempts::class)->limitsFor(LoginRequest::createFrom(request()))->secondsToWait();
        });
        $this->logIn();

        $this->assertSame([60], $waits);
        $this->assertAuthenticatedAs($this->ana);
    }

    /**
     * Un correo sin cuenta se comporta igual: ni los mensajes ni la espera dicen qué cuentas existen.
     */
    public function test_an_unknown_email_behaves_the_same(): void
    {
        $messages = fn (string $email): array => array_map(
            fn () => $this->errorOf($this->logIn($email, 'incorrecta')),
            range(1, 7),
        );

        $this->assertSame($messages('ana@example.com'), $messages('nadie@example.com'));
    }

    /**
     * Mayúsculas, tildes, letras de otro ancho o marcas invisibles: para la base de datos es el mismo correo.
     * Escribirlo de otra forma no da más intentos ni revela si la cuenta existe.
     */
    public function test_writing_the_email_another_way_does_not_give_more_attempts(): void
    {
        $ways = fn (string $name): array => [
            "{$name}@example.com", strtoupper($name).'@example.com', str_replace('a', 'á', $name).'@example.com',
            "{$name}\u{034F}@example.com", "{$name}\u{0488}\u{05B0}@Example.com",
        ];
        $this->assertCount(5, array_filter($ways('ana'), fn (string $email) => User::where('email', $email)->exists()));

        foreach (['ana', 'nadie'] as $name) {
            $answers = array_map(fn (string $email) => $this->errorOf($this->logIn($email, 'incorrecta')), $ways($name));

            $this->assertSame(self::FAILED.' Te queda 1 intento.', $answers[3]);
            $this->assertStringStartsWith('Demasiados intentos fallidos.', $answers[4]);
        }
    }

    public function test_a_very_long_email_is_also_limited(): void
    {
        $email = str_repeat('a', 60).'@'.str_repeat(str_repeat('b', 60).'.', 3).'example.cl';
        $this->assertSame(254, strlen($email), 'El más largo que se acepta.');

        foreach (range(1, 5) as $number) {
            $this->logIn($email);
        }

        $this->assertLocked($this->logIn($email), '1 minuto');
    }

    /**
     * El bloqueo de una cuenta no toca a las demás.
     */
    public function test_other_accounts_still_log_in(): void
    {
        $this->failToLogIn(5);

        $this->logIn(User::factory()->create()->email);
        $this->assertAuthenticated();
    }

    /**
     * Al entrar, la cuenta de intentos vuelve a cero.
     */
    public function test_logging_in_forgets_the_failed_attempts(): void
    {
        foreach (range(1, 4) as $round) {
            $this->failToLogIn(4);
            $this->logIn();
            $this->assertAuthenticatedAs($this->ana);
            $this->post('/logout');
        }
    }

    /**
     * Quien ya entró desde este navegador sigue entrando, aunque otra persona haya fallado a propósito.
     */
    public function test_a_known_browser_still_logs_in_while_the_account_is_locked(): void
    {
        $browser = $this->knownBrowser();
        $this->failToLogIn(5);
        $this->assertLocked($this->logIn(), '1 minuto');

        $this->withCookie(self::COOKIE, $browser)->logIn();
        $this->assertAuthenticatedAs($this->ana);
    }

    /**
     * El navegador conocido tiene los mismos 5 intentos, contados aparte: si los gasta, la cuenta sigue
     * libre en los demás.
     */
    public function test_a_known_browser_has_its_own_five_attempts(): void
    {
        $this->withCookie(self::COOKIE, $this->knownBrowser());
        $this->failToLogIn(5);
        $this->assertLocked($this->logIn(), '1 minuto');

        $this->withCookie(self::COOKIE, 'otro')->logIn();
        $this->assertAuthenticatedAs($this->ana);
    }

    /**
     * Cada navegador conocido cuenta los suyos: quien gasta los de uno no deja fuera a los demás.
     */
    public function test_each_known_browser_counts_its_own_attempts(): void
    {
        [$office, $home] = [$this->knownBrowser(), $this->knownBrowser()];

        $this->withCookie(self::COOKIE, $office)->failToLogIn(5);
        $this->assertLocked($this->logIn(), '1 minuto');

        $this->withCookie(self::COOKIE, $home)->logIn();
        $this->assertAuthenticatedAs($this->ana);
    }

    /**
     * Es conocido solo para las cuentas que entraron desde él, y un valor inventado no sirve.
     */
    public function test_a_browser_is_known_only_for_the_accounts_that_used_it(): void
    {
        $beto = User::factory()->create(['email' => 'beto@example.com']);
        $browser = $this->knownBrowser($beto);
        $this->failToLogIn(5);

        $this->withCookie(self::COOKIE, $browser);
        $this->assertLocked($this->logIn(), '1 minuto');

        foreach (["[[\"{$this->ana->id}\"]]", '{"'.$this->ana->id.'":["x","y"]}', 'null', '7'] as $made) {
            $this->withCookie(self::COOKIE, $made);
            $this->assertLocked($this->logIn(), '1 minuto');
        }

        $this->withUnencryptedCookie(self::COOKIE, $browser);
        $this->assertLocked($this->logIn(), '1 minuto');
    }

    /**
     * Un computador compartido recuerda a las últimas 5 cuentas que entraron, no a una sola.
     */
    public function test_a_shared_browser_remembers_the_last_five_accounts(): void
    {
        $people = User::factory()->count(6)->create();

        foreach ($people as $person) {
            $browser = $this->knownBrowser($person);
            $this->withCookie(self::COOKIE, $browser);
        }
        $this->assertLessThan(2000, strlen(encrypt($browser, false)), 'La cookie viaja en cada petición.');

        $this->withCookie(self::COOKIE, 'otro');
        foreach ($people as $i => $person) {
            $this->fromAddress("203.0.113.{$i}")->failToLogIn(5, $person->email);
        }

        $this->withCookie(self::COOKIE, $browser);
        foreach ($people as $i => $person) {
            $this->logIn($person->email);
            $i === 0 ? $this->assertGuest() : $this->assertAuthenticatedAs($person);
            $this->post('/logout');
        }
    }

    /**
     * La cookie no la lee JavaScript, viaja solo dentro del sistema y no muestra a quién recuerda.
     */
    public function test_the_known_browser_cookie_is_protected(): void
    {
        config(['session.path' => '/visitas', 'session.secure' => true]);
        $this->app->forgetInstance('cookie');

        $cookie = $this->logIn()->getCookie(self::COOKIE, decrypt: false);

        $this->assertTrue($cookie->isHttpOnly());
        $this->assertTrue($cookie->isSecure());
        $this->assertSame('/visitas', $cookie->getPath());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertSame(180, (int) round(($cookie->getExpiresTime() - time()) / 86400));
        $this->assertStringNotContainsString($this->ana->password, $this->knownBrowser());
        $this->assertNull(json_decode($cookie->getValue()));
    }

    public function test_a_failed_attempt_does_not_make_the_browser_known(): void
    {
        $this->logIn(password: 'incorrecta')->assertCookieMissing(self::COOKIE);

        $this->ana->forceFill(['is_active' => false])->save();
        $this->logIn()->assertCookieMissing(self::COOKIE);
    }

    /**
     * La misma contraseña probada en muchas cuentas: 30 fallas en 10 minutos desde una dirección, y esa
     * dirección espera. Los navegadores conocidos y las demás direcciones siguen entrando.
     */
    public function test_an_address_gets_thirty_failures_among_all_accounts(): void
    {
        $browser = $this->knownBrowser();

        foreach (range(1, 30) as $number) {
            $this->logIn("persona{$number}@example.com", 'Clave-comun-2026')->assertSessionHasErrors(['email' => match ($number) {
                28 => self::FAILED.' Te quedan 2 intentos.',
                29 => self::FAILED.' Te queda 1 intento.',
                30 => 'Demasiados intentos fallidos desde tu red. Vuelve a intentarlo en 10 minutos.',
                default => self::FAILED,
            }]);
        }

        $this->travel(4)->minutes();
        $this->logIn()->assertSessionHasErrors(['email' => 'Demasiados intentos fallidos desde tu red. Vuelve a intentarlo en 6 minutos.']);
        $this->assertGuest();

        $this->withCookie(self::COOKIE, $browser)->logIn();
        $this->assertAuthenticatedAs($this->ana);
        $this->post('/logout');

        $this->withCookie(self::COOKIE, 'otro')->fromAddress('203.0.113.7')->logIn();
        $this->assertAuthenticatedAs($this->ana);
        $this->post('/logout');

        $this->travel(6)->minutes();
        $this->fromAddress('127.0.0.1')->logIn();
        $this->assertAuthenticatedAs($this->ana);
    }

    /**
     * En la universidad muchas personas comparten la dirección: solo cuentan las fallas, y las de un
     * navegador conocido, que ya tiene su límite, no.
     */
    public function test_successful_logins_do_not_use_up_the_address(): void
    {
        $browser = $this->knownBrowser();

        foreach (range(1, 35) as $number) {
            $this->logIn();
            $this->assertAuthenticatedAs($this->ana);
            $this->post('/logout');
        }

        $this->withCookie(self::COOKIE, $browser)->failToLogIn(4);
        $this->withCookie(self::COOKIE, 'otro');

        foreach (range(1, 29) as $number) {
            $this->logIn("persona{$number}@example.com");
        }
        $this->logIn();
        $this->assertAuthenticatedAs($this->ana);
    }

    /**
     * Insistir con una cuenta en espera no gasta los intentos de la dirección: no se revisó ninguna contraseña.
     */
    public function test_a_locked_account_does_not_use_up_the_address(): void
    {
        $this->failToLogIn(40);

        $this->logIn(User::factory()->create()->email);
        $this->assertAuthenticated();
    }

    /**
     * Con la dirección en espera, los intentos no gastan los de la cuenta.
     */
    public function test_a_blocked_address_does_not_use_up_the_account(): void
    {
        foreach (range(1, 30) as $number) {
            $this->logIn("persona{$number}@example.com");
        }
        foreach (range(1, 5) as $number) {
            $this->logIn(password: 'incorrecta');
        }

        $this->fromAddress('203.0.113.7')->logIn();
        $this->assertAuthenticatedAs($this->ana);
    }

    /**
     * Quien olvidó su contraseña y agotó los intentos entra con la nueva apenas se la dan, también desde su
     * propio navegador.
     */
    public function test_a_new_password_from_the_administrator_ends_the_wait(): void
    {
        $browser = $this->knownBrowser();
        $this->failRounds(3);
        $this->withCookie(self::COOKIE, $browser);
        $this->failRounds(3);
        $this->assertLocked($this->logIn(), '57 minutos');

        $this->actingAs(User::factory()->admin()->create())
            ->put("/admin/usuarios/{$this->ana->id}/contrasena", ['password' => 'Nueva-clave-2026', 'password_confirmation' => 'Nueva-clave-2026'])
            ->assertSessionHasNoErrors();
        $this->post('/logout');

        $this->logIn(password: 'Nueva-clave-2026');
        $this->assertAuthenticatedAs($this->ana);
    }

    /**
     * Quien cambia su propia contraseña sigue en un navegador conocido; los demás dejan de serlo.
     */
    public function test_changing_your_own_password_keeps_this_browser_known(): void
    {
        $old = $this->knownBrowser();
        $new = $this->actingAs($this->ana)
            ->put('/mi-contrasena', ['current_password' => 'password', 'password' => 'Nueva-clave-2026', 'password_confirmation' => 'Nueva-clave-2026'])
            ->assertSessionHasNoErrors()
            ->getCookie(self::COOKIE)
            ->getValue();
        $this->post('/logout');
        $this->failToLogIn(5);

        $this->withCookie(self::COOKIE, $old);
        $this->assertLocked($this->logIn(password: 'Nueva-clave-2026'), '1 minuto');

        $this->withCookie(self::COOKIE, $new)->logIn(password: 'Nueva-clave-2026');
        $this->assertAuthenticatedAs($this->ana);
    }

    /**
     * La contraseña correcta de una cuenta desactivada no es una falla.
     */
    public function test_the_right_password_of_an_inactive_account_does_not_count(): void
    {
        $this->ana->forceFill(['is_active' => false])->save();

        foreach (range(1, 7) as $number) {
            $this->logIn()->assertSessionHasErrors(['email' => __('auth.inactive')]);
        }
    }

    /**
     * Cada espera queda anotada una vez en el registro del sistema, sin el correo escrito ni la contraseña.
     */
    public function test_each_lock_is_logged_once(): void
    {
        Log::spy();
        $browser = $this->knownBrowser();

        $this->failToLogIn(4);
        Log::shouldNotHaveReceived('warning');

        $this->failToLogIn();
        foreach (range(1, 3) as $number) {
            $this->logIn(password: 'incorrecta');
        }
        $this->assertLogged(1, ['account' => $this->ana->id, 'address' => '127.0.0.1', 'known_browser' => false, 'seconds' => 60]);

        foreach (range(1, 5) as $number) {
            $this->logIn('nadie@example.com');
        }
        $this->assertLogged(1, ['account' => null, 'address' => '127.0.0.1', 'known_browser' => false, 'seconds' => 60]);

        $this->withCookie(self::COOKIE, $browser)->failToLogIn(5);
        $this->assertLogged(1, ['account' => $this->ana->id, 'address' => '127.0.0.1', 'known_browser' => true, 'seconds' => 60]);
    }

    /**
     * El quinto intento, si es el correcto, entra: no hay espera ni aviso.
     */
    public function test_the_fifth_attempt_can_be_the_right_one(): void
    {
        Log::spy();
        $this->failToLogIn(4);

        $this->logIn();

        $this->assertAuthenticatedAs($this->ana);
        Log::shouldNotHaveReceived('warning');
        $this->post('/logout');
        $this->logIn(password: 'incorrecta')->assertSessionHasErrors(['email' => self::FAILED]);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function assertLogged(int $times, array $context): void
    {
        Log::shouldHaveReceived('warning')
            ->with('Ingreso en espera por intentos fallidos.', $context)
            ->times($times);
    }

    private function assertLocked(TestResponse $response, string $wait): void
    {
        $this->assertGuest();

        $this->assertSame("Demasiados intentos fallidos. Vuelve a intentarlo en {$wait}. ".self::FORGOT, $this->errorOf($response));
    }

    private function errorOf(TestResponse $response): string
    {
        return $response->assertSessionHasErrors('email')->baseResponse->getSession()->get('errors')->first('email');
    }

    /**
     * Lo que guarda un navegador después de entrar con esa cuenta.
     */
    private function knownBrowser(?User $account = null): string
    {
        $browser = $this->logIn(($account ?? $this->ana)->email)->getCookie(self::COOKIE)->getValue();
        $this->post('/logout');

        return $browser;
    }

    /**
     * Desde otra dirección de internet.
     */
    private function fromAddress(string $address): static
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $address]);
    }

    /**
     * Fallas de a 5, esperando el minuto entre unas y otras.
     */
    private function failRounds(int $rounds): void
    {
        foreach (range(1, $rounds) as $round) {
            $this->failToLogIn(5);
            $this->travel(1)->minutes();
            $this->travel(1)->seconds();
        }
    }

    private function failToLogIn(int $times = 1, string $email = 'ana@example.com'): void
    {
        foreach (range(1, $times) as $number) {
            $this->logIn($email, 'incorrecta');
        }
    }

    private function logIn(string $email = 'ana@example.com', string $password = 'password'): TestResponse
    {
        return $this->post('/login', ['email' => $email, 'password' => $password]);
    }
}
