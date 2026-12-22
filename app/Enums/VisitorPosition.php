<?php

namespace App\Enums;

/**
 * Cargo de la persona visitante en su institución de origen. El formulario lo exige, pero las visitas más
 * antiguas no lo tienen ("Sin informar"). Con "Otro" se escribe cuál (`visits.visitor_position_other`).
 *
 * El formulario muestra las opciones en el orden de los casos.
 */
enum VisitorPosition: string
{
    case Professor = 'professor';
    case Researcher = 'researcher';
    case Postdoc = 'postdoc';
    case GraduateStudent = 'graduate_student';
    case Professional = 'professional';
    case Businessperson = 'businessperson';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Professor => 'Profesor/a',
            self::Researcher => 'Investigador/a',
            self::Postdoc => 'Postdoctorante',
            self::GraduateStudent => 'Estudiante de postgrado',
            self::Professional => 'Profesional',
            self::Businessperson => 'Empresario/a',
            self::Other => 'Otro',
        };
    }
}
