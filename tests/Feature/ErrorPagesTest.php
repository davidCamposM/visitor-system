<?php

namespace Tests\Feature;

use App\Models\User;
use Closure;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * Páginas de error en español, en vez de las de Laravel. Cada una dice qué pasó en palabras simples y cómo
 * seguir, sin detalles técnicos.
 *
 * También: si la sesión vence (dos horas sin usar el sistema) y la persona envía un formulario,
 * Laravel la lleva a la entrada; la entrada le dice por qué y que lo enviado no se guardó.
 */
class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Los títulos de las páginas de Laravel, que ya no deben aparecer.
     */
    private const LARAVEL_TITLES = ['Not Found', 'Forbidden', 'Unauthorized', 'Page Expired', 'Too Many Requests', 'Server Error', 'Service Unavailable', 'Method Not Allowed', 'Bad Request'];

    protected function setUp(): void
    {
        parent::setUp();

        // Respuestas a pedido para los errores que el recorrido normal no produce. Laravel los
        // convierte en las páginas de error como a cualquier otro.
        Route::get('/prueba/vencida', fn () => throw new TokenMismatchException);
        Route::get('/prueba/mantenimiento', fn () => abort(503));
        Route::get('/prueba/falla', fn () => throw new RuntimeException('SQLSTATE[42S02]: tabla visits_secreta no existe'));
    }

    /**
     * Cada error, cómo se produce, su título y una frase de su explicación.
     *
     * @return array<string, array{Closure(self): TestResponse, int, string, string}>
     */
    public static function errors(): array
    {
        return [
            'sin permiso' => [
                fn (self $test) => $test->actingAs(User::factory()->teacher()->create())->get('/admin/usuarios'),
                403, 'No tienes permiso para ver esta página', 'Tu cuenta no tiene acceso a esta página.',
            ],
            'dirección que no existe' => [
                fn (self $test) => $test->get('/visitas-perdidas'),
                404, 'No encontramos esta página', 'Puede que la dirección esté mal escrita',
            ],
            'visita que no existe' => [
                fn (self $test) => $test->actingAs(User::factory()->teacher()->create())->get('/visitas/999999'),
                404, 'No encontramos esta página', 'o que lo que buscas ya no exista',
            ],
            'acción que no existe en esa dirección' => [
                fn (self $test) => $test->actingAs(User::factory()->teacher()->create())->get('/logout'),
                405, 'No se pudo completar lo que pediste', 'La dirección no sirve para esta acción.',
            ],
            'texto que no se puede leer' => [
                fn (self $test) => $test->get('/login?volver=%FF'),
                400, 'No se pudo leer lo que se envió', 'No se guardó nada.',
            ],
            'página vencida' => [
                fn (self $test) => $test->get('/prueba/vencida'),
                419, 'La página venció', 'lo que enviaste no se guardó',
            ],
            'demasiados intentos' => [
                fn (self $test) => $test->tooManyPasswordChanges(),
                429, 'Demasiados intentos', 'Espera un minuto y vuelve a intentarlo.',
            ],
            'falla del sistema' => [
                fn (self $test) => $test->inProduction(fn () => $test->get('/prueba/falla')),
                500, 'Algo falló en el sistema', 'No es por algo que hayas hecho.',
            ],
            'mantenimiento' => [
                fn (self $test) => $test->get('/prueba/mantenimiento'),
                503, 'El sistema está en mantenimiento', 'Vuelve a intentarlo en unos minutos.',
            ],
        ];
    }

    /**
     * Cada error, cómo se produce y su código.
     *
     * @return array<string, array{Closure(self): TestResponse, int}>
     */
    public static function errorStatuses(): array
    {
        return array_map(fn (array $error): array => [$error[0], $error[1]], self::errors());
    }

    /**
     * La página está en español, con el diseño del sistema (logo y versión), dice qué pasó, da el
     * código del error para avisar a la administración y no muestra el texto de Laravel.
     *
     * @param  Closure(self): TestResponse  $request
     */
    #[DataProvider('errors')]
    public function test_each_error_page_says_in_spanish_what_happened(Closure $request, int $status, string $title, string $explanation): void
    {
        $response = $request($this)->assertStatus($status);
        $page = $this->html($response);

        $this->assertSame('es', $page->documentElement->getAttribute('lang'));
        $this->assertSame("{$title} | ".config('app.name'), $page->title);
        $this->assertSame($title, trim($page->querySelector('main h1')->textContent));
        $this->assertStringContainsString($explanation, $this->text($page->querySelector('main')));
        $this->assertStringContainsString("Código del error: {$status}.", $this->text($page->querySelector('main')));
        $this->assertNotNull($page->querySelector('img[alt="Universidad de Concepción"]'), 'Sin el diseño del sistema.');
        $response->assertSee('Versión '.config('app.version'));

        foreach (self::LARAVEL_TITLES as $laravelTitle) {
            $response->assertDontSee($laravelTitle);
        }
    }

    /**
     * Cada página ofrece cómo seguir: ir a la página principal, que lleva a cada cuenta a la suya
     * (o a la entrada, sin sesión). En mantenimiento no, porque tampoco abriría.
     *
     * @param  Closure(self): TestResponse  $request
     */
    #[DataProvider('errorStatuses')]
    public function test_each_error_page_offers_a_way_forward(Closure $request, int $status): void
    {
        $links = $this->html($request($this))->querySelectorAll('main a[href="'.route('home').'"]');

        $this->assertCount($status === 503 ? 0 : 1, $links);

        if ($status !== 503) {
            $this->assertSame('Ir a la página principal', trim($links->item(0)->textContent));
        }
    }

    /**
     * Las páginas de error cumplen la política de contenido: sus estilos y scripts llevan la marca de la
     * respuesta. Sin ella se verían sin formato.
     *
     * @param  Closure(self): TestResponse  $request
     */
    #[DataProvider('errorStatuses')]
    public function test_each_error_page_works_with_the_content_policy(Closure $request, int $status): void
    {
        $response = $request($this)->assertStatus($status);
        $policy = (string) $response->headers->get('Content-Security-Policy');
        $this->assertMatchesRegularExpression("/'nonce-([^']+)'/", $policy);
        preg_match("/'nonce-([^']+)'/", $policy, $nonce);

        $tags = $this->html($response)->querySelectorAll('script, style');
        $this->assertGreaterThanOrEqual(2, $tags->length);

        foreach ($tags as $tag) {
            $this->assertSame($nonce[1], $tag->getAttribute('nonce'), "<{$tag->localName}> sin la marca de esta respuesta.");
        }
    }

    /**
     * Un "no" con motivo propio lo muestra (por ejemplo, al administrador que intenta desactivarse).
     * Un "no" sin motivo no muestra el texto en inglés de Laravel.
     */
    public function test_a_denial_shows_its_own_reason_but_never_the_english_default(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->patch("/admin/usuarios/{$admin->id}/desactivar")
            ->assertForbidden()
            ->assertSee('No puedes desactivar tu propia cuenta.');

        $this->actingAs(User::factory()->teacher()->create())
            ->get('/admin/usuarios')
            ->assertForbidden()
            ->assertDontSee('This action is unauthorized.');
    }

    /**
     * Sin detalles técnicos: ni el mensaje de la falla (que puede nombrar tablas o archivos) ni el
     * modelo que no se encontró.
     */
    public function test_error_pages_never_show_technical_details(): void
    {
        $this->inProduction(fn () => $this->get('/prueba/falla'))
            ->assertStatus(500)
            ->assertDontSee('SQLSTATE')
            ->assertDontSee('visits_secreta');

        $this->actingAs(User::factory()->teacher()->create())
            ->get('/visitas/999999')
            ->assertNotFound()
            ->assertDontSee('No query results')
            ->assertDontSee('App\\Models', false);
    }

    /**
     * La sesión venció y la persona envía un formulario (por ejemplo, la visita que estaba
     * registrando): llega a la entrada con el motivo, y al volver a ingresar sigue en el formulario.
     */
    public function test_sending_a_form_after_the_session_expired_explains_it_on_the_login_page(): void
    {
        $teacher = User::factory()->teacher()->create();

        $this->from('/visitas/registrar')
            ->post('/visitas', ['visitor_name' => 'Persona escrita antes de vencer'])
            ->assertRedirect('/login')
            ->assertSessionHas('status', 'Tu sesión se cerró por inactividad y lo que enviaste no se guardó. Vuelve a ingresar para hacerlo de nuevo.');

        $this->get('/login')->assertSee('Tu sesión se cerró por inactividad y lo que enviaste no se guardó.');

        $this->post('/login', ['email' => $teacher->email, 'password' => 'password'])
            ->assertRedirect('/visitas/registrar');
        $this->assertDatabaseCount('visits', 0);
    }

    /**
     * Si lo que se envió era "Cerrar sesión", se dice que ya estaba cerrada.
     */
    public function test_signing_out_after_the_session_expired_says_it_was_already_closed(): void
    {
        $this->post('/logout')
            ->assertRedirect('/login')
            ->assertSessionHas('status', 'Tu sesión ya se había cerrado por inactividad.');
    }

    /**
     * Abrir una página sin sesión lleva a la entrada sin ese mensaje: puede ser la primera visita.
     */
    public function test_opening_a_page_without_a_session_goes_to_the_login_without_a_message(): void
    {
        $this->get('/mis-visitas')
            ->assertRedirect('/login')
            ->assertSessionMissing('status');
    }

    /**
     * "Mi contraseña" admite 6 intentos por minuto: el séptimo recibe 429.
     */
    public function tooManyPasswordChanges(): TestResponse
    {
        $this->actingAs(User::factory()->teacher()->create());

        foreach (range(1, 6) as $attempt) {
            $this->put('/mi-contrasena', ['current_password' => 'no-es-la-clave']);
        }

        return $this->put('/mi-contrasena', ['current_password' => 'no-es-la-clave']);
    }

    /**
     * Una respuesta con APP_DEBUG apagado, como en producción: sin la página de diagnóstico.
     *
     * @param  Closure(): TestResponse  $request
     */
    public function inProduction(Closure $request): TestResponse
    {
        Exceptions::fake();
        config(['app.debug' => false]);

        return $request();
    }

    private function html(TestResponse $response): HTMLDocument
    {
        return HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
    }

    private function text(?object $element): string
    {
        return preg_replace('/\s+/', ' ', (string) $element?->textContent);
    }
}
