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
 * RF-03 y Fase 2 ("Visitas de docentes"): las autoridades ven las visitas a cargo de todos los
 * docentes. Sus propias visitas están en "Mis visitas".
 */
class TeacherVisitsTest extends TestCase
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
        $this->get('/visitas-de-docentes')->assertRedirect('/login');
    }

    /**
     * El docente gestiona solo sus visitas y el administrador tiene "Todas las visitas": esta
     * pantalla no es para ellos.
     */
    #[DataProvider('accountsWithoutThisList')]
    public function test_teachers_and_administrators_are_forbidden(Role $role): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]))
            ->get('/visitas-de-docentes')
            ->assertForbidden();
    }

    /**
     * @return array<string, array{Role}>
     */
    public static function accountsWithoutThisList(): array
    {
        return [
            'docente' => [Role::Teacher],
            'administrador' => [Role::Admin],
        ];
    }

    /**
     * Las dos autoridades ven lo mismo: las visitas de todos los docentes, también las de una
     * docente desactivada y las que registró otra persona. No aparecen las propias, las de la
     * otra autoridad ni la eliminada.
     */
    #[DataProvider('authorities')]
    public function test_authorities_see_the_visits_of_every_teacher(string $who): void
    {
        $people = $this->world();

        $this->assertEqualsCanonicalizing(
            ['de Ana', 'de Ana, registrada por el Decano', 'de Beto', 'de Carla'],
            $this->visitorNames($this->page($people[$who])),
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function authorities(): array
    {
        return [
            'Decano' => ['dean'],
            'Vicedecana' => ['vice'],
        ];
    }

    /**
     * El listado sigue el rol actual del responsable: si un docente pasa a ser autoridad, sus
     * visitas salen de aquí, porque una autoridad no ve las de la otra.
     */
    public function test_the_list_follows_the_current_role_of_the_responsible(): void
    {
        $people = $this->world();

        $people['beto']->update(['role' => Role::Authority]);

        $this->assertNotContains('de Beto', $this->visitorNames($this->page($people['dean'])));
    }

    /**
     * Cada fila dice quién es el responsable; en pantallas angostas, bajo el nombre.
     */
    public function test_each_row_shows_the_responsible(): void
    {
        $ana = User::factory()->teacher()->create(['name' => 'Ana Muñoz']);
        Visit::factory()->for($ana, 'responsible')->for($ana, 'creator')->create(['visitor_name' => 'Rosa Contreras']);

        $page = $this->page(User::factory()->authority()->create());
        [$row] = $this->rows($page);

        $this->assertSame(['Persona visitante', 'Responsable', 'Fechas', 'Estado', 'Tipo'], $this->headers($page));
        $this->assertSame('Ana Muñoz', $this->cell($page, $row, 'Responsable'));
        $this->assertStringContainsString('A cargo de Ana Muñoz', $this->cell($page, $row, 'Persona visitante'));
        $this->assertStringContainsString('1 visita a cargo de docentes.', $this->text($page->querySelector('main')));
    }

    /**
     * Sin visitas de docentes, la página lo dice en vez de mostrar una tabla vacía.
     */
    public function test_without_visits_the_page_says_so(): void
    {
        $page = $this->page(User::factory()->authority()->create());

        $this->assertNull($page->querySelector('main table'));
        $this->assertStringContainsString('Todavía no hay visitas a cargo de docentes.', $this->text($page->querySelector('main')));
    }

    /**
     * RNF-05: la página hace las mismas consultas con 2 visitas que con 20, cada una de un docente
     * distinto. Los tipos y los responsables se cargan juntos, no uno por visita.
     */
    public function test_the_number_of_queries_does_not_grow_with_the_visits(): void
    {
        $dean = User::factory()->authority()->create();

        Visit::factory()->count(2)->create();
        $few = $this->countQueries(fn () => $this->page($dean));

        Visit::factory()->count(18)->create();
        $many = $this->countQueries(fn () => $this->page($dean));

        $this->assertCount(20, $this->rows($this->page($dean)));
        $this->assertSame($few, $many);
    }

    /**
     * El menú del encabezado lleva aquí y lo marca como la página actual.
     */
    public function test_the_header_links_to_the_page_and_marks_it_as_current(): void
    {
        $page = $this->page(User::factory()->authority()->create());
        $link = $page->querySelector('header nav a[href="'.url('/visitas-de-docentes').'"]');

        $this->assertSame('Visitas de docentes', $this->text($page->querySelector('h1')));
        $this->assertStringStartsWith('Visitas de docentes | ', $this->text($page->querySelector('title')));
        $this->assertNotNull($link, 'El menú debe enlazar a Visitas de docentes.');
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
        return $this->listPage($user, '/visitas-de-docentes');
    }
}
