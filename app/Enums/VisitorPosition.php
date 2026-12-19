<?php

namespace App\Enums;

/**
 * Cargo de la persona visitante en su institución de origen (pedido el 17-12-2026). Es
 * obligatorio en el formulario; las visitas registradas antes no lo tienen ("Sin informar").
 *
 * El valor se guarda en la columna `visits.visitor_position`; la etiqueta es lo que ve el
 * usuario. El orden de los casos es el orden en que el formulario muestra las opciones. Con
 * "Otro" se escribe el cargo, en `visits.visitor_position_other` (pedido el 18-12-2026).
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

    /**
     * Nombre del cargo para mostrar en la interfaz.
     */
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
