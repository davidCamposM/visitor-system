<?php

namespace App\Http\Controllers\Admin;

use App\Actions\ActivateAccount;
use App\Actions\CreateAccount;
use App\Actions\DeactivateAccount;
use App\Actions\UpdateAccount;
use App\Domain\BrokenRule;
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

    public function store(StoreUserRequest $request, CreateAccount $createAccount): RedirectResponse
    {
        $user = $createAccount->handle($request->accountData(), $request->validated('password'));

        return redirect()
            ->route('admin.users.index')
            ->with('status', "Cuenta creada: {$user->name}.");
    }

    public function edit(User $user): View
    {
        return view('admin.users.edit', ['account' => $user]);
    }

    public function update(UpdateUserRequest $request, User $user, UpdateAccount $updateAccount): RedirectResponse
    {
        $updateAccount->handle($user, $request->accountData());

        return redirect()
            ->route('admin.users.index')
            ->with('status', "Cuenta actualizada: {$user->name}.");
    }

    /**
     * Nadie desactiva su propia cuenta (UserPolicy), así que la regla del último administrador solo se
     * rompe si otro desactivó en ese mismo instante la de quien lo pide. Queda en el registro y, al
     * volver al listado, se cierra su sesión y se le dice por qué (EnsureUserIsActive).
     */
    public function deactivate(User $user, DeactivateAccount $deactivateAccount): RedirectResponse
    {
        try {
            $deactivateAccount->handle($user);
        } catch (BrokenRule $error) {
            report($error);

            return redirect()->route('admin.users.index');
        }

        return redirect()
            ->route('admin.users.index')
            ->with('status', "Cuenta desactivada: {$user->name}. Ya no puede iniciar sesión.");
    }

    public function activate(User $user, ActivateAccount $activateAccount): RedirectResponse
    {
        $activateAccount->handle($user);

        return redirect()
            ->route('admin.users.index')
            ->with('status', "Cuenta activada: {$user->name}. Ya puede iniciar sesión.");
    }
}
