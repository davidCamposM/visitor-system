<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * RF-02: el administrador ve todas las cuentas del sistema con su rol y su estado.
 */
class AccountListTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_list_shows_every_account_with_its_role_and_status(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Andrea Soto']);
        User::factory()->authority()->create(['name' => 'Bruno Díaz', 'email' => 'bruno@example.com']);
        User::factory()->teacher()->inactive()->create(['name' => 'Carla Ruiz', 'email' => 'carla@example.com']);

        $this->actingAs($admin)
            ->get('/admin/usuarios')
            ->assertOk()
            ->assertSeeInOrder(['Bruno Díaz', 'bruno@example.com', 'Autoridad', 'Activa'])
            ->assertSeeInOrder(['Carla Ruiz', 'carla@example.com', 'Docente', 'Desactivada']);
    }

    public function test_accounts_are_sorted_by_name(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Marta Vidal']);
        User::factory()->create(['name' => 'Zoe Bravo']);
        User::factory()->create(['name' => 'Ana Rojas']);

        $this->actingAs($admin)
            ->get('/admin/usuarios')
            ->assertSeeInOrder(['Ana Rojas', 'Marta Vidal', 'Zoe Bravo']);
    }

    public function test_the_list_says_how_many_accounts_there_are(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->count(2)->create();

        $this->actingAs($admin)
            ->get('/admin/usuarios')
            ->assertSee('3 cuentas');
    }

    /**
     * Ayuda a no confundirse: la fila de quien está conectado lo indica.
     */
    public function test_the_logged_in_administrator_is_marked_in_the_list(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Andrea Soto']);

        $this->actingAs($admin)
            ->get('/admin/usuarios')
            ->assertSeeInOrder(['Andrea Soto', '(tú)']);
    }

    /**
     * RNF-03: una tabla real, con título y encabezados de columna, para que los lectores
     * de pantalla anuncien a qué columna pertenece cada dato.
     */
    public function test_the_list_is_an_accessible_table(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get('/admin/usuarios')
            ->assertSee('<caption', false)
            ->assertSee('<th scope="col"', false)
            ->assertSeeInOrder(['Nombre y correo', 'Rol', 'Estado']);
    }

    /**
     * Los datos que escribió un usuario se muestran como texto, nunca como HTML.
     */
    public function test_names_are_escaped(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->create(['name' => '<script>alert(1)</script>']);

        $this->actingAs($admin)
            ->get('/admin/usuarios')
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }
}
