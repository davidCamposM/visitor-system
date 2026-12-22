<?php

namespace App\Enums;

/**
 * Programa de una visita de Postgrado (RF-08). Es opcional, y "Ambos programas" cuenta como un solo tipo.
 *
 * El formulario muestra las opciones en el orden de los casos.
 */
enum PostgraduateProgram: string
{
    case Master = 'master';
    case Doctorate = 'doctorate';
    case Both = 'both';

    public function label(): string
    {
        return match ($this) {
            self::Master => 'Magíster',
            self::Doctorate => 'Doctorado',
            self::Both => 'Ambos programas',
        };
    }
}
