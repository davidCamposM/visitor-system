<?php

namespace Tests\Feature\Visits;

use App\Enums\Role;
use App\Models\User;
use App\Models\Visit;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Visits\Concerns\ReadsVisitLists;
use Tests\TestCase;

/**
 * RF-03 y Fase 2 (Administración): el administrador ve todas las visitas en "Todas las visitas"
 * (adelantada del módulo 6 al 4, decidido el 15-12-2026).
 */
class AllVisitsTest extends TestCase
{
    use ReadsVisitLists, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Día fijo, para que el estado de cada visita no dependa de cuándo corren las pruebas.
        $this->travelTo('2026-12-15 10:00');
    }

    public function test_guests_are_sent_to_the_login_screen(): void
    {
        $this->get('/admin/visitas')->assertRedirect('/login');
    }

    /**
     * Docentes y autoridades no entran: solo ven su alcance, en sus propias pantallas.
     */
    #[DataProvider('accountsWithoutThisList')]
    public function test_teachers_and_authorities_are_forbidden(Role $role): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]))
            ->get('/admin/visitas')
            ->assertForbidden();
    }

    /**
     * @return array<string, array{Role}>
     */
    public static function accountsWithoutThisList(): array
    {
        return [
            'docente' => [Role::Teacher],
            'autoridad' => [Role::Authority],
        ];
    }

    /**
     * Todas, sea quien sea el responsable (docente, autoridad o cuenta desactivada) y quien las
     * haya registrado. La eliminada no aparece.
     */
    public function test_administrators_see_every_visit(): void
    {
        $people = $this->world();

        $this->assertEqualsCanonicalizing(
            [
                'de Ana', 'de Ana, registrada por el Decano', 'de Beto', 'de Carla', 'del Decano',
                'del Decano, registrada por el administrador', 'de la Vicedecana',
            ],
            $this->visitorNames($this->page($people['admin'])),
        );
    }

    /**
     * Cada fila dice quién es el responsable, también cuando es una autoridad.
     */
    public function test_each_row_shows_the_responsible(): void
    {
        $dean = User::factory()->authority()->create(['name' => 'Diego Soto']);
        Visit::factory()->for($dean, 'responsible')->for($dean, 'creator')->create(['visitor_name' => 'Rosa Contreras']);

        $page = $this->page(User::factory()->admin()->create());
        [$row] = $this->rows($page);

        $this->assertSame(['Persona visitante', 'Responsable', 'Fechas', 'Estado', 'Tipo'], $this->headers($page));
        $this->assertSame('Diego Soto', $this->cell($page, $row, 'Responsable'));
        $this->assertStringContainsString('1 visita en el sistema.', $this->text($page->querySelector('main')));
    }

    /**
     * Sin visitas, la página lo dice en vez de mostrar una tabla vacía.
     */
    public function test_without_visits_the_page_says_so(): void
    {
        $page = $this->page(User::factory()->admin()->create());

        $this->assertNull($page->querySelector('main table'));
        $this->assertStringContainsString('Todavía no hay visitas registradas.', $this->text($page->querySelector('main')));
    }

    /**
     * 20 por página, con la paginación del sistema y la dirección de esta pantalla.
     */
    public function test_the_list_shows_twenty_visits_per_page(): void
    {
        $admin = User::factory()->admin()->create();
        Visit::factory()->count(25)->sequence(fn ($sequence) => ['visitor_name' => 'visita '.($sequence->index + 1)])->create();

        $first = $this->page($admin);
        $second = $this->listPage($admin, '/admin/visitas?page=2');

        $this->assertCount(20, $this->rows($first));
        $this->assertCount(5, $this->rows($second));
        $this->assertSame(
            url('/admin/visitas?page=2'),
            $first->querySelector('main nav[aria-label="Paginación"] a[rel="next"]')?->getAttribute('href'),
        );
        $this->assertSame(25, count(array_unique([...$this->visitorNames($first), ...$this->visitorNames($second)])));
    }

    /**
     * RNF-05: la página hace las mismas consultas con 2 visitas que con 20, cada una de un
     * responsable distinto. Los tipos y los responsables se cargan juntos, no uno por visita.
     */
    public function test_the_number_of_queries_does_not_grow_with_the_visits(): void
    {
        $admin = User::factory()->admin()->create();

        Visit::factory()->count(2)->create();
        $few = $this->countQueries(fn () => $this->page($admin));

        Visit::factory()->count(18)->create();
        $many = $this->countQueries(fn () => $this->page($admin));

        $this->assertCount(20, $this->rows($this->page($admin)));
        $this->assertSame($few, $many);
    }

    /**
     * El menú del encabezado lleva aquí y lo marca como la página actual.
     */
    public function test_the_header_links_to_the_page_and_marks_it_as_current(): void
    {
        $page = $this->page(User::factory()->admin()->create());
        $link = $page->querySelector('header nav a[href="'.url('/admin/visitas').'"]');

        $this->assertSame('Todas las visitas', $this->text($page->querySelector('h1')));
        $this->assertStringStartsWith('Todas las visitas | ', $this->text($page->querySelector('title')));
        $this->assertNotNull($link, 'El menú debe enlazar a Todas las visitas.');
        $this->assertSame('page', $link->getAttribute('aria-current'));
    }

    /**
     * Una persona de cada rol, una docente desactivada y una visita por cada situación; el nombre
     * de la persona visitante identifica cada visita.
     *
     * @return array<string, User>
     */
    private function world(): array
    {
        $people = [
            'admin' => User::factory()->admin()->create(),
            'dean' => User::factory()->authority()->create(),
            'vice' => User::factory()->authority()->create(),
            'ana' => User::factory()->teacher()->create(),
            'beto' => User::factory()->teacher()->create(),
            'carla' => User::factory()->teacher()->inactive()->create(),
        ];

        $visit = fn (string $name, string $responsible, ?string $creator = null) => Visit::factory()
            ->for($people[$responsible], 'responsible')
            ->for($people[$creator ?? $responsible], 'creator')
            ->create(['visitor_name' => $name]);

        $visit('de Ana', 'ana');
        $visit('de Ana, registrada por el Decano', 'ana', 'dean');
        $visit('de Beto', 'beto');
        $visit('de Carla', 'carla');
        $visit('del Decano', 'dean');
        $visit('del Decano, registrada por el administrador', 'dean', 'admin');
        $visit('de la Vicedecana', 'vice');
        $visit('de Ana, eliminada', 'ana')->delete();

        return $people;
    }

    private function page(User $user): HTMLDocument
    {
        return $this->listPage($user, '/admin/visitas');
    }
}
