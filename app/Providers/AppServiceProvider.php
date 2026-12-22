<?php

namespace App\Providers;

use App\Adapters\OpenSpoutWriter;
use App\Contracts\SpreadsheetWriter;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Number;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Quién cumple cada contrato.
     */
    public function register(): void
    {
        $this->app->bind(SpreadsheetWriter::class, fn () => new OpenSpoutWriter(sys_get_temp_dir()));
    }

    public function boot(): void
    {
        // Política de contraseñas de todo el sistema: se usa con Password::defaults().
        // Si cambia, actualiza también el texto de ayuda del comando users:create-admin.
        Password::defaults(fn () => Password::min(10)->letters()->numbers());

        // Paginación propia de los listados, en español y con los colores del sistema. La de
        // Laravel trae textos en inglés y estilos de modo oscuro que el sistema no usa.
        Paginator::defaultView('partials.pagination');

        // Números en el formato del idioma del sistema: "19.619 visitas", no "19619 visitas".
        Number::useLocale($this->app->getLocale());
    }
}
