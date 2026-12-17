<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesResponsible;
use App\Models\User;
use App\Models\Visit;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Datos de "Reasignar responsable" (Fase 2, Administración): la nueva persona responsable. Debe
 * ser una cuenta que el administrador puede asignar (VisitPolicy@assign, como al registrar) y
 * distinta de la responsable actual.
 *
 * El permiso para reasignar ya lo revisó la ruta (VisitPolicy@reassign).
 */
class ReassignVisitRequest extends FormRequest
{
    use ValidatesResponsible;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'responsible_id' => ['required', $this->assignableResponsible(...), $this->differentResponsible(...)],
        ];
    }

    /**
     * La nueva persona responsable, ya validada.
     */
    public function responsible(): User
    {
        return User::findOrFail($this->validated('responsible_id'));
    }

    /**
     * Elegir a la responsable actual no cambiaría nada: se pide elegir a otra persona. Una cuenta
     * que no se puede asignar no llega aquí como elegida (chosenResponsible da null), así que
     * nunca tiene los dos errores.
     */
    private function differentResponsible(string $attribute, mixed $value, Closure $fail): void
    {
        /** @var Visit $visit */
        $visit = $this->route('visit');

        if ($this->chosenResponsible($value)?->is($visit->responsible)) {
            $fail('validation.custom.responsible_id.different')->translate(['name' => $visit->responsible->name]);
        }
    }
}
