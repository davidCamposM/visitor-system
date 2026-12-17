<?php

namespace App\Http\Requests\Concerns;

use App\Models\User;
use App\Models\Visit;
use Closure;

/**
 * Valida el responsable elegido en un formulario (RF-03): debe ser una cuenta que quien envía
 * puede asignar. La regla no se repite aquí: se le pregunta a VisitPolicy@assign, su única
 * definición. La usan "Registrar visita" y "Reasignar responsable".
 */
trait ValidatesResponsible
{
    private function assignableResponsible(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->chosenResponsible($value) === null) {
            $fail('validation.custom.responsible_id.assignable')->translate();
        }
    }

    /**
     * La cuenta elegida, si existe y quien envía puede asignarla; si no, null.
     */
    private function chosenResponsible(mixed $value): ?User
    {
        $responsible = filter_var($value, FILTER_VALIDATE_INT) === false ? null : User::find($value);

        return $responsible !== null && $this->user()->can('assign', [Visit::class, $responsible]) ? $responsible : null;
    }
}
