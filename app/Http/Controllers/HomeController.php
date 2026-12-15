<?php

namespace App\Http\Controllers;

use App\Models\Visit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Dirección principal (/): lleva a cada persona a su pantalla principal (RF-04). Cada pantalla
 * tiene su propia dirección y su propio permiso; esta solo decide adónde ir.
 */
class HomeController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        // El administrador nunca es responsable de una visita: no tiene "Mis visitas" y gestiona
        // todas las visitas. Docentes y autoridades parten por las suyas.
        if ($request->user()->can('viewAll', Visit::class)) {
            return redirect()->route('admin.visits.index');
        }

        return redirect()->route('visits.mine');
    }
}
