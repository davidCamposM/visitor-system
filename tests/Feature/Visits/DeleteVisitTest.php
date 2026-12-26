<?php

namespace Tests\Feature\Visits;

use App\Actions\DeleteVisit;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * La acción DeleteVisit elimina una visita sin borrarla: anota quién la eliminó y cuándo, ambos
 * datos en una sola transacción.
 */
class DeleteVisitTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_keeps_the_visit_and_records_who_deleted_it(): void
    {
        $visit = Visit::factory()->create();
        $admin = User::factory()->admin()->create();

        app(DeleteVisit::class)->handle($admin, $visit);

        $this->assertSoftDeleted($visit);
        $this->assertSame($admin->id, Visit::withTrashed()->findOrFail($visit->id)->deleted_by);
    }

    /**
     * Dos envíos en el mismo instante: el segundo encuentra la visita ya eliminada, y no hay nada que hacer.
     */
    public function test_a_visit_already_deleted_stays_as_it_was(): void
    {
        $visit = Visit::factory()->create();
        [$first, $second] = User::factory()->count(2)->admin()->create();

        app(DeleteVisit::class)->handle($first, Visit::findOrFail($visit->id));
        $before = DB::table('visits')->find($visit->id);
        $this->travel(1)->minutes();
        app(DeleteVisit::class)->handle($second, $visit);

        $this->assertEquals($before, DB::table('visits')->find($visit->id));
    }

    /**
     * Si algo falla a mitad de camino (aquí, al marcarla como eliminada), la visita queda como
     * estaba: no queda anotado quién la eliminó en una visita que sigue a la vista.
     */
    public function test_nothing_changes_if_the_deletion_fails(): void
    {
        $visit = Visit::factory()->create();
        $admin = User::factory()->admin()->create();
        $before = DB::table('visits')->find($visit->id);

        DB::listen(function (QueryExecuted $query) {
            if (str_starts_with($query->sql, 'update `visits`') && str_contains($query->sql, '`deleted_at`')) {
                throw new RuntimeException('Falla simulada al eliminar.');
            }
        });

        try {
            app(DeleteVisit::class)->handle($admin, $visit);
            $this->fail('La falla simulada debía interrumpir la eliminación.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Falla simulada al eliminar.', $exception->getMessage());
        }

        $this->assertEquals($before, DB::table('visits')->find($visit->id));
    }
}
