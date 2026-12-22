<?php

namespace App\Http;

use App\Models\User;
use App\Models\Visit;
use Illuminate\Database\Eloquent\Builder;

/**
 * Los listados de visitas: el nombre, la dirección y las visitas de cada uno. Los usan la pantalla, su
 * descarga en Excel (así el archivo trae siempre las mismas visitas) y los enlaces que vuelven a ella.
 *
 * El valor es el nombre de su ruta: route(VisitList::Mine). Quién ve y descarga cada uno lo decide
 * VisitPolicy, en las rutas.
 */
enum VisitList: string
{
    case Mine = 'visits.mine';
    case Teachers = 'visits.teachers';
    case All = 'admin.visits.index';

    /**
     * El listado donde la cuenta ve una visita de su entorno.
     */
    public static function showing(Visit $visit, User $user): self
    {
        return match (true) {
            $user->can('viewAll', Visit::class) => self::All,
            $visit->responsible()->is($user) => self::Mine,
            // Si no, es una autoridad ante la visita de un docente: VisitPolicy no permite otra
            // cosa, ni al asignar al registrar (assign) ni al consultar (view).
            default => self::Teachers,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Mine => 'Mis visitas',
            self::Teachers => 'Visitas de docentes',
            self::All => 'Todas las visitas',
        };
    }

    /**
     * Las visitas del listado para la cuenta, sin orden ni filtros.
     *
     * @return Builder<Visit>
     */
    public function visitsFor(User $user): Builder
    {
        return match ($this) {
            self::Mine => Visit::query()->ownedBy($user),
            self::Teachers => Visit::query()->ofTeachersFor($user),
            self::All => Visit::query()->visibleTo($user),
        };
    }
}
