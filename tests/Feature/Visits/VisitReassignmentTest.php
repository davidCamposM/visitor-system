<?php

namespace Tests\Feature\Visits;

use App\Models\User;
use App\Models\Visit;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Visits\Concerns\BuildsVisitWorld;
use Tests\Feature\Visits\Concerns\ReadsPages;
use Tests\TestCase;

/**
 * Reasignar el responsable de una visita (Fase 2, Administración; paso 6.2). Solo el
 * administrador. La visita pasa al entorno del nuevo responsable (y sale del anterior); quién la
 * registró no cambia. El nuevo responsable sigue la regla de siempre (VisitPolicy@assign): una
 * cuenta activa que no sea de administrador.
 *
 * Quién puede abrir la reasignación y reasignar, rol por rol, está en PermissionMatrixTest.
 */
class VisitReassignmentTest extends TestCase
{
    use BuildsVisitWorld, ReadsPages, RefreshDatabase;

    /**
     * El detalle ofrece reasignar solo al administrador.
     */
    public function test_the_detail_offers_reassignment_only_to_the_admin(): void
    {
        $people = $this->world();
        $visit = $this->visitNamed('de Ana');
        $offered = [];

        foreach (['admin', 'dean', 'ana'] as $who) {
            $page = $this->html($this->actingAs($people[$who])->get("/visitas/{$visit->id}")->assertOk()->getContent());
            $offered[$who] = $this->linkHref($page, 'Reasignar responsable');
        }

        $this->assertSame(['admin' => url("/visitas/{$visit->id}/reasignar"), 'dean' => null, 'ana' => null], $offered);
    }

    /**
     * La página dice qué visita se reasigna, quién es su responsable y qué significa cambiarlo.
     * Ofrece las cuentas a las que se puede asignar (activas, sin administradores), por nombre,
     * menos la responsable actual.
     */
    public function test_the_form_shows_the_visit_and_the_possible_responsibles(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Alba Administradora']);
        User::factory()->admin()->create(['name' => 'Aurora Administradora']);
        $ana = User::factory()->teacher()->create(['name' => 'Ana Muñoz']);
        User::factory()->teacher()->create(['name' => 'Beto Rojas']);
        User::factory()->authority()->create(['name' => 'Diego Decano']);
        User::factory()->teacher()->inactive()->create(['name' => 'Carla Desactivada']);
        $visit = Visit::factory()->for($ana, 'responsible')->create([
            'visitor_name' => 'Rosa Contreras',
            'starts_on' => '2026-12-16',
            'ends_on' => '2026-12-18',
            'origin_institution' => 'Universidad Austral de Chile',
        ]);

        $page = $this->formPage($admin, $visit);

        $this->assertStringStartsWith('Reasignar responsable | ', $page->title);
        $this->assertSame('Reasignar la visita de Rosa Contreras', $this->text($page->querySelector('h1')));
        $this->assertSame([
            'Fechas' => '16 al 18 dic. 2026',
            'Institución de origen' => 'Universidad Austral de Chile',
            'Responsable actual' => 'Ana Muñoz (Docente)',
        ], $this->details($page));
        $this->assertStringContainsString(
            'La visita pasará al entorno de la nueva persona responsable y dejará de estar en el de Ana Muñoz. Quién la registró no cambia.',
            $this->text($page->querySelector('main')),
        );
        $this->assertSame([
            '' => 'Elige a la nueva persona responsable',
            'Beto Rojas' => 'Beto Rojas (Docente)',
            'Diego Decano' => 'Diego Decano (Autoridad)',
        ], $this->responsibleOptions($page));

        foreach (['Volver a la visita', 'Cancelar'] as $text) {
            $this->assertSame(url("/visitas/{$visit->id}"), $this->link($page, $text)->getAttribute('href'), $text);
        }
    }

    /**
     * Si la responsable actual está desactivada, la página lo dice: es el caso típico (alguien
     * que ya no está en la Facultad).
     */
    public function test_the_form_says_when_the_current_responsible_is_deactivated(): void
    {
        $people = $this->world();

        $page = $this->formPage($people['admin'], $this->visitNamed('de Carla'));

        $this->assertSame('Carla Desactivada (Docente, cuenta desactivada)', $this->details($page)['Responsable actual']);
    }

    /**
     * El botón envía la nueva persona responsable con PUT a la reasignación de la visita.
     */
    public function test_the_form_sends_the_new_responsible(): void
    {
        $people = $this->world();
        $visit = $this->visitNamed('de Ana');

        $form = $this->formPage($people['admin'], $visit)->querySelector('main form');

        $this->assertSame(url("/visitas/{$visit->id}/reasignar"), $form?->getAttribute('action'));
        $this->assertSame('PUT', $form->querySelector('input[name="_method"]')?->getAttribute('value'));
        $this->assertNotNull($form->querySelector('select[name="responsible_id"]'));
        $this->assertSame('Reasignar visita', $this->text($form->querySelector('button[type="submit"]')));
    }

    /**
     * La visita pasa al entorno del nuevo responsable y sale del entorno de quien ya no la tiene a
     * cargo, según la regla de siempre (Visit::visibleTo). Por ejemplo, si pasa de un docente a
     * una autoridad, la otra autoridad deja de verla.
     *
     * @param  list<string>  $gain  Quienes pasan a verla.
     * @param  list<string>  $lose  Quienes dejan de verla.
     */
    #[DataProvider('reassignments')]
    public function test_the_visit_moves_to_the_new_responsibles_scope(string $visitName, string $to, array $gain, array $lose): void
    {
        $people = $this->world();
        $visit = $this->visitNamed($visitName);
        $before = $this->whoSees($visit, $people);

        $this->actingAs($people['admin'])
            ->put("/visitas/{$visit->id}/reasignar", ['responsible_id' => $people[$to]->id])
            ->assertSessionHasNoErrors();

        $after = $this->whoSees($visit, $people);
        $this->assertTrue($visit->fresh()->responsible->is($people[$to]));
        $this->assertEqualsCanonicalizing($gain, array_values(array_diff($after, $before)), 'Pasan a verla.');
        $this->assertEqualsCanonicalizing($lose, array_values(array_diff($before, $after)), 'Dejan de verla.');
        $this->assertContains($visitName, $this->namesIn($people[$to], '/mis-visitas'), 'Aparece en "Mis visitas" del nuevo responsable.');
    }

    /**
     * Visita, nuevo responsable, quienes pasan a verla y quienes dejan de verla.
     *
     * @return array<string, array{string, string, list<string>, list<string>}>
     */
    public static function reassignments(): array
    {
        return [
            'de un docente a otro' => ['de Ana', 'beto', ['beto'], ['ana']],
            'de un docente a una autoridad' => ['de Ana', 'dean', [], ['ana', 'vice']],
            'de una autoridad a un docente' => ['de la Vicedecana', 'ana', ['ana', 'dean'], []],
            'de una autoridad a la otra' => ['de la Vicedecana', 'dean', ['dean'], ['vice']],
            'de una docente desactivada a otro docente' => ['de Carla', 'ana', ['ana'], []],
            'registrada por otra persona' => ['de Ana, registrada por el Decano', 'beto', ['beto'], ['ana']],
        ];
    }

    /**
     * Tras reasignar se vuelve al detalle, que confirma el cambio una sola vez y muestra el nuevo
     * responsable. Quién la registró, y cuándo, sigue igual.
     */
    public function test_after_reassigning_the_detail_confirms_it(): void
    {
        $people = $this->world();
        $visit = $this->visitNamed('de Ana, registrada por el Decano');
        $registered = $this->details($this->detailPage($people['admin'], $visit))['Registrada por'];

        $this->actingAs($people['admin'])
            ->put("/visitas/{$visit->id}/reasignar", ['responsible_id' => $people['beto']->id])
            ->assertRedirect("/visitas/{$visit->id}");

        $page = $this->detailPage($people['admin'], $visit);
        $this->assertSame(
            'Visita reasignada: de Ana, registrada por el Decano quedó a cargo de Beto Docente.',
            $this->text($page->querySelector('main [role="status"]')),
        );
        $this->assertSame('Beto Docente (Docente)', $this->details($page)['Responsable']);
        $this->assertSame($registered, $this->details($page)['Registrada por']);
        $this->assertStringStartsWith('Diego Decano, el ', $registered);

        $this->assertNull($this->detailPage($people['admin'], $visit)->querySelector('main [role="status"]'), 'La confirmación se muestra una sola vez.');
    }

    /**
     * Una elección que no sirve no cambia nada: vuelve al formulario con el error junto al campo.
     */
    #[DataProvider('invalidChoices')]
    public function test_invalid_choices_change_nothing(string $choice, string $message): void
    {
        $people = $this->world();
        $visit = $this->visitNamed('de Ana');
        $value = $people[$choice]->id ?? $choice;
        $before = DB::table('visits')->orderBy('id')->get();

        $this->actingAs($people['admin'])
            ->from("/visitas/{$visit->id}/reasignar")
            ->put("/visitas/{$visit->id}/reasignar", ['responsible_id' => $value])
            ->assertRedirect("/visitas/{$visit->id}/reasignar");

        $this->assertEquals($before, DB::table('visits')->orderBy('id')->get(), 'Nada cambia.');

        $form = $this->html($this->get("/visitas/{$visit->id}/reasignar")->assertOk()->getContent());
        $this->assertSame($message, $this->text($form->getElementById('responsible_id-error')));
        $this->assertSame('true', $form->getElementById('responsible_id')?->getAttribute('aria-invalid'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidChoices(): array
    {
        $fromTheList = 'Elige a la persona responsable de la lista.';

        return [
            'sin elegir' => ['', 'Elige a la persona responsable.'],
            'la misma responsable' => ['ana', 'Ana Docente ya es la persona responsable. Elige a otra.'],
            'un administrador' => ['admin', $fromTheList],
            'una cuenta desactivada' => ['carla', $fromTheList],
            'una cuenta que no existe' => ['999999', $fromTheList],
            'algo que no es una cuenta' => ['abc', $fromTheList],
        ];
    }

    private function formPage(User $user, Visit $visit): HTMLDocument
    {
        return $this->html($this->actingAs($user)->get("/visitas/{$visit->id}/reasignar")->assertOk()->getContent());
    }

    private function detailPage(User $user, Visit $visit): HTMLDocument
    {
        return $this->html($this->actingAs($user)->get("/visitas/{$visit->id}")->assertOk()->getContent());
    }

    /**
     * Las opciones de la lista de responsables: nombre (o vacío) => texto.
     *
     * @return array<string, string>
     */
    private function responsibleOptions(HTMLDocument $page): array
    {
        $options = [];

        foreach ($page->querySelectorAll('select[name="responsible_id"] option') as $option) {
            $value = $option->getAttribute('value');
            $options[$value === '' ? '' : User::findOrFail($value)->name] = $this->text($option);
        }

        return $options;
    }

    /**
     * El destino del enlace del contenido con ese texto, o null si no lo hay.
     */
    private function linkHref(HTMLDocument $page, string $text): ?string
    {
        foreach ($page->querySelectorAll('main a') as $link) {
            if ($this->text($link) === $text) {
                return $link->getAttribute('href');
            }
        }

        return null;
    }

    /**
     * Las cuentas activas que abren el detalle de la visita.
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

    /**
     * Los nombres de las personas visitantes del listado en $url.
     *
     * @return list<string>
     */
    private function namesIn(User $user, string $url): array
    {
        $page = $this->html($this->actingAs($user)->get($url)->assertOk()->getContent());

        return array_map(
            fn (Element $link) => $this->text($link),
            iterator_to_array($page->querySelectorAll('main tbody th a'), false),
        );
    }
}
