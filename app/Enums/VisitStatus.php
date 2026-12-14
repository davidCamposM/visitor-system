<?php

namespace App\Enums;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Estado de una visita (RF-07, cambiado el 14-12-2026). No se guarda ni se elige: se calcula
 * con las fechas cada vez que se muestra, así nunca queda desactualizado.
 *
 * El valor es un código estable; la etiqueta es lo que ve el usuario. El orden de los casos es
 * el orden en que avanza una visita.
 */
enum VisitStatus: string
{
    case Upcoming = 'upcoming';
    case InProgress = 'in_progress';
    case Finished = 'finished';

    /**
     * Estado según las fechas: Próxima si Desde es posterior a hoy, Finalizada si Hasta es
     * anterior a hoy y En curso en otro caso (Desde y Hasta cuentan como días de la visita).
     * "Hoy" es el día en la zona horaria del sistema (America/Santiago).
     */
    public static function forDates(
        DateTimeInterface $startsOn,
        DateTimeInterface $endsOn,
        ?DateTimeInterface $today = null,
    ): self {
        // Se comparan días (AAAA-MM-DD), sin horas.
        $today = ($today ?? CarbonImmutable::now())->format('Y-m-d');

        return match (true) {
            $startsOn->format('Y-m-d') > $today => self::Upcoming,
            $endsOn->format('Y-m-d') < $today => self::Finished,
            default => self::InProgress,
        };
    }

    /**
     * Nombre del estado para mostrar en la interfaz.
     */
    public function label(): string
    {
        return match ($this) {
            self::Upcoming => 'Próxima',
            self::InProgress => 'En curso',
            self::Finished => 'Finalizada',
        };
    }
}
