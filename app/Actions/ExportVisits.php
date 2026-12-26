<?php

namespace App\Actions;

use App\Contracts\SpreadsheetWriter;
use App\Domain\DateRange;
use App\Enums\Agreement;
use App\Enums\VisitStatus;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Archivo Excel de un listado de visitas (RF-10): "Mis visitas" (Visit::ownedBy) o "Visitas de
 * docentes" (Visit::ofTeachersFor). Recibe la consulta del listado, sin orden ni filtros, y le
 * aplica los mismos del listado: su orden (Visit::listOrder) y, si se indica, el período de los
 * filtros (Visit::overlapping, RF-09). Así el archivo y el listado nunca difieren. Una fila por
 * visita, con todos sus datos.
 *
 * Dice qué lleva el archivo; lo escribe SpreadsheetWriter. Las visitas se leen por bloques mientras se
 * escribe, así que la memoria no crece con el número de visitas (RNF-05). Quién puede descargar cada
 * listado lo deciden la ruta y VisitPolicy.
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
        'Convenio con la UdeC' => 22,
        'Institución del convenio' => 32,
        'Observación adicional' => 50,
        'Objetivo de la visita' => 50,
        'País' => 14,
        'Lugar en la Facultad' => 28,
        'Responsable' => 26,
        'Registrada por' => 26,
        'Fecha de registro' => 16,
    ];

    private const BLOCK = 500;

    public function __construct(private readonly SpreadsheetWriter $spreadsheet) {}

    /**
     * Devuelve la ruta del archivo temporal. Lo borra quien lo pide, después de usarlo.
     *
     * @param  Builder<Visit>  $visits
     */
    public function handle(Builder $visits, DateRange $range = new DateRange): string
    {
        return $this->spreadsheet->write('Visitas', self::COLUMNS, $this->rows($visits->overlapping($range)));
    }

    /**
     * @param  Builder<Visit>  $visits
     * @return iterable<list<string|CarbonInterface>>
     */
    private function rows(Builder $visits): iterable
    {
        // El estado se calcula con el mismo día para todo el archivo.
        $today = CarbonImmutable::now();

        foreach ($this->inBlocks($visits) as $visit) {
            yield $this->values($visit, $today);
        }
    }

    /**
     * En el orden del listado. Cada bloque empieza después de la última visita leída, así que ninguna se
     * lee dos veces.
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
     * En el orden de las columnas, con los textos del detalle. Cada fecha se lee una sola vez: convertirla
     * cuesta, y son miles de visitas.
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
            $visit->position_label ?? 'Sin informar',
            // Sí o No, y la institución aparte, para poder filtrar y contar en Excel.
            match ($visit->agreement) {
                null => 'Sin informar',
                Agreement::None => 'No',
                Agreement::Origin, Agreement::Other => 'Sí',
            },
            $visit->agreement_partner ?? '',
            $visit->additional_note ?? '',
            $visit->purpose,
            $visit->country,
            $visit->location,
            $visit->responsible->name,
            $visit->creator->name,
            $visit->created_at->startOfDay(),
        ];
    }
}
