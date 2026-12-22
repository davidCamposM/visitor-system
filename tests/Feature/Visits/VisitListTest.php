<?php

namespace Tests\Feature\Visits;

use App\Http\VisitList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Visits\Concerns\BuildsVisitWorld;
use Tests\Feature\Visits\Concerns\ReadsVisitLists;
use Tests\TestCase;

/**
 * Los tres listados de visitas se definen una sola vez (VisitList): su nombre, su dirección y sus visitas.
 * Qué muestra cada pantalla se prueba en MyVisitsTest, TeacherVisitsTest y AllVisitsTest.
 */
class VisitListTest extends TestCase
{
    use BuildsVisitWorld, ReadsVisitLists, RefreshDatabase;

    /**
     * El nombre es el mismo en la pestaña del navegador, en el título y en el menú.
     */
    #[DataProvider('lists')]
    public function test_each_list_has_one_name_and_one_address(VisitList $list, string $who, string $url, string $name): void
    {
        $page = $this->listPage($this->world()[$who], $url);

        $this->assertSame(url($url), route($list));
        $this->assertSame($name, $list->label());
        $this->assertStringStartsWith($name, $this->text($page->querySelector('title')));
        $this->assertSame($name, $this->text($page->querySelector('h1')));
        $this->assertSame($name, $this->text($page->querySelector('nav[aria-label="Principal"] [aria-current="page"]')));
    }

    /**
     * @return array<string, array{VisitList, string, string, string}>
     */
    public static function lists(): array
    {
        return [
            'docente' => [VisitList::Mine, 'ana', '/mis-visitas', 'Mis visitas'],
            'autoridad, las suyas' => [VisitList::Mine, 'dean', '/mis-visitas', 'Mis visitas'],
            'autoridad, las de docentes' => [VisitList::Teachers, 'dean', '/visitas-de-docentes', 'Visitas de docentes'],
            'administrador' => [VisitList::All, 'admin', '/admin/visitas', 'Todas las visitas'],
        ];
    }

    /**
     * RF-03: las rutas ya impiden abrir un listado ajeno. Aun así, ninguno entrega visitas de fuera del
     * entorno de la cuenta que lo pide.
     */
    #[DataProvider('scopes')]
    public function test_rf03_no_list_goes_beyond_what_the_account_sees(string $who, array $scope): void
    {
        $user = $this->world()[$who];

        foreach (VisitList::cases() as $list) {
            $names = $list->visitsFor($user)->pluck('visitor_name')->all();

            $this->assertSame([], array_diff($names, $scope), $list->label());
        }

        $this->assertEqualsCanonicalizing($scope, VisitList::All->visitsFor($user)->pluck('visitor_name')->all());
    }
}
