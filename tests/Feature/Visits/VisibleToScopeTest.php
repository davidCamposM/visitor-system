<?php

namespace Tests\Feature\Visits;

use App\Enums\Role;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * RF-03 y RF-06: el "entorno" de cada cuenta, es decir, las visitas que puede consultar, editar y
 * eliminar, se define en un solo lugar: el scope Visit::visibleTo(). Es la base de la seguridad de
 * los listados, el detalle, la edición, la eliminación y la exportación.
 */
class VisibleToScopeTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Una persona de cada rol, una docente desactivada y una visita por cada situación. El nombre
     * de la persona visitante identifica cada visita.
     *
     * @return array<string, User>
     */
    private function world(): array
    {
        $people = [
            'admin' => User::factory()->admin()->create(['name' => 'Alba Administradora']),
            'dean' => User::factory()->authority()->create(['name' => 'Diego Decano']),
            'vice' => User::factory()->authority()->create(['name' => 'Vera Vicedecana']),
            'ana' => User::factory()->teacher()->create(['name' => 'Ana Docente']),
            'beto' => User::factory()->teacher()->create(['name' => 'Beto Docente']),
            'carla' => User::factory()->teacher()->inactive()->create(['name' => 'Carla Desactivada']),
        ];

        $visit = fn (string $name, string $responsible, ?string $creator = null) => Visit::factory()
            ->for($people[$responsible], 'responsible')
            ->for($people[$creator ?? $responsible], 'creator')
            ->create(['visitor_name' => $name]);

        $visit('de Ana', 'ana');
        $visit('de Ana, registrada por el Decano', 'ana', 'dean');
        $visit('de Beto', 'beto');
        $visit('de Carla', 'carla');
        $visit('del Decano', 'dean');
        $visit('del Decano, registrada por el administrador', 'dean', 'admin');
        $visit('de la Vicedecana', 'vice');
        $visit('de Ana, eliminada', 'ana')->delete();

        return $people;
    }

    /**
     * La matriz completa. Ninguna incluye la visita eliminada: queda fuera del entorno de todos.
     */
    #[DataProvider('scopes')]
    public function test_each_account_sees_only_its_scope(string $who, array $expected): void
    {
        $people = $this->world();

        $this->assertEqualsCanonicalizing($expected, Visit::visibleTo($people[$who])->pluck('visitor_name')->all());
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function scopes(): array
    {
        $teachers = ['de Ana', 'de Ana, registrada por el Decano', 'de Beto', 'de Carla'];

        return [
            'administrador: todas' => ['admin', [...$teachers, 'del Decano', 'del Decano, registrada por el administrador', 'de la Vicedecana']],
            'Decano: las suyas y las de todos los docentes' => ['dean', [...$teachers, 'del Decano', 'del Decano, registrada por el administrador']],
            'Vicedecana: las suyas y las de todos los docentes' => ['vice', [...$teachers, 'de la Vicedecana']],
            'docente: las suyas, aunque las registre otro' => ['ana', ['de Ana', 'de Ana, registrada por el Decano']],
            'otro docente: solo las suyas' => ['beto', ['de Beto']],
            'docente desactivada: solo las suyas' => ['carla', ['de Carla']],
        ];
    }

    /**
     * Combinado con otra condición, el alcance no deja pasar nada: el "o de un docente" de la
     * autoridad no puede anular la otra condición. Laravel agrupa las condiciones de un scope y
     * el scope además las agrupa; esta prueba vigila el resultado, se escriba como se escriba.
     */
    public function test_the_scope_does_not_widen_other_conditions(): void
    {
        $people = $this->world();

        $this->assertFalse(Visit::where('visitor_name', 'de la Vicedecana')->visibleTo($people['dean'])->exists());
        $this->assertFalse(Visit::where('visitor_name', 'del Decano')->visibleTo($people['vice'])->exists());
        $this->assertFalse(Visit::where('visitor_name', 'de Beto')->visibleTo($people['ana'])->exists());
        $this->assertTrue(Visit::where('visitor_name', 'de Beto')->visibleTo($people['dean'])->exists());
    }

    /**
     * El alcance usa el rol actual del responsable: si una cuenta docente pasa a ser autoridad,
     * sus visitas salen del alcance de las otras autoridades, que no ven las de otra autoridad.
     */
    public function test_the_scope_follows_the_current_role_of_the_responsible(): void
    {
        $people = $this->world();

        $people['beto']->update(['role' => Role::Authority]);

        $this->assertNotContains('de Beto', Visit::visibleTo($people['dean'])->pluck('visitor_name')->all());
        $this->assertContains('de Beto', Visit::visibleTo($people['beto'])->pluck('visitor_name')->all());
        $this->assertContains('de Beto', Visit::visibleTo($people['admin'])->pluck('visitor_name')->all());
    }
}
