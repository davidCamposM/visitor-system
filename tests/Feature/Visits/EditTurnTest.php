<?php

namespace Tests\Feature\Visits;

use App\Models\User;
use App\Models\Visit;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Visits\Concerns\BuildsVisitWorld;
use Tests\Feature\Visits\Concerns\ReadsPages;
use Tests\TestCase;

/**
 * RF-06: una visita la edita una persona a la vez. Al abrir "Editar visita" se toma el turno, que dura
 * hasta guardar, salir de la página o pasar 10 minutos sin escribir. Mientras tanto, los demás la ven,
 * pero no la editan, no la reasignan ni la eliminan.
 *
 * Lo que pasa si se guarda sin turno sobre lo que cambió otra persona está en EditConflictTest.
 */
class EditTurnTest extends TestCase
{
    use BuildsVisitWorld, ReadsPages, RefreshDatabase;

    private const ANA_IS_EDITING = 'Ana Docente está editando esta visita desde las 10:32.';

    /** @var array<string, User> */
    private array $people;

    private Visit $visit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-22 10:32', 'America/Santiago'));
        $this->people = $this->world();
        $this->visit = $this->visitNamed('de Ana');
    }

    /**
     * Mientras Ana edita, los demás leen quién y desde cuándo, y no se les ofrece cambiar la visita.
     */
    public function test_the_others_see_who_is_editing_and_since_when(): void
    {
        $this->open('ana')->assertOk();
        $this->travel(5)->minutes();

        foreach (['dean', 'admin'] as $other) {
            $page = $this->detail($other);

            $this->assertSame(
                self::ANA_IS_EDITING.' Podrás cambiarla cuando termine. Comprobar de nuevo',
                $this->text($page->querySelector('main [data-notice]')),
                $other,
            );
            $this->assertSame(url($this->path()), $this->link($page, 'Comprobar de nuevo')->getAttribute('href'));
            $this->assertSame([], $this->offeredChanges($page), $other);
        }
    }

    public function test_nothing_changes_for_the_person_who_is_editing(): void
    {
        $this->open('ana');

        $page = $this->detail('ana');
        $this->assertNull($page->querySelector('main [data-notice]'));
        $this->assertSame(['Editar visita', 'Eliminar visita'], $this->offeredChanges($page));

        $this->open('ana')->assertOk();
        $this->actingAs($this->people['ana'])->get($this->path('/eliminar'))->assertOk();
        $this->delete($this->path())->assertRedirect('/mis-visitas');
        $this->assertSoftDeleted($this->visit);
        $this->assertNoTurn();
    }

    /**
     * Ver una visita, o cualquier otra pantalla, no toma el turno.
     */
    public function test_only_the_edit_form_takes_the_turn(): void
    {
        $this->detail('ana');
        $this->actingAs($this->people['ana'])->get($this->path('/eliminar'))->assertOk();
        $this->actingAs($this->people['admin'])->get($this->path('/reasignar'))->assertOk();

        $this->assertNoTurn();
        $this->assertSame(['Editar visita', 'Eliminar visita'], $this->offeredChanges($this->detail('dean')));
        $this->assertSame(['Editar visita', 'Reasignar responsable', 'Eliminar visita'], $this->offeredChanges($this->detail('admin')));
    }

    /**
     * El turno es de una visita: las demás siguen libres.
     */
    public function test_other_visits_stay_free(): void
    {
        $this->open('ana');

        $this->actingAs($this->people['dean'])->get("/visitas/{$this->visitNamed('de Beto')->id}/editar")->assertOk();
    }

    /**
     * Por la dirección tampoco se puede: se vuelve al detalle, que dice quién la está editando.
     */
    #[DataProvider('pagesThatChangeTheVisit')]
    public function test_the_others_cannot_open_a_page_that_changes_it(string $page): void
    {
        $this->open('ana');

        $this->actingAs($this->people['admin'])->get($this->path($page))->assertRedirect($this->path());

        $this->assertStringStartsWith(self::ANA_IS_EDITING, $this->text($this->detail('admin')->querySelector('main [data-notice]')));
        $this->assertTurnOf('ana');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function pagesThatChangeTheVisit(): array
    {
        return ['editar' => ['/editar'], 'reasignar' => ['/reasignar'], 'eliminar' => ['/eliminar']];
    }

    /**
     * Si la página ya estaba abierta cuando Ana empezó a editar, al enviarla no se hace el cambio, y se dice.
     *
     * @param  array<string, string>  $data
     */
    #[DataProvider('changesToTheVisit')]
    public function test_reassigning_and_deleting_wait_for_the_person_who_is_editing(string $method, string $page, array $data): void
    {
        Log::spy();
        $this->open('ana');
        $before = $this->savedVisit();
        $data = array_map(fn (string $who) => $this->people[$who]->id, $data);

        $this->actingAs($this->people['admin'])->call($method, $this->path($page), $data)->assertRedirect($this->path());

        $this->assertSame($before, $this->savedVisit());
        $this->assertSame(
            'No se hizo el cambio. '.self::ANA_IS_EDITING.' Podrás cambiarla cuando termine. Comprobar de nuevo',
            $this->text($this->detail('admin')->querySelector('main [data-notice]')),
        );
        $this->assertTurnOf('ana');
        // Es parte del uso normal: no llena el registro de errores.
        Log::shouldNotHaveReceived('error');
    }

    /**
     * @return array<string, array{string, string, array<string, string>}>
     */
    public static function changesToTheVisit(): array
    {
        return [
            'reasignar' => ['PUT', '/reasignar', ['responsible_id' => 'beto']],
            'eliminar' => ['DELETE', '', []],
        ];
    }

    /**
     * Cuando Ana termina, el cambio que esperaba se puede hacer.
     */
    public function test_reassigning_works_once_the_turn_ends(): void
    {
        $this->open('ana');
        $this->travel(10)->minutes();

        $this->actingAs($this->people['admin'])
            ->put($this->path('/reasignar'), ['responsible_id' => $this->people['beto']->id])
            ->assertSessionHasNoErrors();

        $this->assertTrue($this->visit->fresh()->responsible->is($this->people['beto']));
    }

    /**
     * Quien cierra el computador no deja la visita tomada: a los 10 minutos sin escribir queda libre.
     */
    public function test_the_turn_ends_after_ten_minutes_without_typing(): void
    {
        $this->open('ana');

        $this->travel(599)->seconds();
        $this->open('dean')->assertRedirect($this->path());

        $this->travel(1)->seconds();
        $this->assertNull($this->detail('dean')->querySelector('main [data-notice]'));
        $this->open('dean')->assertOk();
        $this->assertTurnOf('dean');
        $this->assertStringStartsWith('Diego Decano está editando esta visita desde las 10:42.', $this->text($this->detail('ana')->querySelector('main [data-notice]')));
    }

    /**
     * Mientras se escribe, el turno se renueva: puede durar mucho más de 10 minutos. "Desde las" no cambia.
     */
    public function test_typing_keeps_the_turn(): void
    {
        $key = $this->formKey($this->open('ana'));

        foreach (range(1, 4) as $time) {
            $this->travel(9)->minutes();
            $this->renew('ana', $key)->assertOk()->assertExactJson(['state' => 'yours', 'message' => null]);
        }

        $this->travel(9)->minutes();
        $this->assertStringStartsWith(self::ANA_IS_EDITING, $this->text($this->detail('dean')->querySelector('main [data-notice]')));
    }

    /**
     * Si el turno venció y otra persona empezó a editar, al volver a escribir se avisa, y el turno no se
     * quita.
     */
    public function test_typing_again_after_someone_else_took_the_turn_says_so(): void
    {
        $key = $this->formKey($this->open('ana'));
        $this->travel(15)->minutes();
        $this->open('dean');

        $this->renew('ana', $key)->assertOk()->assertExactJson([
            'state' => 'taken',
            'message' => 'Diego Decano está editando esta visita desde las 10:47.',
        ]);
        $this->assertTurnOf('dean');
    }

    /**
     * Si nadie la tomó, al volver a escribir se recupera el turno, que empieza de nuevo.
     */
    public function test_typing_again_recovers_a_turn_that_nobody_took(): void
    {
        $key = $this->formKey($this->open('ana'));
        $this->travel(15)->minutes();

        $this->renew('ana', $key)->assertOk()->assertJson(['state' => 'yours']);

        $this->assertStringStartsWith('Ana Docente está editando esta visita desde las 10:47.', $this->text($this->detail('dean')->querySelector('main [data-notice]')));
    }

    /**
     * Si la visita cambió desde que se abrió el formulario, se avisa apenas se vuelve a escribir.
     */
    public function test_typing_on_an_outdated_form_says_who_changed_the_visit(): void
    {
        $key = $this->formKey($this->open('ana'));
        $this->travel(15)->minutes();
        $this->save('dean')->assertRedirect($this->path());
        $this->travel(1)->minutes();

        $this->renew('ana', $key)->assertOk()->assertExactJson([
            'state' => 'changed',
            'message' => 'Diego Decano cambió esta visita.',
        ]);
        $this->assertTurnOf('ana');
    }

    /**
     * Si mientras tanto la eliminaron o pasó a otra persona, ya no se puede tomar el turno.
     */
    public function test_the_turn_of_a_visit_out_of_reach_cannot_be_renewed(): void
    {
        $key = $this->formKey($this->open('ana'));
        $this->visit->forceFill(['responsible_id' => $this->people['beto']->id])->save();
        $this->renew('ana', $key)->assertForbidden();

        $this->visit->delete();
        $this->renew('ana', $key)->assertNotFound();
    }

    #[DataProvider('badRenewals')]
    public function test_a_renewal_needs_the_form_and_its_version(mixed $key, mixed $version, string $field): void
    {
        $this->renew('ana', $key, $version)->assertUnprocessable()->assertJsonValidationErrors($field);

        $this->assertNoTurn();
    }

    /**
     * @return array<string, array{mixed, mixed, string}>
     */
    public static function badRenewals(): array
    {
        $key = '0d4f6b1e-6c4e-4b2c-9a55-3f1f5c3a7b10';

        return [
            'sin formulario' => [null, 1, 'form_key'],
            'un formulario inventado' => ['abc', 1, 'form_key'],
            'una lista como formulario' => [[$key], 1, 'form_key'],
            'sin versión' => [$key, null, 'version'],
            'una versión que no es un número' => [$key, 'abc', 'version'],
        ];
    }

    /**
     * Salir de la página (cancelar, ir a otra o cerrarla) deja libre la visita en el momento.
     */
    public function test_leaving_the_form_frees_the_visit(): void
    {
        $key = $this->formKey($this->open('ana'));

        $this->release('ana', $key)->assertNoContent();

        $this->assertNoTurn();
        $this->open('dean')->assertOk();
    }

    /**
     * Al recargar la página, el aviso de salida del formulario anterior puede llegar después de abrir el
     * nuevo: no debe quitarle el turno.
     */
    public function test_leaving_an_old_form_does_not_free_the_visit(): void
    {
        $old = $this->formKey($this->open('ana'));
        $new = $this->formKey($this->open('ana'));

        $this->assertNotSame($old, $new);
        $this->release('ana', $old)->assertNoContent();
        $this->assertTurnOf('ana');

        // Con dos pestañas, el turno es de la última en que se escribió.
        $this->renew('ana', $old)->assertOk();
        $this->release('ana', $new)->assertNoContent();
        $this->assertTurnOf('ana');
    }

    public function test_nobody_frees_the_turn_of_someone_else(): void
    {
        $key = $this->formKey($this->open('ana'));

        $this->release('dean', $key)->assertNoContent();

        $this->assertTurnOf('ana');
    }

    public function test_saving_ends_the_turn(): void
    {
        $this->open('ana');

        $this->save('ana')->assertSessionHasNoErrors()->assertRedirect($this->path());

        $this->assertNoTurn();
        $this->open('dean')->assertOk();
    }

    /**
     * Con un error en los datos no se guardó nada: la persona sigue editando, con el turno.
     */
    public function test_an_error_in_the_form_keeps_the_turn(): void
    {
        $this->open('ana');

        $this->save('ana', ['visitor_email' => 'rosa'])->assertSessionHasErrors('visitor_email');
        $this->open('ana')->assertOk();

        $this->assertTurnOf('ana');
    }

    /**
     * Guardar cuando el turno pasó a otra persona no guarda nada, dice por qué y conserva lo escrito.
     */
    public function test_saving_while_someone_else_edits_keeps_what_was_typed(): void
    {
        $this->open('ana');
        $this->travel(15)->minutes();
        $this->open('dean');
        $before = $this->savedVisit();

        $this->save('ana', ['location' => 'Invernadero'])->assertRedirect($this->path('/editar'));
        $form = $this->html($this->open('ana')->assertOk()->getContent());

        $this->assertSame($before, $this->savedVisit());
        $this->assertTurnOf('dean');
        $this->assertSame('Invernadero', $form->getElementById('location')?->getAttribute('value'));
        $notice = $form->querySelector('[data-turn-notice]');
        $this->assertFalse($notice->hasAttribute('hidden'));
        $this->assertStringStartsWith(
            'No se guardó. Diego Decano está editando esta visita desde las 10:47. Lo que escribiste sigue aquí. Vuelve a guardar cuando termine.',
            $this->visibleText($notice),
        );
    }

    /**
     * Si la otra persona salió justo después, el formulario igual dice por qué no se guardó.
     */
    public function test_the_reason_is_shown_even_if_the_other_person_already_left(): void
    {
        $this->open('ana');
        $this->travel(15)->minutes();
        $deanKey = $this->formKey($this->open('dean'));
        $this->save('ana');
        $session = $this->app['session.store']->all();
        $this->release('dean', $deanKey);

        $form = $this->html($this->withSession($session)->open('ana')->assertOk()->getContent());

        $this->assertStringStartsWith('No se guardó. Diego Decano', $this->visibleText($form->querySelector('[data-turn-notice]')));
        $this->assertTurnOf('ana');
    }

    /**
     * Lo que resources/js/edit-turn.js necesita para renovar el turno y soltarlo. El aviso parte oculto.
     */
    public function test_the_form_carries_what_the_browser_needs(): void
    {
        $page = $this->html($this->open('ana')->getContent());
        $form = $page->querySelector('main form[data-edit-turn]');

        $this->assertSame(url($this->path('/turno')), $form?->getAttribute('data-edit-turn'));
        $this->assertTrue(Str::isUuid($form->getAttribute('data-form-key')));
        $this->assertSame('1', $form->querySelector('input[type="hidden"][name="version"]')?->getAttribute('value'));
        $this->assertNotEmpty($form->querySelector('input[name="_token"]')?->getAttribute('value'));

        $notice = $form->querySelector('[data-turn-notice]');
        $this->assertTrue($notice->hasAttribute('hidden'));
        $this->assertSame('alert', $notice->getAttribute('role'));
        $this->assertSame(
            ['taken', 'changed', 'gone', 'offline'],
            array_map(fn ($text) => $text->getAttribute('data-turn-state'), iterator_to_array($notice->querySelectorAll('[data-turn-state]'), false)),
        );
    }

    private function path(string $page = ''): string
    {
        return "/visitas/{$this->visit->id}{$page}";
    }

    private function open(string $who): TestResponse
    {
        return $this->actingAs($this->people[$who])->get($this->path('/editar'));
    }

    private function formKey(TestResponse $response): string
    {
        return $this->html($response->assertOk()->getContent())->querySelector('form[data-form-key]')->getAttribute('data-form-key');
    }

    private function renew(string $who, mixed $key, mixed $version = 1): TestResponse
    {
        return $this->actingAs($this->people[$who])->putJson($this->path('/turno'), ['form_key' => $key, 'version' => $version]);
    }

    private function release(string $who, string $key): TestResponse
    {
        return $this->actingAs($this->people[$who])->delete($this->path('/turno'), ['form_key' => $key]);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function save(string $who, array $changes = []): TestResponse
    {
        return $this->actingAs($this->people[$who])->from($this->path('/editar'))->put($this->path(), [
            'version' => 1,
            'visitor_name' => 'Rosa Contreras',
            'visitor_sex' => 'female',
            'visitor_email' => 'rosa@example.com',
            'starts_on' => '2026-12-16',
            'ends_on' => '2026-12-18',
            'types' => ['seminar'],
            'origin_institution' => 'Universidad Austral de Chile',
            'visitor_position' => 'researcher',
            'has_agreement' => 'no',
            'purpose' => 'Dictar un seminario.',
            'country' => 'Chile',
            'location' => 'Auditorio',
            ...$changes,
        ]);
    }

    private function detail(string $who): HTMLDocument
    {
        return $this->html($this->actingAs($this->people[$who])->get($this->path())->assertOk()->getContent());
    }

    /**
     * @return list<string>
     */
    private function offeredChanges(HTMLDocument $page): array
    {
        return array_values(array_intersect(
            ['Editar visita', 'Reasignar responsable', 'Eliminar visita'],
            array_map($this->text(...), iterator_to_array($page->querySelectorAll('main a'), false)),
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function savedVisit(): array
    {
        return (array) DB::table('visits')->find($this->visit->id);
    }

    private function assertTurnOf(string $who): void
    {
        $this->assertSame([$this->people[$who]->id], DB::table('edit_turns')->where('visit_id', $this->visit->id)->pluck('user_id')->all());
    }

    private function assertNoTurn(): void
    {
        $this->assertDatabaseEmpty('edit_turns');
    }
}
