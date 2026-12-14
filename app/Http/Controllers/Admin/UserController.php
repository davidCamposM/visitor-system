<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Administración de cuentas (RF-02).
 *
 * Los permisos no se revisan aquí: cada ruta ya exige pasar por UserPolicy antes de llegar.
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

    public function create(): View
    {
        return view('admin.users.create');
    }

    /**
     * Crea la cuenta activa. La contraseña se guarda cifrada: el modelo User la pasa
     * por hash automáticamente (cast "hashed").
     */
    public function store(StoreUserRequest $request): RedirectResponse
    {
        $user = User::create($request->validated());

        return redirect()
            ->route('admin.users.index')
            ->with('status', "Cuenta creada: {$user->name}.");
    }

    public function edit(User $user): View
    {
        return view('admin.users.edit', ['account' => $user]);
    }

    /**
     * Guarda nombre, correo y rol. Si es la propia cuenta, el rol no viene en los
     * datos validados y no cambia.
     */
    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $user->update($request->validated());

        return redirect()
            ->route('admin.users.index')
            ->with('status', "Cuenta actualizada: {$user->name}.");
    }

    /**
     * Desactiva la cuenta: no podrá iniciar sesión y, si tiene una sesión abierta, se
     * cierra en su siguiente visita (middleware EnsureUserIsActive). No se borra nada.
     */
    public function deactivate(User $user): RedirectResponse
    {
        $user->update(['is_active' => false]);

        return redirect()
            ->route('admin.users.index')
            ->with('status', "Cuenta desactivada: {$user->name}. Ya no puede iniciar sesión.");
    }

    public function activate(User $user): RedirectResponse
    {
        $user->update(['is_active' => true]);

        return redirect()
            ->route('admin.users.index')
            ->with('status', "Cuenta activada: {$user->name}. Ya puede iniciar sesión.");
    }
}
