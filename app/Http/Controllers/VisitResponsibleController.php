<?php

namespace App\Http\Controllers;

use App\Actions\ReassignVisit;
use App\Http\Controllers\Concerns\ListsResponsibles;
use App\Http\Requests\ReassignVisitRequest;
use App\Models\Visit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Reasignar el responsable de una visita (Fase 2, Administración). El permiso se declara en las rutas
 * (VisitPolicy@reassign).
 */
class VisitResponsibleController extends Controller
{
    use ListsResponsibles;

    public function edit(Request $request, Visit $visit): View
    {
        $visit->ensureNobodyElseIsEditing($request->user());

        return view('visits.reassign', [
            'visit' => $visit->load('responsible'),
            // La persona responsable actual no se ofrece: elegirla no cambiaría nada.
            'responsibles' => $this->responsiblesFor($request->user())->except($visit->responsible_id),
        ]);
    }

    public function update(ReassignVisitRequest $request, Visit $visit, ReassignVisit $reassignVisit): RedirectResponse
    {
        $responsible = $request->responsible();
        $visit = $reassignVisit->handle($request->user(), $visit, $responsible);

        return redirect()
            ->route('visits.show', $visit)
            ->with('status', "Visita reasignada: {$visit->visitor_name} quedó a cargo de {$responsible->name}.");
    }
}
