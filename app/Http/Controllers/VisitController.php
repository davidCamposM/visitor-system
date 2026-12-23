<?php

namespace App\Http\Controllers;

use App\Actions\CreateVisit;
use App\Actions\DeleteVisit;
use App\Actions\TakeEditTurn;
use App\Actions\UpdateVisit;
use App\Domain\OutdatedVisit;
use App\Domain\PossibleRepeat;
use App\Domain\VisitAlreadyRegistered;
use App\Domain\VisitBeingEdited;
use App\Enums\Agreement;
use App\Enums\PostgraduateProgram;
use App\Enums\VisitorPosition;
use App\Enums\VisitorSex;
use App\Enums\VisitStatus;
use App\Http\Controllers\Concerns\ListsResponsibles;
use App\Http\EditConflict;
use App\Http\RepeatWarning;
use App\Http\Requests\StoreVisitRequest;
use App\Http\Requests\UpdateVisitRequest;
use App\Http\VisitList;
use App\Models\Visit;
use App\Models\VisitType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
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
        $repeat = $request->session()->get('repeat');
        $formKey = $request->old('form_key');

        return view('visits.create', [
            'visit' => new Visit,
            // Si volvió sin registrar nada, es el mismo formulario; si ya registró una visita, es otro.
            'formKey' => Str::isUuid($formKey) && ! ($repeat['formWasUsed'] ?? false) ? $formKey : Str::uuid()->toString(),
            'repeat' => $repeat === null ? null : RepeatWarning::fromSession($repeat, $user),
            ...$this->formOptions(),
            'responsibles' => $responsibles,
            // Si la única opción es la propia cuenta (el docente), no hay nada que elegir.
            'choosesResponsible' => ! ($responsibles->count() === 1 && $responsibles->first()->is($user)),
            // La autoridad parte con ella misma; el administrador elige siempre.
            'defaultResponsibleId' => $responsibles->contains($user) ? $user->id : null,
        ]);
    }

    /**
     * Vuelve al listado donde aparece la visita, que muestra la confirmación. Si ya hay una idéntica, la
     * muestra; si puede estar repetida, vuelve al formulario, que pregunta y conserva lo escrito.
     */
    public function store(StoreVisitRequest $request, CreateVisit $createVisit): RedirectResponse
    {
        $user = $request->user();

        try {
            $visit = $createVisit->handle($user, $request->responsible(), $request->visitData(), $request->formKey(), $request->knownVisits());
        } catch (VisitAlreadyRegistered $identical) {
            return redirect()
                ->route('visits.show', $identical->visitId)
                ->with('status', 'Esta visita ya estaba registrada con los mismos datos. No se registró otra vez.');
        } catch (PossibleRepeat $repeat) {
            return redirect()
                ->route('visits.create')
                ->withFragment('visita-repetida')
                ->withInput()
                ->with('repeat', RepeatWarning::toSession($repeat));
        }

        return redirect()
            ->route(VisitList::showing($visit, $user))
            ->with('status', "Visita registrada: {$visit->visitor_name} ({$visit->status->label()}).");
    }

    public function show(Request $request, Visit $visit): View
    {
        $user = $request->user();
        $list = VisitList::showing($visit, $user);

        return view('visits.show', [
            'visit' => $visit->load(['types', 'responsible', 'creator']),
            // Quién la está editando, si es otra persona: mientras tanto no se ofrece cambiarla.
            'busyTurn' => $visit->editTurn?->blocks($user) ? $visit->editTurn : null,
            // "Volver" lleva al listado donde la persona ve esta visita.
            'backUrl' => route($list),
            'backLabel' => $list->label(),
        ]);
    }

    /**
     * Abrir el formulario toma el turno: nadie más cambia la visita mientras se edita. Si lo tiene otra
     * persona se vuelve al detalle, salvo que haya algo escrito: entonces se muestra, para no perderlo.
     */
    public function edit(Request $request, Visit $visit, TakeEditTurn $takeEditTurn): View
    {
        $formKey = Str::uuid()->toString();
        $isReturning = $request->session()->hasOldInput();
        $busy = $request->session()->get('busy');

        try {
            $takeEditTurn->handle($request->user(), $visit, $formKey);
        } catch (VisitBeingEdited $otherTurn) {
            if (! $isReturning) {
                throw $otherTurn;
            }

            $busy ??= $otherTurn->getMessage();
        }

        $conflict = $request->session()->get('conflict');

        return view('visits.edit', [
            'visit' => $visit->load(['types', 'responsible']),
            ...$this->formOptions(),
            'formKey' => $formKey,
            // La versión con que se abrió el formulario, aunque vuelva con errores: así no se olvida que la
            // visita cambió. Tras mostrar el cambio, la nueva: guardar otra vez lo reemplaza.
            'version' => $conflict['version'] ?? ($isReturning ? (int) $request->old('version') : $visit->version),
            'busy' => $busy,
            'conflict' => $conflict === null ? null : EditConflict::between($visit, $conflict['fields'], $request->user()),
        ]);
    }

    /**
     * Si no se puede guardar porque la edita o la cambió otra persona, se vuelve al formulario, que lo
     * explica y conserva lo escrito.
     */
    public function update(UpdateVisitRequest $request, Visit $visit, UpdateVisit $updateVisit): RedirectResponse
    {
        $data = $request->visitData();
        $form = redirect()->route('visits.edit', $visit);

        try {
            $visit = $updateVisit->handle($request->user(), $visit, $data, $request->version());
        } catch (VisitBeingEdited $busy) {
            return $form->withInput()->with('busy', $busy->getMessage());
        } catch (OutdatedVisit) {
            $visit->refresh();

            return $form->withInput()->with('conflict', ['version' => $visit->version, 'fields' => $visit->differencesFrom($data)]);
        }

        return redirect()
            ->route('visits.show', $visit)
            ->with('status', "Visita actualizada: {$visit->visitor_name} ({$visit->status->label()}).");
    }

    /**
     * La página que pide confirmar: así funciona sin JavaScript.
     */
    public function delete(Request $request, Visit $visit): View
    {
        $visit->ensureNobodyElseIsEditing($request->user());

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
            'agreementPartners' => Agreement::PARTNERS,
        ];
    }
}
