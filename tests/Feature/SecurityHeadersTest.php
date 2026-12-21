<?php

namespace Tests\Feature;

use App\Actions\DeleteVisit;
use App\Models\User;
use App\Models\Visit;
use Closure;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * RNF-01 (paso 8.4): cabeceras de seguridad. Cada respuesta del sistema le dice al navegador que
 * ejecute solo el código del propio sistema (Content-Security-Policy), que ningún otro sitio puede
 * mostrarlo dentro de un marco (para engañar a alguien con clics), que no adivine el tipo de un
 * archivo, que no avise a otros sitios desde qué página se llegó a ellos, y que no guarde ninguna
 * página: en un computador compartido, quien llega después no ve con "Atrás" las visitas de quien
 * cerró su sesión.
 */
class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Las cabeceras fijas, iguales en todas las respuestas.
     */
    private const HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'DENY',
        'Referrer-Policy' => 'same-origin',
        'Cross-Origin-Opener-Policy' => 'same-origin',
        'Cross-Origin-Resource-Policy' => 'same-origin',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
    ];

    /**
     * Las direcciones GET que no son páginas: la principal lleva a la de cada rol, y las otras dos
     * entregan el Excel.
     */
    private const NOT_PAGES = ['home', 'visits.export', 'visits.teachers.export'];

    /**
     * Archivo con el que Vite avisa que sirve los estilos y scripts en desarrollo (`npm run dev`).
     */
    private string $hotFile;

    protected function setUp(): void
    {
        parent::setUp();

        // Las pruebas no dependen de si `npm run dev` está corriendo en el equipo.
        $this->hotFile = sys_get_temp_dir().'/sistema-visitas-vite-hot-'.getmypid();
        File::delete($this->hotFile);
        Vite::useHotFile($this->hotFile);
    }

    protected function tearDown(): void
    {
        File::delete($this->hotFile);

        parent::tearDown();
    }

    /**
     * Respuestas de cada tipo: página, redirección, descarga y errores.
     *
     * @return array<string, array{Closure(self): TestResponse, int}>
     */
    public static function responses(): array
    {
        return [
            'la entrada' => [fn (self $test) => $test->get('/login'), 200],
            'una página con datos' => [fn (self $test) => $test->actingAs(User::factory()->teacher()->create())->get('/mis-visitas'), 200],
            'una redirección' => [fn (self $test) => $test->actingAs(User::factory()->teacher()->create())->get('/'), 302],
            'un formulario con errores' => [fn (self $test) => $test->post('/login', ['email' => 'nadie@example.com', 'password' => 'no-es-la-clave']), 302],
            'la descarga del Excel' => [fn (self $test) => tap(
                $test->actingAs(User::factory()->teacher()->create())->get('/mis-visitas/excel'),
                fn (TestResponse $response) => File::delete($response->baseResponse->getFile()->getPathname()),
            ), 200],
            'una página sin permiso' => [fn (self $test) => $test->actingAs(User::factory()->teacher()->create())->get('/admin/usuarios'), 403],
            'una página que no existe' => [fn (self $test) => $test->get('/no-existe'), 404],
        ];
    }

    /**
     * @param  Closure(self): TestResponse  $request
     */
    #[DataProvider('responses')]
    public function test_every_response_carries_the_security_headers(Closure $request, int $status): void
    {
        $response = $request($this)->assertStatus($status);

        foreach (self::HEADERS as $name => $value) {
            $response->assertHeader($name, $value);
        }

        $this->assertSame(["'none'"], $this->policyOf($response)['frame-ancestors'] ?? null);
    }

    /**
     * Ninguna respuesta queda guardada en el navegador: con "Atrás" se vuelve a pedir la página, y
     * sin sesión el sistema lleva a la entrada en vez de mostrar los datos de quien salió.
     *
     * @param  Closure(self): TestResponse  $request
     */
    #[DataProvider('responses')]
    public function test_no_response_is_kept_by_the_browser(Closure $request, int $status): void
    {
        $response = $request($this)->assertStatus($status);

        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'), 'Cache-Control: '.$response->headers->get('Cache-Control'));
        $this->assertTrue($response->headers->hasCacheControlDirective('private'), 'Cache-Control: '.$response->headers->get('Cache-Control'));
    }

    /**
     * Solo se ejecutan los scripts y estilos del propio sistema: los archivos del sitio y los que
     * llevan la marca (nonce) de esa respuesta. Sin 'unsafe-inline' ni otros sitios: un script que
     * alguien lograra meter en una página no se ejecuta. Tampoco se cargan plugins, se cambia la
     * dirección base de los enlaces ni se envían formularios a otro sitio.
     */
    public function test_the_content_policy_only_lets_the_system_own_code_run(): void
    {
        $response = $this->get('/login')->assertOk();
        $nonce = $this->nonceOf($response);

        $this->assertEquals([
            'default-src' => ["'self'"],
            'script-src' => ["'self'", "'nonce-{$nonce}'"],
            'style-src' => ["'self'", "'nonce-{$nonce}'"],
            'object-src' => ["'none'"],
            'base-uri' => ["'none'"],
            'form-action' => ["'self'"],
            'frame-ancestors' => ["'none'"],
        ], $this->policyOf($response));

        // Imposible de adivinar.
        $this->assertGreaterThanOrEqual(32, strlen($nonce));
    }

    /**
     * La marca cambia en cada respuesta: una copiada de una página no sirve en otra.
     */
    public function test_each_response_has_its_own_nonce(): void
    {
        $this->assertNotSame($this->nonceOf($this->get('/login')), $this->nonceOf($this->get('/login')));
    }

    /**
     * Cada página del sistema, por quien la ve.
     *
     * @return array<string, array{string, Closure(array<string, mixed>): array{?User, array<string, mixed>}}>
     */
    public static function pages(): array
    {
        return [
            'Entrada' => ['login', fn (array $w) => [null, []]],
            'Mis visitas' => ['visits.mine', fn (array $w) => [$w['teacher'], []]],
            'Registrar visita' => ['visits.create', fn (array $w) => [$w['authority'], []]],
            'Detalle de una visita' => ['visits.show', fn (array $w) => [$w['teacher'], ['visit' => $w['visit']]]],
            'Editar una visita' => ['visits.edit', fn (array $w) => [$w['teacher'], ['visit' => $w['visit']]]],
            'Eliminar una visita' => ['visits.delete', fn (array $w) => [$w['teacher'], ['visit' => $w['visit']]]],
            'Mi contraseña' => ['password.edit', fn (array $w) => [$w['teacher'], []]],
            'Visitas de docentes' => ['visits.teachers', fn (array $w) => [$w['authority'], []]],
            'Todas las visitas' => ['admin.visits.index', fn (array $w) => [$w['admin'], []]],
            'Visitas eliminadas' => ['admin.deleted-visits.index', fn (array $w) => [$w['admin'], []]],
            'Reasignar una visita' => ['visits.reassign', fn (array $w) => [$w['admin'], ['visit' => $w['visit']]]],
            'Cuentas' => ['admin.users.index', fn (array $w) => [$w['admin'], []]],
            'Crear cuenta' => ['admin.users.create', fn (array $w) => [$w['admin'], []]],
            'Editar una cuenta' => ['admin.users.edit', fn (array $w) => [$w['admin'], ['user' => $w['teacher']]]],
        ];
    }

    /**
     * Cada página funciona con la política: sus scripts y estilos llevan la marca de esa respuesta,
     * y no hay código ni estilos escritos dentro de las etiquetas (onclick="…", style="…",
     * href="javascript:…"), que el navegador bloquearía.
     *
     * @param  Closure(array<string, mixed>): array{?User, array<string, mixed>}  $page
     */
    #[DataProvider('pages')]
    public function test_every_page_runs_only_code_marked_with_its_nonce(string $route, Closure $page): void
    {
        [$user, $parameters] = $page($this->world());

        if ($user !== null) {
            $this->actingAs($user);
        }

        $response = $this->get(route($route, $parameters))->assertOk();
        $nonce = $this->nonceOf($response);
        $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);

        $tags = $document->querySelectorAll('script, style');
        $this->assertGreaterThanOrEqual(2, $tags->length, 'La página carga al menos los estilos de la letra y el script del sistema.');

        foreach ($tags as $tag) {
            $this->assertSame($nonce, $tag->getAttribute('nonce'), "<{$tag->localName}> sin la marca de esta respuesta.");
        }

        foreach ($document->querySelectorAll('*') as $element) {
            foreach ($element->attributes as $attribute) {
                $where = "<{$element->localName} {$attribute->name}=\"{$attribute->value}\">";

                $this->assertStringStartsNotWith('on', $attribute->name, "Código dentro de una etiqueta: {$where}");
                $this->assertNotSame('style', $attribute->name, "Estilo dentro de una etiqueta: {$where}");
                $this->assertStringStartsNotWith('javascript:', strtolower(trim($attribute->value)), "Código en un enlace: {$where}");
            }
        }
    }

    /**
     * La lista de páginas de arriba tiene todas las del sistema: una página nueva hace fallar esta
     * prueba hasta agregarla.
     */
    public function test_the_page_list_covers_every_page_of_the_system(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route) => in_array('GET', $route->methods(), true))
            ->map(fn (RoutingRoute $route) => $route->getName() ?? $route->uri())
            ->reject(fn (string $name) => in_array($name, self::NOT_PAGES, true))
            ->values()
            ->all();

        $this->assertEqualsCanonicalizing(array_column(self::pages(), 0), $routes);
    }

    /**
     * Con `npm run dev`, los estilos y scripts llegan desde el servidor de Vite y se cambian en vivo,
     * sin la marca: la política se omite en ese modo, que solo existe en el equipo de desarrollo. Las
     * demás cabeceras siguen.
     */
    public function test_while_vite_serves_the_files_in_development_the_content_policy_is_left_out(): void
    {
        File::put($this->hotFile, 'http://localhost:5173');

        $this->get('/login')
            ->assertOk()
            ->assertHeaderMissing('Content-Security-Policy')
            ->assertHeader('X-Frame-Options', 'DENY');
    }

    /**
     * La página de diagnóstico de errores de Laravel (solo con APP_DEBUG activo, nunca en
     * producción) trae su propio código sin la marca: ahí se omite la política, para que se pueda
     * leer. Las páginas de error del sistema (paso 8.5) la llevan siempre, y en producción un error
     * 500 también.
     */
    public function test_the_debug_page_still_works_and_production_errors_keep_the_policy(): void
    {
        Exceptions::fake();
        Route::get('/prueba-de-falla', fn () => throw new RuntimeException('Falla de prueba.'));
        Route::get('/prueba-de-mantenimiento', fn () => abort(503));

        config(['app.debug' => true]);
        $this->get('/prueba-de-falla')
            ->assertStatus(500)
            ->assertHeaderMissing('Content-Security-Policy')
            ->assertHeader('X-Frame-Options', 'DENY');

        // Un error con página propia del sistema (aquí, mantenimiento) no es la de diagnóstico.
        $this->assertArrayHasKey('script-src', $this->policyOf($this->get('/prueba-de-mantenimiento')->assertStatus(503)));

        config(['app.debug' => false]);
        $response = $this->get('/prueba-de-falla')->assertStatus(500);
        $this->assertArrayHasKey('script-src', $this->policyOf($response));
    }

    /**
     * Cuentas de los tres roles, una visita del docente y otra eliminada (para que "Visitas
     * eliminadas" muestre su tabla).
     *
     * @return array<string, mixed>
     */
    private function world(): array
    {
        $teacher = User::factory()->teacher()->create();
        $authority = User::factory()->authority()->create();
        $admin = User::factory()->admin()->create();
        $visit = Visit::factory()->create(['responsible_id' => $teacher->id]);
        app(DeleteVisit::class)->handle($admin, Visit::factory()->create(['responsible_id' => $teacher->id]));

        return compact('teacher', 'authority', 'admin', 'visit');
    }

    /**
     * La política de contenido de la respuesta: cada directiva con sus valores.
     *
     * @return array<string, list<string>>
     */
    private function policyOf(TestResponse $response): array
    {
        $header = $response->headers->get('Content-Security-Policy');
        $this->assertNotNull($header, 'Falta la política de contenido (Content-Security-Policy).');

        $policy = [];

        foreach (array_filter(array_map(trim(...), explode(';', $header))) as $directive) {
            $values = preg_split('/\s+/', $directive);
            $policy[array_shift($values)] = $values;
        }

        return $policy;
    }

    /**
     * La marca (nonce) de la respuesta, según su política.
     */
    private function nonceOf(TestResponse $response): string
    {
        $nonces = preg_grep("/^'nonce-[A-Za-z0-9+\\/=_-]+'$/", $this->policyOf($response)['script-src'] ?? []);
        $this->assertCount(1, $nonces, 'La política no trae una marca (nonce) para los scripts.');

        return substr((string) reset($nonces), strlen("'nonce-"), -1);
    }
}
