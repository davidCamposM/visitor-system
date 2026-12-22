<?php

namespace App\Providers;

use App\Adapters\OpenSpoutWriter;
use App\Contracts\SpreadsheetWriter;
use Carbon\CarbonInterface;
use Carbon\CarbonInterval;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Number;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpFoundation\Response;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Tiempo máximo de respuesta de una página (RNF-05), en segundos.
     */
    private const SLOW_PAGE_SECONDS = 2;

    /**
     * Quién cumple cada contrato.
     */
    public function register(): void
    {
        $this->app->bind(SpreadsheetWriter::class, fn () => new OpenSpoutWriter(sys_get_temp_dir()));
    }

    /**
     * Bootstrap any application services.
     */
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

        $this->guardPerformance();
    }

    /**
     * Protecciones de rendimiento (RNF-05, paso 5.3).
     */
    private function guardPerformance(): void
    {
        // Cargar una relación registro por registro (por ejemplo, el responsable de cada visita
        // de un listado) hace una consulta por fila: es el error de rendimiento más común. Fuera
        // de producción falla en el acto, así ninguna prueba lo deja pasar; en producción la
        // página sigue funcionando y queda anotado en el registro.
        Model::preventLazyLoading();

        if ($this->app->isProduction()) {
            Model::handleLazyLoadingViolationUsing(fn (Model $model, string $relation) => Log::warning(
                'Relación cargada registro por registro (consultas N+1, RNF-05).',
                ['model' => $model::class, 'relation' => $relation],
            ));
        }

        // Una página que tarda más de lo que pide RNF-05 queda anotada en el registro
        // (storage/logs), aunque nadie lo reporte: el servidor no tiene otro monitoreo.
        $this->app->make(HttpKernel::class)->whenRequestLifecycleIsLongerThan(
            CarbonInterval::seconds(self::SLOW_PAGE_SECONDS),
            fn (CarbonInterface $startedAt, Request $request, Response $response) => Log::warning(
                'Página lenta: tardó más de '.self::SLOW_PAGE_SECONDS.' segundos (RNF-05).',
                [
                    'method' => $request->method(),
                    'url' => $request->fullUrl(),
                    'ms' => (int) $startedAt->diffInMilliseconds(now()),
                    'status' => $response->getStatusCode(),
                    'user_id' => $request->user()?->getAuthIdentifier(),
                ],
            ),
        );
    }
}
