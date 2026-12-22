<?php

namespace App\Actions;

use App\Domain\VisitBeingEdited;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;

/**
 * Reasigna una visita (Fase 2, Administración): cambia solo su responsable. La visita pasa así al entorno
 * del nuevo responsable (Visit::visibleTo) y sale del anterior. Quién la registró (created_by) y cuándo no
 * cambian nunca. Tampoco su versión: el formulario de edición no tiene el responsable.
 */
class ReassignVisit
{
    /**
     * @throws VisitBeingEdited si otra persona la está editando
     */
    public function handle(User $admin, Visit $visit, User $responsible): Visit
    {
        return DB::transaction(function () use ($admin, $visit, $responsible) {
            $visit = $visit->reserveFor($admin);
            $visit->assignTo($responsible)->save();

            return $visit;
        });
    }
}
