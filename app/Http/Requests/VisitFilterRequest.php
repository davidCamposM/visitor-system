<?php

namespace App\Http\Requests;

use App\Models\Visit;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\Rule;

/**
 * Filtros Desde y Hasta de los listados de visitas (RF-09), que llegan en la dirección
 * (?desde=2026-12-01&hasta=2026-12-31): así se conservan al paginar y se pueden guardar.
 *
 * A diferencia de un formulario que guarda datos, unas fechas que no sirven no llevan a otra
 * página: el listado se muestra igual, sin filtrar, con el error junto al campo. Los permisos
 * ya los revisó la ruta (VisitPolicy).
 */
class VisitFilterRequest extends FormRequest
{
    /**
     * Las fechas llegan del calendario del navegador con este formato.
     */
    private const DATE_FORMAT = 'Y-m-d';

    private bool $valid = true;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'desde' => ['nullable', 'date_format:'.self::DATE_FORMAT],
            'hasta' => [
                'nullable',
                'date_format:'.self::DATE_FORMAT,
                // Si Desde falta o no es válida, no se acusa a Hasta.
                Rule::when($this->isDate('desde'), 'after_or_equal:desde'),
            ],
        ];
    }

    /**
     * No lanza el error (que volvería a la página anterior): lo deja a la vista, que lo muestra
     * junto al campo, y el listado no se filtra.
     */
    protected function failedValidation(Validator $validator): void
    {
        $this->valid = false;

        view()->share('errors', (new ViewErrorBag)->put('default', $validator->errors()));
    }

    /**
     * Desde, si es válida.
     */
    public function from(): ?CarbonImmutable
    {
        return $this->validDate('desde');
    }

    /**
     * Hasta, si es válida.
     */
    public function to(): ?CarbonImmutable
    {
        return $this->validDate('hasta');
    }

    /**
     * Lo escrito en un campo, para volver a mostrarlo en el formulario; si no es texto (solo
     * posible escribiendo la dirección a mano), nada.
     */
    public function typed(string $field): ?string
    {
        $value = $this->input($field);

        return is_string($value) ? $value : null;
    }

    /**
     * Si se escribió alguna fecha, válida o no: entonces se ofrece "Limpiar filtros".
     */
    public function isUsed(): bool
    {
        return $this->filled('desde') || $this->filled('hasta');
    }

    /**
     * Si el listado se está filtrando: hay alguna fecha y ambas son válidas.
     */
    public function isActive(): bool
    {
        return $this->valid && $this->isUsed();
    }

    /**
     * Las fechas del filtro activo, para llevarlo a otra dirección (la descarga en Excel):
     * ['desde' => '2026-12-01', 'hasta' => '2026-12-31']. La que falte, o ambas sin filtro, es
     * null, y la dirección no la lleva.
     *
     * @return array{desde: ?string, hasta: ?string}
     */
    public function activeDates(): array
    {
        return [
            'desde' => $this->from()?->format(self::DATE_FORMAT),
            'hasta' => $this->to()?->format(self::DATE_FORMAT),
        ];
    }

    /**
     * Aplica el filtro a la consulta del listado; con fechas que no sirven, no filtra.
     *
     * @param  Builder<Visit>  $query
     * @return Builder<Visit>
     */
    public function apply(Builder $query): Builder
    {
        return $this->isActive() ? $query->overlapping($this->from(), $this->to()) : $query;
    }

    /**
     * El período para el resumen del listado: "entre el 1 dic. 2026 y el 31 dic. 2026",
     * "el 3 dic. 2026", "desde el 1 dic. 2026" o "hasta el 30 nov. 2026". Sin filtro, null.
     */
    public function period(): ?string
    {
        if (! $this->isActive()) {
            return null;
        }

        [$from, $to] = [$this->from()?->translatedFormat('j M Y'), $this->to()?->translatedFormat('j M Y')];

        return match (true) {
            $from !== null && $from === $to => "el {$from}",
            $from !== null && $to !== null => "entre el {$from} y el {$to}",
            $from !== null => "desde el {$from}",
            default => "hasta el {$to}",
        };
    }

    private function validDate(string $field): ?CarbonImmutable
    {
        return $this->valid && $this->isDate($field)
            ? CarbonImmutable::createFromFormat('!'.self::DATE_FORMAT, $this->input($field))
            : null;
    }

    private function isDate(string $field): bool
    {
        $value = $this->input($field);
        $date = is_string($value) ? DateTimeImmutable::createFromFormat('!'.self::DATE_FORMAT, $value) : false;

        return $date !== false && $date->format(self::DATE_FORMAT) === $value;
    }
}
