<?php

namespace Tests\Feature\Export;

use App\Actions\ExportVisits;
use App\Domain\DateRange;
use App\Enums\PostgraduateProgram;
use App\Enums\VisitorPosition;
use App\Enums\VisitorSex;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Export\Concerns\ReadsExcelFiles;
use Tests\Feature\Visits\Concerns\BuildsVisitWorld;
use Tests\Feature\Visits\Concerns\ReadsVisitLists;
use Tests\TestCase;
use ZipArchive;

/**
 * RF-10: el archivo Excel de "Mis visitas" (acción ExportVisits). Tiene exactamente las visitas
 * del listado, en su orden, con o sin los filtros de fechas (RF-09), y todos sus datos. La
 * descarga desde "Mis visitas" se prueba en DownloadMyVisitsTest, y quién descarga, en
 * ExportPermissionTest.
 */
class ExportVisitsTest extends TestCase
{
    use BuildsVisitWorld, ReadsExcelFiles, ReadsVisitLists, RefreshDatabase;

    /**
     * Encabezados del archivo, en el orden del formulario y del detalle.
     */
    private const HEADER = [
        'Persona visitante', 'Sexo', 'Correo electrónico', 'Desde', 'Hasta', 'Estado', 'Tipo',
        'Institución de origen', 'Cargo en la institución de origen', 'Objetivo de la visita', 'País',
        'Lugar en la Facultad', 'Responsable', 'Registrada por', 'Fecha de registro',
    ];

    /**
     * Archivos creados por la prueba, que se borran al terminar.
     *
     * @var list<string>
     */
    private array $files = [];

    protected function tearDown(): void
    {
        array_map(unlink(...), array_filter($this->files, is_file(...)));

        parent::tearDown();
    }

    public function test_rf10_the_file_has_a_header_and_every_field_of_each_visit(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 10:00', 'America/Santiago'));
        $ana = User::factory()->teacher()->create(['name' => 'Ana Muñoz']);
        $dean = User::factory()->authority()->create(['name' => 'Diego Soto']);

        Visit::factory()
            ->for($ana, 'responsible')
            ->for($dean, 'creator')
            ->ofTypes('postgraduate', 'seminar')
            ->create([
                'visitor_name' => 'Rosa Contreras',
                'visitor_sex' => VisitorSex::Female,
                'visitor_email' => 'rosa@example.com',
                'starts_on' => '2026-12-16',
                'ends_on' => '2026-12-18',
                'postgraduate_program' => PostgraduateProgram::Doctorate,
                'origin_institution' => 'Universidad Austral de Chile',
                'visitor_position' => VisitorPosition::Postdoc,
                'purpose' => "Dictar un seminario.\nReunirse con el grupo de investigación.",
                'country' => 'Chile',
                'location' => 'Auditorio',
            ]);

        [$rows, $count] = $this->export($ana);

        $this->assertSame(1, $count);
        $this->assertSame([self::HEADER, [
            'Rosa Contreras', 'Mujer', 'rosa@example.com', '2026-12-16', '2026-12-18', 'En curso',
            'Postgrado (Doctorado), Seminario', 'Universidad Austral de Chile', 'Postdoctorante',
            "Dictar un seminario.\nReunirse con el grupo de investigación.", 'Chile', 'Auditorio',
            'Ana Muñoz', 'Diego Soto', '2026-12-17',
        ]], $rows);
    }

    /**
     * Las fechas son fechas de Excel (se pueden ordenar y filtrar), mostradas como día-mes-año.
     */
    public function test_dates_are_real_dates_shown_as_day_month_year(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 16:45', 'America/Santiago'));
        $ana = User::factory()->teacher()->create();
        Visit::factory()->for($ana, 'responsible')->create(['starts_on' => '2026-03-05', 'ends_on' => '2026-03-09']);

        $path = $this->exportFile($ana);
        $cells = $this->firstSheetRows($path, keepDates: true)[1];

        foreach ([3 => '2026-03-05', 4 => '2026-03-09', 14 => '2026-12-17'] as $column => $day) {
            $this->assertInstanceOf(DateTimeInterface::class, $cells[$column]);
            // Solo el día: la hora no se guarda, para que filtrar por fecha en Excel funcione.
            $this->assertSame("{$day} 00:00", $cells[$column]->format('Y-m-d H:i'));
        }

        $this->assertStringContainsString('formatCode="dd-mm-yyyy"', $this->zipEntry($path, 'xl/styles.xml'));
    }

    /**
     * RF-10: el archivo tiene exactamente las visitas de "Mis visitas", también las de las páginas
     * siguientes y en el mismo orden (a igual fecha de inicio, la registrada después primero).
     * Nunca las eliminadas ni las de otras personas: la autoridad descarga las suyas, no las de
     * los docentes, que ve en otro listado.
     */
    #[DataProvider('accounts')]
    public function test_rf10_the_file_has_exactly_the_visits_of_my_list_in_its_order(string $who): void
    {
        $people = $this->world();
        $owner = $people[$who];

        foreach (range(1, 22) as $i) {
            Visit::factory()->for($owner, 'responsible')->create([
                'visitor_name' => "Visita {$i}",
                // Varias comparten la fecha de inicio, para que cuente el desempate.
                'starts_on' => CarbonImmutable::parse('2026-01-01')->addDays(intdiv($i, 3)),
            ]);
        }

        $list = [
            ...$this->visitorNames($this->listPage($owner, '/mis-visitas?page=1')),
            ...$this->visitorNames($this->listPage($owner, '/mis-visitas?page=2')),
        ];
        [$rows, $count] = $this->export($owner);

        $this->assertCount(24, $list, 'Las 22 visitas nuevas y las 2 del mundo.');
        $this->assertSame($list, $this->names($rows));
        $this->assertSame(24, $count);
        $this->assertNotContains('de Ana, eliminada', $this->names($rows));
        $this->assertNotContains('de Beto', $this->names($rows));
    }

    /**
     * Las visitas se leen por bloques de 500, cada uno a partir de la última leída: aunque el corte
     * caiga entre visitas con la misma fecha de inicio, ninguna se repite ni se pierde, y el orden es
     * el del listado.
     */
    public function test_reading_in_blocks_never_repeats_or_skips_a_visit(): void
    {
        $ana = User::factory()->teacher()->create();
        // 520 visitas en dos fechas: el corte entre la fila 500 y la 501 cae dentro de la segunda.
        Visit::factory()->count(260)->for($ana, 'responsible')->create(['starts_on' => '2026-12-10', 'ends_on' => '2026-12-12']);
        Visit::factory()->count(260)->for($ana, 'responsible')->create(['starts_on' => '2026-11-10', 'ends_on' => '2026-11-12']);
        Visit::query()->update(['visitor_name' => DB::raw("concat('Visita ', id)")]);

        [$rows, $count] = $this->export($ana);

        $this->assertSame(520, $count);
        $this->assertSame(Visit::query()->ownedBy($ana)->listOrder()->pluck('visitor_name')->all(), $this->names($rows));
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
     * RF-09 y RF-10: con filtros, el archivo tiene las mismas visitas que el listado filtrado,
     * también las que cruzan el límite del período.
     */
    #[DataProvider('filters')]
    public function test_rf10_with_filters_the_file_has_the_same_visits_as_the_filtered_list(?string $from, ?string $to, array $expected): void
    {
        $ana = User::factory()->teacher()->create();
        $visits = [
            'nov' => ['2026-11-20', '2026-11-25'],
            'nov-dic' => ['2026-11-28', '2026-12-03'],
            'dic' => ['2026-12-10', '2026-12-10'],
            'dic-ene' => ['2026-12-30', '2027-01-02'],
            'ene' => ['2027-01-10', '2027-01-12'],
        ];
        foreach ($visits as $name => [$starts, $ends]) {
            Visit::factory()->for($ana, 'responsible')->create(['visitor_name' => $name, 'starts_on' => $starts, 'ends_on' => $ends]);
        }

        $query = http_build_query(array_filter(['desde' => $from, 'hasta' => $to]));
        [$rows, $count] = $this->export($ana, $from, $to);

        $this->assertSame($expected, $this->names($rows));
        $this->assertSame($this->visitorNames($this->listPage($ana, "/mis-visitas?{$query}")), $this->names($rows));
        $this->assertSame(count($expected), $count);
    }

    /**
     * @return array<string, array{?string, ?string, list<string>}>
     */
    public static function filters(): array
    {
        return [
            'sin filtros' => [null, null, ['ene', 'dic-ene', 'dic', 'nov-dic', 'nov']],
            'diciembre' => ['2026-12-01', '2026-12-31', ['dic-ene', 'dic', 'nov-dic']],
            'solo Desde' => ['2026-12-10', null, ['ene', 'dic-ene', 'dic']],
            'solo Hasta' => [null, '2026-11-28', ['nov-dic', 'nov']],
        ];
    }

    /**
     * Sin visitas (o ninguna en el período), el archivo tiene solo los encabezados.
     */
    public function test_without_visits_the_file_has_only_the_header(): void
    {
        [$rows, $count] = $this->export(User::factory()->teacher()->create());

        $this->assertSame([self::HEADER], $rows);
        $this->assertSame(0, $count);
    }

    /**
     * Cargo: el escrito con "Otro", o "Sin informar" en las visitas registradas antes de pedirlo.
     * Un tipo sin programa, también Postgrado, se escribe solo.
     */
    public function test_the_position_is_written_or_not_given(): void
    {
        $ana = User::factory()->teacher()->create();
        Visit::factory()->for($ana, 'responsible')->ofTypes('postgraduate')->create([
            'starts_on' => '2026-12-02',
            'postgraduate_program' => null,
            'visitor_position' => VisitorPosition::Other,
            'visitor_position_other' => 'Gerente de operaciones',
        ]);
        Visit::factory()->for($ana, 'responsible')->ofTypes('undergraduate')->create(['starts_on' => '2026-12-01', 'visitor_position' => null]);

        [$rows] = $this->export($ana);

        $this->assertSame(['Gerente de operaciones', 'Sin informar'], array_column(array_slice($rows, 1), 8));
        $this->assertSame(['Postgrado', 'Pregrado'], array_column(array_slice($rows, 1), 6));
    }

    /**
     * Seguridad: un texto que empieza como una fórmula (=, +, -, @) se guarda como texto. Si no,
     * Excel lo calcularía al abrir el archivo y podría, por ejemplo, abrir un enlace.
     */
    public function test_text_that_looks_like_a_formula_stays_text(): void
    {
        $ana = User::factory()->teacher()->create();
        $formula = '=HYPERLINK("https://example.com","Ver")';
        Visit::factory()->for($ana, 'responsible')->create([
            'visitor_name' => $formula,
            'origin_institution' => '@SUM(1+1)',
            'purpose' => '+56 9 1234 5678',
            'location' => '-1',
        ]);

        $path = $this->exportFile($ana);
        $row = $this->firstSheetRows($path)[1];

        $this->assertSame([$formula, '@SUM(1+1)', '+56 9 1234 5678', '-1'], [$row[0], $row[7], $row[9], $row[11]]);
        $this->assertStringNotContainsString('<f>', $this->zipEntry($path, 'xl/worksheets/sheet1.xml'));
    }

    /**
     * La hoja se llama "Visitas", los encabezados (en negrita, blanco sobre el azul del sistema)
     * quedan fijos al bajar y tienen filtros, y las columnas tienen ancho para leerse sin
     * ajustarlas.
     */
    public function test_the_sheet_keeps_the_header_visible_with_filters(): void
    {
        $ana = User::factory()->teacher()->create();
        Visit::factory()->count(2)->for($ana, 'responsible')->create();

        $path = $this->exportFile($ana);
        $sheet = $this->zipEntry($path, 'xl/worksheets/sheet1.xml');

        $this->assertMatchesRegularExpression('/<sheet [^>]*name="Visitas"/', $this->zipEntry($path, 'xl/workbook.xml'));
        $this->assertMatchesRegularExpression('/<pane [^>]*ySplit="1"[^>]*state="frozen"/', $sheet);
        $this->assertStringContainsString('<autoFilter ref="A1:O3"', $sheet);
        $styles = $this->zipEntry($path, 'xl/styles.xml');
        preg_match_all('/<font>.*?<\/font>/', $styles, $fonts);
        $this->assertNotEmpty(array_filter($fonts[0], fn (string $font) => str_contains($font, '<b/>') && str_contains($font, '<color rgb="FFFFFFFF"/>')));
        $this->assertStringContainsString('<fgColor rgb="FF1C3459"/>', $styles);
        // Por ejemplo, el nombre y el objetivo, la columna más ancha.
        $this->assertStringContainsString('<col min="1" max="1" width="28" customWidth="true"/>', $sheet);
        $this->assertStringContainsString('<col min="10" max="10" width="50" customWidth="true"/>', $sheet);
    }

    /**
     * Las filas del archivo, sin las fechas como objeto: cada fecha como AAAA-MM-DD. También el
     * número de visitas que devuelve la acción.
     *
     * @return array{list<list<mixed>>, int}
     */
    private function export(User $user, ?string $from = null, ?string $to = null): array
    {
        $path = $this->newFile();
        $count = app(ExportVisits::class)->handle(
            Visit::query()->ownedBy($user),
            $path,
            new DateRange(
                $from === null ? null : CarbonImmutable::parse($from),
                $to === null ? null : CarbonImmutable::parse($to),
            ),
        );

        return [$this->firstSheetRows($path), $count];
    }

    private function exportFile(User $user): string
    {
        $path = $this->newFile();
        app(ExportVisits::class)->handle(Visit::query()->ownedBy($user), $path);

        return $path;
    }

    private function newFile(): string
    {
        return $this->files[] = sys_get_temp_dir().'/prueba-exportacion-'.bin2hex(random_bytes(6)).'.xlsx';
    }

    /**
     * Contenido de un archivo interno del .xlsx (que es un .zip de archivos XML).
     */
    private function zipEntry(string $path, string $entry): string
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $content = $zip->getFromName($entry);
        $zip->close();

        $this->assertIsString($content, "Falta {$entry} en el archivo.");

        return $content;
    }
}
