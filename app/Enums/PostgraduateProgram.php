<?php

namespace App\Enums;

/**
 * Programa de una visita de Postgrado (RF-08). Es opcional (pedido el 22-12-2026), solo tiene valor
 * cuando uno de los tipos de la visita es Postgrado, y la elección cuenta como un solo tipo.
 *
 * El valor se guarda en la columna `visits.postgraduate_program`; la etiqueta es lo que ve
 * el usuario. El orden de los casos es el orden en que el formulario muestra las opciones.
 */
enum PostgraduateProgram: string
{
    case Master = 'master';
    case Doctorate = 'doctorate';
    case Both = 'both';

    /**
     * Nombre del programa para mostrar en la interfaz.
     */
    public function label(): string
    {
        return match ($this) {
            self::Master => 'Magíster',
            self::Doctorate => 'Doctorado',
            self::Both => 'Ambos programas',
        };
    }
}
