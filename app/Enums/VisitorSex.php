<?php

namespace App\Enums;

/**
 * Sexo de la persona visitante (pedido el 14-12-2026). Es obligatorio en el formulario.
 *
 * El valor se guarda en la columna `visits.visitor_sex`; la etiqueta es lo que ve el usuario.
 * El orden de los casos es el orden en que el formulario muestra las opciones.
 */
enum VisitorSex: string
{
    case Male = 'male';
    case Female = 'female';

    /**
     * Nombre de la opción para mostrar en la interfaz.
     */
    public function label(): string
    {
        return match ($this) {
            self::Male => 'Hombre',
            self::Female => 'Mujer',
        };
    }
}
