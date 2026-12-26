<?php

namespace Tests\Feature\Visits;

use App\Models\User;
use App\Models\Visit;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Visits\Concerns\ReadsVisitLists;
use Tests\TestCase;

/**
 * RF-09: los tres listados ("Mis visitas", "Visitas de docentes" y "Todas las visitas") se
 * filtran por fechas Desde y Hasta. Qué visitas coinciden con un período lo define
 * Visit::overlapping() (OverlappingScopeTest); aquí se prueba la pantalla: el formulario, el
 * resumen, la paginación, limpiar los filtros y las fechas que no sirven.
 */
class VisitFiltersTest extends TestCase
{
    use ReadsVisitLists, RefreshDatabase;

    private const DECEMBER = '?desde=2026-12-01&hasta=2026-12-31';

    /**
     * @var array<string, User>
     */
    private array $people;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-15 10:00');

        $this->people = [
            'ana' => User::factory()->teacher()->create(),
            'dean' => User::factory()->authority()->create(),
            'vice' => User::factory()->authority()->create(),
            'admin' => User::factory()->admin()->create(),
        ];

        $visit = fn (string $name, string $who, string $from, string $to) => Visit::factory()
            ->for($this->people[$who], 'responsible')
            ->create(['visitor_name' => $name, 'starts_on' => $from, 'ends_on' => $to]);

        $visit('de noviembre', 'ana', '2026-11-10', '2026-11-12');
        $visit('del 28-nov al 3-dic', 'ana', '2026-11-28', '2026-12-03');
        $visit('de diciembre', 'ana', '2026-12-10', '2026-12-12');
        $visit('de enero', 'ana', '2027-01-05', '2027-01-06');
        $visit('de la Vicedecana, en diciembre', 'vice', '2026-12-10', '2026-12-12');
    }

    /**
     * @return array<string, array{string, string, list<string>}>
     */
    public static function lists(): array
    {
        $december = ['de diciembre', 'del 28-nov al 3-dic'];

        return [
            'Mis visitas (docente)' => ['ana', '/mis-visitas', $december],
            'Visitas de docentes (autoridad)' => ['dean', '/visitas-de-docentes', $december],
            'Todas las visitas (administrador)' => ['admin', '/admin/visitas', ['de diciembre', 'de la Vicedecana, en diciembre', 'del 28-nov al 3-dic']],
        ];
    }

    /**
     * Las tres pantallas, sin las visitas esperadas: quién la ve y su dirección.
     *
     * @return array<string, array{string, string}>
     */
    public static function screens(): array
    {
        return array_map(fn (array $list) => array_slice($list, 0, 2), self::lists());
    }

    /**
     * Cada listado muestra solo las visitas de su entorno que coinciden con el período, también
     * la que empezó en noviembre y termina en diciembre (el ejemplo del diseño).
     *
     * @param  list<string>  $expected
     */
    #[DataProvider('lists')]
    public function test_rf09_each_list_shows_only_the_visits_of_the_period(string $who, string $url, array $expected): void
    {
        $this->assertEqualsCanonicalizing($expected, $this->visitorNames($this->listPage($this->people[$who], $url.self::DECEMBER)));
    }

    /**
     * El formulario envía al mismo listado, conserva las fechas elegidas y explica que también
     * cuentan las visitas que coinciden solo en parte.
     */
    #[DataProvider('screens')]
    public function test_rf09_the_form_keeps_the_chosen_dates(string $who, string $url): void
    {
        $page = $this->listPage($this->people[$who], $url.self::DECEMBER);
        $form = $page->querySelector('main form[method="GET"]');

        $this->assertNotNull($form, 'El listado tiene el formulario de filtros.');
        $this->assertSame(url($url), $form->getAttribute('action'));
        $this->assertSame('2026-12-01', $form->querySelector('input#desde[type="date"][name="desde"]')?->getAttribute('value'));
        $this->assertSame('2026-12-31', $form->querySelector('input#hasta[type="date"][name="hasta"]')?->getAttribute('value'));
        $this->assertSame('Desde', $this->text($form->querySelector('label[for="desde"]')));
        $this->assertSame('Hasta', $this->text($form->querySelector('label[for="hasta"]')));
        $this->assertStringContainsString('también las que coinciden solo en parte', $this->text($form));
    }

    /**
     * El resumen dice cuántas visitas hay y en qué período.
     */
    #[DataProvider('summaries')]
    public function test_rf09_the_summary_names_the_period(string $query, string $summary): void
    {
        $this->actingAs($this->people['ana'])->get('/mis-visitas'.$query)->assertOk()->assertSeeText($summary);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function summaries(): array
    {
        return [
            'Desde y Hasta' => [self::DECEMBER, '2 visitas a tu cargo entre el 1 dic. 2026 y el 31 dic. 2026.'],
            'un solo día' => ['?desde=2026-12-03&hasta=2026-12-03', '1 visita a tu cargo el 3 dic. 2026.'],
            'solo Desde' => ['?desde=2026-12-01', '3 visitas a tu cargo desde el 1 dic. 2026.'],
            'solo Hasta' => ['?hasta=2026-11-30', '2 visitas a tu cargo hasta el 30 nov. 2026.'],
            'sin filtros' => ['', '4 visitas a tu cargo.'],
            'campos vacíos' => ['?desde=&hasta=', '4 visitas a tu cargo.'],
        ];
    }

    /**
     * Los otros listados dicen el período en su propio resumen.
     */
    public function test_rf09_every_list_names_the_period(): void
    {
        $this->actingAs($this->people['dean'])->get('/visitas-de-docentes'.self::DECEMBER)
            ->assertSeeText('2 visitas a cargo de docentes entre el 1 dic. 2026 y el 31 dic. 2026.');

        $this->actingAs($this->people['admin'])->get('/admin/visitas'.self::DECEMBER)
            ->assertSeeText('3 visitas en el sistema entre el 1 dic. 2026 y el 31 dic. 2026, sin contar las eliminadas.');
    }

    /**
     * Al pasar de página, los filtros se conservan.
     */
    public function test_rf09_pages_keep_the_filters(): void
    {
        Visit::factory()->count(20)->for($this->people['ana'], 'responsible')
            ->create(['starts_on' => '2026-12-20', 'ends_on' => '2026-12-21']);

        $page = $this->listPage($this->people['ana'], '/mis-visitas'.self::DECEMBER);
        $next = $page->querySelector('nav[aria-label] a[rel="next"]')?->getAttribute('href');

        $this->assertNotNull($next, 'Hay una página siguiente.');
        $this->assertStringContainsString('desde=2026-12-01', $next);
        $this->assertStringContainsString('hasta=2026-12-31', $next);

        // 22 visitas de diciembre: 20 en la primera página y 2 en la segunda.
        $this->assertCount(2, $this->rows($this->listPage($this->people['ana'], $next)));
    }

    /**
     * "Limpiar filtros" vuelve al listado completo; sin filtros no aparece.
     */
    #[DataProvider('screens')]
    public function test_rf09_filters_can_be_cleared(string $who, string $url): void
    {
        $clear = fn (HTMLDocument $page) => array_values(array_filter(
            iterator_to_array($page->querySelectorAll('main a'), false),
            fn ($link) => $this->text($link) === 'Limpiar filtros',
        ));

        $filtered = $clear($this->listPage($this->people[$who], $url.self::DECEMBER));
        $this->assertCount(1, $filtered);
        $this->assertSame(url($url), $filtered[0]->getAttribute('href'));

        $this->assertSame([], $clear($this->listPage($this->people[$who], $url)));

        // Basta una de las dos fechas, también si no sirve.
        foreach (['?desde=2026-12-01', '?hasta=2026-12-31', '?desde=ayer'] as $query) {
            $this->assertCount(1, $clear($this->listPage($this->people[$who], $url.$query)), $query);
        }
    }

    /**
     * Sin visitas en el período, el listado lo dice y no confunde con un entorno vacío.
     */
    public function test_rf09_an_empty_period_says_so(): void
    {
        $this->actingAs($this->people['ana'])->get('/mis-visitas?desde=2027-03-01&hasta=2027-03-31')
            ->assertOk()
            ->assertSeeText('Ninguna visita a tu cargo coincide con esas fechas.')
            ->assertSeeText('Prueba con otro período o limpia los filtros.')
            ->assertDontSeeText('Todavía no tienes visitas a tu cargo.');

        $this->actingAs($this->people['dean'])->get('/visitas-de-docentes?desde=2027-03-01')
            ->assertSeeText('Ninguna visita a cargo de docentes coincide con esas fechas.');

        $this->actingAs($this->people['admin'])->get('/admin/visitas?hasta=2026-01-31')
            ->assertSeeText('Ninguna visita coincide con esas fechas.');
    }

    /**
     * Si Hasta es anterior a Desde, el error aparece junto a Hasta, se anuncia al lector de
     * pantalla y el listado no se filtra (muestra todo el entorno y lo dice así).
     */
    public function test_rf09_an_inverted_period_is_reported_and_not_applied(): void
    {
        $page = $this->listPage($this->people['ana'], '/mis-visitas?desde=2026-12-31&hasta=2026-12-01');

        $this->assertSame('Hasta no puede ser anterior a Desde.', $this->text($page->getElementById('hasta-error')));
        $this->assertSame('true', $page->getElementById('hasta')?->getAttribute('aria-invalid'));
        $this->assertSame('2026-12-31', $page->getElementById('desde')?->getAttribute('value'), 'Lo escrito no se pierde.');
        $this->assertCount(4, $this->rows($page));
        $this->assertStringContainsString('4 visitas a tu cargo.', $this->text($page->querySelector('main')));
    }

    /**
     * Una fecha que no es fecha (solo posible escribiendo la dirección a mano) tampoco filtra, y el
     * error es solo de Desde: Hasta, aunque sea anterior, está bien escrita.
     */
    #[DataProvider('invalidDates')]
    public function test_rf09_an_invalid_date_is_reported_and_not_applied(string $from): void
    {
        $page = $this->listPage($this->people['ana'], "/mis-visitas?{$from}&hasta=2026-02-01");

        $this->assertSame('Escribe una fecha válida.', $this->text($page->getElementById('desde-error')));
        $this->assertNull($page->getElementById('hasta-error'), 'Con Desde mala, no se acusa a Hasta.');
        $this->assertCount(4, $this->rows($page));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidDates(): array
    {
        return [
            'día primero' => ['desde=31-12-2026'],
            'día que no existe' => ['desde=2026-02-30'],
            'texto' => ['desde=ayer'],
            'una lista' => ['desde[]=x'],
        ];
    }
}
