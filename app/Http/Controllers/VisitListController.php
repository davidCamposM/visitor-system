<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\PaginatesVisits;
use App\Http\Requests\VisitFilterRequest;
use App\Http\VisitList;
use Illuminate\View\View;

/**
 * Los listados de visitas, filtrados por fechas (RF-09). Los permisos se declaran en las rutas
 * (VisitPolicy).
 */
class VisitListController extends Controller
{
    use PaginatesVisits;

    /**
     * "Mis visitas" (RF-04, Fase 2): el entorno propio, es decir, las visitas en las que la persona es
     * responsable, también las que registró otra cuenta.
     */
    public function mine(VisitFilterRequest $request): View
    {
        return view('visits.mine', $this->listData(VisitList::Mine, $request));
    }

    /**
     * "Visitas de docentes" (Fase 2): para las autoridades, las visitas a cargo de cualquier docente
     * según su rol actual, también las de cuentas desactivadas. Las propias están en "Mis visitas".
     */
    public function teachers(VisitFilterRequest $request): View
    {
        return view('visits.teachers', $this->listData(VisitList::Teachers, $request, with: ['responsible']));
    }

    /**
     * "Todas las visitas" (Fase 2, Administración): para el administrador, sea quien sea su responsable.
     */
    public function all(VisitFilterRequest $request): View
    {
        return view('visits.all', $this->listData(VisitList::All, $request, with: ['responsible']));
    }

    /**
     * Los datos de la pantalla: la página pedida, en el orden de Visit::listOrder, cuyos enlaces
     * conservan los filtros. Los tipos, y lo que pida $with, se cargan en una sola consulta para toda la
     * página, no uno por visita.
     *
     * @param  list<string>  $with
     * @return array<string, mixed>
     */
    private function listData(VisitList $list, VisitFilterRequest $filter, array $with = []): array
    {
        $visits = $list->visitsFor($filter->user())
            ->overlapping($filter->range())
            ->with(['types', ...$with])
            ->listOrder();

        return [
            'list' => $list,
            'visits' => $this->page($visits)->withQueryString(),
            'filter' => $filter,
        ];
    }
}
