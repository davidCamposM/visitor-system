<?php

namespace Tests\Feature\Export;

use App\Actions\ExportVisits;
use App\Contracts\SpreadsheetWriter;
use App\Domain\DateRange;
use App\Enums\Agreement;
use App\Enums\PostgraduateProgram;
use App\Enums\VisitorPosition;
use App\Enums\VisitorSex;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Export\Concerns\ReadsExcelFiles;
use Tests\Feature\Visits\Concerns\BuildsVisitWorld;
use Tests\Feature\Visits\Concerns\ReadsVisitLists;
use Tests\TestCase;

/**
 * RF-10: el archivo Excel de "Mis visitas" (acción ExportVisits). Tiene exactamente las visitas
 * del listado, en su orden, con o sin los filtros de fechas (RF-09), y todos sus datos. Cómo se
 * escribe el archivo se prueba en SpreadsheetWriterTest; la descarga desde "Mis visitas", en
 * DownloadMyVisitsTest, y quién descarga, en ExportPermissionTest.
 */
class ExportVisitsTest extends TestCase
{
    use BuildsVisitWorld, ReadsExcelFiles, ReadsVisitLists, RefreshDatabase;

    /**
     * Encabezados del archivo, en el orden del formulario y del detalle.
     */
    private const HEADER = [
        'Persona visitante', 'Sexo', 'Correo electrónico', 'Desde', 'Hasta', 'Estado', 'Tipo',
        'Institución de origen', 'Cargo en la institución de origen', 'Convenio con la UdeC',
        'Institución del convenio', 'Observación adicional', 'Objetivo de la visita', 'País',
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
                'agreement' => Agreement::Other,
                'agreement_institution' => 'CONAF',
                'additional_note' => 'Viene con su equipo.',
                'purpose' => "Dictar un seminario.\nReunirse con el grupo de investigación.",
                'country' => 'Chile',
                'location' => 'Auditorio',
            ]);

        $rows = $this->export($ana);

        $this->assertSame([self::HEADER, [
            'Rosa Contreras', 'Mujer', 'rosa@example.com', '2026-12-16', '2026-12-18', 'En curso',
            'Postgrado (Doctorado), Seminario', 'Universidad Austral de Chile', 'Postdoctorante', 'Sí', 'CONAF', 'Viene con su equipo.',
            "Dictar un seminario.\nReunirse con el grupo de investigación.", 'Chile', 'Auditorio',
            'Ana Muñoz', 'Diego Soto', '2026-12-17',
        ]], $rows);
    }

    /**
     * La fecha de registro va sin su hora: con ella, filtrar por un día en Excel no la encontraría.
     */
    public function test_the_registration_date_has_no_time(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 16:45', 'America/Santiago'));
        $ana = User::factory()->teacher()->create();
        Visit::factory()->for($ana, 'responsible')->create();

        $registered = $this->firstSheetRows($this->exportFile($ana), keepDates: true)[1][17];

        $this->assertInstanceOf(DateTimeInterface::class, $registered);
        $this->assertSame('2026-12-17 00:00', $registered->format('Y-m-d H:i'));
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
        $rows = $this->export($owner);

        $this->assertCount(24, $list, 'Las 22 visitas nuevas y las 2 del mundo.');
        $this->assertSame($list, $this->names($rows));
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

        $rows = $this->export($ana);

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
        $rows = $this->export($ana, $from, $to);

        $this->assertSame($expected, $this->names($rows));
        $this->assertSame($this->visitorNames($this->listPage($ana, "/mis-visitas?{$query}")), $this->names($rows));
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
        $rows = $this->export(User::factory()->teacher()->create());

        $this->assertSame([self::HEADER], $rows);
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

        $rows = $this->export($ana);

        $this->assertSame(['Gerente de operaciones', 'Sin informar'], array_column(array_slice($rows, 1), 8));
        $this->assertSame(['Postgrado', 'Pregrado'], array_column(array_slice($rows, 1), 6));
    }

    /**
     * Convenio: Sí o No en una columna, para filtrar y contar, y la institución en otra, también cuando es
     * la de origen. Las visitas registradas antes de preguntarlo dicen "Sin informar", no "No".
     */
    public function test_the_agreement_and_its_institution_have_their_own_columns(): void
    {
        $ana = User::factory()->teacher()->create();

        foreach ([
            ['starts_on' => '2026-12-04', 'agreement' => Agreement::None],
            ['starts_on' => '2026-12-03', 'agreement' => Agreement::Origin],
            ['starts_on' => '2026-12-02', 'agreement' => Agreement::Other, 'agreement_institution' => 'CONAF'],
            ['starts_on' => '2026-12-01', 'agreement' => null],
        ] as $visit) {
            Visit::factory()->for($ana, 'responsible')->create(['origin_institution' => 'INFOR', ...$visit]);
        }

        $rows = array_slice($this->export($ana), 1);

        $this->assertSame(['No', 'Sí', 'Sí', 'Sin informar'], array_column($rows, 9));
        $this->assertSame(['', 'INFOR', 'CONAF', ''], array_column($rows, 10));
        // Sin observación, la celda queda vacía.
        $this->assertSame(['', '', '', ''], array_column($rows, 11));
    }

    /**
     * El caso de uso dice qué lleva la hoja: su nombre, sus encabezados y un ancho para leer cada
     * columna sin ajustarla.
     */
    public function test_it_says_what_the_sheet_has(): void
    {
        $this->mock(SpreadsheetWriter::class, fn (MockInterface $mock) => $mock->shouldReceive('write')->once()
            ->withArgs(function (string $sheet, array $columns) {
                $this->assertSame('Visitas', $sheet);
                $this->assertSame(self::HEADER, array_keys($columns));
                $this->assertSame([28, 9, 30, 12, 12, 12, 30, 32, 24, 22, 32, 50, 50, 14, 28, 26, 26, 16], array_values($columns));

                return true;
            })
            ->andReturn('/tmp/visitas.xlsx'));

        $this->assertSame('/tmp/visitas.xlsx', app(ExportVisits::class)->handle(Visit::query()), 'Entrega el archivo que recibe.');
    }

    /**
     * RNF-05: cada bloque se lee cuando se necesita. Quien escribe el archivo recibe las primeras filas
     * antes de que se lean las demás, así que nunca están todas en la memoria.
     */
    public function test_the_visits_are_read_while_the_file_is_written(): void
    {
        $ana = User::factory()->teacher()->create();
        Visit::factory()->count(501)->for($ana, 'responsible')->create();
        $blocksRead = 0;
        DB::listen(function (QueryExecuted $query) use (&$blocksRead) {
            $blocksRead += (int) str_starts_with($query->sql, 'select * from `visits`');
        });
        $blocksReadByRow = [];
        $this->mock(SpreadsheetWriter::class, function (MockInterface $mock) use (&$blocksRead, &$blocksReadByRow) {
            $mock->shouldReceive('write')->once()->andReturnUsing(function (string $sheet, array $columns, iterable $rows) use (&$blocksRead, &$blocksReadByRow) {
                foreach ($rows as $row) {
                    $blocksReadByRow[] = $blocksRead;
                }

                return '/tmp/visitas.xlsx';
            });
        });

        app(ExportVisits::class)->handle(Visit::query()->ownedBy($ana));

        $this->assertSame([...array_fill(0, 500, 1), 2], $blocksReadByRow);
    }

    /**
     * Las filas del archivo, con cada fecha como AAAA-MM-DD.
     *
     * @return list<list<mixed>>
     */
    private function export(User $user, ?string $from = null, ?string $to = null): array
    {
        return $this->firstSheetRows($this->exportFile($user, new DateRange(
            $from === null ? null : CarbonImmutable::parse($from),
            $to === null ? null : CarbonImmutable::parse($to),
        )));
    }

    private function exportFile(User $user, DateRange $range = new DateRange): string
    {
        return $this->files[] = app(ExportVisits::class)->handle(Visit::query()->ownedBy($user), $range);
    }
}
