<?php

namespace Tests\Feature\Visits;

use App\Models\User;
use App\Models\Visit;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Visits\Concerns\BuildsVisitWorld;
use Tests\Feature\Visits\Concerns\ReadsPages;
use Tests\TestCase;

/**
 * RF-06: eliminar una visita. Cada cuenta elimina solo las visitas de su entorno, después de confirmarlo en
 * una página aparte. La eliminación es recuperable: la visita deja de aparecer, pero queda guardada con
 * quién la eliminó y cuándo (la recupera el administrador).
 */
class VisitDeletionTest extends TestCase
{
    use BuildsVisitWorld, ReadsPages, RefreshDatabase;

    public function test_guests_are_sent_to_the_login_screen(): void
    {
        $visit = Visit::factory()->create();

        $this->get("/visitas/{$visit->id}/eliminar")->assertRedirect('/login');
        $this->delete("/visitas/{$visit->id}")->assertRedirect('/login');

        $this->assertNotSoftDeleted($visit);
    }

    /**
     * Fuera de su entorno, la cuenta no abre la confirmación ni elimina (403), aunque adivine la
     * dirección. Al final, quedaron eliminadas justo las visitas de su entorno.
     *
     * @param  list<string>  $scope
     */
    #[DataProvider('scopesOfActiveAccounts')]
    public function test_each_account_deletes_only_the_visits_in_its_scope(string $who, array $scope): void
    {
        $user = $this->world()[$who];
        $expected = $actual = [];

        foreach (Visit::all() as $visit) {
            $expected[$visit->visitor_name] = in_array($visit->visitor_name, $scope, true) ? [200, 302] : [403, 403];
            $actual[$visit->visitor_name] = [
                $this->actingAs($user)->get("/visitas/{$visit->id}/eliminar")->status(),
                $this->actingAs($user)->delete("/visitas/{$visit->id}")->status(),
            ];
        }

        $this->assertSame($expected, $actual);
        $this->assertEqualsCanonicalizing(
            [...$scope, 'de Ana, eliminada'],
            Visit::onlyTrashed()->pluck('visitor_name')->all(),
        );
    }

    /**
     * Una visita ya eliminada, o que no existe, no se elimina: no se encuentra.
     */
    public function test_deleted_and_unknown_visits_are_not_found(): void
    {
        $admin = $this->world()['admin'];
        $deleted = $this->visitNamed('de Ana, eliminada');

        $this->actingAs($admin)->get("/visitas/{$deleted->id}/eliminar")->assertNotFound();
        $this->actingAs($admin)->delete("/visitas/{$deleted->id}")->assertNotFound();
        $this->actingAs($admin)->delete('/visitas/999999')->assertNotFound();

        $this->assertNull($deleted->fresh()->deleted_by);
    }

    /**
     * Un doble clic envía dos veces la eliminación: la segunda confirma lo mismo, sin cambiar nada. Para las
     * demás cuentas, la visita ya no existe.
     */
    public function test_deleting_twice_confirms_the_same(): void
    {
        $people = $this->world();
        $visit = $this->visitNamed('de Ana');

        foreach (['10:30', '10:31'] as $time) {
            $this->travelTo("2026-12-15 {$time}");
            $this->actingAs($people['dean'])->delete("/visitas/{$visit->id}")
                ->assertRedirect('/visitas-de-docentes')
                ->assertSessionHas('status', 'Visita eliminada: de Ana.');
        }

        $this->assertSame('2026-12-15 10:30:00', $visit->fresh()->deleted_at->toDateTimeString());
        $this->assertTrue($visit->fresh()->deleter->is($people['dean']));

        foreach (['admin', 'ana', 'beto'] as $who) {
            $this->actingAs($people[$who])->delete("/visitas/{$visit->id}")->assertNotFound();
        }

        // El segundo clic pudo leer la visita antes de que el primero la eliminara: $visit no lo sabe.
        $this->assertFalse($visit->trashed());
        $this->assertTrue($people['dean']->can('delete', $visit));
        $this->assertSame(404, Gate::forUser($people['ana'])->inspect('delete', $visit)->status());
    }

    /**
     * El detalle ofrece eliminar la visita; se confirma en una página aparte.
     */
    public function test_the_detail_offers_to_delete_the_visit(): void
    {
        $visit = Visit::factory()->create();

        $page = $this->html($this->actingAs($visit->responsible)->get("/visitas/{$visit->id}")->assertOk()->getContent());

        $this->assertSame(url("/visitas/{$visit->id}/eliminar"), $this->link($page, 'Eliminar visita')->getAttribute('href'));
    }

    /**
     * La confirmación dice qué visita se eliminará y qué significa eliminarla, y permite no hacerlo.
     */
    public function test_the_confirmation_page_says_what_will_happen(): void
    {
        $ana = User::factory()->teacher()->create(['name' => 'Ana Muñoz']);
        $visit = Visit::factory()->for($ana, 'responsible')->create([
            'visitor_name' => 'Rosa Contreras',
            'starts_on' => '2026-12-16',
            'ends_on' => '2026-12-18',
            'origin_institution' => 'Universidad Austral de Chile',
        ]);

        $page = $this->confirmationPage($ana, $visit);

        $this->assertSame('¿Eliminar la visita de Rosa Contreras?', $this->text($page->querySelector('h1')));
        $this->assertStringStartsWith('Eliminar visita | ', $page->title);
        $this->assertSame([
            'Fechas' => '16 al 18 dic. 2026',
            'Institución de origen' => 'Universidad Austral de Chile',
            'Responsable' => 'Ana Muñoz',
        ], $this->details($page));
        $this->assertStringContainsString(
            'La visita dejará de aparecer en los listados. No se borra del sistema: queda guardada, junto con quién la eliminó y cuándo.',
            $this->text($page->querySelector('main')),
        );

        foreach (['Volver a la visita', 'Cancelar'] as $text) {
            $this->assertSame(url("/visitas/{$visit->id}"), $this->link($page, $text)->getAttribute('href'), $text);
        }
    }

    /**
     * El botón de la confirmación es el que elimina: envía DELETE a la visita.
     */
    public function test_the_confirmation_button_deletes_the_visit(): void
    {
        $visit = Visit::factory()->create();

        $form = $this->confirmationPage($visit->responsible, $visit)->querySelector('main form');

        $this->assertSame(url("/visitas/{$visit->id}"), $form?->getAttribute('action'));
        $this->assertSame('DELETE', $form->querySelector('input[name="_method"]')?->getAttribute('value'));
        $this->assertSame('Sí, eliminar la visita', $this->text($form->querySelector('button[type="submit"]')));
    }

    /**
     * Eliminar no borra: la visita queda guardada con sus datos y sus tipos, y con quién la
     * eliminó y cuándo.
     */
    public function test_deleting_keeps_the_visit_and_records_who_and_when(): void
    {
        $this->travelTo(Carbon::parse('2026-12-15 10:30', 'America/Santiago'));
        $dean = User::factory()->authority()->create();
        $visit = Visit::factory()->ofTypes('postgraduate', 'seminar')->create(['visitor_name' => 'Rosa Contreras']);

        $this->actingAs($dean)->delete("/visitas/{$visit->id}");

        $this->assertSoftDeleted($visit);
        $visit = Visit::withTrashed()->findOrFail($visit->id);
        $this->assertTrue($visit->deleter->is($dean));
        $this->assertSame('2026-12-15 10:30:00', $visit->deleted_at->toDateTimeString());
        $this->assertSame('Rosa Contreras', $visit->visitor_name);
        $this->assertEqualsCanonicalizing(['postgraduate', 'seminar'], $visit->types->pluck('code')->all());
    }

    /**
     * Tras eliminar, se vuelve al listado donde la persona veía la visita: ya no aparece, el aviso
     * confirma la eliminación una sola vez y su detalle ya no se encuentra.
     */
    #[DataProvider('listsShowingTheVisit')]
    public function test_after_deleting_the_list_confirms_it_and_no_longer_shows_the_visit(string $who, string $visitName, string $list): void
    {
        $people = $this->world();
        $visit = $this->visitNamed($visitName);

        $this->actingAs($people[$who])->delete("/visitas/{$visit->id}")->assertRedirect($list);

        $page = $this->html($this->get($list)->assertOk()->getContent());
        $this->assertSame("Visita eliminada: {$visitName}.", $this->text($page->querySelector('main [role="status"]')));
        $this->assertNotContains($visitName, array_map(
            fn (Element $link) => $this->text($link),
            iterator_to_array($page->querySelectorAll('main tbody th a'), false),
        ));

        $again = $this->html($this->get($list)->assertOk()->getContent());
        $this->assertNull($again->querySelector('main [role="status"]'), 'La confirmación se muestra una sola vez.');
        $this->get("/visitas/{$visit->id}")->assertNotFound();
    }

    /**
     * Quién elimina, qué visita, y el listado donde la veía.
     *
     * @return array<string, array{string, string, string}>
     */
    public static function listsShowingTheVisit(): array
    {
        return [
            'docente, su visita' => ['ana', 'de Ana, registrada por el Decano', '/mis-visitas'],
            'autoridad, su visita' => ['dean', 'del Decano', '/mis-visitas'],
            'autoridad, visita de un docente' => ['dean', 'de Beto', '/visitas-de-docentes'],
            'administrador' => ['admin', 'del Decano', '/admin/visitas'],
        ];
    }

    private function confirmationPage(User $user, Visit $visit): HTMLDocument
    {
        return $this->html($this->actingAs($user)->get("/visitas/{$visit->id}/eliminar")->assertOk()->getContent());
    }
}
