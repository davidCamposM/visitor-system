<?php

namespace Tests\Feature\Export;

use App\Actions\ExportVisits;
use App\Models\User;
use App\Models\Visit;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\Feature\Export\Concerns\ReadsExcelFiles;
use Tests\Feature\Visits\Concerns\BuildsVisitWorld;
use Tests\Feature\Visits\Concerns\ReadsVisitLists;
use Tests\TestCase;

/**
 * RF-10 (paso 7.4): "Mis visitas" ofrece descargar sus visitas en Excel. Sin filtros, un botón
 * descarga todas. Con filtros de fechas activos hay dos opciones: solo las filtradas ("Aplicar
 * filtros activos" en el diseño) o todas ("Exportar todo el entorno propio").
 *
 * El contenido del archivo se prueba en ExportVisitsTest; aquí, los botones, la descarga y su
 * archivo temporal.
 */
class DownloadMyVisitsTest extends TestCase
{
    use BuildsVisitWorld, ReadsExcelFiles, ReadsVisitLists, RefreshDatabase;

    private const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    private User $ana;

    /**
     * Archivos que crea la prueba para leer lo descargado; se borran al terminar.
     *
     * @var list<string>
     */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Día fijo: el nombre del archivo lleva la fecha de la descarga.
        $this->travelTo('2026-12-15 10:00');

        $this->ana = User::factory()->teacher()->create();

        foreach ([
            'de noviembre' => ['2026-11-10', '2026-11-12'],
            'del 28-nov al 3-dic' => ['2026-11-28', '2026-12-03'],
            'de diciembre' => ['2026-12-10', '2026-12-12'],
            'de enero' => ['2027-01-05', '2027-01-06'],
        ] as $name => [$from, $to]) {
            Visit::factory()->for($this->ana, 'responsible')->create(['visitor_name' => $name, 'starts_on' => $from, 'ends_on' => $to]);
        }
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), array_filter($this->files, is_file(...)));

        parent::tearDown();
    }

    /**
     * Sin filtros, un solo botón descarga todas las visitas a cargo de la persona.
     */
    public function test_rf10_without_filters_my_visits_offers_to_download_them_all(): void
    {
        $page = $this->listPage($this->ana, '/mis-visitas');

        $this->assertSame(['Descargar Excel' => url('/mis-visitas/excel')], $this->downloadLinks($page));
    }

    /**
     * Con filtros activos, dos opciones: solo las filtradas, con las mismas fechas (y nada más de la
     * dirección, como la página), o todas.
     */
    #[DataProvider('activeFilters')]
    public function test_rf10_with_active_filters_it_offers_the_filtered_visits_or_all_of_them(string $query, string $filtered): void
    {
        $page = $this->listPage($this->ana, "/mis-visitas?{$query}");

        $this->assertSame([
            'Solo las filtradas, en Excel' => url("/mis-visitas/excel?{$filtered}"),
            'Todas mis visitas, en Excel' => url('/mis-visitas/excel'),
        ], $this->downloadLinks($page));

        // Ambas opciones van juntas, bajo un mismo nombre que leen los lectores de pantalla.
        $group = $page->querySelector('main [role="group"]');
        $this->assertNotNull($group);
        $this->assertSame('Descargar Excel:', $this->text($page->getElementById($group->getAttribute('aria-labelledby'))));
        $this->assertCount(2, $group->querySelectorAll('a'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function activeFilters(): array
    {
        return [
            'diciembre' => ['desde=2026-12-01&hasta=2026-12-31', 'desde=2026-12-01&hasta=2026-12-31'],
            'solo Desde' => ['desde=2026-12-10', 'desde=2026-12-10'],
            'solo Hasta, con Desde vacía' => ['desde=&hasta=2026-11-12', 'hasta=2026-11-12'],
            'diciembre, en la página 1' => ['desde=2026-12-01&hasta=2026-12-31&page=1', 'desde=2026-12-01&hasta=2026-12-31'],
        ];
    }

    /**
     * Si las fechas no sirven, el listado no se filtra (muestra el error): se ofrece descargar todas,
     * lo mismo que se ve.
     */
    public function test_with_dates_that_do_not_work_it_offers_all_of_them(): void
    {
        $page = $this->listPage($this->ana, '/mis-visitas?desde=2026-12-31&hasta=2026-12-01');

        $this->assertSame(['Descargar Excel' => url('/mis-visitas/excel')], $this->downloadLinks($page));
    }

    /**
     * Sin visitas que descargar, no se ofrece la descarga: ni sin visitas a cargo, ni cuando ninguna
     * coincide con los filtros.
     */
    public function test_without_visits_there_is_nothing_to_download(): void
    {
        $nobody = User::factory()->teacher()->create();

        $this->assertSame([], $this->downloadLinks($this->listPage($nobody, '/mis-visitas')));
        $this->assertSame([], $this->downloadLinks($this->listPage($this->ana, '/mis-visitas?desde=2025-01-01&hasta=2025-01-31')));
    }

    /**
     * RF-10: el archivo tiene las mismas visitas que el listado, con los filtros de la dirección o sin
     * ellos, y su nombre dice el período (o, si son todas, el día de la descarga).
     *
     * @param  list<string>  $expected
     */
    #[DataProvider('downloads')]
    public function test_rf10_the_file_has_the_visits_of_the_list_and_says_its_period(string $query, array $expected, string $fileName): void
    {
        $response = $this->actingAs($this->ana)->get("/mis-visitas/excel?{$query}");

        $response->assertOk()
            ->assertHeader('Content-Type', self::XLSX)
            ->assertDownload($fileName);
        $names = $this->names($this->rowsOf($this->send($response)));
        $this->assertSame($expected, $names);
        $this->assertSame($this->visitorNames($this->listPage($this->ana, "/mis-visitas?{$query}")), $names);
    }

    /**
     * @return array<string, array{string, list<string>, string}>
     */
    public static function downloads(): array
    {
        return [
            'todas' => ['', ['de enero', 'de diciembre', 'del 28-nov al 3-dic', 'de noviembre'], 'mis-visitas-2026-12-15.xlsx'],
            'diciembre' => ['desde=2026-12-01&hasta=2026-12-31', ['de diciembre', 'del 28-nov al 3-dic'], 'mis-visitas-2026-12-01-al-2026-12-31.xlsx'],
            'solo Desde' => ['desde=2026-12-10', ['de enero', 'de diciembre'], 'mis-visitas-desde-2026-12-10.xlsx'],
            'solo Hasta' => ['hasta=2026-11-12', ['de noviembre'], 'mis-visitas-hasta-2026-11-12.xlsx'],
        ];
    }

    /**
     * La autoridad descarga sus visitas, no las de los docentes (están en otro listado); nadie
     * descarga las eliminadas ni las de otras personas.
     */
    #[DataProvider('accounts')]
    public function test_rf10_each_account_downloads_only_the_visits_in_its_charge(string $who): void
    {
        $owner = $this->world()[$who];

        $names = $this->names($this->rowsOf($this->send($this->actingAs($owner)->get('/mis-visitas/excel')->assertOk())));

        $this->assertNotEmpty($names);
        $this->assertSame($this->visitorNames($this->listPage($owner, '/mis-visitas')), $names);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function accounts(): array
    {
        return [
            'docente' => ['ana'],
            'autoridad' => ['dean'],
        ];
    }

    /**
     * Unas fechas que no sirven no se ignoran en silencio (se descargaría otra cosa que la pedida):
     * se vuelve al listado con esas fechas, que muestra el error. No se arma ningún archivo.
     */
    #[DataProvider('wrongDates')]
    public function test_dates_that_do_not_work_lead_back_to_the_list(string $query): void
    {
        $this->mock(ExportVisits::class, fn (MockInterface $mock) => $mock->shouldNotReceive('handle'));

        $this->actingAs($this->ana)
            ->get("/mis-visitas/excel?{$query}")
            ->assertRedirect(url("/mis-visitas?{$query}"));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function wrongDates(): array
    {
        return [
            'Hasta antes que Desde' => ['desde=2026-12-31&hasta=2026-12-01'],
            'una fecha que no existe' => ['desde=2026-02-30'],
        ];
    }

    /**
     * El archivo tiene datos personales: ni el navegador ni un servidor intermedio lo guardan.
     */
    public function test_the_file_is_not_kept_in_any_cache(): void
    {
        $response = $this->actingAs($this->ana)->get('/mis-visitas/excel');
        $this->send($response);

        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringNotContainsString('public', $cacheControl);
    }

    /**
     * El archivo se arma en la carpeta temporal y se borra al enviarlo: no quedan copias en el
     * servidor.
     */
    public function test_the_temporary_file_is_deleted_once_sent(): void
    {
        $response = $this->actingAs($this->ana)->get('/mis-visitas/excel')->assertOk();
        $this->assertInstanceOf(BinaryFileResponse::class, $response->baseResponse);
        $path = $response->baseResponse->getFile()->getPathname();

        $this->assertFileExists($path);
        $this->assertStringStartsWith(sys_get_temp_dir().DIRECTORY_SEPARATOR, $path);

        $this->send($response);

        $this->assertFileDoesNotExist($path);
    }

    /**
     * Si el archivo no se puede armar (por ejemplo, sin la extensión zip), el error se informa y el
     * archivo temporal tampoco queda.
     */
    public function test_the_temporary_file_is_deleted_if_the_file_cannot_be_made(): void
    {
        $used = null;
        $this->mock(ExportVisits::class, function (MockInterface $mock) use (&$used) {
            $mock->shouldReceive('handle')->once()->andReturnUsing(function (User $user, string $path) use (&$used) {
                $this->assertFileExists($path);
                $used = $path;

                throw new RuntimeException('No se pudo armar el archivo.');
            });
        });
        $this->withoutExceptionHandling();

        try {
            $this->actingAs($this->ana)->get('/mis-visitas/excel');
            $this->fail('El error debía informarse.');
        } catch (RuntimeException $error) {
            $this->assertSame('No se pudo armar el archivo.', $error->getMessage());
        }

        $this->assertIsString($used);
        $this->assertFileDoesNotExist($used);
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
            if (str_contains($link->getAttribute('href') ?? '', '/mis-visitas/excel')) {
                $links[$this->text($link)] = $link->getAttribute('href');
            }
        }

        return $links;
    }

    /**
     * Filas de un archivo Excel recibido.
     *
     * @return list<list<mixed>>
     */
    private function rowsOf(string $content): array
    {
        $path = $this->files[] = sys_get_temp_dir().'/prueba-descarga-'.bin2hex(random_bytes(6)).'.xlsx';
        file_put_contents($path, $content);

        return $this->firstSheetRows($path);
    }
}
