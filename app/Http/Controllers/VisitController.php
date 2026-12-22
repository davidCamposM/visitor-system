<?php

namespace App\Http\Controllers;

use App\Actions\CreateVisit;
use App\Actions\DeleteVisit;
use App\Actions\UpdateVisit;
use App\Enums\PostgraduateProgram;
use App\Enums\VisitorPosition;
use App\Enums\VisitorSex;
use App\Enums\VisitStatus;
use App\Http\Controllers\Concerns\ListsResponsibles;
use App\Http\Requests\StoreVisitRequest;
use App\Http\Requests\UpdateVisitRequest;
use App\Http\VisitList;
use App\Models\Visit;
use App\Models\VisitType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Registrar, ver, editar y eliminar una visita (RF-03 a RF-08). Los permisos se declaran en las rutas
 * (VisitPolicy).
 */
class VisitController extends Controller
{
    use ListsResponsibles;

    /**
     * Formulario "Registrar visita" (RF-04).
     */
    public function create(Request $request): View
    {
        $user = $request->user();
        $responsibles = $this->responsiblesFor($user);

        return view('visits.create', [
            'visit' => new Visit,
            ...$this->formOptions(),
            'responsibles' => $responsibles,
            // Si la única opción es la propia cuenta (el docente), no hay nada que elegir.
            'choosesResponsible' => ! ($responsibles->count() === 1 && $responsibles->first()->is($user)),
            // La autoridad parte con ella misma; el administrador elige siempre.
            'defaultResponsibleId' => $responsibles->contains($user) ? $user->id : null,
        ]);
    }

    /**
     * Guarda la visita (RF-04). StoreVisitRequest ya validó los datos (RF-03, RF-05, RF-08); si
     * algo falla, Laravel vuelve al formulario con los errores y lo escrito.
     *
     * Vuelve al listado donde aparece la visita, que muestra la confirmación.
     */
    public function store(StoreVisitRequest $request, CreateVisit $createVisit): RedirectResponse
    {
        $user = $request->user();
        $visit = $createVisit->handle($user, $request->responsible(), $request->visitData());

        return redirect()
            ->route(VisitList::showing($visit, $user))
            ->with('status', "Visita registrada: {$visit->visitor_name} ({$visit->status->label()}).");
    }

    /**
     * Detalle de una visita (RF-06), con todos sus datos. La ruta ya revisó que esté en el entorno
     * de la cuenta (VisitPolicy@view).
     */
    public function show(Request $request, Visit $visit): View
    {
        $list = VisitList::showing($visit, $request->user());

        return view('visits.show', [
            'visit' => $visit->load(['types', 'responsible', 'creator']),
            // "Volver" lleva al listado donde la persona ve esta visita.
            'backUrl' => route($list),
            'backLabel' => $list->label(),
        ]);
    }

    /**
     * Formulario "Editar visita" (RF-06): los campos de "Registrar visita" con los datos guardados.
     * El responsable se muestra, pero no se cambia aquí.
     */
    public function edit(Visit $visit): View
    {
        return view('visits.edit', [
            'visit' => $visit->load(['types', 'responsible']),
            ...$this->formOptions(),
        ]);
    }

    /**
     * Guarda los cambios (RF-06). UpdateVisitRequest ya validó los datos con las reglas del
     * registro; si algo falla, Laravel vuelve al formulario con los errores y lo escrito.
     *
     * Vuelve al detalle, que muestra la confirmación.
     */
    public function update(UpdateVisitRequest $request, Visit $visit, UpdateVisit $updateVisit): RedirectResponse
    {
        $updateVisit->handle($visit, $request->visitData());

        return redirect()
            ->route('visits.show', $visit)
            ->with('status', "Visita actualizada: {$visit->visitor_name} ({$visit->status->label()}).");
    }

    /**
     * Página "Eliminar visita" (RF-06): dice qué visita se eliminará y qué significa, y pide
     * confirmarlo. Funciona sin JavaScript.
     */
    public function delete(Visit $visit): View
    {
        return view('visits.delete', ['visit' => $visit->load('responsible')]);
    }

    /**
     * Elimina la visita de forma recuperable (RF-06): queda guardada, con quién la eliminó y
     * cuándo. Vuelve al listado donde la persona la veía, que muestra la confirmación.
     */
    public function destroy(Request $request, Visit $visit, DeleteVisit $deleteVisit): RedirectResponse
    {
        $user = $request->user();
        $deleteVisit->handle($user, $visit);

        return redirect()
            ->route(VisitList::showing($visit, $user))
            ->with('status', "Visita eliminada: {$visit->visitor_name}.");
    }

    /**
     * Opciones del formulario de una visita, las mismas al registrarla y al editarla.
     *
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'sexes' => VisitorSex::cases(),
            // Para mostrar el estado al elegir las fechas: etiquetas y el día de hoy en Chile.
            'statuses' => VisitStatus::cases(),
            'today' => now()->toDateString(),
            'types' => VisitType::query()->orderBy('id')->get(),
            'programs' => PostgraduateProgram::cases(),
            'positions' => VisitorPosition::cases(),
        ];
    }
}
