<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserAccountTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Una cuenta creada sin indicar rol ni estado queda como docente activa,
     * el rol con menos permisos.
     */
    public function test_new_accounts_are_active_teachers_by_default(): void
    {
        $user = User::create([
            'name' => 'Ana Pérez',
            'email' => 'ana.perez@example.com',
            'password' => 'una-clave-segura',
        ])->refresh();

        $this->assertSame(Role::Teacher, $user->role);
        $this->assertTrue($user->is_active);
    }

    /**
     * Los estados de la factory guardan el rol y el estado indicados.
     */
    public function test_factory_states_store_role_and_status(): void
    {
        $this->assertSame(Role::Admin, User::factory()->admin()->create()->refresh()->role);
        $this->assertSame(Role::Authority, User::factory()->authority()->create()->refresh()->role);
        $this->assertSame(Role::Teacher, User::factory()->teacher()->create()->refresh()->role);
        $this->assertFalse(User::factory()->inactive()->create()->refresh()->is_active);
    }

    /**
     * El rol se guarda como texto en inglés en la base de datos.
     */
    public function test_role_is_stored_as_its_code(): void
    {
        $admin = User::factory()->admin()->create();

        $this->assertDatabaseHas('users', ['id' => $admin->id, 'role' => 'admin']);
    }
}
