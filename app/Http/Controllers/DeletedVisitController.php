<?php

namespace App\Http\Controllers;

use App\Actions\RestoreVisit;
use App\Models\Visit;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * "Visitas eliminadas" y restaurar (Fase 2, Administración; paso 6.3). Solo el administrador: los
 * permisos se declaran en las rutas (VisitPolicy@viewDeleted y @restore).
 */
class DeletedVisitController extends Controller
{
    /**
     * Visitas por página, como en los demás listados.
     */
    private const PER_PAGE = 20;

    /**
     * Las visitas eliminadas, la eliminada más recientemente primero (y, a la misma hora, la de
     * número mayor, para que el orden sea siempre el mismo al cambiar de página). El responsable y
     * quién la eliminó se cargan en una consulta para toda la página.
     */
    public function index(): View
    {
        $visits = Visit::onlyTrashed()
            ->with(['responsible', 'deleter'])
            ->orderByDesc('deleted_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->onEachSide(1);

        return view('visits.deleted', ['visits' => $visits]);
    }

    /**
     * Restaura la visita: vuelve al entorno de su responsable. Se vuelve a "Visitas eliminadas",
     * que lo confirma.
     */
    public function restore(Visit $visit, RestoreVisit $restoreVisit): RedirectResponse
    {
        $restoreVisit->handle($visit);

        return redirect()
            ->route('admin.deleted-visits.index')
            ->with('status', "Visita restaurada: {$visit->visitor_name}. Vuelve a estar a cargo de {$visit->responsible->name}.");
    }
}
