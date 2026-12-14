<?php

namespace App\Enums;

/**
 * Estado de una visita (RF-07). Lo elige a mano quien registra o edita la visita;
 * no se calcula a partir de las fechas.
 *
 * El valor se guarda en la columna `visits.status`; la etiqueta es lo que ve el usuario.
 * El orden de los casos es el orden en que el formulario muestra las opciones.
 */
enum VisitStatus: string
{
    case Upcoming = 'upcoming';
    case InProgress = 'in_progress';
    case Finished = 'finished';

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
