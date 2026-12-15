<?php

namespace Tests\Feature\Visits\Concerns;

use App\Models\User;
use App\Models\Visit;

/**
 * El mismo "mundo" para todas las pruebas del entorno de cada cuenta (RF-03, RF-06): una persona
 * de cada rol, una docente desactivada y una visita por cada situación. El nombre de la persona
 * visitante identifica cada visita.
 */
trait BuildsVisitWorld
{
    /**
     * Crea el mundo y devuelve sus personas: admin, dean, vice, ana, beto y carla (desactivada).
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
     * Una visita del mundo, por el nombre de la persona visitante (también la eliminada).
     */
    private function visitNamed(string $name): Visit
    {
        return Visit::withTrashed()->where('visitor_name', $name)->sole();
    }

    /**
     * El entorno de cada persona del mundo: las visitas que puede consultar, editar y eliminar.
     * Ninguno incluye la visita eliminada.
     *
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
     * Los mismos entornos, sin la docente desactivada: una cuenta desactivada no entra al sistema
     * (InactiveAccountTest), así que no se prueba por HTTP.
     *
     * @return array<string, array{string, list<string>}>
     */
    public static function scopesOfActiveAccounts(): array
    {
        return array_filter(self::scopes(), fn (array $case) => $case[0] !== 'carla');
    }
}
