<?php

namespace Tests\Feature\Visits;

use App\Actions\ReassignVisit;
use App\Domain\BrokenRule;
use App\Enums\Role;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsVisitData;
use Tests\TestCase;

/**
 * El caso de uso ReassignVisit cambia solo el responsable de una visita (Fase 2, Administración): quién
 * la registró, cuándo, sus datos y sus tipos quedan como estaban.
 */
class ReassignVisitTest extends TestCase
{
    use BuildsVisitData, RefreshDatabase;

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
        $result = app(ReassignVisit::class)->handle(User::factory()->admin()->create(), $visit, $beto);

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

    #[DataProvider('accountsThatReceiveNoVisits')]
    public function test_a_visit_only_passes_to_an_active_teacher_or_authority(Role $role, bool $active): void
    {
        $visit = Visit::factory()->create();
        $responsibleId = $visit->responsible_id;
        $account = User::factory()->create(['role' => $role, 'is_active' => $active]);

        try {
            app(ReassignVisit::class)->handle(User::factory()->admin()->create(), $visit, $account);
            $this->fail('No debía reasignarse la visita.');
        } catch (BrokenRule $error) {
            $this->assertSame("La cuenta {$account->id} no puede recibir visitas.", $error->getMessage());
        }

        $this->assertSame($responsibleId, $visit->fresh()->responsible_id);
    }
}
