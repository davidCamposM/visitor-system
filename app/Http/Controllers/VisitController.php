<?php

namespace App\Http\Controllers;

use App\Enums\PostgraduateProgram;
use App\Enums\VisitorSex;
use App\Enums\VisitStatus;
use App\Http\Requests\StoreVisitRequest;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Visitas académicas (RF-03 a RF-08). Los permisos se declaran en las rutas (VisitPolicy).
 */
class VisitController extends Controller
{
    /**
     * Formulario "Registrar visita" (RF-04).
     */
    public function create(Request $request): View
    {
        $user = $request->user();

        // A quién se puede asignar la visita lo decide VisitPolicy@assign: la regla está solo ahí.
        $responsibles = User::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->filter(fn (User $candidate) => $user->can('assign', [Visit::class, $candidate]))
            ->values();

        return view('visits.create', [
            'sexes' => VisitorSex::cases(),
            // Para mostrar el estado al elegir las fechas: etiquetas y el día de hoy en Chile.
            'statuses' => VisitStatus::cases(),
            'today' => now()->toDateString(),
            'types' => VisitType::query()->orderBy('id')->get(),
            'programs' => PostgraduateProgram::cases(),
            'responsibles' => $responsibles,
            // Si la única opción es la propia cuenta (el docente), no hay nada que elegir.
            'choosesResponsible' => ! ($responsibles->count() === 1 && $responsibles->first()->is($user)),
            // La autoridad parte con ella misma; el administrador elige siempre.
            'defaultResponsibleId' => $responsibles->contains($user) ? $user->id : null,
        ]);
    }

    /**
     * Recibe el formulario. StoreVisitRequest ya validó los datos (RF-03, RF-05, RF-08); si algo
     * falla, Laravel vuelve al formulario con los errores y lo escrito.
     *
     * Provisional (paso 3.7): aún no se guarda. El paso 3.8 guarda la visita con CreateVisit.
     */
    public function store(StoreVisitRequest $request): RedirectResponse
    {
        return redirect()
            ->route('visits.create')
            ->withInput()
            ->with('status', 'Los datos son válidos. Todavía no se guardan: eso llega en el siguiente paso.');
    }
}
