<?php

namespace App\Enums;

/**
 * Rol de una cuenta: define qué visitas ve cada usuario y qué puede hacer con ellas.
 *
 * El valor se guarda en la columna `users.role`; la etiqueta es lo que ve el usuario.
 */
enum Role: string
{
    case Admin = 'admin';
    case Authority = 'authority';
    case Teacher = 'teacher';

    /**
     * Nombre del rol para mostrar en la interfaz.
     */
    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrador',
            self::Authority => 'Autoridad',
            self::Teacher => 'Docente',
        };
    }
}
