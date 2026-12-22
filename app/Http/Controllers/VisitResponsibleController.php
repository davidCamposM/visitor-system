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
 * Reasignar el responsable de una visita (Fase 2, Administración; paso 6.2). Solo el
 * administrador: el permiso se declara en las rutas (VisitPolicy@reassign).
 */
class VisitResponsibleController extends Controller
{
    use ListsResponsibles;

    /**
     * Página "Reasignar responsable": la visita, su responsable actual y a quién se puede pasar.
     */
    public function edit(Request $request, Visit $visit): View
    {
        return view('visits.reassign', [
            'visit' => $visit->load('responsible'),
            // La persona responsable actual no se ofrece: elegirla no cambiaría nada.
            'responsibles' => $this->responsiblesFor($request->user())->except($visit->responsible_id),
        ]);
    }

    /**
     * Reasigna la visita. ReassignVisitRequest ya validó a la nueva persona responsable; si algo
     * falla, Laravel vuelve al formulario con el error. Vuelve al detalle, que lo confirma.
     */
    public function update(ReassignVisitRequest $request, Visit $visit, ReassignVisit $reassignVisit): RedirectResponse
    {
        $responsible = $request->responsible();
        $reassignVisit->handle($visit, $responsible);

        return redirect()
            ->route('visits.show', $visit)
            ->with('status', "Visita reasignada: {$visit->visitor_name} quedó a cargo de {$responsible->name}.");
    }
}
