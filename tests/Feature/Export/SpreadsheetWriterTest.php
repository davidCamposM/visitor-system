<?php

namespace Tests\Feature\Export;

use App\Adapters\XlsxWriter;
use App\Contracts\SpreadsheetWriter;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Dom\Element;
use Dom\XMLDocument;
use FilesystemIterator;
use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Tests\Feature\Export\Concerns\ReadsExcelFiles;
use ZipArchive;

/**
 * El contrato SpreadsheetWriter: qué debe cumplir quien escriba los archivos Excel del sistema. No usa
 * visitas ni la base de datos. Lee los archivos una librería ajena (OpenSpout), que solo usan las pruebas. Si
 * cambia quien los escribe, se cambia writer() y todo lo demás vale igual.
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
        $styles = XMLDocument::createFromString($this->zipEntry($path, 'xl/styles.xml'));

        $this->assertMatchesRegularExpression('/<pane [^>]*ySplit="1"[^>]*state="frozen"/', $sheet);
        $this->assertStringContainsString('<autoFilter ref="A1:C3"', $sheet);

        foreach (['A1' => ['FFFFFFFF', true, 'FF1C3459'], 'C1' => ['FFFFFFFF', true, 'FF1C3459'], 'A2' => ['FF000000', false, null]] as $cell => $expected) {
            $style = $this->style($path, $cell);
            $font = $styles->getElementsByTagName('font')->item((int) $style->getAttribute('fontId'));
            $fill = $styles->getElementsByTagName('fill')->item((int) $style->getAttribute('fillId'));

            $this->assertSame($expected, [
                $font->getElementsByTagName('color')->item(0)->getAttribute('rgb'),
                $font->getElementsByTagName('b')->length === 1,
                $fill->getElementsByTagName('fgColor')->item(0)?->getAttribute('rgb'),
            ], $cell);
        }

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
     * Espacios en las puntas, tabulaciones, emojis, y lo que Excel leería como un código ("_x0041_" es una
     * "A" para él): todo llega como se escribió.
     */
    public function test_every_text_arrives_as_it_was_written(): void
    {
        $texts = ["  con espacios  \t", '🌲 Ñuñoa · 日本', '_x0041_', '__x000D__x0041_', '_x41_', "]]> <!-- &amp; 'a'"];

        $path = $this->write(array_map(fn (string $text) => [$text, $text, $text], $texts));

        $this->assertSame($texts, $this->names($this->firstSheetRows($path)));
        $this->assertStringContainsString('_x005F_x0041_', $this->zipEntry($path, 'xl/worksheets/sheet1.xml'));
        // Sin esta indicación, Excel quita los espacios de las puntas.
        $this->assertSame('preserve', $this->cells($path)['A2']->getElementsByTagName('t')->item(0)->getAttribute('xml:space'));
    }

    /**
     * Un carácter que el formato no admite (de control, por ejemplo) haría que Excel no abriera el archivo:
     * va como el código que Excel usa para ellos.
     */
    public function test_a_character_not_allowed_in_the_file_is_encoded(): void
    {
        $path = $this->write([["a\x01b", "\x0B\x1F", "\u{FFFE}\u{FFFF}"]]);
        $sheet = $this->zipEntry($path, 'xl/worksheets/sheet1.xml');

        foreach (['a_x0001_b', '_x000B__x001F_', '_xFFFE__xFFFF_'] as $code) {
            $this->assertStringContainsString(">{$code}</t>", $sheet);
        }
        $this->assertCount(2, $this->firstSheetRows($path));
    }

    /**
     * En la misma celda y a la vista, sin tener que ajustar el texto en Excel. Los navegadores envían cada
     * salto de línea como dos caracteres; Excel muestra uno.
     */
    public function test_line_breaks_are_visible(): void
    {
        $path = $this->write([['Rosa', "Uno.\r\nDos.", "Tres.\nCuatro."]]);

        $this->assertSame(['Rosa', "Uno.\nDos.", "Tres.\nCuatro."], $this->firstSheetRows($path)[1]);
        foreach (['A2' => false, 'B2' => true, 'C2' => true] as $cell => $wraps) {
            $this->assertSame($wraps, $this->style($path, $cell)->getElementsByTagName('alignment')->item(0)?->getAttribute('wrapText') === '1', $cell);
        }
    }

    /**
     * Una celda sin dato está vacía de verdad: el filtro de Excel la muestra en "(Vacías)".
     */
    public function test_an_empty_text_is_an_empty_cell(): void
    {
        $cells = $this->cells($this->write([['Rosa', '', '0']]));

        $this->assertFalse($cells['B2']->hasChildNodes());
        $this->assertFalse($cells['B2']->hasAttribute('t'));
        $this->assertSame('0', $cells['C2']->textContent);
    }

    /**
     * Los días que empiezan a la 01:00 (cuando cambia la hora) quedan como los demás: con hora, el filtro
     * de Excel los contaría aparte.
     */
    public function test_a_date_has_no_time(): void
    {
        $path = $this->write([[
            CarbonImmutable::parse('2026-09-06', 'America/Santiago')->startOfDay(),
            CarbonImmutable::parse('2026-12-31 23:59:59', 'America/Santiago'),
            CarbonImmutable::parse('1969-12-31'),
        ]]);

        $this->assertSame(['46271', '46387', '25568'], array_map(fn (Element $cell) => $cell->textContent, array_values(array_slice($this->cells($path), 3))));
        $this->assertSame(['2026-09-06', '2026-12-31', '1969-12-31'], $this->firstSheetRows($path)[1]);
    }

    /**
     * Después de la columna Z vienen AA, AB…
     */
    public function test_there_can_be_more_than_26_columns(): void
    {
        $names = array_map(fn (int $i) => "Columna {$i}", range(1, 30));

        $path = $this->writer()->write('Visitas', array_fill_keys($names, 10), [$names]);

        $this->assertSame([$names, $names], $this->firstSheetRows($path));
        $this->assertStringContainsString('<autoFilter ref="A1:AD2"', $this->zipEntry($path, 'xl/worksheets/sheet1.xml'));
    }

    /**
     * Excel no abre un archivo con un texto más largo que el que admite una celda. Mejor una falla que se
     * informa que un archivo que no abre.
     */
    public function test_a_text_too_long_for_a_cell_is_reported(): void
    {
        $longest = str_repeat('ñ', 32_767);
        $this->assertSame($longest, $this->firstSheetRows($this->write([[$longest, '', '']]))[1][0]);

        $this->expectExceptionMessage('Un texto no cabe en una celda de Excel.');

        $this->write([["{$longest}ñ", '', '']]);
    }

    public function test_the_sheet_name_can_have_any_text(): void
    {
        $path = $this->writer()->write("Visitas d'Ana & \"co\"", self::COLUMNS, [['Rosa', 'a', 'b']]);

        $workbook = XMLDocument::createFromString($this->zipEntry($path, 'xl/workbook.xml'));
        $this->assertSame("Visitas d'Ana & \"co\"", $workbook->getElementsByTagName('sheet')->item(0)->getAttribute('name'));
        $this->assertSame("'Visitas d''Ana & \"co\"'!\$A\$1:\$C\$2", $workbook->getElementsByTagName('definedName')->item(0)->textContent);
    }

    /**
     * Cada parte del archivo es un XML correcto y está declarada: Excel no abre uno que no lo sea.
     */
    public function test_every_part_is_valid_and_declared(): void
    {
        $path = $this->write([['Rosa', CarbonImmutable::parse('2026-12-16'), "a\nb"]]);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path, ZipArchive::CHECKCONS));
        $parts = array_map(fn (int $i) => $zip->getNameIndex($i), range(0, $zip->numFiles - 1));
        $zip->close();

        $types = XMLDocument::createFromString($this->zipEntry($path, '[Content_Types].xml'));
        $declared = array_map(fn (Element $part) => ltrim($part->getAttribute('PartName'), '/'), iterator_to_array($types->getElementsByTagName('Override'), false));
        $links = [];
        foreach (['' => '_rels/.rels', 'xl/' => 'xl/_rels/workbook.xml.rels'] as $folder => $part) {
            foreach (XMLDocument::createFromString($this->zipEntry($path, $part))->getElementsByTagName('Relationship') as $link) {
                $links[] = $folder.$link->getAttribute('Target');
            }
        }

        $this->assertSame('[Content_Types].xml', $parts[0]);
        $content = array_values(array_filter($parts, fn (string $part) => ! str_ends_with($part, '.rels') && $part !== '[Content_Types].xml'));
        $this->assertEqualsCanonicalizing($content, $declared);
        $this->assertEqualsCanonicalizing($content, $links);
        foreach ($content as $part) {
            XMLDocument::createFromString($this->zipEntry($path, $part));
        }
    }

    /**
     * El servidor no tiene la extensión zip: no la puede pedir nada de lo que se sube.
     */
    public function test_nothing_that_goes_to_the_server_needs_the_zip_extension(): void
    {
        $lock = json_decode((string) file_get_contents(dirname(__DIR__, 3).'/composer.lock'), true, flags: JSON_THROW_ON_ERROR);

        $needed = array_merge($lock['platform'], ...array_column($lock['packages'], 'require'));

        $this->assertArrayNotHasKey('ext-zip', $needed);
        $this->assertArrayHasKey('ext-zlib', $lock['platform'], 'La página de revisión del servidor la busca.');
    }

    private function writer(): SpreadsheetWriter
    {
        return new XlsxWriter($this->folder);
    }

    /**
     * @param  iterable<list<string|CarbonImmutable>>  $rows
     */
    private function write(iterable $rows): string
    {
        return $this->writer()->write('Visitas', self::COLUMNS, $rows);
    }

    /**
     * Las celdas de la hoja, por su posición: "A1", "B1"…
     *
     * @return array<string, Element>
     */
    private function cells(string $path): array
    {
        $cells = [];

        foreach (XMLDocument::createFromString($this->zipEntry($path, 'xl/worksheets/sheet1.xml'))->getElementsByTagName('c') as $cell) {
            $cells[$cell->getAttribute('r')] = $cell;
        }

        return $cells;
    }

    /**
     * El estilo de una celda. Sin estilo propio tiene el primero.
     */
    private function style(string $path, string $cell): Element
    {
        return XMLDocument::createFromString($this->zipEntry($path, 'xl/styles.xml'))
            ->getElementsByTagName('cellXfs')->item(0)
            ->getElementsByTagName('xf')->item((int) $this->cells($path)[$cell]->getAttribute('s'));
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
