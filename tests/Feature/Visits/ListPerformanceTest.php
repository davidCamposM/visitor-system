<?php

namespace Tests\Feature\Visits;

use App\Enums\Role;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\VolumeSeeder;
use Dom\HTMLDocument;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Visits\Concerns\ReadsVisitLists;
use Tests\TestCase;

/**
 * RNF-05: con el volumen acordado (20.000 visitas de 10 años, unas cuatro veces lo que la
 * Facultad espera registrar en ese tiempo), cada listado responde en menos de 2 segundos, con
 * y sin filtros, en la primera y en la última página, y nunca lee de la base de datos más
 * visitas que las que muestra. Que las consultas no crezcan con las visitas lo prueban además
 * MyVisitsTest, TeacherVisitsTest y AllVisitsTest.
 */
class ListPerformanceTest extends TestCase
{
    use ReadsVisitLists, RefreshDatabase;

    /**
     * Meta de RNF-05, en milisegundos.
     */
    private const LIMIT_MS = 2000;

    /**
     * Visitas leídas de la base de datos en la última petición.
     */
    private int $retrieved = 0;

    public function test_rnf05_each_list_answers_within_two_seconds_with_the_agreed_volume(): void
    {
        $this->travelTo('2026-12-15 10:00');
        $this->seed(VolumeSeeder::class);
        $this->assertSame(20_000, Visit::withTrashed()->count());

        // Las cuentas con más visitas: el peor caso de cada listado.
        $busiest = fn (Role $role) => User::query()
            ->where('email', 'like', 'volumen-%@example.com')
            ->where('role', $role)
            ->withCount('visits')
            ->orderByDesc('visits_count')
            ->first();
        $teacher = $busiest(Role::Teacher);
        $authority = $busiest(Role::Authority);
        $admin = User::factory()->admin()->create();

        Visit::retrieved(function () {
            $this->retrieved++;
        });

        $lists = [
            'Mis visitas del docente con más visitas' => [$teacher, '/mis-visitas'],
            'Mis visitas de la autoridad con más visitas' => [$authority, '/mis-visitas'],
            'Visitas de docentes' => [$authority, '/visitas-de-docentes'],
            'Todas las visitas' => [$admin, '/admin/visitas'],
        ];
        $filters = [
            'sin filtros' => '?',
            'diciembre de 2026' => '?desde=2026-12-01&hasta=2026-12-31&',
            'año 2018' => '?desde=2018-01-01&hasta=2018-12-31&',
            'desde el 1 de enero de 2026' => '?desde=2026-01-01&',
            'hasta el 30 de junio de 2017' => '?hasta=2017-06-30&',
        ];

        foreach ($lists as $list => [$user, $url]) {
            foreach ($filters as $filter => $query) {
                $first = $this->measuredPage($user, "{$url}{$query}page=1", "{$list}, {$filter}, primera página");
                $last = $this->lastPageNumber($first);

                // Sin filtros, todos los listados pasan de mil visitas: el total se lee con punto.
                if ($query === '?') {
                    $this->assertMatchesRegularExpression(
                        '/\b\d{1,3}(\.\d{3})+ visitas (a tu cargo|a cargo de docentes|en el sistema)\b/u',
                        $this->text($first->querySelector('main')),
                        "{$list}: el total no tiene separador de miles.",
                    );
                }

                if ($last > 1) {
                    $this->measuredPage($user, "{$url}{$query}page={$last}", "{$list}, {$filter}, última página ({$last})");
                }
            }
        }
    }

    /**
     * "Mis visitas" se lee en el orden de un índice: la base de datos no ordena todas las visitas
     * de la persona para mostrar 20. Lo dice el plan de la consulta (EXPLAIN) con el volumen
     * cargado. Que el índice exista lo prueba VisitTablesTest.
     */
    public function test_rnf05_my_visits_are_read_in_index_order_without_sorting(): void
    {
        $this->travelTo('2026-12-15 10:00');
        $this->seed(VolumeSeeder::class);
        $teacher = User::query()->where('email', 'like', 'volumen-%@example.com')->where('role', Role::Teacher)->first();

        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries) {
            $queries[] = $query;
        });
        $this->actingAs($teacher)->get('/mis-visitas')->assertOk();

        $page = collect($queries)->first(fn (QueryExecuted $query) => str_contains($query->sql, 'from `visits`') && str_contains($query->sql, 'limit'));
        $this->assertNotNull($page, 'No se encontró la consulta de la página.');

        $plan = DB::select("EXPLAIN {$page->sql}", $page->bindings);

        $this->assertCount(1, $plan);
        $this->assertSame('visits_responsible_id_starts_on_index', $plan[0]->key);
        $this->assertStringNotContainsString('filesort', (string) $plan[0]->Extra);
    }

    /**
     * Pide la página, comprueba que responde a tiempo y que leyó solo las visitas que muestra.
     */
    private function measuredPage(User $user, string $url, string $case): HTMLDocument
    {
        // Cada persona con su propia sesión, como en el navegador: si no, la sesión de la cuenta
        // anterior se cierra al cambiar de cuenta (AuthenticateSession).
        $this->flushSession();
        $this->retrieved = 0;

        $start = hrtime(true);
        $response = $this->actingAs($user)->get($url);
        $milliseconds = (hrtime(true) - $start) / 1e6;

        $response->assertOk();
        $page = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
        $rows = count($this->rows($page));

        $this->assertGreaterThan(0, $rows, "{$case}: la página no tiene visitas.");
        $this->assertLessThan(self::LIMIT_MS, $milliseconds, sprintf('%s: tardó %.0f ms.', $case, $milliseconds));
        $this->assertSame($rows, $this->retrieved, "{$case}: leyó {$this->retrieved} visitas para mostrar {$rows}.");

        return $page;
    }

    /**
     * Número de la última página, según los enlaces de la paginación.
     */
    private function lastPageNumber(HTMLDocument $page): int
    {
        $numbers = [1];

        foreach ($page->querySelectorAll('main nav[aria-label="Paginación"] a[href]') as $link) {
            parse_str((string) parse_url($link->getAttribute('href'), PHP_URL_QUERY), $query);
            $numbers[] = (int) ($query['page'] ?? 1);
        }

        return max($numbers);
    }
}
