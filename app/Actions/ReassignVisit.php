<?php

namespace App\Actions;

use App\Models\User;
use App\Models\Visit;

/**
 * Reasigna una visita (Fase 2, Administración): cambia solo su responsable. La visita pasa así al
 * entorno del nuevo responsable (Visit::visibleTo) y sale del anterior. Quién la registró
 * (created_by) y cuándo no cambian nunca.
 *
 * Recibe un responsable ya validado por ReassignVisitRequest (VisitPolicy@assign). Es una sola
 * columna en una sola consulta: no necesita transacción.
 */
class ReassignVisit
{
    public function handle(Visit $visit, User $responsible): Visit
    {
        $visit->responsible()->associate($responsible);
        $visit->save();

        return $visit;
    }
}
