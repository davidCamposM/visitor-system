<?php

namespace App\Adapters;

use App\Contracts\SpreadsheetWriter;
use Carbon\CarbonInterface;
use Illuminate\Filesystem\Filesystem;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;
use Throwable;

/**
 * Escribe los archivos Excel con OpenSpout, que necesita la extensión zip de PHP.
 */
class OpenSpoutWriter implements SpreadsheetWriter
{
    private const DATE_FORMAT = 'dd-mm-yyyy';

    /**
     * Blanco sobre el azul del sistema. El fondo va en ARGB: opaco.
     */
    private const HEADING_COLOR = 'FFFFFF';

    private const HEADING_BACKGROUND = 'FF1C3459';

    /**
     * @param  string  $folder  carpeta temporal en que se arma cada archivo
     */
    public function __construct(private readonly string $folder) {}

    public function write(string $sheet, array $columns, iterable $rows): string
    {
        $path = tempnam($this->folder, 'excel-') ?: throw new RuntimeException('No se pudo crear el archivo temporal.');
        $parts = "{$path}-partes";

        try {
            // OpenSpout escribe los datos en archivos sueltos, que cualquier cuenta del servidor podría
            // leer, y si no logra comprimirlos los deja ahí: van en una carpeta cerrada, que se borra siempre.
            mkdir($parts, 0700) ?: throw new RuntimeException('No se pudo crear la carpeta temporal.');

            $this->fill($path, $parts, $sheet, $columns, $rows);
        } catch (Throwable $error) {
            unlink($path);

            throw $error;
        } finally {
            (new Filesystem)->deleteDirectory($parts);
        }

        return $path;
    }

    /**
     * @param  non-empty-array<string, int>  $columns
     * @param  iterable<list<string|CarbonInterface>>  $rows
     */
    private function fill(string $path, string $parts, string $sheetName, array $columns, iterable $rows): void
    {
        // Letra de Excel por defecto en todas las celdas, también en las que tienen estilo propio.
        $base = new Style(fontName: 'Calibri', fontSize: 11);
        $heading = $base->withFontBold(true)->withFontColor(self::HEADING_COLOR)->withBackgroundColor(self::HEADING_BACKGROUND);
        $date = $base->withFormat(self::DATE_FORMAT);

        $options = new Options(FALLBACK_STYLE: $base, tempFolder: $parts);
        foreach (array_values($columns) as $index => $width) {
            $options->setColumnWidth($width, $index + 1);
        }

        $writer = new Writer($options);
        $writer->openToFile($path);

        $sheet = $writer->getCurrentSheet();
        $sheet->setName($sheetName);
        $sheet->setSheetView((new SheetView)->withFreezeRow(2));
        $writer->addRow($this->row(array_keys($columns), $heading));

        foreach ($rows as $row) {
            $writer->addRow($this->row($row, dateStyle: $date));
        }

        $sheet->setAutoFilter(new AutoFilter(0, 1, count($columns) - 1, $writer->getWrittenRowCount()));
        $writer->close();
    }

    /**
     * @param  list<string|CarbonInterface>  $values
     */
    private function row(array $values, ?Style $style = null, ?Style $dateStyle = null): Row
    {
        return new Row(array_map(
            fn (string|CarbonInterface $value) => Cell::fromValue(
                $value,
                $value instanceof CarbonInterface ? $dateStyle : $style,
                detectFormulas: false,
            ),
            $values,
        ));
    }
}
