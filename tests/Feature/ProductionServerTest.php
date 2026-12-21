<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

/**
 * RNF-01 (paso 9.2): el sistema en el servidor de la Facultad, en https://<sitio>/visitas.
 *  - El servidor no lleva de http a https por su cuenta (comprobado el 21-12-2026): lo hace el
 *    sistema cuando su dirección (APP_URL) es https, antes de abrir una sesión.
 *  - La cookie de la sesión solo viaja por HTTPS y solo dentro de /visitas, sin depender de que el
 *    `.env` lo diga: se deduce de APP_URL.
 *  - Dentro de la subcarpeta, los enlaces, formularios, redirecciones, estilos y la letra llevan
 *    /visitas.
 */
class ProductionServerTest extends TestCase
{
    use RefreshDatabase;

    private const APP_URL = 'https://facultad.example/visitas';

    /**
     * Lo que Apache le entrega a PHP cuando el `index.php` está en la carpeta pública /visitas.
     */
    private const IN_SUBFOLDER = [
        'SCRIPT_NAME' => '/visitas/index.php',
        'SCRIPT_FILENAME' => '/srv/www/visitas/index.php',
        'PHP_SELF' => '/visitas/index.php',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => self::APP_URL]);
        $this->withServerVariables(self::IN_SUBFOLDER);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function httpAddresses(): array
    {
        return [
            // Sin la barra final, Apache primero agrega la barra (la carpeta existe) y luego llega aquí.
            'la raíz del sistema' => ['http://facultad.example/visitas/', 'https://facultad.example/visitas'],
            'la entrada' => ['http://facultad.example/visitas/login', 'https://facultad.example/visitas/login'],
            'una página con datos' => ['http://facultad.example/visitas/mis-visitas?page=2', 'https://facultad.example/visitas/mis-visitas?page=2'],
            'una dirección que no existe' => ['http://facultad.example/visitas/no-existe', 'https://facultad.example/visitas/no-existe'],
        ];
    }

    #[DataProvider('httpAddresses')]
    public function test_http_leads_to_the_same_page_with_https(string $http, string $https): void
    {
        $response = $this->getExactly($http)->assertStatus(301)->assertRedirect($https);

        // Nada viaja sin cifrar: ni la cookie de la sesión ni la de los formularios.
        $this->assertSame([], $response->headers->getCookies());
        $response->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_a_form_sent_over_http_is_not_processed(): void
    {
        $user = User::factory()->teacher()->create();

        $this->post('http://facultad.example/visitas/login', ['email' => $user->email, 'password' => 'password'])
            ->assertStatus(308)
            ->assertRedirect('https://facultad.example/visitas/login');

        $this->assertGuest();
    }

    public function test_the_redirect_uses_the_system_address_not_the_one_the_browser_sent(): void
    {
        $this->getExactly('http://otro-sitio.example/visitas/login')
            ->assertRedirect('https://facultad.example/visitas/login');
    }

    public function test_https_pages_open_normally(): void
    {
        $this->get('https://facultad.example/visitas/login')->assertOk();
    }

    public function test_without_an_https_address_nothing_is_redirected(): void
    {
        // Como en el computador de desarrollo y en la base de pruebas.
        config(['app.url' => 'http://localhost:8000']);
        $this->withServerVariables([]);

        $this->get('http://localhost:8000/login')->assertOk();
    }

    public function test_the_session_cookies_only_travel_over_https_and_inside_the_system(): void
    {
        config(['session.path' => '/visitas', 'session.secure' => true]);

        $cookies = $this->cookiesOf($this->get('https://facultad.example/visitas/login')->assertOk());

        $this->assertEqualsCanonicalizing([config('session.cookie'), 'XSRF-TOKEN'], array_keys($cookies));

        foreach ($cookies as $name => $cookie) {
            $this->assertSame('/visitas', $cookie->getPath(), $name);
            $this->assertTrue($cookie->isSecure(), $name);
            $this->assertSame('lax', $cookie->getSameSite(), $name);
        }

        // JavaScript no puede leer la cookie de la sesión.
        $this->assertTrue($cookies[config('session.cookie')]->isHttpOnly());
    }

    /**
     * @return array<string, array{array<string, string>, string, bool}>
     */
    public static function sessionEnvironments(): array
    {
        return [
            'servidor de la Facultad' => [['APP_URL' => 'https://facultad.example/visitas'], '/visitas', true],
            'dirección con barra final' => [['APP_URL' => 'https://facultad.example/visitas/'], '/visitas', true],
            'computador de desarrollo' => [['APP_URL' => 'http://localhost:8000'], '/', false],
            'sin dirección' => [[], '/', false],
            'el .env manda si lo dice' => [
                ['APP_URL' => 'https://facultad.example/visitas', 'SESSION_PATH' => '/', 'SESSION_SECURE_COOKIE' => 'false'],
                '/', false,
            ],
        ];
    }

    /**
     * @param  array<string, string>  $env
     */
    #[DataProvider('sessionEnvironments')]
    public function test_the_session_cookie_settings_follow_the_system_address(array $env, string $path, bool $secure): void
    {
        $config = $this->sessionConfigWith($env);

        $this->assertSame($path, $config['path']);
        $this->assertSame($secure, $config['secure']);
    }

    public function test_the_login_page_points_inside_the_subfolder(): void
    {
        $html = $this->get('https://facultad.example/visitas/login')->assertOk()->getContent();

        $this->assertStringContainsString('action="https://facultad.example/visitas/login"', $html);

        // Estilos, JavaScript y letra (la precarga de @fonts) salen de /visitas/build.
        preg_match_all('/(?:href|src)="([^"]+\.(?:css|js|woff2))"/', $html, $assets);
        $this->assertNotEmpty($assets[1]);
        foreach ($assets[1] as $asset) {
            $this->assertStringStartsWith('https://facultad.example/visitas/build/assets/', $asset);
        }
        $this->assertMatchesRegularExpression('/rel="preload"[^>]*\.woff2/', $html);
    }

    public function test_login_and_redirects_stay_inside_the_subfolder_with_https(): void
    {
        $user = User::factory()->teacher()->create();

        $this->get('https://facultad.example/visitas/mis-visitas')
            ->assertRedirect('https://facultad.example/visitas/login');

        $this->post('https://facultad.example/visitas/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('https://facultad.example/visitas/mis-visitas');

        $this->getExactly('https://facultad.example/visitas/')
            ->assertRedirect('https://facultad.example/visitas/mis-visitas');

        $this->get('https://facultad.example/visitas/mis-visitas')
            ->assertOk()
            ->assertSee('action="https://facultad.example/visitas/logout"', false)
            ->assertSee('href="https://facultad.example/visitas/visitas/registrar"', false);
    }

    /**
     * Pide la dirección tal cual, como la entrega Apache. El ayudante de las pruebas de Laravel le
     * quita la barra final, y sin ella la raíz /visitas/ no se reconoce como la subcarpeta.
     */
    private function getExactly(string $url): TestResponse
    {
        $request = Request::create($url, 'GET', server: self::IN_SUBFOLDER);

        return TestResponse::fromBaseResponse($this->app->make(HttpKernel::class)->handle($request), $request);
    }

    /**
     * @return array<string, Cookie>
     */
    private function cookiesOf(TestResponse $response): array
    {
        $cookies = [];

        foreach ($response->headers->getCookies() as $cookie) {
            $cookies[$cookie->getName()] = $cookie;
        }

        return $cookies;
    }

    /**
     * Lee config/session.php como lo haría Laravel con estas variables de entorno, y deja el
     * entorno como estaba.
     *
     * @param  array<string, string>  $env
     * @return array<string, mixed>
     */
    private function sessionConfigWith(array $env): array
    {
        $keys = ['APP_URL', 'SESSION_PATH', 'SESSION_SECURE_COOKIE'];
        $saved = [];

        foreach ($keys as $key) {
            $saved[$key] = [$_SERVER[$key] ?? null, $_ENV[$key] ?? null, getenv($key)];
            $this->setEnv($key, $env[$key] ?? null);
        }

        try {
            return require config_path('session.php');
        } finally {
            foreach ($saved as $key => [$server, $envValue, $putenv]) {
                $this->setEnv($key, null);
                if ($server !== null) {
                    $_SERVER[$key] = $server;
                }
                if ($envValue !== null) {
                    $_ENV[$key] = $envValue;
                }
                if ($putenv !== false) {
                    putenv("{$key}={$putenv}");
                }
            }
        }
    }

    private function setEnv(string $key, ?string $value): void
    {
        if ($value === null) {
            unset($_SERVER[$key], $_ENV[$key]);
            putenv($key);

            return;
        }

        $_SERVER[$key] = $_ENV[$key] = $value;
        putenv("{$key}={$value}");
    }
}
