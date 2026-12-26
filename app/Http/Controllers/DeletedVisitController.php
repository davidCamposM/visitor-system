<?php

namespace App\Http\Controllers;

use App\Actions\RestoreVisit;
use App\Http\Controllers\Concerns\PaginatesVisits;
use App\Models\Visit;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * "Visitas eliminadas" y restaurar (Fase 2, Administración). Los permisos se declaran en las rutas
 * (VisitPolicy).
 */
class DeletedVisitController extends Controller
{
    use PaginatesVisits;

    /**
     * Primero la última eliminada; a la misma hora, la de número mayor, para que el orden sea siempre el
     * mismo al cambiar de página.
     */
    public function index(): View
    {
        $visits = Visit::onlyTrashed()
            ->with(['responsible', 'deleter'])
            ->orderByDesc('deleted_at')
            ->orderByDesc('id');

        return view('visits.deleted', ['visits' => $this->page($visits)]);
    }

    public function restore(Visit $visit, RestoreVisit $restoreVisit): RedirectResponse
    {
        $restoreVisit->handle($visit);

        return redirect()
            ->route('admin.deleted-visits.index')
            ->with('status', "Visita restaurada: {$visit->visitor_name}. Vuelve a estar a cargo de {$visit->responsible->name}.");
    }
}
