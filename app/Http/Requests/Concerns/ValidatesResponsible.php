<?php

namespace App\Http\Requests\Concerns;

use App\Models\User;
use App\Models\Visit;
use Closure;
use LogicException;

/**
 * Valida el responsable elegido en un formulario (RF-03): debe ser una cuenta que quien envía
 * puede asignar. La regla no se repite aquí: se le pregunta a VisitPolicy@assign, su única
 * definición. La usan "Registrar visita" y "Reasignar responsable".
 */
trait ValidatesResponsible
{
    private ?User $responsible = null;

    /**
     * La persona responsable elegida: la misma cuenta que se validó, sin volver a leerla.
     */
    public function responsible(): User
    {
        return $this->responsible ?? throw new LogicException('El responsable se pide después de validar.');
    }

    private function assignableResponsible(string $attribute, mixed $value, Closure $fail): void
    {
        $this->responsible = $this->chosenResponsible($value);

        if ($this->responsible === null) {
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
