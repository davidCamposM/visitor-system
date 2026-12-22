<?php

namespace Tests\Feature\Visits;

use App\Models\Visit;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VisitTypeCatalogTest extends TestCase
{
    use RefreshDatabase;

    private const LOAD = 'database/migrations/2026_12_14_153303_fill_visit_types_catalog.php';

    private const REMOVE_OTHER = 'database/migrations/2026_12_22_120000_remove_other_from_visit_types.php';

    private const TYPES = [
        'undergraduate' => 'Pregrado',
        'postgraduate' => 'Postgrado',
        'seminar' => 'Seminario',
    ];

    /**
     * RF-08 (cambiado el 22-12-2026, sin "Otros"): los tres tipos, en el orden en que el formulario los
     * muestra. La base de pruebas solo corre las migraciones, sin seeders: el catálogo llega con ellas.
     */
    public function test_catalog_has_the_three_visit_types_in_form_order(): void
    {
        $this->assertSame(self::TYPES, $this->catalog());
    }

    /**
     * Revertir la carga quita solo los tipos, y volver a aplicarla los repone.
     */
    public function test_catalog_load_can_be_rolled_back_and_applied_again(): void
    {
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => [self::LOAD, self::REMOVE_OTHER]]));
        $this->assertSame([], $this->catalog());

        $this->assertSame(0, Artisan::call('migrate', ['--path' => [self::LOAD, self::REMOVE_OTHER]]));
        $this->assertSame(self::TYPES, $this->catalog());
    }

    /**
     * Revertir solo el cambio del 22-12-2026 devuelve "Otros" al final de la lista.
     */
    public function test_removing_other_can_be_rolled_back(): void
    {
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => [self::REMOVE_OTHER]]));

        $this->assertSame([...self::TYPES, 'other' => 'Otros'], $this->catalog());
    }

    /**
     * Si alguna visita usa "Otros", el cambio se detiene: la visita no pierde su tipo.
     */
    public function test_other_is_not_removed_while_a_visit_uses_it(): void
    {
        Artisan::call('migrate:rollback', ['--path' => [self::REMOVE_OTHER]]);
        $visit = Visit::factory()->ofTypes('other')->create();

        try {
            Artisan::call('migrate', ['--path' => [self::REMOVE_OTHER]]);
            $this->fail('No debía quitar un tipo en uso.');
        } catch (QueryException) {
            $this->assertSame(['other'], $visit->types()->pluck('code')->all());
        }
    }

    /**
     * @return array<string, string> código => nombre, en orden de carga.
     */
    private function catalog(): array
    {
        return DB::table('visit_types')->orderBy('id')->pluck('name', 'code')->all();
    }
}
