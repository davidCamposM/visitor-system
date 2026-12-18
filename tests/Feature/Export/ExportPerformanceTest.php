<?php

namespace Tests\Feature\Export;

use App\Actions\ExportVisits;
use App\Enums\Role;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\VolumeSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * RNF-05 y RF-10: con el volumen acordado (20.000 visitas), el Excel de quien tiene más visitas
 * se arma en menos de 2 segundos, y las visitas se leen por bloques de 500: la memoria no crece
 * con el número de visitas.
 */
class ExportPerformanceTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Meta de RNF-05, en milisegundos.
     */
    private const LIMIT_MS = 2000;

    /**
     * Visitas que se leen de una vez, como máximo.
     */
    private const BLOCK = 500;

    public function test_rnf05_the_largest_files_are_ready_within_two_seconds_reading_in_blocks(): void
    {
        $this->travelTo('2026-12-15 10:00');
        $this->seed(VolumeSeeder::class);

        $visitQueries = [];
        DB::listen(function (QueryExecuted $query) use (&$visitQueries) {
            if (preg_match('/^select \* from `visits`/', $query->sql)) {
                $visitQueries[] = $query->sql;
            }
        });

        foreach ([Role::Teacher, Role::Authority] as $role) {
            $user = User::query()
                ->where('email', 'like', 'volumen-%@example.com')
                ->where('role', $role)
                ->withCount('visits')
                ->orderByDesc('visits_count')
                ->first();
            $expected = Visit::query()->whereBelongsTo($user, 'responsible')->count();
            $this->assertGreaterThan(self::BLOCK * 2, $expected, 'El peor caso debe ocupar varios bloques.');

            $visitQueries = [];
            $path = sys_get_temp_dir().'/prueba-volumen-'.bin2hex(random_bytes(6)).'.xlsx';

            try {
                $start = hrtime(true);
                $count = app(ExportVisits::class)->handle($user, $path);
                $elapsed = (hrtime(true) - $start) / 1e6;
            } finally {
                @unlink($path);
            }

            $this->assertSame($expected, $count);
            $this->assertLessThan(self::LIMIT_MS, $elapsed, sprintf('%s: %d visitas en %.0f ms.', $role->label(), $count, $elapsed));
            $this->assertGreaterThanOrEqual(intdiv($expected, self::BLOCK), count($visitQueries));

            foreach ($visitQueries as $sql) {
                $this->assertMatchesRegularExpression('/ limit '.self::BLOCK.' offset \d+$/', $sql, 'Las visitas se leen por bloques.');
            }
        }
    }
}
