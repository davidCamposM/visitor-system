<?php

namespace App\Enums;

/**
 * Rol de una cuenta: define qué visitas ve cada persona y qué puede hacer con ellas (RF-03).
 */
enum Role: string
{
    case Admin = 'admin';
    case Authority = 'authority';
    case Teacher = 'teacher';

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
     * El administrador nunca tiene visitas a su cargo: gestiona las de los demás.
     */
    public function canHaveVisits(): bool
    {
        return match ($this) {
            self::Teacher, self::Authority => true,
            self::Admin => false,
        };
    }

    /**
     * Roles a los que puede pasar una cuenta al editarla. Docente y autoridad se intercambian (una
     * autoridad deja el cargo y vuelve a ser docente). El administrador es otro perfil: ninguna cuenta pasa
     * a él ni sale de él, así una visita nunca queda a su cargo. Si una persona necesita ambos perfiles,
     * tiene dos cuentas.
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
