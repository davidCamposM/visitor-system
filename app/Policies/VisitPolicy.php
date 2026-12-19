<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Auth\Access\Response;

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
     * Descargar en Excel sus visitas (RF-10, Fase 2 "Descargar Excel"): cada uno descarga su
     * entorno propio, así que docentes y autoridades. El administrador no, en la versión 1. Qué
     * visitas trae el archivo lo decide Visit::ownedBy(), como en "Mis visitas". Si se agrega un
     * rol, `match` falla en vez de darle la descarga por descuido.
     */
    public function export(User $user): bool
    {
        return match ($user->role) {
            Role::Teacher, Role::Authority => true,
            Role::Admin => false,
        };
    }

    /**
     * Descargar en Excel "Visitas de docentes" (RF-10, cambio pedido el 19-12-2026): quienes ven ese
     * listado, las autoridades. Qué visitas trae el archivo lo decide Visit::ofTeachersFor(), como
     * en el listado.
     */
    public function exportTeachers(User $user): bool
    {
        return $user->role === Role::Authority;
    }

    /**
     * Consultar una visita: solo si está en el entorno de la cuenta (RF-03). La regla no se repite
     * aquí: se le pregunta a Visit::visibleTo(), su única definición, la misma de los listados.
     * Una visita eliminada no está en ningún entorno.
     */
    public function view(User $user, Visit $visit): bool
    {
        return Visit::query()->visibleTo($user)->whereKey($visit->getKey())->exists();
    }

    /**
     * Editar una visita: en la Fase 2, cada rol edita las mismas visitas que consulta (RF-06).
     */
    public function update(User $user, Visit $visit): bool
    {
        return $this->view($user, $visit);
    }

    /**
     * Eliminar una visita: también las mismas que consulta (RF-06). La eliminación es recuperable;
     * recuperarla es otra acción (restore, módulo 6).
     */
    public function delete(User $user, Visit $visit): bool
    {
        return $this->view($user, $visit);
    }

    /**
     * Reasignar el responsable de una visita: solo el administrador (Fase 2, Administración), que
     * tiene todas las visitas en su entorno. Una visita eliminada no se encuentra (404) antes de
     * llegar aquí. A quién se reasigna lo decide assign(), como al registrar.
     */
    public function reassign(User $user, Visit $visit): bool
    {
        return $user->role === Role::Admin;
    }

    /**
     * Ver "Visitas eliminadas": solo el administrador, el único que las restaura (Fase 2).
     */
    public function viewDeleted(User $user): bool
    {
        return $user->role === Role::Admin;
    }

    /**
     * Restaurar una visita eliminada: solo el administrador. A los demás se les niega (403) sin
     * decir si la visita existe o está eliminada. Para el administrador, una visita que no está
     * eliminada no es una visita eliminada: no se encuentra (404).
     */
    public function restore(User $user, Visit $visit): Response|bool
    {
        if ($user->role !== Role::Admin) {
            return false;
        }

        return $visit->trashed() ? true : Response::denyAsNotFound();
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
