<?php

namespace Tests\Feature\Visits;

use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * RF-03: el resto del sistema pregunta los permisos de las visitas con `can()`, y Laravel
 * responde con VisitPolicy. La matriz completa está en tests/Unit/VisitPolicyTest.php.
 */
class VisitAuthorizationTest extends TestCase
{
    use RefreshDatabase;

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
}
