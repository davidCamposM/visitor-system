<?php

namespace App\Enums;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Estado de una visita (RF-07). No se guarda ni se elige: se calcula con las fechas cada vez que se
 * muestra, así nunca queda desactualizado.
 */
enum VisitStatus: string
{
    case Upcoming = 'upcoming';
    case InProgress = 'in_progress';
    case Finished = 'finished';

    /**
     * Desde y Hasta cuentan como días de la visita. "Hoy" es el día en la zona horaria del sistema
     * (America/Santiago). resources/js/app.js repite esta regla en el formulario.
     */
    public static function forDates(
        DateTimeInterface $startsOn,
        DateTimeInterface $endsOn,
        ?DateTimeInterface $today = null,
    ): self {
        $today = ($today ?? CarbonImmutable::now())->format('Y-m-d');

        return match (true) {
            $startsOn->format('Y-m-d') > $today => self::Upcoming,
            $endsOn->format('Y-m-d') < $today => self::Finished,
            default => self::InProgress,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Upcoming => 'Próxima',
            self::InProgress => 'En curso',
            self::Finished => 'Finalizada',
        };
    }
}
