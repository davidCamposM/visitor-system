<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Política de contraseñas de todo el sistema: se usa con Password::defaults().
        // Si cambia, actualiza también el texto de ayuda del comando users:create-admin.
        Password::defaults(fn () => Password::min(10)->letters()->numbers());
    }
}
