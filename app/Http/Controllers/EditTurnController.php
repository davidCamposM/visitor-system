<?php

namespace App\Http\Controllers;

use App\Actions\ReleaseEditTurn;
use App\Actions\TakeEditTurn;
use App\Domain\VisitBeingEdited;
use App\Http\EditConflict;
use App\Http\Requests\EditTurnRequest;
use App\Models\Visit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * El turno para editar una visita (RF-06), desde el formulario ya abierto (resources/js/edit-turn.js). Lo toma
 * VisitController@edit al abrirlo; los permisos se declaran en las rutas (VisitPolicy@update).
 */
class EditTurnController extends Controller
{
    /**
     * Mientras se escribe: renueva el turno y dice si se podrá guardar. Como toda petición, renueva también
     * la sesión; por eso el navegador llama solo si la persona está escribiendo.
     */
    public function update(EditTurnRequest $request, Visit $visit, TakeEditTurn $takeEditTurn): JsonResponse
    {
        try {
            $takeEditTurn->handle($request->user(), $visit, $request->formKey());
        } catch (VisitBeingEdited $busy) {
            return $this->state('taken', $busy->getMessage());
        }

        return $visit->version === $request->version()
            ? $this->state('yours')
            : $this->state('changed', EditConflict::headline($visit, $request->user()).'.');
    }

    /**
     * Al salir de la página sin guardar. Si el turno ya no es de este formulario, no hay nada que soltar.
     */
    public function destroy(Request $request, Visit $visit, ReleaseEditTurn $releaseEditTurn): Response
    {
        ['form_key' => $formKey] = $request->validate(['form_key' => ['required', 'uuid']]);

        $releaseEditTurn->handle($request->user(), $visit, $formKey);

        return response()->noContent();
    }

    private function state(string $state, ?string $message = null): JsonResponse
    {
        return response()->json(['state' => $state, 'message' => $message]);
    }
}
