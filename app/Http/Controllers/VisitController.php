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

    public function edit(Visit $visit): View
    {
        return view('visits.edit', [
            'visit' => $visit->load(['types', 'responsible']),
            ...$this->formOptions(),
        ]);
    }

    public function update(UpdateVisitRequest $request, Visit $visit, UpdateVisit $updateVisit): RedirectResponse
    {
        $updateVisit->handle($visit, $request->visitData());

        return redirect()
            ->route('visits.show', $visit)
            ->with('status', "Visita actualizada: {$visit->visitor_name} ({$visit->status->label()}).");
    }

    /**
     * La página que pide confirmar: así funciona sin JavaScript.
     */
    public function delete(Visit $visit): View
    {
        return view('visits.delete', ['visit' => $visit->load('responsible')]);
    }

    /**
     * Vuelve al listado donde la persona veía la visita, que muestra la confirmación.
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
     * Las mismas al registrar una visita y al editarla.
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
