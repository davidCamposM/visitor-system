<?php

namespace Tests\Feature\Export;

use App\Adapters\OpenSpoutWriter;
use App\Contracts\SpreadsheetWriter;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use FilesystemIterator;
use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Tests\Feature\Export\Concerns\ReadsExcelFiles;
use Throwable;
use ValueError;

/**
 * El contrato SpreadsheetWriter: qué debe cumplir quien escriba los archivos Excel del sistema. No usa
 * visitas ni la base de datos. Si se cambia la librería, se cambia writer() y todo lo demás vale igual.
 */
class SpreadsheetWriterTest extends TestCase
{
    use ReadsExcelFiles;

    private const COLUMNS = ['Nombre' => 28, 'Desde' => 12, 'Lugar' => 50];

    /**
     * Carpeta temporal propia de la prueba, para ver todo lo que se deja en ella.
     */
    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->folder = sys_get_temp_dir().'/prueba-planilla-'.bin2hex(random_bytes(6));
        mkdir($this->folder);
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->folder);

        parent::tearDown();
    }

    public function test_the_file_has_the_headings_and_every_row_in_order(): void
    {
        $path = $this->write((function () {
            yield ['Rosa Contreras', CarbonImmutable::parse('2026-12-16'), "Auditorio\nSala 2"];
            yield ['Óscar Núñez <b> & "otros"', CarbonImmutable::parse('2026-12-01'), ''];
        })());

        $this->assertSame([
            ['Nombre', 'Desde', 'Lugar'],
            ['Rosa Contreras', '2026-12-16', "Auditorio\nSala 2"],
            ['Óscar Núñez <b> & "otros"', '2026-12-01', ''],
        ], $this->firstSheetRows($path));
        $this->assertMatchesRegularExpression('/<sheet [^>]*name="Visitas"/', $this->zipEntry($path, 'xl/workbook.xml'));
    }

    /**
     * Las fechas son fechas de Excel (se pueden ordenar y filtrar), mostradas como día-mes-año.
     */
    public function test_dates_are_real_dates_shown_as_day_month_year(): void
    {
        $path = $this->write([['Rosa', CarbonImmutable::parse('2026-03-05', 'America/Santiago'), 'Auditorio']]);

        $date = $this->firstSheetRows($path, keepDates: true)[1][1];

        $this->assertInstanceOf(DateTimeInterface::class, $date);
        $this->assertSame('2026-03-05 00:00', $date->format('Y-m-d H:i'));
        $this->assertStringContainsString('formatCode="dd-mm-yyyy"', $this->zipEntry($path, 'xl/styles.xml'));
    }

    /**
     * Seguridad: un texto que empieza como una fórmula (=, +, -, @) se guarda como texto. Si no,
     * Excel lo calcularía al abrir el archivo y podría, por ejemplo, abrir un enlace.
     */
    public function test_text_that_looks_like_a_formula_stays_text(): void
    {
        $texts = ['=HYPERLINK("https://example.com","Ver")', '@SUM(1+1)', '+56 9 1234 5678', '-1', '=1+1'];

        $path = $this->write(array_map(fn (string $text) => [$text, $text, $text], $texts));

        $this->assertSame($texts, $this->names($this->firstSheetRows($path)));
        $this->assertStringNotContainsString('<f>', $this->zipEntry($path, 'xl/worksheets/sheet1.xml'));
    }

    /**
     * Los encabezados (en negrita, blanco sobre el azul del sistema) quedan fijos al bajar y tienen
     * filtros sobre todas las filas, y cada columna tiene su ancho.
     */
    public function test_the_headings_stay_visible_with_filters(): void
    {
        $path = $this->write([['Rosa', 'a', 'b'], ['Óscar', 'c', 'd']]);
        $sheet = $this->zipEntry($path, 'xl/worksheets/sheet1.xml');
        $styles = $this->zipEntry($path, 'xl/styles.xml');

        $this->assertMatchesRegularExpression('/<pane [^>]*ySplit="1"[^>]*state="frozen"/', $sheet);
        $this->assertStringContainsString('<autoFilter ref="A1:C3"', $sheet);
        preg_match_all('/<font>.*?<\/font>/', $styles, $fonts);
        $this->assertNotEmpty(array_filter($fonts[0], fn (string $font) => str_contains($font, '<b/>') && str_contains($font, '<color rgb="FFFFFFFF"/>')));
        $this->assertStringContainsString('<fgColor rgb="FF1C3459"/>', $styles);

        foreach (array_values(self::COLUMNS) as $i => $width) {
            $column = $i + 1;
            $this->assertStringContainsString("<col min=\"{$column}\" max=\"{$column}\" width=\"{$width}\" customWidth=\"true\"/>", $sheet);
        }
    }

    public function test_without_rows_the_file_has_only_the_headings(): void
    {
        $path = $this->write([]);

        $this->assertSame([array_keys(self::COLUMNS)], $this->firstSheetRows($path));
        $this->assertStringContainsString('<autoFilter ref="A1:C1"', $this->zipEntry($path, 'xl/worksheets/sheet1.xml'));
    }

    /**
     * RNF-05: cada fila se escribe al recibirla. Estas ocupan 20 MB: si se juntaran, la memoria
     * subiría otro tanto.
     */
    public function test_rows_are_written_one_by_one(): void
    {
        $rows = (function () {
            for ($i = 0; $i < 2000; $i++) {
                yield ["Visita {$i}", 'texto', str_repeat(chr(97 + $i % 26), 10_000)];
            }
        })();
        $this->write([]);
        memory_reset_peak_usage();
        $before = memory_get_usage();

        $this->write($rows);

        $this->assertLessThan(5, (memory_get_peak_usage() - $before) / 1024 ** 2, 'Memoria usada, en MB.');
    }

    /**
     * Tiene datos personales: queda solo el archivo pedido, y lo lee solo la cuenta del sistema.
     */
    public function test_only_the_finished_file_is_left(): void
    {
        $path = $this->write([['Rosa', 'a', 'b']]);

        $this->assertSame([$path], $this->filesLeft());
        $this->assertSame('0600', substr(sprintf('%o', fileperms($path)), -4));
    }

    /**
     * Si las filas dejan de llegar (por ejemplo, se cae la base de datos), la falla se informa tal
     * cual y no queda un archivo a medias. Lo que se alcanzó a escribir estaba en su carpeta.
     */
    public function test_if_the_rows_fail_the_failure_is_reported_and_no_file_is_left(): void
    {
        $failure = new RuntimeException('Se cortó la conexión.');

        try {
            $this->write((function () use ($failure) {
                yield ['Rosa', 'a', 'b'];
                $this->assertGreaterThan(0, $this->bytesWritten());

                throw $failure;
            })());
            $this->fail('La falla debía informarse.');
        } catch (RuntimeException $error) {
            $this->assertSame($failure, $error);
        }

        $this->assertSame([], $this->filesLeft());
    }

    /**
     * Los datos de las visitas pasan por la carpeta temporal, que comparten todas las cuentas del
     * servidor: tampoco se pueden leer mientras se arma el archivo.
     */
    public function test_nobody_else_can_read_it_while_it_is_written(): void
    {
        $this->write((function () {
            yield ['Rosa', 'a', 'b'];
            $this->assertGreaterThan(0, $this->bytesWritten());

            foreach ($this->filesLeft() as $file) {
                $this->assertSame(0, fileperms($file) & 0077, basename($file));
            }
        })());
    }

    /**
     * Si no se puede comprimir (por ejemplo, el servidor no tiene la extensión zip), la falla se
     * informa y tampoco quedan las partes con los datos. Aquí se impide poniendo una carpeta donde va
     * el archivo comprimido.
     */
    public function test_if_it_cannot_be_compressed_the_data_is_not_left_behind(): void
    {
        $failure = null;

        try {
            $this->write((function () {
                yield ['Rosa', 'a', 'b'];
                $parts = array_filter($this->everything(), fn (SplFileInfo $file) => str_starts_with($file->getFilename(), 'xlsx'));
                $this->assertCount(1, $parts, 'La carpeta en que la librería arma el archivo.');
                mkdir(current($parts)->getPathname().'.zip');
            })());
        } catch (Throwable $failure) {
        }

        $this->assertInstanceOf(ValueError::class, $failure);
        $this->assertSame([], $this->filesLeft());
    }

    private function writer(): SpreadsheetWriter
    {
        return new OpenSpoutWriter($this->folder);
    }

    /**
     * @param  iterable<list<string|CarbonImmutable>>  $rows
     */
    private function write(iterable $rows): string
    {
        return $this->writer()->write('Visitas', self::COLUMNS, $rows);
    }

    /**
     * @return list<string>
     */
    private function filesLeft(): array
    {
        return glob("{$this->folder}/*");
    }

    private function bytesWritten(): int
    {
        return array_sum(array_map(fn (SplFileInfo $file) => $file->isFile() ? $file->getSize() : 0, $this->everything()));
    }

    /**
     * Los archivos y carpetas, también los que están dentro de otra.
     *
     * @return array<string, SplFileInfo>
     */
    private function everything(): array
    {
        return iterator_to_array(new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->folder, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST,
        ));
    }
}
