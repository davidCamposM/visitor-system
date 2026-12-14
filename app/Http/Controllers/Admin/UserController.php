<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\View\View;

/**
 * Administración de cuentas (RF-02).
 *
 * El permiso no se revisa aquí: la ruta ya exige pasar por UserPolicy antes de llegar.
 */
class UserController extends Controller
{
    /**
     * Listado de todas las cuentas, por nombre.
     *
     * Sin paginación: la Facultad tiene decenas de cuentas, no miles, y verlas todas
     * juntas es más cómodo para revisarlas.
     */
    public function index(): View
    {
        $users = User::query()
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role', 'is_active']);

        return view('admin.users.index', ['users' => $users]);
    }
}
