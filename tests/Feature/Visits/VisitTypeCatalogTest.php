<?php

namespace Tests\Feature\Visits;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VisitTypeCatalogTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'database/migrations/2026_12_14_153303_fill_visit_types_catalog.php';

    private const TYPES = [
        'undergraduate' => 'Pregrado',
        'postgraduate' => 'Postgrado',
        'seminar' => 'Seminario',
        'other' => 'Otros',
    ];

    /**
     * RF-08: los cuatro tipos del diseño, en el orden en que el formulario los muestra. La base de
     * pruebas solo corre las migraciones, sin seeders: el catálogo llega con ellas.
     */
    public function test_catalog_has_the_four_visit_types_in_form_order(): void
    {
        $this->assertSame(self::TYPES, $this->catalog());
    }

    /**
     * Revertir la carga quita solo los cuatro tipos, y volver a aplicarla los repone.
     */
    public function test_catalog_load_can_be_rolled_back_and_applied_again(): void
    {
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => [self::MIGRATION]]));
        $this->assertSame([], $this->catalog());

        $this->assertSame(0, Artisan::call('migrate', ['--path' => [self::MIGRATION]]));
        $this->assertSame(self::TYPES, $this->catalog());
    }

    /**
     * @return array<string, string> código => nombre, en orden de carga.
     */
    private function catalog(): array
    {
        return DB::table('visit_types')->orderBy('id')->pluck('name', 'code')->all();
    }
}
