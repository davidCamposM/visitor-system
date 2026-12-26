<?php

namespace App\Enums;

/**
 * Sexo de la persona visitante. El formulario muestra las opciones en el orden de los casos.
 */
enum VisitorSex: string
{
    case Male = 'male';
    case Female = 'female';

    public function label(): string
    {
        return match ($this) {
            self::Male => 'Hombre',
            self::Female => 'Mujer',
        };
    }
}
