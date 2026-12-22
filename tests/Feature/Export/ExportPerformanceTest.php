<?php

namespace Tests\Feature\Export;

use App\Actions\ExportVisits;
use App\Enums\Role;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\VolumeSeeder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Export\Concerns\ReadsExcelFiles;
use Tests\TestCase;

/**
 * RNF-05 y RF-10: con el volumen acordado (20.000 visitas, unas cuatro veces lo esperado), el Excel
 * de "Mis visitas" de quien tiene más visitas se arma en menos de 2 segundos. "Visitas de docentes"
 * (unas 17.000 visitas, casi todo el volumen) tiene un límite propio de 8 segundos, aceptado el
 * 19-12-2026 (medido: 5,3 s; con el volumen esperado, ~1,3 s). Las visitas se leen por bloques de 500,
 * cada uno a partir de la última leída: la memoria no crece con el número de visitas.
 */
class ExportPerformanceTest extends TestCase
{
    use ReadsExcelFiles, RefreshDatabase;

    /**
     * Meta de RNF-05, en milisegundos.
     */
    private const LIMIT_MS = 2000;

    /**
     * Límite de "Visitas de docentes", en milisegundos (aceptado el 19-12-2026).
     */
    private const TEACHERS_LIMIT_MS = 8000;

    /**
     * Visitas que se leen de una vez, como máximo.
     */
    private const BLOCK = 500;

    public function test_rnf05_the_largest_files_are_ready_in_time_reading_in_blocks(): void
    {
        $this->travelTo('2026-12-15 10:00');
        $this->seed(VolumeSeeder::class);

        $visitQueries = [];
        DB::listen(function (QueryExecuted $query) use (&$visitQueries) {
            if (preg_match('/^select \* from `visits`/', $query->sql)) {
                $visitQueries[] = $query->sql;
            }
        });

        foreach ($this->largestFiles() as $label => [$visits, $expected, $limit]) {
            $this->assertGreaterThan(self::BLOCK * 2, $expected, 'El peor caso debe ocupar varios bloques.');

            $visitQueries = [];
            $start = hrtime(true);
            $path = app(ExportVisits::class)->handle($visits);
            $elapsed = (hrtime(true) - $start) / 1e6;

            try {
                $rows = substr_count($this->zipEntry($path, 'xl/worksheets/sheet1.xml'), '<row ');
            } finally {
                unlink($path);
            }

            $this->assertSame($expected + 1, $rows, "{$label}: las visitas y los encabezados.");
            $this->assertLessThan($limit, $elapsed, sprintf('%s: %d visitas en %.0f ms.', $label, $expected, $elapsed));
            // Un bloque por cada 500 y uno final (con las que sobran, o vacío): ninguna se lee dos veces.
            $this->assertCount(intdiv($expected, self::BLOCK) + 1, $visitQueries, $label);

            foreach ($visitQueries as $sql) {
                $this->assertMatchesRegularExpression('/ limit '.self::BLOCK.'$/', $sql, 'Las visitas se leen por bloques, sin saltar las ya leídas.');
            }
        }
    }

    /**
     * Los archivos más grandes de cada descarga: "Mis visitas" del docente y de la autoridad con
     * más visitas, y "Visitas de docentes" (las de todos los docentes). Nombre => [visitas, cuántas
     * deben ser, tiempo máximo en milisegundos].
     *
     * @return array<string, array{Builder<Visit>, int, int}>
     */
    private function largestFiles(): array
    {
        $busiest = fn (Role $role) => User::query()
            ->where('email', 'like', 'volumen-%@example.com')
            ->where('role', $role)
            ->withCount('visits')
            ->orderByDesc('visits_count')
            ->first();
        [$teacher, $authority] = [$busiest(Role::Teacher), $busiest(Role::Authority)];

        return [
            'Mis visitas, docente' => [Visit::query()->ownedBy($teacher), Visit::query()->whereBelongsTo($teacher, 'responsible')->count(), self::LIMIT_MS],
            'Mis visitas, autoridad' => [Visit::query()->ownedBy($authority), Visit::query()->whereBelongsTo($authority, 'responsible')->count(), self::LIMIT_MS],
            'Visitas de docentes' => [Visit::query()->ofTeachersFor($authority), Visit::query()->whereRelation('responsible', 'role', Role::Teacher)->count(), self::TEACHERS_LIMIT_MS],
        ];
    }
}
