<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesResponsible;

/**
 * Datos de "Registrar visita" (RF-03, RF-05, RF-08): los de toda visita (VisitRequest) y el
 * responsable.
 *
 * El permiso para registrar ya lo revisó la ruta (VisitPolicy@create). A quién se puede asignar
 * la visita lo decide VisitPolicy@assign: aquí solo se le pregunta (ValidatesResponsible).
 */
class StoreVisitRequest extends VisitRequest
{
    use ValidatesResponsible;

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        // Sin nada que elegir (el docente, o una autoridad sin docentes), la visita queda a
        // nombre de quien la registra. Si alguien elige, se valida lo que eligió.
        $this->mergeIfMissing(['responsible_id' => $this->user()->id]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            // El último campo del formulario.
            'responsible_id' => ['required', $this->assignableResponsible(...)],
        ];
    }
}
