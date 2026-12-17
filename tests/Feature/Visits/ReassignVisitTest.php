<?php

namespace Tests\Feature\Visits;

use App\Actions\ReassignVisit;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * La acción ReassignVisit cambia solo el responsable de una visita (Fase 2, Administración): quién
 * la registró, cuándo, sus datos y sus tipos quedan como estaban.
 */
class ReassignVisitTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_changes_only_the_responsible(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 09:00', 'America/Santiago'));
        $ana = User::factory()->teacher()->create();
        $beto = User::factory()->teacher()->create();
        $dean = User::factory()->authority()->create();
        $visit = Visit::factory()
            ->for($ana, 'responsible')
            ->for($dean, 'creator')
            ->ofTypes('postgraduate', 'seminar')
            ->create(['postgraduate_program' => 'doctorate']);
        $before = (array) DB::table('visits')->find($visit->id);

        $this->travelTo(Carbon::parse('2026-12-17 11:30', 'America/Santiago'));
        $result = app(ReassignVisit::class)->handle($visit, $beto);

        $after = (array) DB::table('visits')->find($visit->id);
        $this->assertSame($beto->id, $after['responsible_id']);
        $this->assertSame(
            array_diff_key($before, ['responsible_id' => true, 'updated_at' => true]),
            array_diff_key($after, ['responsible_id' => true, 'updated_at' => true]),
            'Ningún otro dato cambia: ni quién la registró ni cuándo.',
        );
        $this->assertSame('2026-12-17 11:30:00', $after['updated_at']);
        $this->assertEqualsCanonicalizing(['postgraduate', 'seminar'], $visit->fresh()->types->pluck('code')->all());
        $this->assertTrue($result->responsible->is($beto), 'Devuelve la visita con su nuevo responsable.');
    }
}
