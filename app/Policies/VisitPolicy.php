<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

/**
 * Quién puede hacer qué con las visitas (RF-03, tabla de permisos de la Fase 2).
 *
 * Laravel la asocia sola al modelo Visit por su nombre (VisitPolicy → Visit). La lista de
 * responsables del formulario y la validación de lo enviado usan assign(), así que la regla
 * de a quién se asigna una visita vive solo aquí.
 */
class VisitPolicy
{
    /**
     * Ver "Mis visitas", el entorno propio: las visitas en las que la cuenta es responsable. Solo
     * lo tiene quien puede ser responsable (ver assign()): docentes y autoridades, nunca el
     * administrador. Si se agrega un rol, `match` falla en vez de abrirle la pantalla por descuido.
     */
    public function viewOwn(User $user): bool
    {
        return match ($user->role) {
            Role::Teacher, Role::Authority => true,
            Role::Admin => false,
        };
    }

    /**
     * Ver "Visitas de docentes": las autoridades, que gestionan las visitas de todos los docentes
     * (Fase 2). El administrador las ve en "Todas las visitas".
     */
    public function viewTeachers(User $user): bool
    {
        return $user->role === Role::Authority;
    }

    /**
     * Ver "Todas las visitas": solo el administrador (Fase 2, Administración).
     */
    public function viewAll(User $user): bool
    {
        return $user->role === Role::Admin;
    }

    /**
     * Registrar visitas: todos los roles. A quién se asigna cada una lo decide assign().
     */
    public function create(User $user): bool
    {
        return true;
    }

    /**
     * Elegir a $responsible como responsable de una visita. Solo cuentas activas, y nunca un
     * administrador (decidido el 14-12-2026):
     *  - docente: solo a sí mismo;
     *  - autoridad: a sí misma o a un docente, no a la otra autoridad;
     *  - administrador: a un docente o a una autoridad.
     */
    public function assign(User $user, User $responsible): bool
    {
        if (! $responsible->is_active) {
            return false;
        }

        return match ($user->role) {
            Role::Teacher => $responsible->is($user),
            Role::Authority => $responsible->is($user) || $responsible->role === Role::Teacher,
            Role::Admin => $responsible->role !== Role::Admin,
        };
    }
}
