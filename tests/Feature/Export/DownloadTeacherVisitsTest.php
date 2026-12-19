<?php

namespace Tests\Feature\Export;

use App\Actions\ExportVisits;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\Feature\Export\Concerns\ReadsExcelFiles;
use Tests\Feature\Visits\Concerns\ReadsVisitLists;
use Tests\TestCase;

/**
 * RF-10, cambio pedido el 19-12-2026: las autoridades también descargan en Excel "Visitas de
 * docentes", con los mismos botones que "Mis visitas". El archivo tiene exactamente las visitas del
 * listado: las de todos los docentes (también los desactivados), nunca las de una autoridad ni
 * las eliminadas. Lo decide VisitPolicy@exportTeachers: solo las autoridades.
 */
class DownloadTeacherVisitsTest extends TestCase
{
    use ReadsExcelFiles, ReadsVisitLists, RefreshDatabase;

    private const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    /**
     * @var array<string, User>
     */
    private array $people;

    protected function setUp(): void
    {
        parent::setUp();

        // Día fijo: el nombre del archivo lleva la fecha de la descarga.
        $this->travelTo('2026-12-15 10:00');

        $this->people = [
            'dean' => User::factory()->authority()->create(),
            'vice' => User::factory()->authority()->create(),
            'ana' => User::factory()->teacher()->create(),
            'beto' => User::factory()->teacher()->create(),
            'carla' => User::factory()->teacher()->inactive()->create(),
            'admin' => User::factory()->admin()->create(),
        ];

        $visit = fn (string $name, string $who, string $from, string $to) => Visit::factory()
            ->for($this->people[$who], 'responsible')
            ->create(['visitor_name' => $name, 'starts_on' => $from, 'ends_on' => $to]);

        $visit('de Ana, noviembre', 'ana', '2026-11-10', '2026-11-12');
        $visit('de Ana, del 28-nov al 3-dic', 'ana', '2026-11-28', '2026-12-03');
        $visit('de Beto, diciembre', 'beto', '2026-12-10', '2026-12-12');
        $visit('de Beto, enero', 'beto', '2027-01-05', '2027-01-06');
        $visit('de Carla, desactivada', 'carla', '2026-12-20', '2026-12-21');
        $visit('del Decano', 'dean', '2026-12-11', '2026-12-11');
        $visit('de la Vicedecana', 'vice', '2026-12-11', '2026-12-11');
        $visit('de Ana, eliminada', 'ana', '2026-12-11', '2026-12-11')->delete();
    }

    /**
     * Sin filtros, un solo botón descarga todas las visitas de docentes.
     */
    public function test_rf10_without_filters_the_list_offers_to_download_them_all(): void
    {
        $page = $this->listPage($this->people['dean'], '/visitas-de-docentes');

        $this->assertSame(['Descargar Excel' => url('/visitas-de-docentes/excel')], $this->downloadLinks($page));
    }

    /**
     * Con filtros activos, dos opciones, juntas bajo "Descargar Excel:": solo las filtradas, con las
     * mismas fechas, o todas.
     */
    public function test_rf10_with_active_filters_it_offers_the_filtered_visits_or_all_of_them(): void
    {
        $page = $this->listPage($this->people['dean'], '/visitas-de-docentes?desde=2026-12-01&hasta=2026-12-31&page=1');

        $this->assertSame([
            'Solo las filtradas, en Excel' => url('/visitas-de-docentes/excel?desde=2026-12-01&hasta=2026-12-31'),
            'Todas las visitas de docentes, en Excel' => url('/visitas-de-docentes/excel'),
        ], $this->downloadLinks($page));

        $group = $page->querySelector('main [role="group"]');
        $this->assertNotNull($group);
        $this->assertSame('Descargar Excel:', $this->text($page->getElementById($group->getAttribute('aria-labelledby'))));
    }

    /**
     * Si ninguna visita coincide con los filtros, no se ofrece la descarga.
     */
    public function test_without_visits_to_show_there_is_nothing_to_download(): void
    {
        $this->assertSame([], $this->downloadLinks($this->listPage($this->people['dean'], '/visitas-de-docentes?desde=2025-01-01&hasta=2025-01-31')));
    }

    /**
     * RF-10: el archivo tiene las mismas visitas que el listado, con o sin filtros: las de todos los
     * docentes, también los desactivados; nunca las de una autoridad ni las eliminadas. Su nombre
     * dice el período o, si son todas, el día de la descarga.
     *
     * @param  list<string>  $expected
     */
    #[DataProvider('downloads')]
    public function test_rf10_the_file_has_the_visits_of_the_list_and_says_its_period(string $query, array $expected, string $fileName): void
    {
        $response = $this->actingAs($this->people['dean'])->get("/visitas-de-docentes/excel?{$query}");

        $response->assertOk()
            ->assertHeader('Content-Type', self::XLSX)
            ->assertDownload($fileName);
        $names = $this->names($this->rowsOf($this->send($response)));
        $this->assertSame($expected, $names);
        $this->assertSame($this->visitorNames($this->listPage($this->people['dean'], "/visitas-de-docentes?{$query}")), $names);
    }

    /**
     * @return array<string, array{string, list<string>, string}>
     */
    public static function downloads(): array
    {
        return [
            'todas' => ['', ['de Beto, enero', 'de Carla, desactivada', 'de Beto, diciembre', 'de Ana, del 28-nov al 3-dic', 'de Ana, noviembre'], 'visitas-de-docentes-2026-12-15.xlsx'],
            'diciembre' => ['desde=2026-12-01&hasta=2026-12-31', ['de Carla, desactivada', 'de Beto, diciembre', 'de Ana, del 28-nov al 3-dic'], 'visitas-de-docentes-2026-12-01-al-2026-12-31.xlsx'],
            'solo Desde' => ['desde=2026-12-15', ['de Beto, enero', 'de Carla, desactivada'], 'visitas-de-docentes-desde-2026-12-15.xlsx'],
            'solo Hasta' => ['hasta=2026-11-12', ['de Ana, noviembre'], 'visitas-de-docentes-hasta-2026-11-12.xlsx'],
        ];
    }

    /**
     * Las dos autoridades descargan lo mismo, también las visitas de las páginas siguientes y en el
     * orden del listado. Ninguna recibe sus propias visitas (están en "Mis visitas") ni las de la
     * otra.
     */
    public function test_rf10_both_authorities_download_every_page_in_the_order_of_the_list(): void
    {
        foreach (range(1, 22) as $i) {
            Visit::factory()->for($this->people['beto'], 'responsible')->create([
                'visitor_name' => "de Beto, {$i}",
                // Varias comparten la fecha de inicio, para que cuente el desempate.
                'starts_on' => CarbonImmutable::parse('2026-06-01')->addDays(intdiv($i, 3)),
            ]);
        }

        $list = [
            ...$this->visitorNames($this->listPage($this->people['dean'], '/visitas-de-docentes?page=1')),
            ...$this->visitorNames($this->listPage($this->people['dean'], '/visitas-de-docentes?page=2')),
        ];
        $this->assertCount(27, $list, 'Las 22 nuevas y las 5 de los docentes.');

        foreach (['dean', 'vice'] as $who) {
            $names = $this->names($this->rowsOf($this->send($this->actingAs($this->people[$who])->get('/visitas-de-docentes/excel')->assertOk())));

            $this->assertSame($list, $names, $who);
            $this->assertNotContains('del Decano', $names);
            $this->assertNotContains('de la Vicedecana', $names);
        }
    }

    /**
     * La consulta del listado y del archivo parte del entorno de la cuenta (Visit::visibleTo): aunque
     * se usara con un docente, nunca daría visitas que ese docente no ve, solo las suyas.
     */
    public function test_the_query_never_goes_beyond_what_the_account_sees(): void
    {
        $names = Visit::query()->ofTeachersFor($this->people['ana'])->pluck('visitor_name')->sort()->values()->all();

        $this->assertSame(['de Ana, del 28-nov al 3-dic', 'de Ana, noviembre'], $names);
    }

    /**
     * Unas fechas que no sirven no se ignoran: se vuelve a "Visitas de docentes" con esas fechas, que
     * muestra el error. No se arma ningún archivo.
     */
    public function test_dates_that_do_not_work_lead_back_to_the_list(): void
    {
        $this->mock(ExportVisits::class, fn (MockInterface $mock) => $mock->shouldNotReceive('handle'));

        $this->actingAs($this->people['dean'])
            ->get('/visitas-de-docentes/excel?desde=2026-12-31&hasta=2026-12-01')
            ->assertRedirect(url('/visitas-de-docentes?desde=2026-12-31&hasta=2026-12-01'));
    }

    /**
     * Como en "Mis visitas": el archivo no se guarda en ninguna caché y su copia temporal se borra al
     * enviarlo.
     */
    public function test_the_file_is_not_cached_and_its_temporary_copy_is_deleted(): void
    {
        $response = $this->actingAs($this->people['dean'])->get('/visitas-de-docentes/excel')->assertOk();
        $this->assertInstanceOf(BinaryFileResponse::class, $response->baseResponse);
        $path = $response->baseResponse->getFile()->getPathname();

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('public', (string) $response->headers->get('Cache-Control'));
        $this->send($response);
        $this->assertFileDoesNotExist($path);
    }

    /**
     * Solo las autoridades: el docente y el administrador reciben 403 y no se arma ningún archivo.
     */
    public function test_only_authorities_download_the_visits_of_teachers(): void
    {
        $this->mock(ExportVisits::class, fn (MockInterface $mock) => $mock->shouldNotReceive('handle'));

        foreach (['ana', 'admin'] as $who) {
            $this->actingAs($this->people[$who])->get('/visitas-de-docentes/excel')->assertForbidden();
        }
    }

    /**
     * La ruta y el botón preguntan por el permiso de descargar este listado: si se le quita a una
     * autoridad, sigue viendo "Visitas de docentes", sin botón, y la descarga responde 403. Su
     * descarga de "Mis visitas" no cambia.
     */
    public function test_the_route_and_the_button_ask_for_their_own_permission(): void
    {
        $dean = $this->people['dean'];
        Gate::before(fn (User $user, string $ability) => $ability === 'exportTeachers' ? false : null);

        $this->assertSame([], $this->downloadLinks($this->listPage($dean, '/visitas-de-docentes')));
        $this->assertSame([], $this->downloadLinks($this->listPage($dean, '/visitas-de-docentes?desde=2026-12-01')));
        $this->actingAs($dean)->get('/visitas-de-docentes/excel')->assertForbidden();
        $this->send($this->actingAs($dean)->get('/mis-visitas/excel')->assertOk());
    }

    /**
     * Enlaces de descarga del contenido de la página: texto (también el que leen los lectores de
     * pantalla) => dirección.
     *
     * @return array<string, string>
     */
    private function downloadLinks(HTMLDocument $page): array
    {
        $links = [];

        foreach ($page->querySelectorAll('main a') as $link) {
            /** @var Element $link */
            if (str_contains($link->getAttribute('href') ?? '', '/excel')) {
                $links[$this->text($link)] = $link->getAttribute('href');
            }
        }

        return $links;
    }
}
