<?php

namespace App\Http\Requests;

/**
 * Datos de "Editar visita" (RF-05, RF-06, RF-08): los mismos que al registrarla y la versión con que se abrió
 * el formulario. El responsable no cambia al editar: si llega uno, queda fuera de los datos validados y no se
 * guarda.
 *
 * El permiso para editar ya lo revisó la ruta (VisitPolicy@update).
 */
class UpdateVisitRequest extends VisitRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer'],
            ...parent::rules(),
        ];
    }

    public function version(): int
    {
        return (int) $this->validated('version');
    }
}
