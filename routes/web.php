<?php

use App\Http\Controllers\Auth\LoginController;
use Illuminate\Support\Facades\Route;

// Solo para quienes aún no iniciaron sesión.
Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store']);
});

// Todo lo demás exige haber iniciado sesión: un invitado es enviado al login.
Route::middleware('auth')->group(function () {
    // Página de inicio provisional: cambiará cuando exista el listado de visitas.
    Route::view('/', 'home')->name('home');

    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');
});
