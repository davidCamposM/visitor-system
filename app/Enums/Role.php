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

    /**
     * Qué permite hacer el rol, en una frase; se muestra al elegirlo en el formulario.
     */
    public function description(): string
    {
        return match ($this) {
            self::Admin => 'Gestiona las cuentas y todas las visitas.',
            self::Authority => 'Registra y consulta sus visitas y las de los docentes.',
            self::Teacher => 'Registra y consulta solo sus propias visitas.',
        };
    }
}
