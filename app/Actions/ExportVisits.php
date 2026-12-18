<?php

namespace App\Actions;

use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonInterface;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Archivo Excel de "Mis visitas" (RF-10): las mismas visitas del listado (Visit::ownedBy), en su
 * orden (Visit::listOrder) y, si se indican, con los mismos filtros de fechas (Visit::overlapping,
 * RF-09). Las eliminadas quedan fuera. Una fila por visita, con todos sus datos.
 *
 * Las visitas se leen por bloques y el archivo se escribe fila a fila (OpenSpout), así que la
 * memoria no crece con el número de visitas (RNF-05). Quién puede descargarlo lo deciden la ruta y
 * VisitPolicy (paso 7.5).
 */
class ExportVisits
{
    /**
     * Encabezado y ancho (en caracteres) de cada columna, en el orden del formulario y del detalle.
     */
    private const COLUMNS = [
        'Persona visitante' => 28,
        'Sexo' => 9,
        'Correo electrónico' => 30,
        'Desde' => 12,
        'Hasta' => 12,
        'Estado' => 12,
        'Tipo' => 30,
        'Institución de origen' => 32,
        'Cargo en la institución de origen' => 24,
        'Objetivo de la visita' => 50,
        'País' => 14,
        'Lugar en la Facultad' => 28,
        'Responsable' => 26,
        'Registrada por' => 26,
        'Fecha de registro' => 16,
    ];

    /**
     * Visitas que se leen de una vez.
     */
    private const BLOCK = 500;

    /**
     * Las fechas son fechas de Excel (se ordenan y filtran como fechas), mostradas como en Chile.
     */
    private const DATE_FORMAT = 'dd-mm-yyyy';

    /**
     * Escribe el archivo en $path y devuelve cuántas visitas tiene.
     */
    public function handle(User $user, string $path, ?CarbonInterface $from = null, ?CarbonInterface $to = null): int
    {
        // Letra de Excel por defecto en todas las celdas, también en las que tienen estilo propio.
        $base = new Style(fontName: 'Calibri', fontSize: 11);
        $options = new Options(FALLBACK_STYLE: $base);
        foreach (array_values(self::COLUMNS) as $index => $width) {
            $options->setColumnWidth($width, $index + 1);
        }

        $writer = new Writer($options);
        $writer->openToFile($path);

        try {
            $sheet = $writer->getCurrentSheet();
            $sheet->setName('Visitas');
            // Los encabezados quedan a la vista al bajar por la hoja.
            $sheet->setSheetView((new SheetView)->withFreezeRow(2));

            // Negrita, blanco sobre el azul del sistema (en ARGB: opaco).
            $header = $base->withFontBold(true)->withFontColor('FFFFFF')->withBackgroundColor('FF1C3459');
            $writer->addRow($this->row(array_keys(self::COLUMNS), $header));

            $date = $base->withFormat(self::DATE_FORMAT);
            $count = 0;

            $visits = Visit::query()
                ->ownedBy($user)
                ->overlapping($from, $to)
                ->with(['types', 'responsible', 'creator'])
                ->listOrder()
                ->lazy(self::BLOCK);

            foreach ($visits as $visit) {
                $writer->addRow($this->row($this->values($visit), dateStyle: $date));
                $count++;
            }

            // Filtros en los encabezados, sobre todas las filas escritas.
            $sheet->setAutoFilter(new AutoFilter(0, 1, count(self::COLUMNS) - 1, $count + 1));
        } finally {
            $writer->close();
        }

        return $count;
    }

    /**
     * Datos de una visita, en el orden de las columnas. Los textos son los del detalle.
     *
     * @return list<string|CarbonInterface>
     */
    private function values(Visit $visit): array
    {
        return [
            $visit->visitor_name,
            $visit->visitor_sex->label(),
            $visit->visitor_email,
            $visit->starts_on,
            $visit->ends_on,
            $visit->status->label(),
            implode(', ', $visit->type_labels),
            $visit->origin_institution,
            // Las visitas registradas antes de pedir el cargo (17-12-2026) no lo tienen.
            $visit->position_label ?? 'Sin informar',
            $visit->purpose,
            $visit->country,
            $visit->location,
            $visit->responsible->name,
            $visit->creator->name,
            $visit->created_at->startOfDay(),
        ];
    }

    /**
     * Una fila. Los textos se escriben siempre como texto: uno que empieza con "=" no se convierte
     * en fórmula, que Excel calcularía al abrir el archivo (los datos los escribieron personas).
     *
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
