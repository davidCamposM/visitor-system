<?php

namespace App\Http\Controllers;

use App\Actions\ReassignVisit;
use App\Http\Requests\ReassignVisitRequest;
use App\Models\User;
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
    /**
     * Página "Reasignar responsable": la visita, su responsable actual y a quién se puede pasar.
     */
    public function edit(Request $request, Visit $visit): View
    {
        $user = $request->user();

        // A quién se puede asignar la visita lo decide VisitPolicy@assign, como al registrarla;
        // pedir solo las activas evita cargar cuentas que assign() descartaría. La responsable
        // actual no se ofrece: elegirla no cambiaría nada.
        $responsibles = User::query()
            ->where('is_active', true)
            ->whereKeyNot($visit->responsible_id)
            ->orderBy('name')
            ->get()
            ->filter(fn (User $candidate) => $user->can('assign', [Visit::class, $candidate]))
            ->values();

        return view('visits.reassign', [
            'visit' => $visit->load('responsible'),
            'responsibles' => $responsibles,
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
