<?php

namespace App\Http\Controllers;

use App\Actions\CreateVisit;
use App\Actions\DeleteVisit;
use App\Actions\ExportVisits;
use App\Actions\UpdateVisit;
use App\Enums\PostgraduateProgram;
use App\Enums\VisitorPosition;
use App\Enums\VisitorSex;
use App\Enums\VisitStatus;
use App\Http\Requests\StoreVisitRequest;
use App\Http\Requests\UpdateVisitRequest;
use App\Http\Requests\VisitFilterRequest;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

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
     * Tipo de archivo de Excel (.xlsx), para que el navegador lo reconozca.
     */
    private const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    /**
     * Nombre de cada listado, para el enlace "Volver a …" del detalle.
     */
    private const LIST_NAMES = [
        'visits.mine' => 'Mis visitas',
        'visits.teachers' => 'Visitas de docentes',
        'admin.visits.index' => 'Todas las visitas',
    ];

    /**
     * "Mis visitas" (RF-04, Fase 2): el entorno propio, es decir, las visitas en las que la
     * persona es responsable, también las que registró otra cuenta. Se filtra por fechas (RF-09).
     */
    public function mine(VisitFilterRequest $request): View
    {
        // La misma consulta que la exportación (RF-10): Visit::ownedBy.
        $query = Visit::query()->ownedBy($request->user());

        return view('visits.mine', ['visits' => $this->listPage($query, $request), 'filter' => $request]);
    }

    /**
     * Descarga "Mis visitas" en Excel (RF-10): las visitas del listado, con los filtros de fechas de
     * la dirección (RF-09) o todas.
     */
    public function export(VisitFilterRequest $request, ExportVisits $exportVisits): BinaryFileResponse|RedirectResponse
    {
        return $this->download($request, $exportVisits, Visit::query()->ownedBy($request->user()), 'visits.mine', 'mis-visitas');
    }

    /**
     * "Visitas de docentes" (Fase 2): para las autoridades, las visitas a cargo de cualquier
     * docente según su rol actual, también las de cuentas desactivadas. Las propias de la
     * autoridad están en "Mis visitas". Se filtra por fechas (RF-09).
     */
    public function teachers(VisitFilterRequest $request): View
    {
        // La misma consulta que su exportación (RF-10): Visit::ofTeachersFor.
        $query = Visit::query()->ofTeachersFor($request->user());

        return view('visits.teachers', ['visits' => $this->listPage($query, $request, with: ['responsible']), 'filter' => $request]);
    }

    /**
     * Descarga "Visitas de docentes" en Excel (RF-10, cambio pedido el 19-12-2026): las visitas del
     * listado, con los filtros de fechas de la dirección (RF-09) o todas.
     */
    public function exportTeachers(VisitFilterRequest $request, ExportVisits $exportVisits): BinaryFileResponse|RedirectResponse
    {
        return $this->download($request, $exportVisits, Visit::query()->ofTeachersFor($request->user()), 'visits.teachers', 'visitas-de-docentes');
    }

    /**
     * "Todas las visitas" (Fase 2, Administración): para el administrador, todas las visitas, sea
     * quien sea su responsable. Se filtra por fechas (RF-09).
     */
    public function all(VisitFilterRequest $request): View
    {
        $query = Visit::query()->visibleTo($request->user());

        return view('visits.all', ['visits' => $this->listPage($query, $request, with: ['responsible']), 'filter' => $request]);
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
            ->route($this->listShowing($visit, $user))
            ->with('status', "Visita registrada: {$visit->visitor_name} ({$visit->status->label()}).");
    }

    /**
     * Detalle de una visita (RF-06), con todos sus datos. La ruta ya revisó que esté en el entorno
     * de la cuenta (VisitPolicy@view).
     */
    public function show(Request $request, Visit $visit): View
    {
        $list = $this->listShowing($visit, $request->user());

        return view('visits.show', [
            'visit' => $visit->load(['types', 'responsible', 'creator']),
            // "Volver" lleva al listado donde la persona ve esta visita.
            'backUrl' => route($list),
            'backLabel' => self::LIST_NAMES[$list],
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
            ->route($this->listShowing($visit, $user))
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

    /**
     * Una página de un listado, en el orden de Visit::listOrder. Los tipos, y lo que pida $with
     * (por ejemplo, el responsable), se cargan en una sola consulta para toda la página, no uno
     * por visita.
     * Se aplican los filtros de fechas, y los enlaces de las páginas los conservan (RF-09).
     *
     * @param  Builder<Visit>  $query
     * @param  list<string>  $with
     * @return LengthAwarePaginator<int, Visit>
     */
    private function listPage(Builder $query, VisitFilterRequest $filter, array $with = []): LengthAwarePaginator
    {
        return $filter->apply($query)
            ->with(['types', ...$with])
            ->listOrder()
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            // Pocas páginas a cada lado de la actual, para que la navegación quepa en el teléfono.
            ->onEachSide(1);
    }

    /**
     * El Excel de un listado (RF-10): sus visitas ($visits), con los filtros de fechas de la
     * dirección o todas. El archivo se arma en la carpeta temporal y se borra al enviarlo; como
     * tiene datos personales, no se guarda en ninguna caché.
     *
     * Unas fechas que no sirven no se ignoran (se descargaría otra cosa que la pedida): se vuelve al
     * listado ($list) con esas fechas, que muestra el error.
     *
     * @param  Builder<Visit>  $visits
     */
    private function download(VisitFilterRequest $filter, ExportVisits $exportVisits, Builder $visits, string $list, string $name): BinaryFileResponse|RedirectResponse
    {
        if ($filter->isUsed() && ! $filter->isActive()) {
            return redirect()->route($list, $filter->only(['desde', 'hasta']));
        }

        $path = tempnam(sys_get_temp_dir(), "{$name}-") ?: throw new RuntimeException('No se pudo crear el archivo temporal.');

        try {
            $exportVisits->handle($visits, $path, $filter->from(), $filter->to());
        } catch (Throwable $error) {
            File::delete($path);

            throw $error;
        }

        $response = response()->download($path, $this->exportFileName($name, $filter), ['Content-Type' => self::XLSX])
            ->deleteFileAfterSend();
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    /**
     * Nombre del archivo Excel: el del listado ($name) con el período filtrado
     * ("mis-visitas-2026-12-01-al-2026-12-31.xlsx", "…-desde-2026-12-01.xlsx" o
     * "…-hasta-2026-12-31.xlsx") o, si son todas, el día de la descarga ("mis-visitas-2026-12-18.xlsx").
     */
    private function exportFileName(string $name, VisitFilterRequest $filter): string
    {
        $from = $filter->from()?->toDateString();
        $to = $filter->to()?->toDateString();

        $period = match (true) {
            $from !== null && $to !== null => "{$from}-al-{$to}",
            $from !== null => "desde-{$from}",
            $to !== null => "hasta-{$to}",
            default => now()->toDateString(),
        };

        return "{$name}-{$period}.xlsx";
    }

    /**
     * Ruta del listado donde la cuenta ve la visita: tras registrarla o eliminarla se vuelve ahí, y
     * el detalle enlaza a él.
     */
    private function listShowing(Visit $visit, User $user): string
    {
        return match (true) {
            $user->can('viewAll', Visit::class) => 'admin.visits.index',
            $visit->responsible()->is($user) => 'visits.mine',
            // Si no, es una autoridad ante la visita de un docente: VisitPolicy no permite otra
            // cosa, ni al asignar al registrar (assign) ni al consultar (view).
            default => 'visits.teachers',
        };
    }
}
