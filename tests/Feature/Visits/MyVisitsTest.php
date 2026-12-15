<?php

namespace Tests\Feature\Visits;

use App\Enums\PostgraduateProgram;
use App\Enums\Role;
use App\Models\User;
use App\Models\Visit;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * RF-04 y Fase 2 ("Mis visitas"): la pantalla principal de docentes y autoridades muestra su
 * entorno propio, es decir, las visitas en las que figuran como responsables. Qué visitas puede
 * ver cada cuenta lo define Visit::visibleTo() (VisibleToScopeTest).
 */
class MyVisitsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Día fijo, para que el estado de cada visita no dependa de cuándo corren las pruebas.
        $this->travelTo('2026-12-15 10:00');
    }

    public function test_guests_are_sent_to_the_login_screen(): void
    {
        $this->get('/mis-visitas')->assertRedirect('/login');
    }

    /**
     * El administrador nunca es responsable de una visita (decisión del 14-12-2026): no tiene
     * entorno propio, así que esta pantalla no es para él.
     */
    public function test_administrators_have_no_list_of_their_own(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get('/mis-visitas')
            ->assertForbidden();
    }

    /**
     * Solo aparecen las visitas del propio entorno, también las que registró otra persona.
     * Ninguna lista incluye la visita eliminada.
     *
     * @param  list<string>  $expected
     */
    #[DataProvider('lists')]
    public function test_each_account_sees_only_the_visits_in_its_charge(string $who, array $expected): void
    {
        $people = $this->world();

        $this->assertEqualsCanonicalizing($expected, $this->visitorNames($this->page($people[$who])));
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function lists(): array
    {
        return [
            'docente: las suyas, aunque las registre otra persona' => ['ana', [
                'de Ana', 'de Ana, registrada por el Decano', 'de Ana, registrada por el administrador',
            ]],
            'otro docente: solo las suyas' => ['beto', ['de Beto']],
            // Las de los docentes no son su entorno propio: la autoridad las gestiona en la vista
            // "Visitas de docentes" (Fase 2). Tampoco ve aquí las de la otra autoridad.
            'autoridad: solo las suyas' => ['dean', ['del Decano', 'del Decano, registrada por el administrador']],
            'la otra autoridad: solo las suyas' => ['vice', ['de la Vicedecana']],
        ];
    }

    /**
     * Primero la de fecha de inicio más reciente. Con la misma fecha, la registrada después: así
     * el orden es siempre el mismo y ninguna visita se repite ni se pierde al cambiar de página.
     */
    public function test_visits_are_ordered_by_start_date_newest_first(): void
    {
        $ana = User::factory()->teacher()->create();
        $visit = fn (string $name, string $startsOn) => $this->visitFor($ana, ['visitor_name' => $name, 'starts_on' => $startsOn]);

        $visit('noviembre', '2026-11-20');
        $visit('enero', '2027-01-10');
        $visit('diciembre, registrada primero', '2026-12-15');
        $visit('diciembre, registrada después', '2026-12-15');

        $this->assertSame(
            ['enero', 'diciembre, registrada después', 'diciembre, registrada primero', 'noviembre'],
            $this->visitorNames($this->page($ana)),
        );
    }

    /**
     * Cada fila dice quién visita y de dónde viene, cuándo, en qué estado está y de qué tipo es.
     */
    public function test_each_row_shows_the_visitor_dates_status_and_types(): void
    {
        $ana = User::factory()->teacher()->create();
        $this->visitFor($ana, [
            'visitor_name' => 'Rosa Contreras',
            'origin_institution' => 'Universidad Austral de Chile',
            'starts_on' => '2026-12-16',
            'ends_on' => '2026-12-18',
            'postgraduate_program' => PostgraduateProgram::Doctorate,
        ], types: ['seminar', 'postgraduate']);

        $page = $this->page($ana);
        [$row] = $this->rows($page);

        $this->assertSame(['Persona visitante', 'Fechas', 'Estado', 'Tipo'], $this->headers($page));
        $this->assertSame('Rosa Contreras', $this->text($row->querySelector('th > span')));
        $this->assertStringContainsString('Universidad Austral de Chile', $this->cell($page, $row, 'Persona visitante'));
        $this->assertSame('16 al 18 dic. 2026', $this->cell($page, $row, 'Fechas'));
        $this->assertSame('Próxima', $this->cell($page, $row, 'Estado'));
        $this->assertSame('Postgrado (Doctorado) Seminario', $this->cell($page, $row, 'Tipo'));
        $this->assertStringContainsString('1 visita a tu cargo', $this->text($page->querySelector('main')));
    }

    /**
     * RF-07: el estado se calcula con las fechas y el día de hoy, y se escribe con palabras.
     */
    public function test_the_status_follows_the_dates(): void
    {
        $ana = User::factory()->teacher()->create();
        $this->visitFor($ana, ['starts_on' => '2026-12-16', 'ends_on' => '2026-12-20']);
        $this->visitFor($ana, ['starts_on' => '2026-12-15', 'ends_on' => '2026-12-15']);
        $this->visitFor($ana, ['starts_on' => '2026-12-01', 'ends_on' => '2026-12-14']);

        $page = $this->page($ana);

        $this->assertSame(
            ['Próxima', 'En curso', 'Finalizada'],
            array_map(fn (Element $row) => $this->cell($page, $row, 'Estado'), $this->rows($page)),
        );
    }

    /**
     * Sin visitas a cargo, la página lo dice en vez de mostrar una tabla vacía.
     */
    public function test_without_visits_the_page_says_so(): void
    {
        $page = $this->page(User::factory()->teacher()->create());

        $this->assertNull($page->querySelector('main table'));
        $this->assertStringContainsString('Todavía no tienes visitas a tu cargo.', $this->text($page->querySelector('main')));
    }

    /**
     * 20 visitas por página. La paginación está en español, dice en qué página se está y no
     * repite ni pierde visitas entre páginas.
     */
    public function test_the_list_shows_twenty_visits_per_page(): void
    {
        $ana = User::factory()->teacher()->create();
        foreach (range(1, 25) as $day) {
            $this->visitFor($ana, ['visitor_name' => "visita {$day}", 'starts_on' => sprintf('2026-10-%02d', $day)]);
        }

        $first = $this->page($ana);
        $nav = $first->querySelector('main nav[aria-label="Paginación"]');

        $this->assertCount(20, $this->rows($first));
        $this->assertNotNull($nav, 'Falta la navegación entre páginas.');
        $this->assertStringContainsString('Página 1 de 2', $this->text($nav));
        $this->assertSame('Página 1', $this->text($nav->querySelector('[aria-current="page"]')));
        $this->assertNull($nav->querySelector('a[rel="prev"]'), 'En la primera página no hay "Anterior".');
        $this->assertSame(url('/mis-visitas?page=2'), $nav->querySelector('a[rel="next"]')?->getAttribute('href'));

        $second = $this->page($ana, page: 2);
        $nav = $second->querySelector('main nav[aria-label="Paginación"]');

        $this->assertCount(5, $this->rows($second));
        $this->assertStringContainsString('Página 2 de 2', $this->text($nav));
        $this->assertSame(url('/mis-visitas?page=1'), $nav->querySelector('a[rel="prev"]')?->getAttribute('href'));
        $this->assertNull($nav->querySelector('a[rel="next"]'), 'En la última página no hay "Siguiente".');

        $names = [...$this->visitorNames($first), ...$this->visitorNames($second)];
        $this->assertEqualsCanonicalizing(array_map(fn (int $day) => "visita {$day}", range(1, 25)), $names);

        $this->actingAs($ana)->get('/mis-visitas')
            ->assertDontSee('Showing')
            ->assertDontSee('results')
            ->assertDontSee('Pagination Navigation');
    }

    /**
     * Una página que ya no existe (por ejemplo, tras eliminar la última visita de esa página)
     * lo dice y ofrece volver a la primera.
     */
    public function test_a_page_past_the_end_points_back_to_the_first_one(): void
    {
        $ana = User::factory()->teacher()->create();
        $this->visitFor($ana);

        $page = $this->page($ana, page: 3);
        $link = $page->querySelector('main a[href="'.url('/mis-visitas?page=1').'"]');

        $this->assertNull($page->querySelector('main table'));
        $this->assertStringContainsString('Esta página no tiene visitas.', $this->text($page->querySelector('main')));
        $this->assertSame('Ir a la primera página', $this->text($link));
    }

    /**
     * RNF-01: lo escrito en una visita se muestra como texto, nunca como código de la página.
     */
    public function test_visit_data_is_shown_as_plain_text(): void
    {
        $ana = User::factory()->teacher()->create();
        $this->visitFor($ana, ['visitor_name' => '<script>alert(1)</script>', 'origin_institution' => '<b>Universidad</b>']);

        $this->actingAs($ana)->get('/mis-visitas')
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('<b>Universidad</b>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }

    /**
     * RNF-05: la página hace las mismas consultas con 2 visitas que con 20. Los tipos se cargan
     * todos juntos, no uno por visita.
     */
    public function test_the_number_of_queries_does_not_grow_with_the_visits(): void
    {
        $ana = User::factory()->teacher()->create();

        Visit::factory()->count(2)->for($ana, 'responsible')->for($ana, 'creator')->create();
        $few = $this->countQueries(fn () => $this->actingAs($ana)->get('/mis-visitas')->assertOk());

        Visit::factory()->count(18)->for($ana, 'responsible')->for($ana, 'creator')->create();
        $many = $this->countQueries(fn () => $this->actingAs($ana)->get('/mis-visitas')->assertOk());

        $this->assertCount(20, $this->rows($this->page($ana)));
        $this->assertSame($few, $many);
    }

    /**
     * El menú del encabezado lleva a "Mis visitas" y la marca como la página actual.
     */
    #[DataProvider('accountsWithOwnList')]
    public function test_the_header_links_to_the_page_and_marks_it_as_current(Role $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        $selector = 'header nav a[href="'.url('/mis-visitas').'"]';

        $page = $this->page($user);
        $link = $page->querySelector($selector);

        $this->assertSame('Mis visitas', $this->text($page->querySelector('h1')));
        $this->assertStringStartsWith('Mis visitas | ', $this->text($page->querySelector('title')));
        $this->assertNotNull($link, 'El menú debe enlazar a Mis visitas.');
        $this->assertSame('Mis visitas', $this->text($link));
        $this->assertSame('page', $link->getAttribute('aria-current'));

        $elsewhere = HTMLDocument::createFromString($this->get('/mi-contrasena')->getContent(), LIBXML_NOERROR);
        $this->assertFalse($elsewhere->querySelector($selector)->hasAttribute('aria-current'));
    }

    /**
     * @return array<string, array{Role}>
     */
    public static function accountsWithOwnList(): array
    {
        return [
            'docente' => [Role::Teacher],
            'autoridad' => [Role::Authority],
        ];
    }

    public function test_administrators_do_not_see_the_link(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get('/mi-contrasena')
            ->assertOk()
            ->assertDontSee(url('/mis-visitas'));
    }

    /**
     * Una persona de cada rol y una visita por cada situación; el nombre de la persona visitante
     * identifica cada visita.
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
        ];

        $visit = fn (string $name, string $responsible, ?string $creator = null) => $this->visitFor(
            $people[$responsible],
            ['visitor_name' => $name],
            creator: $people[$creator ?? $responsible],
        );

        $visit('de Ana', 'ana');
        $visit('de Ana, registrada por el Decano', 'ana', 'dean');
        $visit('de Ana, registrada por el administrador', 'ana', 'admin');
        $visit('de Beto', 'beto');
        $visit('del Decano', 'dean');
        $visit('del Decano, registrada por el administrador', 'dean', 'admin');
        $visit('de la Vicedecana', 'vice');
        $visit('de Ana, eliminada', 'ana')->delete();

        return $people;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<string>|null  $types  códigos del catálogo; sin indicarlos, uno al azar
     */
    private function visitFor(User $responsible, array $attributes = [], ?User $creator = null, ?array $types = null): Visit
    {
        $factory = Visit::factory()->for($responsible, 'responsible')->for($creator ?? $responsible, 'creator');

        return ($types ? $factory->ofTypes(...$types) : $factory)->create($attributes);
    }

    private function page(User $user, int $page = 1): HTMLDocument
    {
        $url = $page === 1 ? '/mis-visitas' : "/mis-visitas?page={$page}";

        return HTMLDocument::createFromString($this->actingAs($user)->get($url)->assertOk()->getContent(), LIBXML_NOERROR);
    }

    /**
     * @return list<Element>
     */
    private function rows(HTMLDocument $page): array
    {
        return iterator_to_array($page->querySelectorAll('main tbody tr'), false);
    }

    /**
     * Nombre de la persona visitante de cada fila, en el orden de la página.
     *
     * @return list<string>
     */
    private function visitorNames(HTMLDocument $page): array
    {
        return array_map(fn (Element $row) => $this->text($row->querySelector('th > span')), $this->rows($page));
    }

    /**
     * @return list<string>
     */
    private function headers(HTMLDocument $page): array
    {
        return array_map(fn (Element $th) => $this->text($th), iterator_to_array($page->querySelectorAll('main thead th'), false));
    }

    /**
     * Texto de la celda de una fila en la columna con ese encabezado.
     */
    private function cell(HTMLDocument $page, Element $row, string $header): string
    {
        $index = array_search($header, $this->headers($page), true);
        $this->assertNotFalse($index, "Falta la columna {$header}.");

        return $this->text($row->children->item($index));
    }

    /**
     * Texto visible de un elemento, con los espacios normalizados.
     */
    private function text(?Element $element): string
    {
        return trim(preg_replace('/\s+/u', ' ', $element?->textContent ?? ''));
    }

    private function countQueries(callable $callback): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $callback();

        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}
