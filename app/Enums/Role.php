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

    /**
     * Si una cuenta con este rol tiene visitas a su cargo. El administrador nunca (decidido el
     * 14-12-2026): gestiona las de los demás.
     */
    public function canHaveVisits(): bool
    {
        return match ($this) {
            self::Teacher, self::Authority => true,
            self::Admin => false,
        };
    }

    /**
     * Roles a los que puede pasar una cuenta con este rol al editarla (decidido el 21-12-2026).
     * Docente y autoridad se intercambian (una autoridad deja el cargo y vuelve a ser docente). El
     * administrador es otro perfil: ninguna cuenta pasa a él ni sale de él. Si una persona necesita
     * ambos perfiles, tiene dos cuentas. Así una visita nunca queda a cargo de un administrador.
     *
     * @return list<self>
     */
    public function changeableTo(): array
    {
        return match ($this) {
            self::Teacher, self::Authority => [self::Teacher, self::Authority],
            self::Admin => [],
        };
    }

    /**
     * Si una cuenta con este rol puede quedar con $role: el que ya tiene, u otro de su perfil.
     */
    public function canChangeTo(self $role): bool
    {
        return $role === $this || in_array($role, $this->changeableTo(), true);
    }
}
