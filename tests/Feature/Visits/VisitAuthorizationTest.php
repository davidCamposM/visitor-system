<?php

namespace Tests\Feature\Visits;

use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Visits\Concerns\BuildsVisitWorld;
use Tests\TestCase;

/**
 * RF-03: el resto del sistema pregunta los permisos de las visitas con `can()`, y Laravel
 * responde con VisitPolicy. La matriz de registro y listados está en tests/Unit/VisitPolicyTest.php.
 */
class VisitAuthorizationTest extends TestCase
{
    use BuildsVisitWorld, RefreshDatabase;

    public function test_permissions_on_visits_are_answered_by_the_visit_policy(): void
    {
        $authority = User::factory()->authority()->create();
        $teacher = User::factory()->teacher()->create();
        $otherAuthority = User::factory()->authority()->create();

        $this->assertTrue($authority->can('create', Visit::class));
        $this->assertTrue($authority->can('assign', [Visit::class, $teacher]));
        $this->assertFalse($authority->can('assign', [Visit::class, $otherAuthority]));
        $this->assertFalse($teacher->can('assign', [Visit::class, $authority]));
    }

    /**
     * RF-06: cada cuenta consulta, edita y elimina exactamente las visitas de su entorno, ni una
     * más ni una menos. La Policy no repite la regla: se la pregunta a Visit::visibleTo(), su
     * única definición. La visita eliminada no está en ningún entorno.
     *
     * @param  list<string>  $scope
     */
    #[DataProvider('scopes')]
    public function test_viewing_editing_and_deleting_a_visit_follow_the_scope(string $who, array $scope): void
    {
        $user = $this->world()[$who];

        foreach (Visit::withTrashed()->get() as $visit) {
            $expected = in_array($visit->visitor_name, $scope, true);

            $this->assertSame($expected, $user->can('view', $visit), "{$who} consulta «{$visit->visitor_name}»");
            $this->assertSame($expected, $user->can('update', $visit), "{$who} edita «{$visit->visitor_name}»");
            $this->assertSame($expected, $user->can('delete', $visit), "{$who} elimina «{$visit->visitor_name}»");
        }
    }
}
