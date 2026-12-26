<?php

namespace Tests\Feature\Visits;

use App\Enums\Agreement;
use App\Enums\PostgraduateProgram;
use App\Enums\VisitorPosition;
use App\Enums\VisitorSex;
use App\Models\User;
use App\Models\Visit;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Visits\Concerns\BuildsVisitWorld;
use Tests\Feature\Visits\Concerns\ReadsPages;
use Tests\TestCase;

/**
 * RF-06: editar una visita (/visitas/{id}/editar). Cada cuenta edita solo las visitas de su entorno
 * (Visit::visibleTo); el responsable no se cambia al editar (lo reasigna el administrador). Los datos se
 * validan con las mismas reglas que al registrar (RF-05, RF-08), que prueba en detalle VisitValidationTest.
 */
class EditVisitTest extends TestCase
{
    use BuildsVisitWorld, ReadsPages, RefreshDatabase;

    /**
     * Datos válidos, todos distintos de los de storedVisit().
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validData(array $overrides = []): array
    {
        return array_merge([
            'visitor_name' => 'Rosa Contreras Pérez',
            'visitor_sex' => 'male',
            'visitor_email' => 'rosa.contreras@example.com',
            'starts_on' => '2027-01-11',
            'ends_on' => '2027-01-15',
            'types' => ['undergraduate', 'postgraduate'],
            'postgraduate_program' => 'both',
            'origin_institution' => 'Universidad de Concepción',
            'visitor_position' => 'businessperson',
            'has_agreement' => 'yes',
            'agreement_with' => 'other',
            'agreement_institution' => 'CONAF',
            'additional_note' => 'Viene con su equipo.',
            'purpose' => 'Codirigir una tesis.',
            'country' => 'Perú',
            'location' => 'Laboratorio',
        ], $overrides);
    }

    /**
     * Una visita ya guardada, con un dato conocido en cada campo.
     */
    private function storedVisit(User $responsible, ?User $creator = null): Visit
    {
        return Visit::factory()
            ->for($responsible, 'responsible')
            ->for($creator ?? $responsible, 'creator')
            ->ofTypes('postgraduate', 'seminar')
            ->create([
                'visitor_name' => 'Rosa Contreras',
                'visitor_sex' => VisitorSex::Female,
                'visitor_email' => 'rosa@example.com',
                'starts_on' => '2026-12-16',
                'ends_on' => '2026-12-18',
                'postgraduate_program' => PostgraduateProgram::Doctorate,
                'origin_institution' => 'Universidad Austral de Chile',
                'visitor_position' => VisitorPosition::Researcher,
                'agreement' => Agreement::Origin,
                'additional_note' => 'Necesita proyector.',
                'purpose' => 'Dictar un seminario.',
                'country' => 'Chile',
                'location' => 'Auditorio',
            ]);
    }

    /**
     * Envía el formulario de edición, como si viniera de él: con la versión que tiene ahora la visita.
     *
     * @param  array<string, mixed>  $data
     */
    private function submit(User $user, Visit $visit, array $data): TestResponse
    {
        return $this->actingAs($user)
            ->from("/visitas/{$visit->id}/editar")
            ->put("/visitas/{$visit->id}", ['version' => $visit->fresh()->version, ...$data]);
    }

    public function test_guests_are_sent_to_the_login_screen(): void
    {
        $visit = Visit::factory()->create();

        $this->get("/visitas/{$visit->id}/editar")->assertRedirect('/login');
        $this->put("/visitas/{$visit->id}", $this->validData())->assertRedirect('/login');

        $this->assertNotSame('rosa.contreras@example.com', $visit->fresh()->visitor_email);
    }

    /**
     * Fuera de su entorno, la cuenta no abre el formulario ni guarda cambios (403), aunque adivine
     * la dirección. Al final, cambiaron justo las visitas de su entorno.
     *
     * @param  list<string>  $scope
     */
    #[DataProvider('scopesOfActiveAccounts')]
    public function test_each_account_edits_only_the_visits_in_its_scope(string $who, array $scope): void
    {
        $user = $this->world()[$who];
        $expected = $actual = [];

        foreach (Visit::all() as $visit) {
            $expected[$visit->visitor_name] = in_array($visit->visitor_name, $scope, true) ? [200, 302] : [403, 403];
            $actual[$visit->visitor_name] = [
                $this->actingAs($user)->get("/visitas/{$visit->id}/editar")->status(),
                // Conserva el nombre, que identifica la visita en el mundo.
                $this->submit($user, $visit, $this->validData(['visitor_name' => $visit->visitor_name]))->status(),
            ];
        }

        $this->assertSame($expected, $actual);
        $this->assertEqualsCanonicalizing(
            $scope,
            Visit::where('visitor_email', 'rosa.contreras@example.com')->pluck('visitor_name')->all(),
        );
    }

    /**
     * Una visita eliminada no se edita, ni siquiera el administrador.
     */
    public function test_deleted_visits_cannot_be_edited(): void
    {
        $people = $this->world();
        $deleted = $this->visitNamed('de Ana, eliminada');

        $this->actingAs($people['admin'])->get("/visitas/{$deleted->id}/editar")->assertNotFound();
        $this->submit($people['admin'], $deleted, $this->validData())->assertNotFound();

        $this->assertNotSame('rosa.contreras@example.com', $deleted->fresh()->visitor_email);
    }

    /**
     * El formulario parte con los datos guardados.
     */
    public function test_the_form_shows_the_stored_data(): void
    {
        $ana = User::factory()->teacher()->create();
        $form = $this->form($ana, $this->storedVisit($ana));

        $this->assertSame([
            'visitor_name' => 'Rosa Contreras',
            'visitor_email' => 'rosa@example.com',
            'starts_on' => '2026-12-16',
            'ends_on' => '2026-12-18',
            'origin_institution' => 'Universidad Austral de Chile',
            'country' => 'Chile',
            'location' => 'Auditorio',
        ], $this->values($form, ['visitor_name', 'visitor_email', 'starts_on', 'ends_on', 'origin_institution', 'country', 'location']));
        $this->assertSame('Dictar un seminario.', $form->querySelector('main textarea[name="purpose"]')?->textContent);
        $this->assertSame('Necesita proyector.', $form->querySelector('main textarea[name="additional_note"]')?->textContent);
        $this->assertSame(['female'], $this->checked($form, 'visitor_sex'));
        $this->assertSame(['postgraduate', 'seminar'], $this->checked($form, 'types[]'));
        $this->assertSame(['doctorate'], $this->checked($form, 'postgraduate_program'));
        $this->assertSame(['researcher'], $this->checked($form, 'visitor_position'));
        $this->assertSame(['yes'], $this->checked($form, 'has_agreement'));
        $this->assertSame(['origin'], $this->checked($form, 'agreement_with'));
        $this->assertSame(['agreement_institution' => ''], $this->values($form, ['agreement_institution']));
    }

    /**
     * Pide los mismos datos que "Registrar visita", menos el responsable.
     */
    public function test_the_form_asks_for_the_same_data_as_the_registration_form(): void
    {
        $admin = User::factory()->admin()->create();
        $names = fn (HTMLDocument $page) => array_values(array_unique(array_map(
            fn (Element $control) => $control->getAttribute('name'),
            iterator_to_array($page->querySelectorAll('main form [name]'), false),
        )));

        $registration = $names($this->html($this->actingAs($admin)->get('/visitas/registrar')->getContent()));
        $form = $this->form($admin, Visit::factory()->create());
        $edition = $names($form);

        $this->assertSame(array_values(array_diff($registration, ['form_key', 'responsible_id'])), array_values(array_diff($edition, ['_method', 'version'])));
        $this->assertStringContainsString('salvo el programa de Postgrado y la observación adicional.', $this->text($form->querySelector('main')));
    }

    /**
     * El responsable se muestra, pero no se ofrece cambiarlo; tampoco al administrador, que lo
     * elige al registrar.
     */
    public function test_the_responsible_is_shown_but_cannot_be_changed(): void
    {
        $ana = User::factory()->teacher()->create(['name' => 'Ana Muñoz']);
        $form = $this->form(User::factory()->admin()->create(), $this->storedVisit($ana));

        $this->assertNull($form->querySelector('main [name="responsible_id"]'));
        $this->assertStringContainsString(
            'Responsable Ana Muñoz (Docente). No se cambia al editar la visita.',
            $this->text($form->querySelector('main form')),
        );
    }

    /**
     * El formulario guarda sobre la misma visita (PUT) y se puede volver a ella sin guardar.
     */
    public function test_the_form_saves_on_the_visit_and_offers_a_way_back(): void
    {
        $ana = User::factory()->teacher()->create();
        $visit = $this->storedVisit($ana);
        $form = $this->form($ana, $visit);

        $this->assertSame('Editar visita', $this->text($form->querySelector('h1')));
        $this->assertSame(url("/visitas/{$visit->id}"), $form->querySelector('main form')->getAttribute('action'));
        $this->assertSame('PUT', $form->querySelector('main form input[name="_method"]')?->getAttribute('value'));
        $this->assertSame('Guardar cambios', $this->text($form->querySelector('main form button[type="submit"]')));

        foreach (['Volver a la visita', 'Cancelar'] as $text) {
            $this->assertSame(url("/visitas/{$visit->id}"), $this->link($form, $text)->getAttribute('href'), $text);
        }
    }

    /**
     * Guardar cambia cada dato y sus tipos; luego el detalle confirma el cambio una sola vez, con
     * un aviso que anuncia el lector de pantalla.
     */
    public function test_saving_changes_every_field_and_the_detail_confirms_it_once(): void
    {
        $this->travelTo(Carbon::parse('2026-12-15 10:00', 'America/Santiago'));
        $ana = User::factory()->teacher()->create();
        $visit = $this->storedVisit($ana);

        $this->submit($ana, $visit, $this->validData())
            ->assertSessionHasNoErrors()
            ->assertRedirect("/visitas/{$visit->id}");

        $this->assertDatabaseHas('visits', [
            'id' => $visit->id,
            'visitor_name' => 'Rosa Contreras Pérez',
            'visitor_sex' => 'male',
            'visitor_email' => 'rosa.contreras@example.com',
            'starts_on' => '2027-01-11',
            'ends_on' => '2027-01-15',
            'postgraduate_program' => 'both',
            'origin_institution' => 'Universidad de Concepción',
            'visitor_position' => 'businessperson',
            'agreement' => 'other',
            'agreement_institution' => 'CONAF',
            'additional_note' => 'Viene con su equipo.',
            'purpose' => 'Codirigir una tesis.',
            'country' => 'Perú',
            'location' => 'Laboratorio',
        ]);
        $this->assertEqualsCanonicalizing(['undergraduate', 'postgraduate'], $visit->fresh()->types->pluck('code')->all());

        $this->assertSame('Visita actualizada: Rosa Contreras Pérez (Próxima).', $this->confirmation($ana, $visit));
        $this->assertNull($this->confirmation($ana, $visit), 'La confirmación se muestra una sola vez.');
    }

    /**
     * Ni el responsable ni quien la registró cambian al editar, aunque se envíen; tampoco si edita
     * el administrador.
     */
    public function test_editing_keeps_the_responsible_and_the_author(): void
    {
        $ana = User::factory()->teacher()->create();
        $dean = User::factory()->authority()->create();
        $beto = User::factory()->teacher()->create();
        $visit = $this->storedVisit($ana, creator: $dean);

        $this->submit(User::factory()->admin()->create(), $visit, $this->validData([
            'responsible_id' => $beto->id,
            'created_by' => $beto->id,
        ]))->assertSessionHasNoErrors();

        $visit->refresh();
        $this->assertSame('Rosa Contreras Pérez', $visit->visitor_name);
        $this->assertTrue($visit->responsible->is($ana));
        $this->assertTrue($visit->creator->is($dean));
    }

    /**
     * Al quitar Postgrado, el programa se borra: sin JavaScript su elección sigue marcada en el
     * formulario, pero no queda guardado (RF-08).
     */
    public function test_removing_postgraduate_clears_the_program(): void
    {
        $ana = User::factory()->teacher()->create();
        $visit = $this->storedVisit($ana);

        $this->submit($ana, $visit, $this->validData(['types' => ['seminar'], 'postgraduate_program' => 'master']))
            ->assertSessionHasNoErrors();

        $visit->refresh();
        $this->assertSame(['seminar'], $visit->types->pluck('code')->all());
        $this->assertNull($visit->postgraduate_program);
    }

    /**
     * El programa es opcional: se puede quitar sin quitar Postgrado, y al volver a editar aparece marcado
     * "Sin especificar".
     */
    public function test_the_program_can_be_removed_keeping_postgraduate(): void
    {
        $ana = User::factory()->teacher()->create();
        $visit = $this->storedVisit($ana);

        $this->submit($ana, $visit, $this->validData(['types' => ['postgraduate'], 'postgraduate_program' => '']))
            ->assertSessionHasNoErrors();

        $visit->refresh();
        $this->assertSame(['postgraduate'], $visit->types->pluck('code')->all());
        $this->assertNull($visit->postgraduate_program);
        $this->assertSame([''], $this->checked($this->form($ana, $visit), 'postgraduate_program'));
    }

    /**
     * Con un dato inválido, se vuelve al formulario con el error y la visita queda igual.
     *
     * @param  array<string, mixed>  $changes
     */
    #[DataProvider('invalidChanges')]
    public function test_invalid_changes_are_rejected_and_nothing_is_saved(array $changes, string $field): void
    {
        $ana = User::factory()->teacher()->create();
        $visit = $this->storedVisit($ana);
        $before = DB::table('visits')->find($visit->id);

        $this->submit($ana, $visit, $this->validData($changes))
            ->assertRedirect("/visitas/{$visit->id}/editar")
            ->assertSessionHasErrors($field);

        $this->assertEquals($before, DB::table('visits')->find($visit->id));
        $this->assertEqualsCanonicalizing(['postgraduate', 'seminar'], $visit->fresh()->types->pluck('code')->all());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidChanges(): array
    {
        return [
            'sin nombre' => [['visitor_name' => ''], 'visitor_name'],
            'correo inválido' => [['visitor_email' => 'rosa'], 'visitor_email'],
            'Hasta antes de Desde' => [['ends_on' => '2027-01-10'], 'ends_on'],
            'tres tipos' => [['types' => ['undergraduate', 'postgraduate', 'seminar']], 'types'],
            'un programa que no existe' => [['postgraduate_program' => 'bachelor'], 'postgraduate_program'],
        ];
    }

    /**
     * Tras un error, el formulario muestra lo que se escribió, no lo guardado.
     */
    public function test_after_an_error_the_form_shows_what_was_typed(): void
    {
        $ana = User::factory()->teacher()->create();
        $visit = $this->storedVisit($ana);

        $this->submit($ana, $visit, $this->validData(['visitor_email' => 'rosa']));
        $form = $this->form($ana, $visit);

        $this->assertNotNull($form->querySelector('[data-error-summary]'));
        $this->assertSame(
            ['visitor_name' => 'Rosa Contreras Pérez', 'visitor_email' => 'rosa'],
            $this->values($form, ['visitor_name', 'visitor_email']),
        );
        $this->assertSame(['male'], $this->checked($form, 'visitor_sex'));
        $this->assertSame(['undergraduate', 'postgraduate'], $this->checked($form, 'types[]'));
        $this->assertSame(['both'], $this->checked($form, 'postgraduate_program'));
        $this->assertSame(['businessperson'], $this->checked($form, 'visitor_position'));
        $this->assertSame(['yes'], $this->checked($form, 'has_agreement'));
        $this->assertSame(['other'], $this->checked($form, 'agreement_with'));
        $this->assertSame(['agreement_institution' => 'CONAF'], $this->values($form, ['agreement_institution']));
    }

    /**
     * Si se desmarcaron todos los tipos, tras el error siguen desmarcados: el formulario no vuelve
     * a marcar los guardados junto a un error que pide marcar uno.
     */
    public function test_after_an_error_unchecked_types_stay_unchecked(): void
    {
        $ana = User::factory()->teacher()->create();
        $visit = $this->storedVisit($ana);

        $this->submit($ana, $visit, Arr::except($this->validData(), ['types', 'postgraduate_program']))
            ->assertSessionHasErrors('types');

        $this->assertSame([], $this->checked($this->form($ana, $visit), 'types[]'));
    }

    /**
     * Una visita registrada antes de que se pidiera el cargo no tiene uno. Al editarla, el formulario no
     * marca ninguno y pide elegirlo; con el cargo elegido, se guarda.
     */
    public function test_a_visit_without_position_must_get_one_when_edited(): void
    {
        $ana = User::factory()->teacher()->create();
        $visit = $this->storedVisit($ana);
        $visit->forceFill(['visitor_position' => null])->save();

        $this->assertSame([], $this->checked($this->form($ana, $visit), 'visitor_position'));

        $this->submit($ana, $visit, Arr::except($this->validData(), 'visitor_position'))
            ->assertSessionHasErrors(['visitor_position' => 'Indica el cargo de la persona visitante en su institución de origen.']);
        $this->assertNull($visit->fresh()->visitor_position);

        $this->submit($ana, $visit, $this->validData(['visitor_position' => 'professional']))->assertSessionHasNoErrors();
        $this->assertSame(VisitorPosition::Professional, $visit->fresh()->visitor_position);
    }

    /**
     * El cargo escrito con "Otro" aparece al editar; si se cambia a un cargo de la lista, el texto se
     * borra.
     */
    public function test_the_written_position_is_shown_and_cleared_when_no_longer_other(): void
    {
        $ana = User::factory()->teacher()->create();
        $visit = $this->storedVisit($ana);
        $visit->forceFill(['visitor_position' => VisitorPosition::Other, 'visitor_position_other' => 'Gerente'])->save();

        $form = $this->form($ana, $visit);
        $this->assertSame(['other'], $this->checked($form, 'visitor_position'));
        $this->assertSame(['visitor_position_other' => 'Gerente'], $this->values($form, ['visitor_position_other']));

        $this->submit($ana, $visit, $this->validData(['visitor_position_other' => 'Gerente']))->assertSessionHasNoErrors();

        $visit->refresh();
        $this->assertSame(VisitorPosition::Businessperson, $visit->visitor_position);
        $this->assertNull($visit->visitor_position_other);
    }

    /**
     * Lo mismo con el convenio: una visita registrada antes de preguntarlo no tiene respuesta marcada, ni
     * siquiera "No", y al editarla hay que darla.
     */
    public function test_a_visit_without_agreement_answer_must_get_one_when_edited(): void
    {
        $ana = User::factory()->teacher()->create();
        $visit = $this->storedVisit($ana);
        $visit->forceFill(['agreement' => null])->save();

        $form = $this->form($ana, $visit);
        $this->assertSame([], [...$this->checked($form, 'has_agreement'), ...$this->checked($form, 'agreement_with')]);

        $this->submit($ana, $visit, Arr::except($this->validData(), 'has_agreement'))->assertSessionHasErrors('has_agreement');
        $this->assertNull($visit->fresh()->agreement);

        $this->submit($ana, $visit, $this->validData(['has_agreement' => 'no']))->assertSessionHasNoErrors();
        $this->assertSame(Agreement::None, $visit->fresh()->agreement);
    }

    /**
     * La observación se puede borrar.
     */
    public function test_the_additional_note_can_be_removed(): void
    {
        $ana = User::factory()->teacher()->create();
        $visit = $this->storedVisit($ana);

        $this->submit($ana, $visit, $this->validData(['additional_note' => '']))->assertSessionHasNoErrors();

        $this->assertNull($visit->fresh()->additional_note);
    }

    /**
     * La institución escrita aparece al editar, y se borra si el convenio pasa a ser con la de origen o si
     * ya no hay convenio.
     */
    public function test_the_written_agreement_institution_is_shown_and_cleared_when_it_no_longer_applies(): void
    {
        $ana = User::factory()->teacher()->create();

        foreach (['origin' => ['agreement_with' => 'origin'], 'none' => ['has_agreement' => 'no']] as $saved => $change) {
            $visit = $this->storedVisit($ana);
            $visit->forceFill(['agreement' => Agreement::Other, 'agreement_institution' => 'INFOR'])->save();

            $form = $this->form($ana, $visit);
            $this->assertSame(['yes', 'other'], [...$this->checked($form, 'has_agreement'), ...$this->checked($form, 'agreement_with')]);
            $this->assertSame(['agreement_institution' => 'INFOR'], $this->values($form, ['agreement_institution']));

            $this->submit($ana, $visit, $this->validData($change))->assertSessionHasNoErrors();
            $this->assertSame([Agreement::from($saved), null], [$visit->refresh()->agreement, $visit->agreement_institution]);
        }

        // Sin convenio, la edición parte en "No", y nada más.
        $form = $this->form($ana, $visit);
        $this->assertSame(['no'], [...$this->checked($form, 'has_agreement'), ...$this->checked($form, 'agreement_with')]);
    }

    private function form(User $user, Visit $visit): HTMLDocument
    {
        return $this->html($this->actingAs($user)->get("/visitas/{$visit->id}/editar")->assertOk()->getContent());
    }

    /**
     * Valor de cada campo de texto del formulario.
     *
     * @param  list<string>  $names
     * @return array<string, string|null>
     */
    private function values(HTMLDocument $form, array $names): array
    {
        return array_combine($names, array_map(
            fn (string $name) => $form->querySelector("main form input[name=\"{$name}\"]")?->getAttribute('value'),
            $names,
        ));
    }

    /**
     * Valores marcados de un grupo de casillas u opciones.
     *
     * @return list<string>
     */
    private function checked(HTMLDocument $form, string $name): array
    {
        return array_map(
            fn (Element $input) => $input->getAttribute('value'),
            iterator_to_array($form->querySelectorAll("main form input[name=\"{$name}\"][checked]"), false),
        );
    }

    /**
     * Texto del aviso de confirmación del detalle, o null si no hay aviso.
     */
    private function confirmation(User $user, Visit $visit): ?string
    {
        $status = $this->html($this->actingAs($user)->get("/visitas/{$visit->id}")->assertOk()->getContent())
            ->querySelector('main [role="status"]');

        return $status ? $this->text($status) : null;
    }
}
