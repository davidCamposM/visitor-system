<?php

namespace Tests\Feature;

use App\Models\Visit;
use App\Providers\PerformanceServiceProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * RNF-05: protecciones de rendimiento de todo el sistema, más allá de los listados.
 *
 * - Cargar una relación registro por registro (consultas "N+1", el error de rendimiento más
 *   común) falla en el acto fuera de producción, así ninguna prueba lo deja pasar. En producción
 *   no interrumpe a nadie: queda anotado en el registro.
 * - Una página que tarda más de 2 segundos queda anotada en el registro, con la dirección y el
 *   tiempo, aunque nadie lo reporte: el servidor no tiene otro monitoreo.
 */
class PerformanceSafeguardsTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Model::handleLazyLoadingViolationUsing(null);

        parent::tearDown();
    }

    public function test_rnf05_loading_a_relation_row_by_row_fails_outside_production(): void
    {
        Visit::factory()->count(2)->create();

        $this->expectException(LazyLoadingViolationException::class);

        Visit::all()->each(fn (Visit $visit) => $visit->responsible);
    }

    public function test_rnf05_loading_the_relation_with_the_rows_is_allowed(): void
    {
        Visit::factory()->count(2)->create();

        $names = Visit::with('responsible')->get()->map(fn (Visit $visit) => $visit->responsible->name);

        $this->assertCount(2, $names);
    }

    public function test_rnf05_in_production_a_row_by_row_relation_is_logged_and_the_page_still_works(): void
    {
        Visit::factory()->count(2)->create();
        $this->app['env'] = 'production';
        (new PerformanceServiceProvider($this->app))->boot();
        Log::spy();

        $names = Visit::all()->map(fn (Visit $visit) => $visit->responsible->name);

        $this->assertCount(2, $names->filter());
        Log::shouldHaveReceived('warning')
            ->withArgs(fn (string $message, array $context) => str_contains($message, 'N+1')
                && $context === ['model' => Visit::class, 'relation' => 'responsible'])
            ->twice();
    }

    public function test_rnf05_a_page_that_takes_more_than_two_seconds_is_logged(): void
    {
        Log::spy();
        Route::get('/prueba-lenta', function () {
            $this->travel(2500)->milliseconds();

            return 'lista';
        });

        $this->get('/prueba-lenta?desde=2026-12-01')->assertOk();

        Log::shouldHaveReceived('warning')
            ->withArgs(fn (string $message, array $context) => str_contains($message, 'más de 2 segundos')
                && $context['method'] === 'GET'
                && $context['url'] === url('/prueba-lenta?desde=2026-12-01')
                && $context['ms'] >= 2500
                && $context['status'] === 200)
            ->once();
    }

    public function test_rnf05_a_page_within_two_seconds_is_not_logged(): void
    {
        Log::spy();
        Route::get('/prueba-rapida', function () {
            $this->travel(1900)->milliseconds();

            return 'lista';
        });

        $this->get('/prueba-rapida')->assertOk();

        Log::shouldNotHaveReceived('warning');
    }
}
