<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Lo que envía el formulario de edición mientras se escribe (resources/js/edit-turn.js): cuál es y con qué
 * versión de la visita se abrió. El permiso ya lo revisó la ruta (VisitPolicy@update).
 */
class EditTurnRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'version' => ['required', 'integer'],
        ];
    }

    public function formKey(): string
    {
        return $this->validated('form_key');
    }

    public function version(): int
    {
        return (int) $this->validated('version');
    }
}
