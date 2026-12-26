<?php

namespace App\Domain;

use Carbon\CarbonImmutable;

/**
 * El período de los filtros Desde y Hasta (RF-09), días límite incluidos. Sin una de las fechas queda
 * abierto por ese lado; sin ninguna está vacío y no filtra.
 */
final readonly class DateRange
{
    public function __construct(public ?CarbonImmutable $from = null, public ?CarbonImmutable $to = null)
    {
        BrokenRule::check([
            'Hasta es igual o posterior a Desde.' => $from === null || $to === null || $to->toDateString() >= $from->toDateString(),
        ]);
    }

    public function isEmpty(): bool
    {
        return $this->from === null && $this->to === null;
    }

    /**
     * Para leer: "entre el 1 dic. 2026 y el 31 dic. 2026", "el 3 dic. 2026", "desde el 1 dic. 2026" o
     * "hasta el 30 nov. 2026". Vacío, null.
     */
    public function label(): ?string
    {
        [$from, $to] = [$this->from?->translatedFormat('j M Y'), $this->to?->translatedFormat('j M Y')];

        return match (true) {
            $this->isEmpty() => null,
            $from === $to => "el {$from}",
            $to === null => "desde el {$from}",
            $from === null => "hasta el {$to}",
            default => "entre el {$from} y el {$to}",
        };
    }

    /**
     * Para el nombre de un archivo: "2026-12-01-al-2026-12-31", "desde-2026-12-01" o
     * "hasta-2026-12-31". Vacío, null.
     */
    public function fileLabel(): ?string
    {
        [$from, $to] = [$this->from?->toDateString(), $this->to?->toDateString()];

        return match (true) {
            $this->isEmpty() => null,
            $to === null => "desde-{$from}",
            $from === null => "hasta-{$to}",
            default => "{$from}-al-{$to}",
        };
    }
}
