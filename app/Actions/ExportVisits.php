<?php

namespace App\Actions;

use App\Enums\VisitStatus;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Archivo Excel de un listado de visitas (RF-10): "Mis visitas" (Visit::ownedBy) o "Visitas de
 * docentes" (Visit::ofTeachersFor). Recibe la consulta del listado, sin orden ni filtros, y le
 * aplica los mismos del listado: su orden (Visit::listOrder) y, si se indican, los filtros de
 * fechas (Visit::overlapping, RF-09). Así el archivo y el listado nunca difieren. Una fila por
 * visita, con todos sus datos.
 *
 * Las visitas se leen por bloques y el archivo se escribe fila a fila (OpenSpout), así que la
 * memoria no crece con el número de visitas (RNF-05). Quién puede descargar cada listado lo deciden
 * la ruta y VisitPolicy.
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
     * Escribe en $path las visitas de la consulta $visits y devuelve cuántas son.
     *
     * @param  Builder<Visit>  $visits
     */
    public function handle(Builder $visits, string $path, ?CarbonInterface $from = null, ?CarbonInterface $to = null): int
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
            // El estado se calcula con el mismo día para todo el archivo.
            $today = CarbonImmutable::now();
            $count = 0;

            foreach ($this->inBlocks($visits->overlapping($from, $to)) as $visit) {
                $writer->addRow($this->row($this->values($visit, $today), dateStyle: $date));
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
     * Las visitas de la consulta, en el orden del listado, leídas por bloques de BLOCK: cada bloque
     * empieza después de la última visita leída (Visit::afterInListOrder), así que ninguna se lee
     * dos veces y la memoria no crece con el número de visitas.
     *
     * @param  Builder<Visit>  $visits
     * @return iterable<Visit>
     */
    private function inBlocks(Builder $visits): iterable
    {
        $last = null;

        do {
            $block = (clone $visits)
                ->when($last, fn (Builder $query, Visit $last) => $query->afterInListOrder($last))
                ->with(['types', 'responsible', 'creator'])
                ->listOrder()
                ->limit(self::BLOCK)
                ->get();

            yield from $block;

            $last = $block->last();
        } while ($block->count() === self::BLOCK);
    }

    /**
     * Datos de una visita, en el orden de las columnas. Los textos son los del detalle. Cada fecha
     * se lee una sola vez: convertirla cuesta, y son miles de visitas.
     *
     * @return list<string|CarbonInterface>
     */
    private function values(Visit $visit, CarbonInterface $today): array
    {
        [$startsOn, $endsOn] = [$visit->starts_on, $visit->ends_on];

        return [
            $visit->visitor_name,
            $visit->visitor_sex->label(),
            $visit->visitor_email,
            $startsOn,
            $endsOn,
            VisitStatus::forDates($startsOn, $endsOn, $today)->label(),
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
