<?php

namespace Tests\Feature\Export;

use App\Actions\ExportVisits;
use App\Models\User;
use App\Models\Visit;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Export\Concerns\ReadsExcelFiles;
use Tests\Feature\Visits\Concerns\BuildsVisitWorld;
use Tests\Feature\Visits\Concerns\ReadsVisitLists;
use Tests\TestCase;

/**
 * RF-10 (paso 7.5): quién descarga el Excel. Lo decide VisitPolicy@export (Fase 2, "Descargar
 * Excel"): docentes y autoridades, su entorno propio; el administrador no, en la versión 1. Tanto
 * la ruta como el botón le preguntan a ese permiso. Nunca se descargan visitas eliminadas.
 *
 * La regla por rol se prueba en tests/Unit/VisitPolicyTest.php; la matriz completa, en
 * PermissionMatrixTest.
 */
class ExportPermissionTest extends TestCase
{
    use BuildsVisitWorld, ReadsExcelFiles, ReadsVisitLists, RefreshDatabase;

    /**
     * RF-10: el administrador recibe 403 y no se arma ningún archivo. Tampoco se le ofrece la
     * descarga en "Todas las visitas".
     */
    public function test_rf10_the_administrator_cannot_download_in_version_1(): void
    {
        $admin = $this->world()['admin'];
        $this->mock(ExportVisits::class, fn (MockInterface $mock) => $mock->shouldNotReceive('handle'));

        $this->actingAs($admin)->get('/mis-visitas/excel')->assertForbidden();
        $this->actingAs($admin)->get('/mis-visitas/excel?desde=2026-12-01&hasta=2026-12-31')->assertForbidden();

        $this->assertSame([], $this->downloadLinks($this->listPage($admin, '/admin/visitas')));
    }

    /**
     * La ruta y el botón preguntan por el permiso de descargar, no por el de ver "Mis visitas": si
     * se le quita a una cuenta, sigue viendo su listado, sin botón, y la descarga responde 403.
     */
    public function test_the_route_and_the_button_ask_for_the_download_permission(): void
    {
        $ana = $this->world()['ana'];
        Gate::before(fn (User $user, string $ability) => $ability === 'export' ? false : null);

        $this->assertSame([], $this->downloadLinks($this->listPage($ana, '/mis-visitas')));
        $this->assertSame([], $this->downloadLinks($this->listPage($ana, '/mis-visitas?desde=2000-01-01')));
        $this->actingAs($ana)->get('/mis-visitas/excel')->assertForbidden();
    }

    /**
     * Docentes y autoridades descargan sus visitas, nunca las eliminadas: tampoco con un filtro que
     * las abarca.
     */
    #[DataProvider('accounts')]
    public function test_rf10_deleted_visits_are_never_downloaded(string $who, string $deleted): void
    {
        $people = $this->world();
        Visit::factory()->for($people['dean'], 'responsible')->create(['visitor_name' => 'del Decano, eliminada'])->delete();

        foreach (['', '?desde=2000-01-01'] as $query) {
            $names = $this->names($this->rowsOf($this->send($this->actingAs($people[$who])->get("/mis-visitas/excel{$query}")->assertOk())));

            $this->assertNotEmpty($names);
            $this->assertNotContains($deleted, $names);
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function accounts(): array
    {
        return [
            'docente' => ['ana', 'de Ana, eliminada'],
            'autoridad' => ['dean', 'del Decano, eliminada'],
        ];
    }

    /**
     * Direcciones de los enlaces de descarga del contenido de la página.
     *
     * @return list<string>
     */
    private function downloadLinks(HTMLDocument $page): array
    {
        $links = array_map(fn ($link) => (string) $link->getAttribute('href'), iterator_to_array($page->querySelectorAll('main a'), false));

        return array_values(array_filter($links, fn (string $href) => str_contains($href, '/excel')));
    }
}
