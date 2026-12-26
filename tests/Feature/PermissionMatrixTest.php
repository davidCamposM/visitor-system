<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\Feature\Export\Concerns\ReadsExcelFiles;
use Tests\Feature\Visits\Concerns\BuildsVisitWorld;
use Tests\TestCase;

/**
 * RNF-01: la matriz de permisos completa, en un solo lugar. Cada rol hace exactamente lo que dice
 * el diseño (Fase 2), y ninguna ruta queda sin protección: si se agrega una, estas pruebas obligan
 * a declarar quién puede usarla.
 *
 * La regla de fondo, qué visitas ve cada cuenta, tiene además su matriz persona por persona y
 * visita por visita (VisibleToScopeTest, VisitDetailTest, EditVisitTest y VisitDeletionTest); aquí
 * cada acción se prueba con un caso de cada relación entre quien actúa y la visita.
 */
class PermissionMatrixTest extends TestCase
{
    use BuildsVisitWorld, ReadsExcelFiles, RefreshDatabase;

    /**
     * Rutas que trae Laravel y no son del sistema. Ninguna: ni el estado del servidor (/up), que carga
     * código de otro sitio, ni los archivos con enlace firmado (storage/{path}), que no se usan.
     */
    private const FRAMEWORK_ROUTES = [];

    /**
     * Rutas sin permiso propio (can:), abiertas a quien aún no entra (la entrada) o a cualquier cuenta:
     * salir, la pantalla principal (lleva a cada rol a la suya), la propia contraseña y "Seguir conectado"
     * (renueva la propia sesión).
     */
    private const OPEN_TO_ANY_ACCOUNT = [
        'GET /login', 'POST /login', 'POST /logout', 'GET /', 'GET /mi-contrasena', 'PUT /mi-contrasena',
        'POST /sesion/extender',
    ];

    /**
     * Quién actúa en cada columna de la matriz.
     */
    private const ROLES = ['docente' => 'ana', 'autoridad' => 'dean', 'administrador' => 'admin'];

    /**
     * La visita de cada relación, según quién actúa. "De otra autoridad" es, para el docente,
     * cualquier autoridad; el administrador no tiene visitas propias (no puede ser responsable).
     */
    private const VISIT_OF = [
        'propia' => ['ana' => 'de Ana', 'dean' => 'del Decano'],
        'de un docente' => ['ana' => 'de Beto', 'dean' => 'de Ana', 'admin' => 'de Ana'],
        'de otra autoridad' => ['ana' => 'del Decano', 'dean' => 'de la Vicedecana', 'admin' => 'de la Vicedecana'],
        'eliminada' => ['ana' => 'de Ana, eliminada', 'dean' => 'de Ana, eliminada', 'admin' => 'de Ana, eliminada'],
    ];

    private const NEW_PASSWORD = 'ClaveNueva2026';

    private const FORM_KEY = '0d4f6b1e-6c4e-4b2c-9a55-3f1f5c3a7b10';

    /**
     * La matriz del diseño (Fase 2). Acción => [método, dirección, docente, autoridad,
     * administrador]. «sí»: puede (y la acción surte efecto); «no»: 403 y nada cambia; «no existe»:
     * 404 para todos; null: no aplica.
     *
     * @return array<string, array{string, string, ?string, ?string, ?string}>
     */
    public static function matrix(): array
    {
        $matrix = [
            'ver "Mis visitas"' => ['GET', '/mis-visitas', 'sí', 'sí', 'no'],
            'descargar "Mis visitas" en Excel' => ['GET', '/mis-visitas/excel', 'sí', 'sí', 'no'],
            'ver "Visitas de docentes"' => ['GET', '/visitas-de-docentes', 'no', 'sí', 'no'],
            'descargar "Visitas de docentes" en Excel' => ['GET', '/visitas-de-docentes/excel', 'no', 'sí', 'no'],
            'ver "Todas las visitas"' => ['GET', '/admin/visitas', 'no', 'no', 'sí'],
            'ver "Visitas eliminadas"' => ['GET', '/admin/visitas-eliminadas', 'no', 'no', 'sí'],
            'abrir el registro de visitas' => ['GET', '/visitas/registrar', 'sí', 'sí', 'sí'],
            'registrar una visita' => ['POST', '/visitas', 'sí', 'sí', 'sí'],
        ];

        $byRelation = [
            'propia' => ['sí', 'sí', null],
            'de un docente' => ['no', 'sí', 'sí'],
            'de otra autoridad' => ['no', 'no', 'sí'],
            'eliminada' => ['no existe', 'no existe', 'no existe'],
        ];
        $visitActions = [
            'consultar' => ['GET', '/visitas/{visit}'],
            'abrir la edición de' => ['GET', '/visitas/{visit}/editar'],
            'tomar el turno para editar' => ['PUT', '/visitas/{visit}/turno'],
            'soltar el turno para editar' => ['DELETE', '/visitas/{visit}/turno'],
            'guardar cambios en' => ['PUT', '/visitas/{visit}'],
            'abrir la eliminación de' => ['GET', '/visitas/{visit}/eliminar'],
            'eliminar' => ['DELETE', '/visitas/{visit}'],
        ];
        foreach ($visitActions as $verb => [$method, $path]) {
            foreach ($byRelation as $relation => $expected) {
                $matrix["{$verb} una visita {$relation}"] = [$method, $path, ...$expected];
            }
        }

        // Reasignar el responsable: solo el administrador (Fase 2, Administración), sobre
        // cualquier visita no eliminada.
        $onlyTheAdmin = [
            'propia' => ['no', 'no', null],
            'de un docente' => ['no', 'no', 'sí'],
            'de otra autoridad' => ['no', 'no', 'sí'],
            'eliminada' => ['no existe', 'no existe', 'no existe'],
        ];
        $adminVisitActions = [
            'abrir la reasignación de' => ['GET', '/visitas/{visit}/reasignar'],
            'reasignar' => ['PUT', '/visitas/{visit}/reasignar'],
        ];
        foreach ($adminVisitActions as $verb => [$method, $path]) {
            foreach ($onlyTheAdmin as $relation => $expected) {
                $matrix["{$verb} una visita {$relation}"] = [$method, $path, ...$expected];
            }
        }

        // Restaurar: solo el administrador, y solo una visita eliminada; las demás no se
        // encuentran como eliminadas (404). A los otros roles se les niega sin decir si existe.
        $restore = [
            'propia' => ['no', 'no', null],
            'de un docente' => ['no', 'no', 'no existe'],
            'de otra autoridad' => ['no', 'no', 'no existe'],
            'eliminada' => ['no', 'no', 'sí'],
        ];
        foreach ($restore as $relation => $expected) {
            $matrix["restaurar una visita {$relation}"] = ['PATCH', '/visitas/{visit}/restaurar', ...$expected];
        }

        return $matrix + [
            'abrir el cambio de su contraseña' => ['GET', '/mi-contrasena', 'sí', 'sí', 'sí'],
            'cambiar su contraseña' => ['PUT', '/mi-contrasena', 'sí', 'sí', 'sí'],
            'ver las cuentas' => ['GET', '/admin/usuarios', 'no', 'no', 'sí'],
            'abrir la creación de cuentas' => ['GET', '/admin/usuarios/crear', 'no', 'no', 'sí'],
            'crear una cuenta' => ['POST', '/admin/usuarios', 'no', 'no', 'sí'],
            'abrir la edición de otra cuenta' => ['GET', '/admin/usuarios/{beto}/editar', 'no', 'no', 'sí'],
            'guardar cambios en otra cuenta' => ['PUT', '/admin/usuarios/{beto}', 'no', 'no', 'sí'],
            'restablecer la contraseña de otra cuenta' => ['PUT', '/admin/usuarios/{beto}/contrasena', 'no', 'no', 'sí'],
            'desactivar otra cuenta' => ['PATCH', '/admin/usuarios/{beto}/desactivar', 'no', 'no', 'sí'],
            'activar otra cuenta' => ['PATCH', '/admin/usuarios/{carla}/activar', 'no', 'no', 'sí'],
        ];
    }

    /**
     * Cada celda de la matriz es un caso: «acción, rol».
     *
     * @return array<string, array{string, string, string}>
     */
    public static function cells(): array
    {
        $cells = [];

        foreach (self::matrix() as $action => $row) {
            $expected = array_slice($row, 2);

            foreach (array_keys(self::ROLES) as $column => $role) {
                if ($expected[$column] !== null) {
                    $cells["{$action}, {$role}"] = [$action, $role, $expected[$column]];
                }
            }
        }

        return $cells;
    }

    #[DataProvider('cells')]
    public function test_each_role_does_exactly_what_the_design_allows(string $action, string $role, string $expected): void
    {
        $people = $this->world();
        $actor = $people[self::ROLES[$role]];
        [$method, $path] = self::matrix()[$action];
        $visit = $this->targetVisit($action, $actor, $people);
        $before = $this->snapshot();

        $response = $this->actingAs($actor)->call($method, $this->url($path, $people, $visit), $this->payload($action, $actor, $people, $visit));

        if ($expected !== 'sí') {
            $response->assertStatus($expected === 'no' ? 403 : 404);
            $this->assertSame($before, $this->snapshot(), 'Nada cambia.');

            return;
        }

        if ($method === 'GET') {
            $response->assertOk();

            // Una descarga se envía, como en el navegador: así se borra su archivo temporal.
            if ($response->baseResponse instanceof BinaryFileResponse) {
                $this->send($response);
            }

            return;
        }

        // El turno lo pide el navegador mientras se escribe: no lleva a otra página.
        str_contains($action, 'el turno') ? $response->assertSuccessful() : $response->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTookEffect($action, $actor, $people, $visit);
    }

    /**
     * Toda ruta pide iniciar sesión, salvo la entrada misma.
     */
    public function test_every_route_requires_signing_in_except_the_sign_in_itself(): void
    {
        $withoutLogin = array_values(array_filter(
            $this->appRoutes(),
            fn (Route $route) => ! in_array('auth', $route->gatherMiddleware(), true),
        ));

        $this->assertEqualsCanonicalizing(['GET /login', 'POST /login'], array_map($this->describe(...), $withoutLogin));
    }

    /**
     * Toda ruta declara quién puede usarla (can:, que pregunta a la Policy). Las que no, están
     * abiertas a cualquier cuenta a propósito; una ruta nueva sin permiso hace fallar esta prueba.
     */
    public function test_every_route_declares_who_may_use_it(): void
    {
        $withoutPolicy = array_values(array_filter(
            $this->appRoutes(),
            fn (Route $route) => $this->policyOf($route) === null,
        ));

        $this->assertEqualsCanonicalizing(self::OPEN_TO_ANY_ACCOUNT, array_map($this->describe(...), $withoutPolicy));
    }

    /**
     * Las rutas sobre una visita o una cuenta preguntan por ese registro, no solo por el rol: así
     * la Policy decide con la visita o la cuenta concreta (por ejemplo, su entorno).
     */
    public function test_routes_on_one_visit_or_account_ask_about_that_record(): void
    {
        $checked = 0;

        foreach ($this->appRoutes() as $route) {
            foreach (array_intersect(['visit', 'user'], $route->parameterNames()) as $parameter) {
                $this->assertMatchesRegularExpression("/^can:\\w+,{$parameter}$/", (string) $this->policyOf($route), $this->describe($route));
                $checked++;
            }
        }

        $this->assertSame(15, $checked, 'Rutas con una visita (10) o una cuenta (5).');
    }

    /**
     * Las únicas rutas ajenas al sistema son las de Laravel conocidas: si un paquete agrega otra,
     * hay que revisarla aquí.
     */
    public function test_the_only_framework_routes_are_the_known_ones(): void
    {
        $framework = array_filter(Router::getRoutes()->getRoutes(), fn (Route $route) => ! in_array($route, $this->appRoutes(), true));

        $this->assertEqualsCanonicalizing(self::FRAMEWORK_ROUTES, array_map($this->describe(...), array_values($framework)));
    }

    /**
     * Sin iniciar sesión, cada ruta protegida lleva a la entrada, y nada cambia.
     */
    public function test_guests_are_sent_to_sign_in_from_every_protected_route(): void
    {
        $people = $this->world();
        $before = $this->snapshot();

        foreach ($this->appRoutes() as $route) {
            if (in_array('auth', $route->gatherMiddleware(), true)) {
                $this->callRoute($route, $people)->assertRedirect(route('login'));
            }
        }

        $this->assertSame($before, $this->snapshot());
    }

    /**
     * Una cuenta desactivada con la sesión abierta la pierde en cualquier ruta, incluso la de
     * entrada, y no alcanza a cambiar nada.
     */
    public function test_a_deactivated_account_with_an_open_session_is_signed_out_everywhere(): void
    {
        $people = $this->world();
        $before = $this->snapshot();

        foreach ($this->appRoutes() as $route) {
            $this->actingAs($people['carla']);

            $this->callRoute($route, $people)->assertRedirect(route('login'));
            $this->assertGuest();
        }

        $this->assertSame($before, $this->snapshot());
    }

    /**
     * La visita sobre la que actúa una acción de la matriz, si es una acción sobre una visita.
     *
     * @param  array<string, User>  $people
     */
    private function targetVisit(string $action, User $actor, array $people): ?Visit
    {
        foreach (self::VISIT_OF as $relation => $visits) {
            if (str_ends_with($action, " una visita {$relation}")) {
                $who = array_search($actor, $people, true);

                return $this->visitNamed($visits[$who]);
            }
        }

        return null;
    }

    /**
     * @param  array<string, User>  $people
     */
    private function url(string $path, array $people, ?Visit $visit): string
    {
        return url(strtr($path, [
            '{visit}' => $visit?->id,
            '{beto}' => $people['beto']->id,
            '{carla}' => $people['carla']->id,
        ]));
    }

    /**
     * Datos válidos para las acciones que guardan algo: si se niega, es por el permiso.
     *
     * @param  array<string, User>  $people
     * @return array<string, mixed>
     */
    private function payload(string $action, User $actor, array $people, ?Visit $target): array
    {
        $visit = [
            'visitor_sex' => 'female',
            'visitor_email' => 'persona@example.com',
            'starts_on' => '2026-12-16',
            'ends_on' => '2026-12-18',
            'types' => ['seminar'],
            'origin_institution' => 'Universidad Austral de Chile',
            'visitor_position' => 'researcher',
            'has_agreement' => 'no',
            'purpose' => 'Dictar un seminario.',
            'country' => 'Chile',
            'location' => 'Auditorio',
        ];
        $password = ['password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD];

        return match (true) {
            // El administrador no puede ser responsable: registra la visita a nombre de un docente.
            $action === 'registrar una visita' => [...$visit, 'visitor_name' => 'Visita de la matriz', 'form_key' => self::FORM_KEY, 'responsible_id' => $actor->role === Role::Admin ? $people['ana']->id : $actor->id],
            str_contains($action, 'el turno') => ['form_key' => self::FORM_KEY, 'version' => 1],
            str_starts_with($action, 'guardar cambios en una visita') => [...$visit, 'visitor_name' => 'Nombre cambiado', 'version' => 1],
            str_starts_with($action, 'reasignar una visita') => ['responsible_id' => $this->newResponsible($target, $people)->id],
            $action === 'cambiar su contraseña' => ['current_password' => 'password', ...$password],
            $action === 'crear una cuenta' => ['name' => 'Cuenta Nueva', 'email' => 'cuenta.nueva@example.com', 'role' => Role::Teacher->value, ...$password],
            $action === 'guardar cambios en otra cuenta' => ['name' => 'Beto Cambiado', 'email' => $people['beto']->email, 'role' => Role::Teacher->value],
            $action === 'restablecer la contraseña de otra cuenta' => $password,
            default => [],
        };
    }

    /**
     * A quién se reasigna una visita en la matriz: a Beto, salvo que ya sea suyo (entonces, a Ana).
     *
     * @param  array<string, User>  $people
     */
    private function newResponsible(Visit $visit, array $people): User
    {
        return $visit->responsible_id === $people['beto']->id ? $people['ana'] : $people['beto'];
    }

    /**
     * La acción permitida hizo lo que dice.
     *
     * @param  array<string, User>  $people
     */
    private function assertTookEffect(string $action, User $actor, array $people, ?Visit $visit): void
    {
        $beto = $people['beto']->fresh();

        match (true) {
            $action === 'registrar una visita' => $this->assertTrue(
                Visit::where('visitor_name', 'Visita de la matriz')->where('created_by', $actor->id)->exists(),
            ),
            str_starts_with($action, 'guardar cambios en una visita') => $this->assertSame('Nombre cambiado', $visit->fresh()->visitor_name),
            str_starts_with($action, 'tomar el turno') => $this->assertTrue($visit->editTurn->isOf($actor)),
            str_starts_with($action, 'soltar el turno') => $this->assertNull($visit->editTurn),
            str_starts_with($action, 'eliminar una visita') => $this->assertSame($actor->id, Visit::withTrashed()->findOrFail($visit->id)->deleted_by),
            str_starts_with($action, 'reasignar una visita') => $this->assertTrue($visit->fresh()->responsible->is($this->newResponsible($visit, $people))),
            str_starts_with($action, 'restaurar una visita') => $this->assertNotSoftDeleted($visit),
            $action === 'cambiar su contraseña' => $this->assertTrue(Hash::check(self::NEW_PASSWORD, $actor->fresh()->password)),
            $action === 'crear una cuenta' => $this->assertTrue(User::where('email', 'cuenta.nueva@example.com')->exists()),
            $action === 'guardar cambios en otra cuenta' => $this->assertSame('Beto Cambiado', $beto->name),
            $action === 'restablecer la contraseña de otra cuenta' => $this->assertTrue(Hash::check(self::NEW_PASSWORD, $beto->password)),
            $action === 'desactivar otra cuenta' => $this->assertFalse($beto->is_active),
            $action === 'activar otra cuenta' => $this->assertTrue($people['carla']->fresh()->is_active),
        };

        if (str_starts_with($action, 'eliminar una visita')) {
            $this->assertSoftDeleted($visit);
        }
    }

    /**
     * El estado de las tablas que las acciones podrían cambiar. Sin el remember_token: al cerrar
     * una sesión, Laravel lo renueva a propósito (invalida el "recordarme"); no es un dato.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function snapshot(): array
    {
        $rows = fn (string $table, array $order) => DB::table($table)
            ->orderBy($order[0])->orderBy($order[1] ?? $order[0])
            ->get()->map(fn (object $row) => (array) $row)->all();

        return [
            'users' => array_map(fn (array $user) => array_diff_key($user, ['remember_token' => true]), $rows('users', ['id'])),
            'visits' => $rows('visits', ['id']),
            'edit_turns' => $rows('edit_turns', ['visit_id']),
            'visit_visit_type' => $rows('visit_visit_type', ['visit_id', 'visit_type_id']),
        ];
    }

    /**
     * Las rutas del sistema: todas, menos las de Laravel conocidas.
     *
     * @return list<Route>
     */
    private function appRoutes(): array
    {
        return array_values(array_filter(
            Router::getRoutes()->getRoutes(),
            fn (Route $route) => ! in_array($this->describe($route), self::FRAMEWORK_ROUTES, true),
        ));
    }

    /**
     * El permiso que declara la ruta (can:acción,modelo), o null si no declara ninguno.
     */
    private function policyOf(Route $route): ?string
    {
        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'can:')) {
                return $middleware;
            }
        }

        return null;
    }

    private function describe(Route $route): string
    {
        return implode('|', array_diff($route->methods(), ['HEAD'])).' /'.ltrim($route->uri(), '/');
    }

    /**
     * Llama a la ruta con su método y, en sus parámetros, una visita o cuenta del mundo.
     *
     * @param  array<string, User>  $people
     */
    private function callRoute(Route $route, array $people): TestResponse
    {
        $uri = strtr($route->uri(), [
            '{visit}' => $this->visitNamed('de Ana')->id,
            '{user}' => $people['beto']->id,
        ]);

        return $this->call(array_values(array_diff($route->methods(), ['HEAD']))[0], url($uri));
    }
}
