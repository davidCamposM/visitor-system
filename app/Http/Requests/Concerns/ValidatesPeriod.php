<?php

namespace App\Http\Requests\Concerns;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Validation\Rule;

/**
 * Valida un período escrito en dos campos, Desde y Hasta: el de una visita (RF-05) y el de los filtros
 * (RF-09). Una fecha es válida si ese día existe y llega como la envía el calendario del navegador.
 */
trait ValidatesPeriod
{
    private const DATE_FORMAT = 'Y-m-d';

    /**
     * Las reglas de los campos $from (Desde) y $to (Hasta).
     *
     * @param  'required'|'nullable'  $presence  si las fechas son obligatorias
     * @return array<string, list<mixed>>
     */
    private function periodRules(string $from, string $to, string $presence): array
    {
        $date = [$presence, 'date_format:'.self::DATE_FORMAT];

        return [
            $from => $date,
            // Si Desde falta o no es válida, ese es el error: no se acusa a Hasta.
            $to => [...$date, Rule::when($this->dateIn($from) !== null, "after_or_equal:{$from}")],
        ];
    }

    /**
     * La fecha escrita en un campo, o null si no hay una fecha válida.
     */
    private function dateIn(string $field): ?CarbonImmutable
    {
        $value = $this->input($field);
        $date = is_string($value) ? DateTimeImmutable::createFromFormat('!'.self::DATE_FORMAT, $value) : false;

        return $date !== false && $date->format(self::DATE_FORMAT) === $value ? CarbonImmutable::instance($date) : null;
    }
}
