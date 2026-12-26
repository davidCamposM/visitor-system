<?php

namespace App\Contracts;

use Carbon\CarbonInterface;

/**
 * Escribe archivos Excel (.xlsx). Un caso de uso dice qué lleva la hoja; quien cumple este contrato, cómo
 * se escribe. Así la librería se puede cambiar sin tocar nada más (AppServiceProvider dice cuál se usa).
 *
 * SpreadsheetWriterTest comprueba cada una de sus condiciones.
 */
interface SpreadsheetWriter
{
    /**
     * Crea un archivo temporal con una hoja y devuelve su ruta. Lo borra quien lo pide, después de usarlo;
     * si algo falla, no queda ningún dato y la falla se informa tal cual. Tampoco mientras se arma lo
     * puede leer otra cuenta del servidor: tiene datos personales.
     *
     * - Los encabezados quedan a la vista al bajar por la hoja y tienen filtros.
     * - Las filas se escriben a medida que llegan: pueden ser miles y nunca están todas en la memoria.
     * - Un texto siempre es texto. Uno que empieza con "=" no se vuelve una fórmula, que Excel calcularía
     *   al abrir el archivo: los datos los escribieron personas.
     * - Una fecha es una fecha de Excel (se ordena y se filtra como fecha), mostrada como día-mes-año.
     *
     * @param  non-empty-array<string, int>  $columns  encabezado de cada columna y su ancho, en caracteres
     * @param  iterable<list<string|CarbonInterface>>  $rows  en el orden de las columnas
     */
    public function write(string $sheet, array $columns, iterable $rows): string;
}
