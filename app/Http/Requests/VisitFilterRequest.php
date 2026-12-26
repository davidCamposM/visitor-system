<?php

namespace App\Http\Requests;

use App\Domain\DateRange;
use App\Http\Requests\Concerns\ValidatesPeriod;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\MessageBag;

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
    use ValidatesPeriod;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return $this->periodRules('desde', 'hasta', 'nullable');
    }

    /**
     * No hace nada, a propósito: Laravel volvería a la página anterior. Los errores quedan en errors().
     */
    protected function failedValidation(Validator $validator): void {}

    /**
     * El período pedido. Sin fechas, o si alguna no sirve, está vacío.
     */
    public function range(): DateRange
    {
        return $this->isWrong() ? new DateRange : new DateRange($this->dateIn('desde'), $this->dateIn('hasta'));
    }

    /**
     * Si alguna fecha no sirve, o Hasta es anterior a Desde.
     */
    public function isWrong(): bool
    {
        return $this->errors()->isNotEmpty();
    }

    /**
     * Los errores de cada campo, que muestra el formulario de los filtros.
     */
    public function errors(): MessageBag
    {
        return $this->getValidatorInstance()->errors();
    }

    /**
     * Si se escribió alguna fecha, válida o no: entonces se ofrece "Limpiar filtros".
     */
    public function isUsed(): bool
    {
        return $this->filled('desde') || $this->filled('hasta');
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
     * Las fechas tal como llegaron, para llevarlas a otra dirección: la descarga o el listado.
     *
     * @return array<string, mixed>
     */
    public function dates(): array
    {
        return $this->only(['desde', 'hasta']);
    }
}
