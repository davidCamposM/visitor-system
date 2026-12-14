<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

/**
 * Administración de cuentas (RF-02).
 *
 * El permiso no se revisa aquí: la ruta ya exige pasar por UserPolicy antes de llegar.
 */
class UserController extends Controller
{
    public function index(): View
    {
        return view('admin.users.index');
    }
}
