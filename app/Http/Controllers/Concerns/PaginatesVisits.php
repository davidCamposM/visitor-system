<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Visit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Las páginas de los listados de visitas, todas iguales.
 */
trait PaginatesVisits
{
    private const VISITS_PER_PAGE = 20;

    /**
     * La página pedida en la dirección (?page=2). Su navegación muestra pocas páginas a cada lado de la
     * actual, para que quepa en el teléfono.
     *
     * @param  Builder<Visit>  $visits
     * @return LengthAwarePaginator<int, Visit>
     */
    private function page(Builder $visits): LengthAwarePaginator
    {
        return $visits->paginate(self::VISITS_PER_PAGE)->onEachSide(1);
    }
}
