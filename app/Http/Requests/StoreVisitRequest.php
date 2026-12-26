<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesResponsible;

/**
 * Datos de "Registrar visita" (RF-03, RF-05, RF-08): los de toda visita (VisitRequest), el responsable y la
 * clave del formulario, que evita registrarla dos veces (CreateVisit).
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
            'form_key' => ['required', 'uuid'],
            ...parent::rules(),
            'responsible_id' => ['required', $this->assignableResponsible(...)],
        ];
    }

    public function formKey(): string
    {
        return $this->validated('form_key');
    }

    /**
     * Las visitas parecidas que mostró el aviso, si se eligió "Registrar de todas formas": sus números, separados
     * por comas. Si llega otra cosa, no hay ninguna, y se pregunta de nuevo.
     *
     * @return list<int>
     */
    public function knownVisits(): array
    {
        $sent = $this->input('known_visits');

        return is_string($sent) ? array_map(intval(...), explode(',', $sent)) : [];
    }
}
