<?php

namespace App\Http\Controllers;

use App\Actions\CreateVisit;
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
     * Visitas por página en los listados.
     */
    private const PER_PAGE = 20;

    /**
     * "Mis visitas" (RF-04, Fase 2): el entorno propio, es decir, las visitas en las que la
     * persona es responsable, también las que registró otra cuenta. Primero la de fecha de inicio
     * más reciente; con la misma fecha, la registrada después, para que el orden sea siempre el
     * mismo y ninguna visita se repita ni se pierda al cambiar de página.
     */
    public function mine(Request $request): View
    {
        $user = $request->user();

        $visits = $user->visits()
            // Toda consulta de visitas parte del alcance del rol, la regla única de permisos. Aquí
            // no quita nada (las propias siempre están en él), pero si la regla cambia, este
            // listado la sigue sin tocarlo.
            ->visibleTo($user)
            // Los tipos de todas las visitas de la página en una sola consulta, no una por visita.
            ->with('types')
            ->orderByDesc('starts_on')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            // Pocas páginas a cada lado de la actual, para que la navegación quepa en el teléfono.
            ->onEachSide(1);

        return view('visits.mine', ['visits' => $visits]);
    }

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
     * Guarda la visita (RF-04). StoreVisitRequest ya validó los datos (RF-03, RF-05, RF-08); si
     * algo falla, Laravel vuelve al formulario con los errores y lo escrito.
     *
     * Vuelve a la pantalla principal de cada persona, que muestra la confirmación.
     */
    public function store(StoreVisitRequest $request, CreateVisit $createVisit): RedirectResponse
    {
        $visit = $createVisit->handle($request->user(), $request->validated());

        return redirect()
            ->route('home')
            ->with('status', "Visita registrada: {$visit->visitor_name} ({$visit->status->label()}).");
    }
}
