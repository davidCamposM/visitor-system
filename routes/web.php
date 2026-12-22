<?php

use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\UserPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\DeletedVisitController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\VisitController;
use App\Http\Controllers\VisitExportController;
use App\Http\Controllers\VisitListController;
use App\Http\Controllers\VisitResponsibleController;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\Route;

// Solo para quienes aún no iniciaron sesión.
Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store']);
});

// Todo lo demás exige haber iniciado sesión: un invitado es enviado al login.
Route::middleware('auth')->group(function () {
    // Lleva a cada persona a su pantalla principal; cada pantalla declara su propio permiso.
    Route::get('/', HomeController::class)->name('home');

    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

    // "Seguir conectado": el aviso de sesión por vencer la renueva sin salir de la página (paso 8.5).
    // Renueva la propia sesión, así que vale para cualquier cuenta.
    Route::post('sesion/extender', [SessionController::class, 'extend'])->name('session.extend');

    // "Mi contraseña", para cualquier rol. Máximo 6 intentos por minuto, para que nadie
    // adivine la contraseña actual desde una sesión ajena.
    Route::get('mi-contrasena', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('mi-contrasena', [PasswordController::class, 'update'])
        ->name('password.update')
        ->middleware('throttle:6,1');

    // Visitas (RF-03 a RF-08). Como en la administración, cada ruta declara su permiso
    // (VisitPolicy) con ->can().
    Route::get('mis-visitas', [VisitListController::class, 'mine'])
        ->name('visits.mine')
        ->can('viewOwn', Visit::class);

    // "Mis visitas" en Excel (RF-10), con los filtros de fechas de la dirección o sin ellos.
    // Docentes y autoridades; el administrador no, en la versión 1 (VisitPolicy@export).
    Route::get('mis-visitas/excel', [VisitExportController::class, 'mine'])
        ->name('visits.export')
        ->can('export', Visit::class);

    Route::get('visitas-de-docentes', [VisitListController::class, 'teachers'])
        ->name('visits.teachers')
        ->can('viewTeachers', Visit::class);

    // "Visitas de docentes" en Excel (RF-10, cambio pedido el 19-12-2026): solo las autoridades
    // (VisitPolicy@exportTeachers).
    Route::get('visitas-de-docentes/excel', [VisitExportController::class, 'teachers'])
        ->name('visits.teachers.export')
        ->can('exportTeachers', Visit::class);

    Route::get('visitas/registrar', [VisitController::class, 'create'])
        ->name('visits.create')
        ->can('create', Visit::class);

    Route::post('visitas', [VisitController::class, 'store'])
        ->name('visits.store')
        ->can('create', Visit::class);

    // {visit} se convierte en la visita antes de revisar el permiso: 404 si no existe o está
    // eliminada, 403 si está fuera del entorno de la cuenta. Solo números, para que
    // "visitas/registrar" nunca se confunda con una visita.
    Route::get('visitas/{visit}', [VisitController::class, 'show'])
        ->name('visits.show')
        ->can('view', 'visit')
        ->whereNumber('visit');

    Route::get('visitas/{visit}/editar', [VisitController::class, 'edit'])
        ->name('visits.edit')
        ->can('update', 'visit')
        ->whereNumber('visit');

    Route::put('visitas/{visit}', [VisitController::class, 'update'])
        ->name('visits.update')
        ->can('update', 'visit')
        ->whereNumber('visit');

    // Eliminar: primero una página que pide confirmarlo; su formulario envía el DELETE.
    Route::get('visitas/{visit}/eliminar', [VisitController::class, 'delete'])
        ->name('visits.delete')
        ->can('delete', 'visit')
        ->whereNumber('visit');

    Route::delete('visitas/{visit}', [VisitController::class, 'destroy'])
        ->name('visits.destroy')
        ->can('delete', 'visit')
        ->whereNumber('visit');

    // Reasignar el responsable: solo el administrador (paso 6.2).
    Route::get('visitas/{visit}/reasignar', [VisitResponsibleController::class, 'edit'])
        ->name('visits.reassign')
        ->can('reassign', 'visit')
        ->whereNumber('visit');

    Route::put('visitas/{visit}/reasignar', [VisitResponsibleController::class, 'update'])
        ->name('visits.reassign.update')
        ->can('reassign', 'visit')
        ->whereNumber('visit');

    // Restaurar una visita eliminada: solo el administrador (paso 6.3). withTrashed: aquí sí se
    // busca entre las eliminadas; la Policy responde 404 si la visita no está eliminada.
    Route::patch('visitas/{visit}/restaurar', [DeletedVisitController::class, 'restore'])
        ->name('visits.restore')
        ->can('restore', 'visit')
        ->whereNumber('visit')
        ->withTrashed();

    // Administración: visitas y cuentas (RF-02, Fase 2). Cada ruta declara su permiso con
    // ->can(): si la Policy lo niega, Laravel responde 403 antes de llegar al controlador.
    Route::prefix('admin')->name('admin.')->group(function () {
        // "Todas las visitas".
        Route::get('visitas', [VisitListController::class, 'all'])
            ->name('visits.index')
            ->can('viewAll', Visit::class);

        // "Visitas eliminadas" (paso 6.3). Su nombre no empieza por "visits.", para que el menú
        // no marque también "Todas las visitas".
        Route::get('visitas-eliminadas', [DeletedVisitController::class, 'index'])
            ->name('deleted-visits.index')
            ->can('viewDeleted', Visit::class);

        Route::get('usuarios', [UserController::class, 'index'])
            ->name('users.index')
            ->can('viewAny', User::class);

        Route::get('usuarios/crear', [UserController::class, 'create'])
            ->name('users.create')
            ->can('create', User::class);

        Route::post('usuarios', [UserController::class, 'store'])
            ->name('users.store')
            ->can('create', User::class);

        // {user} se convierte en la cuenta (404 si no existe) antes de revisar el permiso.
        Route::get('usuarios/{user}/editar', [UserController::class, 'edit'])
            ->name('users.edit')
            ->can('update', 'user');

        Route::put('usuarios/{user}', [UserController::class, 'update'])
            ->name('users.update')
            ->can('update', 'user');

        // Cambian datos, así que solo con PATCH (desde un formulario), nunca con un enlace.
        Route::patch('usuarios/{user}/desactivar', [UserController::class, 'deactivate'])
            ->name('users.deactivate')
            ->can('deactivate', 'user');

        Route::patch('usuarios/{user}/activar', [UserController::class, 'activate'])
            ->name('users.activate')
            ->can('activate', 'user');

        Route::put('usuarios/{user}/contrasena', [UserPasswordController::class, 'update'])
            ->name('users.password.update')
            ->can('resetPassword', 'user');
    });
});
