<?php

namespace App\Providers;

use Carbon\CarbonInterface;
use Carbon\CarbonInterval;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protecciones de rendimiento de todo el sistema (RNF-05, paso 5.3).
 */
class PerformanceServiceProvider extends ServiceProvider
{
    /**
     * Tiempo máximo de respuesta de una página, en segundos.
     */
    private const SLOW_PAGE_SECONDS = 2;

    public function boot(): void
    {
        $this->rejectRelationsLoadedRowByRow();
        $this->logSlowPages();
    }

    /**
     * Cargar una relación registro por registro (por ejemplo, el responsable de cada visita de un
     * listado) hace una consulta por fila: es el error de rendimiento más común. Fuera de producción
     * falla en el acto, así ninguna prueba lo deja pasar; en producción la página sigue funcionando y
     * queda anotado en el registro.
     */
    private function rejectRelationsLoadedRowByRow(): void
    {
        Model::preventLazyLoading();

        if ($this->app->isProduction()) {
            Model::handleLazyLoadingViolationUsing(fn (Model $model, string $relation) => Log::warning(
                'Relación cargada registro por registro (consultas N+1, RNF-05).',
                ['model' => $model::class, 'relation' => $relation],
            ));
        }
    }

    /**
     * Una página más lenta que lo que pide RNF-05 queda anotada en el registro (storage/logs), aunque
     * nadie lo reporte: el servidor no tiene otro monitoreo.
     */
    private function logSlowPages(): void
    {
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
