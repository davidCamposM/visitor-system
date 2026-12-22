<?php

namespace Tests\Feature\Visits;

use App\Actions\DeleteVisit;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Visits\Concerns\BuildsVisitWorld;
use Tests\Feature\Visits\Concerns\ReadsVisitLists;
use Tests\TestCase;

/**
 * "Visitas eliminadas" y restaurar (Fase 2, Administración; paso 6.3). Solo el administrador ve
 * las visitas eliminadas y las restaura: la visita vuelve al entorno de su responsable, como
 * antes de eliminarla.
 *
 * Quién puede ver la pantalla y restaurar, rol por rol, está en PermissionMatrixTest.
 */
class DeletedVisitsTest extends TestCase
{
    use BuildsVisitWorld, ReadsVisitLists, RefreshDatabase;

    private const URL = '/admin/visitas-eliminadas';

    /**
     * El menú del administrador lleva a la pantalla y la marca como la actual solo en ella: no se
     * confunde con "Todas las visitas" ni con "Cuentas".
     *
     * @param  array<string, ?string>  $current
     */
    #[DataProvider('adminScreens')]
    public function test_the_admin_menu_marks_only_the_current_screen(string $url, array $current): void
    {
        $page = $this->listPage(User::factory()->admin()->create(), $url);

        $marked = [];
        foreach ($page->querySelectorAll('header nav a') as $link) {
            $marked[$this->text($link)] = $link->getAttribute('aria-current');
        }

        $this->assertSame($current, $marked);
    }

    /**
     * @return array<string, array{string, array<string, ?string>}>
     */
    public static function adminScreens(): array
    {
        $none = ['Todas las visitas' => null, 'Visitas eliminadas' => null, 'Cuentas' => null, 'Mi contraseña' => null];

        return [
            'Visitas eliminadas' => [self::URL, array_replace($none, ['Visitas eliminadas' => 'page'])],
            'Todas las visitas' => ['/admin/visitas', array_replace($none, ['Todas las visitas' => 'page'])],
            'Cuentas' => ['/admin/usuarios', array_replace($none, ['Cuentas' => 'page'])],
        ];
    }

    public function test_the_screen_is_titled(): void
    {
        $page = $this->listPage(User::factory()->admin()->create(), self::URL);

        $this->assertStringStartsWith('Visitas eliminadas | ', $page->title);
        $this->assertSame('Visitas eliminadas', $this->text($page->querySelector('h1')));
    }

    /**
     * Solo aparecen las eliminadas, la eliminada más recientemente primero, con su responsable y
     * quién la eliminó y cuándo.
     */
    public function test_it_lists_only_deleted_visits_most_recent_first(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Alba Administradora']);
        $dean = User::factory()->authority()->create(['name' => 'Diego Decano']);
        $ana = User::factory()->teacher()->create(['name' => 'Ana Muñoz']);
        // La de Pedro se registró y empieza antes que la de Rosa, pero se eliminó después: el orden es
        // por la eliminación.
        $pedro = $this->visitOf($dean, 'Pedro Soto', 'Universidad de Chile', '2026-11-04', '2026-11-04');
        $rosa = $this->visitOf($ana, 'Rosa Contreras', 'Universidad Austral de Chile', '2026-12-16', '2026-12-18');
        $this->visitOf($ana, 'Marta Díaz', 'Universidad de Talca', '2026-12-20', '2026-12-21');
        $this->deleteAs($dean, $rosa, '2026-12-10 09:00');
        $this->deleteAs($admin, $pedro, '2026-12-15 16:45');

        $page = $this->listPage($admin, self::URL);

        $this->assertSame(['Persona visitante', 'Responsable', 'Fechas', 'Eliminada', 'Acción'], $this->headers($page));
        $this->assertSame(['Pedro Soto', 'Rosa Contreras'], $this->visitorNames($page));

        [$first, $second] = $this->rows($page);
        $this->assertSame('Universidad de Chile', $this->text($first->querySelector('th > span:nth-of-type(2)')));
        $this->assertSame('Diego Decano', $this->cell($page, $first, 'Responsable'));
        $this->assertSame('4 nov. 2026', $this->cell($page, $first, 'Fechas'));
        $this->assertSame('15 dic. 2026, por Alba Administradora', $this->cell($page, $first, 'Eliminada'));
        $this->assertSame('Ana Muñoz', $this->cell($page, $second, 'Responsable'));
        $this->assertSame('16 al 18 dic. 2026', $this->cell($page, $second, 'Fechas'));
        $this->assertSame('10 dic. 2026, por Diego Decano', $this->cell($page, $second, 'Eliminada'));

        $this->assertStringContainsString(
            '2 visitas eliminadas. No se borraron del sistema: al restaurar una, vuelve a estar a cargo de su responsable.',
            $this->text($page->querySelector('main')),
        );
        $this->assertSame(0, $page->querySelectorAll('main tbody th a')->length, 'Una visita eliminada no tiene detalle que abrir.');
    }

    public function test_a_single_deleted_visit_reads_in_singular(): void
    {
        $admin = User::factory()->admin()->create();
        $this->deleteAs($admin, Visit::factory()->create(), '2026-12-15 10:00');

        $this->assertStringContainsString('1 visita eliminada.', $this->text($this->listPage($admin, self::URL)->querySelector('main')));
    }

    public function test_without_deleted_visits_it_says_so(): void
    {
        Visit::factory()->create();

        $main = $this->text($this->listPage(User::factory()->admin()->create(), self::URL)->querySelector('main'));

        $this->assertStringContainsString('No hay visitas eliminadas. Si se elimina una visita, aparecerá aquí para restaurarla.', $main);
        $this->assertSame(0, $this->listPage(User::factory()->admin()->create(), self::URL)->querySelectorAll('main table')->length);
    }

    /**
     * 20 por página, como los demás listados.
     */
    public function test_the_list_is_paginated(): void
    {
        $admin = User::factory()->admin()->create();
        foreach (Visit::factory()->count(21)->create() as $visit) {
            app(DeleteVisit::class)->handle($admin, $visit);
        }

        $this->assertCount(20, $this->rows($this->listPage($admin, self::URL)));
        $this->assertCount(1, $this->rows($this->listPage($admin, self::URL.'?page=2')));
    }

    /**
     * Cada fila tiene su botón para restaurarla; el lector de pantalla oye de qué visita es.
     */
    public function test_each_row_restores_its_visit(): void
    {
        $admin = User::factory()->admin()->create();
        $visit = Visit::factory()->create(['visitor_name' => 'Rosa Contreras']);
        app(DeleteVisit::class)->handle($admin, $visit);

        $form = $this->listPage($admin, self::URL)->querySelector('main tbody form');

        $this->assertSame(url("/visitas/{$visit->id}/restaurar"), $form?->getAttribute('action'));
        $this->assertSame('PATCH', $form->querySelector('input[name="_method"]')?->getAttribute('value'));
        $button = $form->querySelector('button[type="submit"]');
        $this->assertSame('Restaurar la visita de Rosa Contreras', $this->text($button));
        $this->assertSame('la visita de Rosa Contreras', $this->text($button->querySelector('.sr-only')));
    }

    /**
     * Al restaurarla, la visita vuelve al entorno de su responsable: a "Mis visitas" y a quienes
     * la veían antes de eliminarla (Visit::visibleTo).
     *
     * @param  list<string>  $seenBy
     */
    #[DataProvider('restorations')]
    public function test_restoring_brings_the_visit_back_to_its_responsibles_scope(string $visitName, string $responsible, array $seenBy): void
    {
        $people = $this->world();
        $visit = $this->visitNamed($visitName);
        if (! $visit->trashed()) {
            app(DeleteVisit::class)->handle($people['admin'], $visit);
        }
        $this->assertSame([], $this->whoSees($visit, $people));

        $this->actingAs($people['admin'])->patch("/visitas/{$visit->id}/restaurar")->assertRedirect(self::URL);

        $this->assertEqualsCanonicalizing($seenBy, $this->whoSees($visit, $people));
        $this->assertContains($visitName, $this->visitorNames($this->listPage($people[$responsible], '/mis-visitas')));
        $this->assertContains($visitName, $this->visitorNames($this->listPage($people['admin'], '/admin/visitas')));
    }

    /**
     * Visita, su responsable y quienes la ven al restaurarla.
     *
     * @return array<string, array{string, string, list<string>}>
     */
    public static function restorations(): array
    {
        return [
            'de un docente' => ['de Ana, eliminada', 'ana', ['ana', 'dean', 'vice']],
            'de una autoridad' => ['de la Vicedecana', 'vice', ['vice']],
        ];
    }

    /**
     * Tras restaurar se vuelve a "Visitas eliminadas", que lo confirma una sola vez y ya no la
     * muestra.
     */
    public function test_after_restoring_the_list_confirms_it(): void
    {
        $people = $this->world();
        $visit = $this->visitNamed('de Ana, eliminada');

        $this->actingAs($people['admin'])->patch("/visitas/{$visit->id}/restaurar");

        $page = $this->listPage($people['admin'], self::URL);
        $this->assertSame(
            'Visita restaurada: de Ana, eliminada. Vuelve a estar a cargo de Ana Docente.',
            $this->text($page->querySelector('main [role="status"]')),
        );
        $this->assertNotContains('de Ana, eliminada', $this->visitorNames($page));
        $this->assertNull($this->listPage($people['admin'], self::URL)->querySelector('main [role="status"]'), 'La confirmación se muestra una sola vez.');
    }

    /**
     * Restaurar una visita que no está eliminada, o que no existe: no se encuentra.
     */
    public function test_only_deleted_visits_can_be_restored(): void
    {
        $people = $this->world();
        $visit = $this->visitNamed('de Ana');
        $before = $visit->fresh()->toArray();

        $this->actingAs($people['admin'])->patch("/visitas/{$visit->id}/restaurar")->assertNotFound();
        $this->actingAs($people['admin'])->patch('/visitas/999999/restaurar')->assertNotFound();

        $this->assertSame($before, $visit->fresh()->toArray());
    }

    private function visitOf(User $responsible, string $name, string $institution, string $from, string $to): Visit
    {
        return Visit::factory()->for($responsible, 'responsible')->create([
            'visitor_name' => $name,
            'origin_institution' => $institution,
            'starts_on' => $from,
            'ends_on' => $to,
        ]);
    }

    private function deleteAs(User $deleter, Visit $visit, string $when): void
    {
        $this->travelTo(Carbon::parse($when, 'America/Santiago'));
        app(DeleteVisit::class)->handle($deleter, $visit);
        $this->travelBack();
    }

    /**
     * Las cuentas activas (sin el administrador, que ve todas) que abren el detalle de la visita.
     *
     * @param  array<string, User>  $people
     * @return list<string>
     */
    private function whoSees(Visit $visit, array $people): array
    {
        $who = [];

        foreach (['dean', 'vice', 'ana', 'beto'] as $person) {
            if ($this->actingAs($people[$person])->get("/visitas/{$visit->id}")->status() === 200) {
                $who[] = $person;
            }
        }

        return $who;
    }
}
