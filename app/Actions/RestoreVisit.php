<?php

namespace App\Actions;

use App\Models\Visit;

/**
 * Restaura una visita eliminada (Fase 2, Administración): deja de estar eliminada y vuelve, con sus
 * datos y sus tipos, al entorno de su responsable (Visit::visibleTo), como antes de eliminarla.
 *
 * Se borra también quién la eliminó: una visita a la vista no tiene eliminador. Laravel guarda la
 * fecha y ese dato en la misma consulta, así que no hace falta una transacción.
 */
class RestoreVisit
{
    public function handle(Visit $visit): Visit
    {
        $visit->deleted_by = null;
        $visit->restore();

        return $visit;
    }
}
