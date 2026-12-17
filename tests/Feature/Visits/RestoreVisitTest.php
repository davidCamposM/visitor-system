<?php

namespace Tests\Feature\Visits;

use App\Actions\DeleteVisit;
use App\Actions\RestoreVisit;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * La acción RestoreVisit recupera una visita eliminada (Fase 2, Administración): deja de estar
 * eliminada, sin quién la eliminó, y todo lo demás queda como estaba.
 */
class RestoreVisitTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_brings_the_visit_back_and_clears_who_deleted_it(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 09:00', 'America/Santiago'));
        $dean = User::factory()->authority()->create();
        $visit = Visit::factory()->for($dean, 'creator')->ofTypes('postgraduate', 'seminar')->create(['postgraduate_program' => 'both']);
        app(DeleteVisit::class)->handle(User::factory()->admin()->create(), $visit);
        $before = (array) DB::table('visits')->find($visit->id);

        $this->travelTo(Carbon::parse('2026-12-17 11:30', 'America/Santiago'));
        $result = app(RestoreVisit::class)->handle(Visit::withTrashed()->findOrFail($visit->id));

        $after = (array) DB::table('visits')->find($visit->id);
        $this->assertNull($after['deleted_at']);
        $this->assertNull($after['deleted_by']);
        $this->assertSame(
            array_diff_key($before, ['deleted_at' => true, 'deleted_by' => true, 'updated_at' => true]),
            array_diff_key($after, ['deleted_at' => true, 'deleted_by' => true, 'updated_at' => true]),
            'Ningún otro dato cambia: ni el responsable ni quién la registró.',
        );
        $this->assertSame('2026-12-17 11:30:00', $after['updated_at']);
        $this->assertEqualsCanonicalizing(['postgraduate', 'seminar'], $visit->fresh()->types->pluck('code')->all());
        $this->assertFalse($result->trashed());
    }

    /**
     * Ambos cambios van en una sola consulta: no puede quedar una visita restaurada que aún diga
     * quién la eliminó, ni una eliminada sin ese dato.
     */
    public function test_both_changes_are_saved_together(): void
    {
        $visit = Visit::factory()->create();
        app(DeleteVisit::class)->handle(User::factory()->admin()->create(), $visit);
        $updates = [];
        DB::listen(function (QueryExecuted $query) use (&$updates) {
            if (str_starts_with($query->sql, 'update `visits`')) {
                $updates[] = $query->sql;
            }
        });

        app(RestoreVisit::class)->handle(Visit::withTrashed()->findOrFail($visit->id));

        $this->assertCount(1, $updates);
        $this->assertStringContainsString('`deleted_at`', $updates[0]);
        $this->assertStringContainsString('`deleted_by`', $updates[0]);
    }
}
