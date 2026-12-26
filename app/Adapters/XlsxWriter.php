<?php

namespace App\Adapters;

use App\Contracts\SpreadsheetWriter;
use Carbon\CarbonInterface;
use Generator;
use RuntimeException;
use Throwable;

/**
 * Escribe los archivos Excel del sistema: un .zip (ZipFile) con archivos XML. No usa ninguna librería,
 * porque las que hay necesitan la extensión zip de PHP, que el servidor no tiene.
 *
 * El formato es Office Open XML (ECMA-376, parte 1, SpreadsheetML), con lo mínimo que pide Excel.
 */
class XlsxWriter implements SpreadsheetWriter
{
    private const XML = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n";

    private const CONTENT_TYPES = self::XML.<<<'XML'
        <Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
        <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
        <Default Extension="xml" ContentType="application/xml"/>
        <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
        <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
        <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
        </Types>
        XML;

    private const RELATIONSHIPS = self::XML.<<<'XML'
        <Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
        <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
        </Relationships>
        XML;

    private const WORKBOOK_RELATIONSHIPS = self::XML.<<<'XML'
        <Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
        <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
        <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
        </Relationships>
        XML;

    /**
     * Los estilos de las celdas, en el orden de cellXfs (en STYLES).
     */
    private const TEXT = 0;

    private const HEADING = 1;

    private const DATE = 2;

    private const SEVERAL_LINES = 3;

    /**
     * Encabezados en blanco sobre el azul del sistema. Los colores van en ARGB: FF es opaco.
     */
    private const STYLES = self::XML.<<<'XML'
        <styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
        <numFmts count="1"><numFmt numFmtId="164" formatCode="dd-mm-yyyy"/></numFmts>
        <fonts count="2">
        <font><sz val="11"/><color rgb="FF000000"/><name val="Calibri"/></font>
        <font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>
        </fonts>
        <fills count="3">
        <fill><patternFill patternType="none"/></fill>
        <fill><patternFill patternType="gray125"/></fill>
        <fill><patternFill patternType="solid"><fgColor rgb="FF1C3459"/></patternFill></fill>
        </fills>
        <borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>
        <cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
        <cellXfs count="4">
        <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
        <xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>
        <xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>
        <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment wrapText="1"/></xf>
        </cellXfs>
        <cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>
        </styleSheet>
        XML;

    /**
     * Los caracteres que admite una celda de Excel.
     */
    private const MAX_TEXT = 32_767;

    /**
     * El 1 de enero de 1970 en Excel, que cuenta los días desde 1900.
     */
    private const EXCEL_1970 = 25_569;

    private const SECONDS_PER_DAY = 86_400;

    /**
     * @param  string  $folder  carpeta temporal en que se arma cada archivo
     */
    public function __construct(private readonly string $folder) {}

    public function write(string $sheet, array $columns, iterable $rows): string
    {
        // tempnam() lo crea vacío y solo para la cuenta del sistema.
        $path = tempnam($this->folder, 'excel-') ?: throw new RuntimeException('No se pudo crear el archivo temporal.');

        try {
            $this->fill(new ZipFile($path), $sheet, $columns, $rows);
        } catch (Throwable $error) {
            unlink($path);

            throw $error;
        }

        return $path;
    }

    /**
     * @param  non-empty-array<string, int>  $columns
     * @param  iterable<list<string|CarbonInterface>>  $rows
     */
    private function fill(ZipFile $zip, string $sheetName, array $columns, iterable $rows): void
    {
        $letters = $this->letters(count($columns));
        $sheet = $this->sheet($columns, $letters, $rows);

        $zip->add('[Content_Types].xml', [self::CONTENT_TYPES]);
        $zip->add('_rels/.rels', [self::RELATIONSHIPS]);
        $zip->add('xl/_rels/workbook.xml.rels', [self::WORKBOOK_RELATIONSHIPS]);
        $zip->add('xl/styles.xml', [self::STYLES]);
        $zip->add('xl/worksheets/sheet1.xml', $sheet);
        // Después de la hoja: hasta escribirla no se sabe cuántas filas son.
        $zip->add('xl/workbook.xml', [$this->workbook($sheetName, end($letters), $sheet->getReturn())]);
        $zip->close();
    }

    /**
     * "A", "B"… "Z", "AA"…
     *
     * @param  positive-int  $count
     * @return non-empty-list<string>
     */
    private function letters(int $count): array
    {
        $letters = ['A'];

        while (count($letters) < $count) {
            $letters[] = str_increment(end($letters));
        }

        return $letters;
    }

    /**
     * La hoja por partes, una por fila. Al terminar, devuelve el número de la última.
     *
     * @param  non-empty-array<string, int>  $columns
     * @param  non-empty-list<string>  $letters
     * @param  iterable<list<string|CarbonInterface>>  $rows
     * @return Generator<int, string, void, int>
     */
    private function sheet(array $columns, array $letters, iterable $rows): Generator
    {
        $number = 1;

        // La primera fila queda fija al bajar.
        yield self::XML.'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews>'
            .'<sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView>'
            .'</sheetViews>'.$this->widths($columns).'<sheetData>';
        yield $this->row($number, $letters, array_keys($columns), self::HEADING);

        foreach ($rows as $row) {
            yield $this->row(++$number, $letters, $row);
        }

        yield '</sheetData><autoFilter ref="A1:'.end($letters).$number.'"/></worksheet>';

        return $number;
    }

    /**
     * @param  non-empty-array<string, int>  $columns
     */
    private function widths(array $columns): string
    {
        $widths = '';

        foreach (array_values($columns) as $index => $width) {
            $column = $index + 1;
            $widths .= "<col min=\"{$column}\" max=\"{$column}\" width=\"{$width}\" customWidth=\"true\"/>";
        }

        return "<cols>{$widths}</cols>";
    }

    /**
     * @param  non-empty-list<string>  $letters
     * @param  list<string|CarbonInterface>  $values
     */
    private function row(int $number, array $letters, array $values, ?int $style = null): string
    {
        $cells = '';

        foreach ($values as $index => $value) {
            $cells .= $this->cell($letters[$index].$number, $value, $style);
        }

        return "<row r=\"{$number}\">{$cells}</row>";
    }

    /**
     * El texto va como texto (inlineStr) y nunca como fórmula, empiece como empiece.
     */
    private function cell(string $position, string|CarbonInterface $value, ?int $style): string
    {
        if ($value instanceof CarbonInterface) {
            return '<c r="'.$position.'" s="'.self::DATE.'"><v>'.$this->day($value).'</v></c>';
        }

        if ($value === '') {
            return "<c r=\"{$position}\"/>";
        }

        // Sin este estilo, Excel mostraría las líneas una al lado de la otra.
        $style ??= str_contains($value, "\n") ? self::SEVERAL_LINES : self::TEXT;

        return "<c r=\"{$position}\" s=\"{$style}\" t=\"inlineStr\"><is><t xml:space=\"preserve\">{$this->text($value)}</t></is></c>";
    }

    /**
     * El número con que Excel guarda un día, sin la hora.
     */
    private function day(CarbonInterface $date): int
    {
        return intdiv((int) strtotime("{$date->toDateString()} UTC"), self::SECONDS_PER_DAY) + self::EXCEL_1970;
    }

    /**
     * Los caracteres que el XML no admite van como los escribe Excel: "_x0001_". Un texto que ya trae algo
     * así ("_x0041_") lleva su primer guion bajo de esa forma, para que Excel no lo convierta.
     */
    private function text(string $text): string
    {
        if (mb_strlen($text) > self::MAX_TEXT) {
            throw new RuntimeException('Un texto no cabe en una celda de Excel.');
        }

        $text = preg_replace_callback(
            '/[\x00-\x08\x0B\x0C\x0E-\x1F\x{FFFE}\x{FFFF}]|_(?=x[0-9A-Fa-f]{4}_)/u',
            fn (array $character) => sprintf('_x%04X_', mb_ord($character[0])),
            $text,
        ) ?? throw new RuntimeException('Un texto tiene caracteres que no se pueden leer.');

        return $this->escape($text);
    }

    /**
     * El nombre definido es el que Excel da al rango de los filtros: otros programas lo necesitan.
     */
    private function workbook(string $sheetName, string $lastColumn, int $lastRow): string
    {
        $range = "'".str_replace("'", "''", $sheetName)."'!\$A\$1:\${$lastColumn}\${$lastRow}";

        return self::XML.'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<bookViews><workbookView/></bookViews>'
            .'<sheets><sheet name="'.$this->escape($sheetName).'" sheetId="1" r:id="rId1"/></sheets>'
            .'<definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">'.$this->escape($range).'</definedName></definedNames>'
            .'</workbook>';
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES);
    }
}
