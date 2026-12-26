<?php

namespace Tests\Feature\Export\Concerns;

use DateTimeInterface;
use Illuminate\Testing\TestResponse;
use OpenSpout\Reader\XLSX\Reader;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/**
 * Ayudas para leer un archivo Excel de visitas: sus filas, sus partes y lo que una descarga envía al
 * navegador.
 */
trait ReadsExcelFiles
{
    /**
     * Filas de la primera hoja. Las fechas quedan como AAAA-MM-DD; con $keepDates, como objeto.
     *
     * @return list<list<mixed>>
     */
    private function firstSheetRows(string $path, bool $keepDates = false): array
    {
        $reader = new Reader;
        $reader->open($path);
        $rows = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = array_map(
                    fn (mixed $value) => $value instanceof DateTimeInterface && ! $keepDates ? $value->format('Y-m-d') : $value,
                    $row->toArray(),
                );
            }
            break;
        }

        $reader->close();

        return $rows;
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

    /**
     * Filas de un archivo Excel recibido (por ejemplo, el que envía una descarga).
     *
     * @return list<list<mixed>>
     */
    private function rowsOf(string $content): array
    {
        $path = sys_get_temp_dir().'/prueba-excel-'.bin2hex(random_bytes(6)).'.xlsx';
        file_put_contents($path, $content);

        try {
            return $this->firstSheetRows($path);
        } finally {
            unlink($path);
        }
    }

    /**
     * Nombre de la persona visitante de cada fila, sin los encabezados.
     *
     * @param  list<list<mixed>>  $rows
     * @return list<string>
     */
    private function names(array $rows): array
    {
        return array_column(array_slice($rows, 1), 0);
    }

    /**
     * Envía la descarga, como al navegador, y devuelve lo enviado. Al enviarla se borra el archivo
     * temporal en que se armó.
     *
     * @param  TestResponse<BinaryFileResponse>  $response
     */
    private function send(TestResponse $response): string
    {
        $this->assertInstanceOf(BinaryFileResponse::class, $response->baseResponse);

        ob_start();
        $response->baseResponse->sendContent();

        return (string) ob_get_clean();
    }
}
