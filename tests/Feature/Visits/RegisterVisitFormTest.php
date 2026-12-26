<?php

namespace Tests\Feature\Visits;

use App\Enums\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * RF-04, RF-05, RF-07, RF-08 y RNF-03: el formulario "Registrar visita". Validar y guardar lo
 * enviado se prueba aparte.
 */
class RegisterVisitFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_the_login_screen(): void
    {
        $this->get('/visitas/registrar')->assertRedirect('/login');
    }

    /**
     * RF-04: el botón "Registrar visita" de la pantalla principal abre el formulario. Para docentes
     * y autoridades, la pantalla principal es "Mis visitas", adonde lleva la dirección /.
     */
    #[DataProvider('roles')]
    public function test_every_role_opens_the_form_from_the_home_page(Role $role): void
    {
        $user = User::factory()->create(['role' => $role]);

        $home = $this->html($this->actingAs($user)->followingRedirects()->get('/')->assertOk()->getContent());
        $link = $home->querySelector('main a[href="'.url('/visitas/registrar').'"]');

        $this->assertNotNull($link, 'La pantalla principal debe enlazar al formulario.');
        $this->assertSame('Registrar visita', $this->text($link));

        $this->get('/visitas/registrar')
            ->assertOk()
            ->assertSee('<title>Registrar visita | ', false);
    }

    /**
     * RF-05 y RNF-03: cada dato tiene su etiqueta, en el orden del diseño.
     */
    public function test_form_asks_for_every_field_in_the_order_of_the_design(): void
    {
        // Con un docente a quien asignar, la autoridad ve también la lista de responsables.
        User::factory()->teacher()->create();
        $form = $this->formFor(User::factory()->authority()->create());

        $this->assertSame(
            [
                'Nombre de la persona visitante', 'Sexo', 'Correo electrónico', 'Desde', 'Hasta', 'Tipo',
                'Programa (opcional)', 'Institución de origen', 'Cargo en la institución de origen', 'Especifica el cargo',
                '¿La visita está amparada por un proyecto de colaboración con la UdeC?', '¿Con qué institución es el convenio?',
                '¿Cuál?', 'Observación adicional', 'Objetivo de la visita', 'País', 'Lugar en la Facultad', 'Responsable',
            ],
            array_map($this->text(...), iterator_to_array($form->querySelectorAll('main form label[for], main form legend'))),
        );

        $this->assertSame('email', $this->control($form, 'visitor_email')->getAttribute('type'));
        $this->assertSame('date', $this->control($form, 'starts_on')->getAttribute('type'));
        $this->assertSame('date', $this->control($form, 'ends_on')->getAttribute('type'));
        $this->assertSame('textarea', strtolower($this->control($form, 'purpose')->tagName));
    }

    /**
     * RNF-03: todo campo tiene una etiqueta que lo nombra; las opciones están dentro de su
     * etiqueta y agrupadas con un título (fieldset y legend).
     */
    public function test_every_control_has_an_accessible_name(): void
    {
        $form = $this->formFor(User::factory()->admin()->create());

        $controls = $form->querySelectorAll('main form input:not([type="hidden"]), main form select, main form textarea');
        $this->assertGreaterThan(10, $controls->length);

        foreach ($controls as $control) {
            $name = $control->getAttribute('name');

            if (in_array($control->getAttribute('type'), ['radio', 'checkbox'], true)) {
                $this->assertNotNull($control->closest('label'), "La opción {$name} debe estar dentro de su etiqueta.");
                $this->assertNotNull($control->closest('fieldset')?->querySelector('legend'), "Las opciones {$name} deben tener un título.");
            } else {
                $id = $control->getAttribute('id');
                $this->assertNotNull($form->querySelector("label[for=\"{$id}\"]"), "El campo {$name} debe tener una etiqueta.");
            }
        }
    }

    /**
     * Sexo de la persona visitante: Hombre o Mujer, una sola opción y ninguna marcada de antemano.
     */
    public function test_visitor_sex_is_a_single_choice_between_man_and_woman(): void
    {
        $form = $this->formFor(User::factory()->teacher()->create());

        $this->assertSame(['male' => 'Hombre', 'female' => 'Mujer'], $this->choices($form, 'visitor_sex'));
        $this->assertSame('radio', $form->querySelector('input[name="visitor_sex"]')->getAttribute('type'));
        $this->assertNull($form->querySelector('input[name="visitor_sex"][checked]'));
        $this->assertSame('Sexo', $this->legendOf($form, 'visitor_sex'));
    }

    /**
     * Cargo de la persona visitante en su institución de origen: una sola opción de la lista, en este
     * orden, y ninguna marcada de antemano al registrar.
     */
    public function test_visitor_position_is_a_single_choice_from_the_list(): void
    {
        $form = $this->formFor(User::factory()->teacher()->create());

        $this->assertSame([
            'professor' => 'Profesor/a',
            'researcher' => 'Investigador/a',
            'postdoc' => 'Postdoctorante',
            'graduate_student' => 'Estudiante de postgrado',
            'professional' => 'Profesional',
            'businessperson' => 'Empresario/a',
            'other' => 'Otro',
        ], $this->choices($form, 'visitor_position'));
        $this->assertSame('radio', $this->control($form, 'visitor_position')->getAttribute('type'));
        $this->assertNotNull($this->control($form, 'visitor_position')->getAttribute('required'));
        $this->assertNull($form->querySelector('input[name="visitor_position"][checked]'));
        $this->assertSame('Cargo en la institución de origen', $this->legendOf($form, 'visitor_position'));
    }

    /**
     * Al elegir "Otro" se escribe el cargo, en un campo bajo las opciones. La opción "Otro" lo muestra; sin
     * JavaScript queda siempre visible. No lleva "required": si no se eligió "Otro", el campo no se usa.
     */
    public function test_other_position_reveals_a_field_to_write_it(): void
    {
        $form = $this->formFor(User::factory()->teacher()->create());

        $field = $this->control($form, 'visitor_position_other');
        $this->assertSame('text', $field->getAttribute('type'));
        $this->assertSame('100', $field->getAttribute('maxlength'));
        $this->assertFalse($field->hasAttribute('required'));
        $this->assertSame('Especifica el cargo', $this->text($form->querySelector('label[for="visitor_position_other"]')));

        $section = $form->getElementById('visitor-position-other');
        $this->assertNotNull($section);
        $this->assertTrue($section->contains($field));
        $this->assertSame('visitor_position', $section->closest('fieldset')?->getAttribute('id'), 'Va dentro del grupo del cargo.');
        $this->assertFalse($section->hasAttribute('hidden'), 'Sin JavaScript el campo debe verse.');

        $other = $form->querySelector('input[name="visitor_position"][value="other"]');
        $this->assertSame('visitor-position-other', $other->getAttribute('data-reveals'));
        $this->assertSame('visitor-position-other', $other->getAttribute('aria-controls'));
        $this->assertNull($form->querySelector('input[name="visitor_position"]:not([value="other"])[data-reveals]'));
    }

    /**
     * Convenio con la UdeC: primero Sí o No, sin ninguna marcada de antemano, para que nadie deje un "No"
     * sin querer. "Sí" muestra con qué institución es, y "Con otra institución", el campo para escribirla.
     * Sin JavaScript todo queda visible. Lo que depende de otra respuesta no lleva "required".
     */
    public function test_the_agreement_is_asked_step_by_step(): void
    {
        $form = $this->formFor(User::factory()->teacher()->create());

        $this->assertSame(['yes' => 'Sí', 'no' => 'No'], $this->choices($form, 'has_agreement'));
        $this->assertSame('¿La visita está amparada por un proyecto de colaboración con la UdeC?', $this->legendOf($form, 'has_agreement'));
        $this->assertCount(2, $form->querySelectorAll('input[type="radio"][name="has_agreement"][required]'));

        $this->assertSame(['origin' => 'Con su institución de origen', 'other' => 'Con otra institución'], $this->choices($form, 'agreement_with'));
        $this->assertSame('¿Con qué institución es el convenio?', $this->legendOf($form, 'agreement_with'));
        $this->assertCount(2, $form->querySelectorAll('input[type="radio"][name="agreement_with"]:not([required])'));

        $field = $this->control($form, 'agreement_institution');
        $this->assertSame('text', $field->getAttribute('type'));
        $this->assertSame('255', $field->getAttribute('maxlength'));
        $this->assertFalse($field->hasAttribute('required'));

        $this->assertNull($form->querySelector('input[name="has_agreement"][checked], input[name="agreement_with"][checked]'));

        // Cada sección va dentro de la pregunta que la abre, y solo la abre su opción.
        foreach ([['has_agreement', 'yes', 'agreement_with', 'agreement_with'], ['agreement_with', 'other', 'agreement-institution', 'agreement_institution']] as [$question, $option, $id, $inside]) {
            $section = $form->getElementById($id);
            $this->assertNotNull($section, $id);
            $this->assertTrue($section->contains($this->control($form, $inside)));
            $this->assertTrue($form->getElementById($question)->contains($section));
            $this->assertFalse($section->hasAttribute('hidden'), 'Sin JavaScript debe verse.');

            $openers = $form->querySelectorAll("input[name=\"{$question}\"][data-reveals]");
            $this->assertCount(1, $openers);
            $this->assertSame([$option, $id, $id], array_map($openers[0]->getAttribute(...), ['value', 'data-reveals', 'aria-controls']));
        }
    }

    /**
     * Observación adicional: después del convenio, pero no depende de él. Se ve siempre y es opcional.
     */
    public function test_the_additional_note_is_optional_and_does_not_depend_on_the_agreement(): void
    {
        $form = $this->formFor(User::factory()->teacher()->create());
        $note = $this->control($form, 'additional_note');

        $this->assertSame('textarea', strtolower($note->tagName));
        $this->assertFalse($note->hasAttribute('required'));
        $this->assertSame('Opcional.', $this->text($form->getElementById($note->getAttribute('aria-describedby'))));
        $this->assertNull($note->closest('fieldset'), 'Dentro del convenio se ocultaría con él.');
    }

    /**
     * RF-07: el estado no se pide; el formulario explica, junto a las fechas, que se calcula con ellas.
     */
    public function test_status_is_not_asked_because_it_follows_the_dates(): void
    {
        $form = $this->formFor(User::factory()->teacher()->create());

        $this->assertNull($form->querySelector('main form [name="status"]'));

        $note = $form->querySelector('#dates-status-note');
        $this->assertNotNull($note);
        $this->assertSame(
            'El estado (Próxima, En curso o Finalizada) se calcula solo con estas fechas.',
            $this->text($note),
        );
        $this->assertStringContainsString('dates-status-note', $this->control($form, 'starts_on')->getAttribute('aria-describedby'));
        $this->assertStringContainsString('dates-status-note', $this->control($form, 'ends_on')->getAttribute('aria-describedby'));
    }

    /**
     * RF-07: al elegir las fechas, el formulario muestra el estado que tendrá la visita. El
     * servidor entrega las tres etiquetas ocultas y el día de hoy en Chile; resources/js/app.js
     * muestra la que corresponde, con la misma regla que VisitStatus::forDates.
     */
    public function test_form_previews_the_status_from_the_chosen_dates(): void
    {
        // 02:00 UTC del 15 de diciembre son las 23:00 del 14 en Santiago.
        $this->travelTo(CarbonImmutable::parse('2026-12-15 02:00', 'UTC'));

        $form = $this->formFor(User::factory()->teacher()->create());
        $preview = $form->querySelector('main form [data-visit-status]');

        $this->assertNotNull($preview);
        $this->assertSame('polite', $preview->getAttribute('aria-live'), 'El cambio de estado se anuncia.');
        $this->assertSame('2026-12-14', $preview->getAttribute('data-today'));
        $this->assertSame('starts_on', $preview->getAttribute('data-starts-on'));
        $this->assertSame('ends_on', $preview->getAttribute('data-ends-on'));

        $labels = [];
        foreach ($preview->querySelectorAll('[data-status]') as $option) {
            $this->assertTrue($option->hasAttribute('hidden'), 'Sin fechas no se muestra ningún estado.');
            $labels[$option->getAttribute('data-status')] = $this->text($option);
        }

        $this->assertSame(
            ['upcoming' => 'Estado: Próxima', 'in_progress' => 'Estado: En curso', 'finished' => 'Estado: Finalizada'],
            $labels,
        );
    }

    /**
     * RF-08: los tipos del catálogo se marcan con casillas; se pueden marcar hasta dos.
     */
    public function test_types_are_checkboxes_from_the_catalog(): void
    {
        $form = $this->formFor(User::factory()->teacher()->create());

        $this->assertSame(
            ['undergraduate' => 'Pregrado', 'postgraduate' => 'Postgrado', 'seminar' => 'Seminario'],
            $this->choices($form, 'types[]'),
        );
        $this->assertSame('checkbox', $form->querySelector('input[name="types[]"]')->getAttribute('type'));
        $this->assertSame('Tipo', $this->legendOf($form, 'types[]'));
        $this->assertStringContainsString('Marca uno o dos.', $this->text($form->querySelector('input[name="types[]"]')->closest('fieldset')));
    }

    /**
     * RF-08: al marcar Postgrado se puede elegir Magíster, Doctorado o Ambos programas. Es opcional, así
     * que parte en "Sin especificar": un botón de opción no se puede desmarcar, y con esa opción se corrige
     * un programa elegido por error. La casilla Postgrado muestra la elección; sin JavaScript queda siempre
     * visible.
     */
    public function test_program_choice_is_revealed_by_postgraduate(): void
    {
        $form = $this->formFor(User::factory()->teacher()->create());

        $this->assertSame(
            ['' => 'Sin especificar', 'master' => 'Magíster', 'doctorate' => 'Doctorado', 'both' => 'Ambos programas'],
            $this->choices($form, 'postgraduate_program'),
        );
        $this->assertSame('', $form->querySelector('input[name="postgraduate_program"][checked]')?->getAttribute('value'));
        $this->assertStringContainsString('salvo el programa de Postgrado y la observación adicional.', $this->text($form->querySelector('main')));

        $program = $form->querySelector('input[name="postgraduate_program"]')->closest('fieldset');
        $this->assertSame('postgraduate-program', $program->getAttribute('id'));
        $this->assertSame('Programa (opcional)', $this->legendOf($form, 'postgraduate_program'));
        $this->assertFalse($program->hasAttribute('hidden'), 'Sin JavaScript la elección debe verse.');

        $postgraduate = $form->querySelector('input[name="types[]"][value="postgraduate"]');
        $this->assertSame('postgraduate-program', $postgraduate->getAttribute('data-reveals'));
        $this->assertSame('postgraduate-program', $postgraduate->getAttribute('aria-controls'));
    }

    /**
     * RF-03: el docente registra visitas solo a su nombre, así que no elige responsable.
     */
    public function test_teachers_register_visits_in_their_own_name(): void
    {
        $teacher = User::factory()->teacher()->create(['name' => 'Ana Docente']);
        User::factory()->teacher()->create();

        $form = $this->formFor($teacher);

        $this->assertNull($form->querySelector('select[name="responsible_id"]'));
        $this->assertStringContainsString('Ana Docente (tú)', $this->text($form->querySelector('main form')));
    }

    /**
     * RF-03: la autoridad elige entre ella misma (marcada de antemano) y los docentes activos.
     */
    public function test_authorities_choose_themselves_or_an_active_teacher(): void
    {
        $people = $this->people();

        $form = $this->formFor($people['dean']);

        $this->assertSame(
            [
                $people['ana']->id => 'Ana Docente (Docente)',
                $people['beto']->id => 'Beto Docente (Docente)',
                $people['dean']->id => 'Diego Decano (tú)',
            ],
            $this->responsibleOptions($form),
        );
        $this->assertSame((string) $people['dean']->id, $form->querySelector('select[name="responsible_id"] option[selected]')->getAttribute('value'));
    }

    /**
     * RF-03: el administrador elige entre los docentes y las autoridades activos, sin uno
     * marcado de antemano.
     */
    public function test_administrators_choose_an_active_teacher_or_authority(): void
    {
        $people = $this->people();

        $form = $this->formFor($people['admin']);

        $this->assertSame(
            [
                '' => 'Elige a la persona responsable',
                $people['ana']->id => 'Ana Docente (Docente)',
                $people['beto']->id => 'Beto Docente (Docente)',
                $people['dean']->id => 'Diego Decano (Autoridad)',
                $people['vice']->id => 'Vera Vicedecana (Autoridad)',
            ],
            $this->responsibleOptions($form),
        );
        $this->assertNull($form->querySelector('select[name="responsible_id"] option[selected]'));
    }

    /**
     * @return array<string, array{Role}>
     */
    public static function roles(): array
    {
        return [
            'docente' => [Role::Teacher],
            'autoridad' => [Role::Authority],
            'administrador' => [Role::Admin],
        ];
    }

    /**
     * Cuentas de la Facultad para probar la lista de responsables.
     *
     * @return array<string, User>
     */
    private function people(): array
    {
        return [
            'admin' => User::factory()->admin()->create(['name' => 'Alba Administradora']),
            'dean' => User::factory()->authority()->create(['name' => 'Diego Decano']),
            'vice' => User::factory()->authority()->create(['name' => 'Vera Vicedecana']),
            'ana' => User::factory()->teacher()->create(['name' => 'Ana Docente']),
            'beto' => User::factory()->teacher()->create(['name' => 'Beto Docente']),
            'carla' => User::factory()->teacher()->inactive()->create(['name' => 'Carla Desactivada']),
        ];
    }

    private function formFor(User $user): HTMLDocument
    {
        return $this->html($this->actingAs($user)->get('/visitas/registrar')->assertOk()->getContent());
    }

    private function html(string $html): HTMLDocument
    {
        return HTMLDocument::createFromString($html, LIBXML_NOERROR);
    }

    /**
     * Texto visible de un elemento, con los espacios normalizados.
     */
    private function text(?Element $element): string
    {
        return trim(preg_replace('/\s+/u', ' ', $element?->textContent ?? ''));
    }

    private function control(HTMLDocument $form, string $name): Element
    {
        $control = $form->querySelector("[name=\"{$name}\"]");
        $this->assertNotNull($control, "Falta el campo {$name}.");

        return $control;
    }

    /**
     * Opciones de un grupo de casillas o botones de opción: valor => texto de su etiqueta.
     *
     * @return array<string, string>
     */
    private function choices(HTMLDocument $form, string $name): array
    {
        $options = [];

        foreach ($form->querySelectorAll("input[name=\"{$name}\"]") as $input) {
            $options[$input->getAttribute('value')] = $this->text($input->closest('label'));
        }

        return $options;
    }

    /**
     * Título (legend) del grupo más cercano que contiene las opciones.
     */
    private function legendOf(HTMLDocument $form, string $name): string
    {
        return $this->text($this->control($form, $name)->closest('fieldset')->querySelector('legend'));
    }

    /**
     * @return array<int|string, string>
     */
    private function responsibleOptions(HTMLDocument $form): array
    {
        $options = [];

        foreach ($form->querySelectorAll('select[name="responsible_id"] option') as $option) {
            $options[$option->getAttribute('value')] = $this->text($option);
        }

        return $options;
    }
}
