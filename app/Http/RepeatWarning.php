<?php

namespace App\Http;

use App\Domain\PossibleRepeat;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Collection;

/**
 * El aviso de que la visita puede estar repetida (RF-04): las que ya están y se parecen, y qué se puede
 * hacer. Va de un envío a la página siguiente en la sesión, así que ahí solo guarda números.
 */
final readonly class RepeatWarning
{
    /** Las que se muestran; de las demás se dice cuántas son. */
    private const SHOWN = 5;

    /**
     * @param  Collection<int, Visit>  $visits
     * @param  string  $knownVisits  lo que envía "Registrar de todas formas": vale para estas visitas y no para otras
     */
    private function __construct(
        public string $title,
        public Collection $visits,
        public int $more,
        public bool $formWasUsed,
        public string $knownVisits,
    ) {}

    /**
     * @return array{visits: list<int>, formWasUsed: bool}
     */
    public static function toSession(PossibleRepeat $repeat): array
    {
        return ['visits' => $repeat->visitIds, 'formWasUsed' => $repeat->formWasUsed];
    }

    /**
     * Solo muestra las que $reader puede ver en este momento.
     *
     * @param  array{visits: list<int>, formWasUsed: bool}  $saved
     */
    public static function fromSession(array $saved, User $reader): self
    {
        $visits = Visit::query()->visibleTo($reader)->with(['types', 'responsible'])->whereKey($saved['visits'])->listOrder()->get();
        $count = $visits->count();

        return new self(
            title: match (true) {
                $saved['formWasUsed'] => 'Con este formulario ya registraste una visita',
                $count > 1 => "Ya existen {$count} visitas de esta persona en esas fechas",
                default => 'Ya existe una visita de esta persona en esas fechas',
            },
            visits: $visits->take(self::SHOWN),
            more: max(0, $count - self::SHOWN),
            formWasUsed: $saved['formWasUsed'],
            knownVisits: implode(',', $saved['visits']),
        );
    }
}
