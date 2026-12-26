<?php

namespace App\Actions;

use App\Domain\PossibleRepeat;
use App\Domain\VisitAlreadyRegistered;
use App\Domain\VisitData;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use Illuminate\Support\Facades\DB;

/**
 * Registra una visita (RF-04) a cargo de $responsible. Quien la registra ($author) queda como creador.
 *
 * No registra dos veces la misma: ni el mismo formulario enviado de nuevo, ni una visita idéntica a otra. Si
 * solo se parece (mismo correo y fechas que se cruzan), antes hay que decir que es otra. Solo compara con
 * visitas que $author puede ver, para no revelar las demás.
 *
 * La visita y sus tipos (RF-08) se guardan juntos en una transacción: si algo falla, no queda nada a
 * medias. Si $author puede asignársela a $responsible (RF-03) lo decide antes VisitPolicy@assign.
 */
class CreateVisit
{
    /**
     * @param  string  $formKey  la del formulario abierto, distinta en cada uno
     * @param  list<int>  $knownVisits  las parecidas que $author ya vio, y dice que son otras
     *
     * @throws VisitAlreadyRegistered si ya hay una idéntica
     * @throws PossibleRepeat si puede estar repetida
     */
    public function handle(User $author, User $responsible, VisitData $data, string $formKey, array $knownVisits = []): Visit
    {
        return DB::transaction(function () use ($author, $responsible, $data, $formKey, $knownVisits) {
            $this->waitForOtherRegistrations($author, $responsible);

            $visit = (new Visit)->fillFrom($data)->assignTo($responsible);

            if ($sent = Visit::withTrashed()->whereBelongsTo($author, 'creator')->firstWhere('form_key', $formKey)) {
                return $this->confirmAgain($sent, $author, $responsible, $data);
            }

            $this->ensureItIsNotRepeated($author, $responsible, $data, $knownVisits);

            $visit->created_by = $author->id;
            $visit->form_key = $formKey;
            $visit->save();

            $visit->types()->attach(VisitType::idsOf($data->types));

            return $visit;
        });
    }

    /**
     * Aparta las dos cuentas hasta terminar: dos envíos en el mismo instante, de la misma persona o para el
     * mismo responsable, se revisan uno después del otro. Va antes de leer las visitas, para ver las que
     * acaba de registrar el otro envío; y siempre en el mismo orden, para que no se esperen entre sí.
     */
    private function waitForOtherRegistrations(User $author, User $responsible): void
    {
        User::query()->whereKey([$author->id, $responsible->id])->orderBy('id')->lockForUpdate()->pluck('id');
    }

    /**
     * El formulario ya registró $sent. Si llegó lo mismo otra vez, no hay nada más que hacer; si llegó otra
     * cosa, puede ser una corrección o una visita distinta.
     */
    private function confirmAgain(Visit $sent, User $author, User $responsible, VisitData $data): Visit
    {
        $isVisible = Visit::query()->visibleTo($author)->whereKey($sent->id)->exists();

        if ($isVisible && $sent->isIdenticalTo($data, $responsible)) {
            return $sent;
        }

        throw new PossibleRepeat([$sent->id], formWasUsed: true);
    }

    /**
     * @param  list<int>  $knownVisits
     */
    private function ensureItIsNotRepeated(User $author, User $responsible, VisitData $data, array $knownVisits): void
    {
        $similar = Visit::query()->visibleTo($author)->similarTo($data)->with('types')->get();

        if ($identical = $similar->first(fn (Visit $visit) => $visit->isIdenticalTo($data, $responsible))) {
            throw new VisitAlreadyRegistered($identical->id);
        }

        if ($similar->except($knownVisits)->isNotEmpty()) {
            throw new PossibleRepeat($similar->modelKeys());
        }
    }
}
