<?php

namespace App\Http\Controllers;

use App\Models\Visit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Dirección principal (/): lleva a cada persona a su pantalla principal (RF-04). Cada pantalla
 * tiene su propia dirección y su propio permiso; esta solo decide adónde ir.
 */
class HomeController extends Controller
{
    public function __invoke(Request $request): RedirectResponse|View
    {
        if ($request->user()->can('viewOwn', Visit::class)) {
            // El aviso pendiente (por ejemplo, "Visita registrada…") se conserva un paso más,
            // para que lo muestre la pantalla de destino y no se pierda en esta redirección.
            $request->session()->reflash();

            return redirect()->route('visits.mine');
        }

        // El administrador nunca es responsable de una visita, así que no tiene "Mis visitas".
        // Provisional: verá la bienvenida hasta que exista la vista "Todas las visitas".
        return view('home');
    }
}
