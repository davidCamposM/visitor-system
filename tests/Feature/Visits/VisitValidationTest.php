<?php

namespace Tests\Feature\Visits;

use App\Models\User;
use App\Models\Visit;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * RF-03, RF-05 y RF-08: lo que se envía desde "Registrar visita" se valida en el servidor
 * (StoreVisitRequest), con mensajes en español junto a cada campo. Guardar la visita es el paso
 * siguiente; aquí solo importa qué se acepta y qué se rechaza.
 */
class VisitValidationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Datos válidos de una visita; cada prueba cambia solo lo que le interesa.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validData(array $overrides = []): array
    {
        return array_merge([
            'visitor_name' => 'Rosa Contreras',
            'visitor_sex' => 'female',
            'visitor_email' => 'rosa.contreras@example.com',
            'starts_on' => '2026-12-14',
            'ends_on' => '2026-12-16',
            'types' => ['seminar'],
            'origin_institution' => 'Universidad Austral de Chile',
            'visitor_position' => 'researcher',
            'has_agreement' => 'no',
            'purpose' => 'Seminario sobre manejo de bosque nativo.',
            'country' => 'Chile',
            'location' => 'Laboratorio de Dendrología',
        ], $overrides);
    }

    /**
     * Envía el formulario como lo haría el navegador desde "Registrar visita". Sin responsable
     * elegido, como el docente, que no tiene a quién elegir.
     *
     * @param  array<string, mixed>  $data
     */
    private function submit(array $data, ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? User::factory()->teacher()->create())
            ->from('/visitas/registrar')
            ->post('/visitas', ['form_key' => Str::uuid()->toString(), ...$data]);
    }

    public function test_guests_are_sent_to_the_login_screen(): void
    {
        $this->post('/visitas', $this->validData())->assertRedirect('/login');
    }

    public function test_the_form_is_sent_to_the_validation_route(): void
    {
        $form = $this->html($this->actingAs(User::factory()->teacher()->create())->get('/visitas/registrar')->getContent());

        $this->assertSame(url('/visitas'), $form->querySelector('main form')->getAttribute('action'));
        $this->assertSame('POST', $form->querySelector('main form')->getAttribute('method'));
    }

    public function test_valid_data_is_accepted(): void
    {
        $this->submit($this->validData())->assertRedirect()->assertRedirect()->assertSessionHasNoErrors();
    }

    /**
     * RF-05: todos los datos son obligatorios. El navegador envía vacíos los campos de texto y
     * omite los botones de opción y casillas sin marcar; ambos casos se rechazan.
     */
    #[DataProvider('requiredFields')]
    public function test_every_field_is_required(string $field, string $message): void
    {
        $data = in_array($field, ['visitor_sex', 'types', 'visitor_position', 'has_agreement'], true)
            ? Arr::except($this->validData(), $field)
            : $this->validData([$field => '']);

        $this->submit($data)->assertSessionHasErrors([$field => $message]);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function requiredFields(): array
    {
        return [
            'nombre' => ['visitor_name', 'El campo nombre de la persona visitante es obligatorio.'],
            'sexo' => ['visitor_sex', 'Indica si la persona visitante es hombre o mujer.'],
            'correo' => ['visitor_email', 'El campo correo electrónico es obligatorio.'],
            'desde' => ['starts_on', 'Indica la fecha Desde.'],
            'hasta' => ['ends_on', 'Indica la fecha Hasta.'],
            'tipo' => ['types', 'Marca al menos un tipo.'],
            'institución' => ['origin_institution', 'El campo institución de origen es obligatorio.'],
            'cargo' => ['visitor_position', 'Indica el cargo de la persona visitante en su institución de origen.'],
            'convenio' => ['has_agreement', 'Indica si la visita está amparada por un proyecto de colaboración con la UdeC.'],
            'objetivo' => ['purpose', 'El campo objetivo de la visita es obligatorio.'],
            'país' => ['country', 'El campo país es obligatorio.'],
            'lugar' => ['location', 'El campo lugar en la Facultad es obligatorio.'],
        ];
    }

    public function test_the_email_must_be_valid(): void
    {
        $this->submit($this->validData(['visitor_email' => 'rosa.contreras@']))
            ->assertSessionHasErrors(['visitor_email' => 'El campo correo electrónico debe ser un correo electrónico válido.']);
    }

    public function test_sex_is_man_or_woman(): void
    {
        $this->submit($this->validData(['visitor_sex' => 'other']))
            ->assertSessionHasErrors(['visitor_sex' => 'Elige Hombre o Mujer.']);
    }

    /**
     * El cargo en la institución de origen es uno de la lista.
     */
    public function test_position_is_one_of_the_list(): void
    {
        $this->submit($this->validData(['visitor_position' => 'rector']))
            ->assertSessionHasErrors(['visitor_position' => 'Elige un cargo de la lista.']);
    }

    /**
     * Con "Otro" hay que escribir el cargo, de hasta 100 caracteres.
     */
    public function test_other_position_must_be_written(): void
    {
        $this->submit($this->validData(['visitor_position' => 'other', 'visitor_position_other' => '']))
            ->assertSessionHasErrors(['visitor_position_other' => 'Especifica el cargo de la persona visitante.']);

        $this->submit($this->validData(['visitor_position' => 'other', 'visitor_position_other' => Str::repeat('a', 101)]))
            ->assertSessionHasErrors(['visitor_position_other' => 'El campo cargo no debe tener más de 100 caracteres.']);

        $this->submit($this->validData(['visitor_position' => 'other', 'visitor_position_other' => Str::repeat('a', 100)]))
            ->assertSessionHasNoErrors();
    }

    /**
     * Si no se eligió "Otro", lo escrito en el campo no importa: no se valida ni se guarda (sin
     * JavaScript el campo se ve siempre).
     */
    public function test_written_position_is_ignored_unless_other_is_chosen(): void
    {
        $this->submit($this->validData(['visitor_position' => 'professor', 'visitor_position_other' => Str::repeat('a', 300)]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('visits', ['visitor_position' => 'professor', 'visitor_position_other' => null]);
    }

    /**
     * Con convenio hay que decir con qué institución es, y si no es la de origen, escribirla.
     */
    public function test_an_agreement_says_with_which_institution(): void
    {
        $agreement = fn (array $answers) => $this->submit($this->validData(['has_agreement' => 'yes', ...$answers]));

        $agreement([])->assertSessionHasErrors(['agreement_with' => 'Indica con qué institución es el convenio.']);
        $agreement(['agreement_with' => 'other', 'agreement_institution' => ' '])
            ->assertSessionHasErrors(['agreement_institution' => 'Escribe con qué institución es el convenio.']);
        $agreement(['agreement_with' => 'other', 'agreement_institution' => Str::repeat('a', 256)])
            ->assertSessionHasErrors(['agreement_institution' => 'El campo institución del convenio no debe tener más de 255 caracteres.']);
        $this->assertDatabaseEmpty('visits');

        $agreement(['agreement_with' => 'origin'])->assertSessionHasNoErrors();
        $agreement(['agreement_with' => 'other', 'agreement_institution' => Str::repeat('a', 255), 'visitor_email' => 'otra@example.com'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('visits', 2);
    }

    /**
     * Las respuestas son las que ofrece el formulario. "No" no es una institución.
     */
    public function test_the_agreement_answers_are_the_ones_of_the_form(): void
    {
        foreach (['maybe', '1', 'none', 'origin'] as $answer) {
            $this->submit($this->validData(['has_agreement' => $answer]))->assertSessionHasErrors(['has_agreement' => 'Elige Sí o No.']);
        }

        foreach (['none', 'udec', 'yes'] as $answer) {
            $this->submit($this->validData(['has_agreement' => 'yes', 'agreement_with' => $answer]))
                ->assertSessionHasErrors(['agreement_with' => 'Elige una de las dos opciones.']);
        }

        $this->assertDatabaseEmpty('visits');
    }

    /**
     * Lo que depende de una respuesta que no se dio no importa: no se valida ni se guarda (sin JavaScript
     * todo se ve siempre, y alguien puede cambiar de "Sí" a "No" después de escribir).
     *
     * @param  array<string, string>  $answers
     */
    #[DataProvider('answersThatDoNotApply')]
    public function test_agreement_answers_that_do_not_apply_are_ignored(array $answers, string $saved): void
    {
        $this->submit($this->validData($answers))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('visits', ['agreement' => $saved, 'agreement_institution' => null]);
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function answersThatDoNotApply(): array
    {
        return [
            '"No", con otra institución escrita' => [['has_agreement' => 'no', 'agreement_with' => 'other', 'agreement_institution' => 'CONAF'], 'none'],
            '"No", con una respuesta que no existe' => [['has_agreement' => 'no', 'agreement_with' => 'udec', 'agreement_institution' => Str::repeat('a', 300)], 'none'],
            'la de origen, con otra escrita' => [['has_agreement' => 'yes', 'agreement_with' => 'origin', 'agreement_institution' => Str::repeat('a', 300)], 'origin'],
        ];
    }

    /**
     * La observación adicional es opcional: vacía, con solo espacios o sin enviarla, no queda nada.
     */
    public function test_the_additional_note_is_optional(): void
    {
        foreach ([[], ['additional_note' => ''], ['additional_note' => "  \n "]] as $i => $note) {
            $this->submit($this->validData(['visitor_email' => "persona{$i}@example.com", ...$note]))->assertSessionHasNoErrors();
        }

        $this->assertSame([null, null, null], Visit::pluck('additional_note')->all());

        $this->submit($this->validData(['additional_note' => Str::repeat('a', 2001)]))
            ->assertSessionHasErrors(['additional_note' => 'El campo observación adicional no debe tener más de 2000 caracteres.']);
    }

    /**
     * Las fechas llegan del calendario como AAAA-MM-DD; cualquier otra cosa, o un día que no
     * existe, se rechaza.
     */
    #[DataProvider('invalidDates')]
    public function test_dates_must_be_real_days(string $date): void
    {
        $this->submit($this->validData(['starts_on' => $date, 'ends_on' => $date]))
            ->assertSessionHasErrors([
                'starts_on' => 'Escribe una fecha válida.',
                'ends_on' => 'Escribe una fecha válida.',
            ]);

        // Con Desde mala, no se acusa a Hasta, aunque sea anterior.
        $this->submit($this->validData(['starts_on' => $date, 'ends_on' => '2026-02-01']))
            ->assertSessionHasErrors('starts_on')
            ->assertSessionDoesntHaveErrors('ends_on');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidDates(): array
    {
        return [
            'día primero' => ['14-12-2026'],
            'día que no existe' => ['2026-02-30'],
            'texto' => ['mañana'],
        ];
    }

    public function test_the_end_date_cannot_be_before_the_start_date(): void
    {
        $this->submit($this->validData(['starts_on' => '2026-12-16', 'ends_on' => '2026-12-15']))
            ->assertSessionHasErrors(['ends_on' => 'Hasta no puede ser anterior a Desde.']);
    }

    public function test_a_visit_can_last_a_single_day(): void
    {
        $this->submit($this->validData(['starts_on' => '2026-12-16', 'ends_on' => '2026-12-16']))
            ->assertRedirect()->assertSessionHasNoErrors();
    }

    /**
     * Si falta Desde, el error es de Desde: no se acusa a Hasta de ser anterior.
     */
    public function test_a_missing_start_date_is_not_blamed_on_the_end_date(): void
    {
        $this->submit($this->validData(['starts_on' => '']))
            ->assertSessionHasErrors('starts_on')
            ->assertSessionDoesntHaveErrors('ends_on');
    }

    /**
     * RF-08: uno o dos tipos, y solo del catálogo.
     */
    public function test_at_most_two_types_can_be_chosen(): void
    {
        $this->submit($this->validData(['types' => ['undergraduate', 'postgraduate', 'seminar']]))
            ->assertSessionHasErrors(['types' => 'Marca como máximo dos tipos.']);
    }

    public function test_two_types_are_accepted(): void
    {
        $this->submit($this->validData(['types' => ['undergraduate', 'seminar']]))->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_types_must_come_from_the_catalog(): void
    {
        $this->submit($this->validData(['types' => ['seminar', 'tour']]))
            ->assertSessionHasErrors(['types' => 'Elige los tipos de la lista.']);

        // "Otros" ya no es una opción.
        $this->submit($this->validData(['types' => ['other']]))
            ->assertSessionHasErrors(['types' => 'Elige los tipos de la lista.']);
    }

    /**
     * Un tipo repetido (solo posible fuera del formulario) cuenta una vez.
     */
    public function test_a_repeated_type_counts_once(): void
    {
        $this->submit($this->validData(['types' => ['seminar', 'seminar', 'undergraduate']]))->assertRedirect()->assertSessionHasNoErrors();
    }

    /**
     * RF-08: el programa de Postgrado es opcional, tanto si no se envía como si se deja en "Sin
     * especificar", que llega vacío.
     */
    public function test_postgraduate_does_not_need_a_program(): void
    {
        $this->submit($this->validData(['types' => ['postgraduate']]))->assertRedirect()->assertSessionHasNoErrors();
        $this->submit($this->validData(['types' => ['postgraduate'], 'postgraduate_program' => '']))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame([null, null], Visit::query()->pluck('postgraduate_program')->all());
    }

    public function test_the_program_must_be_one_of_the_options(): void
    {
        $this->submit($this->validData(['types' => ['postgraduate'], 'postgraduate_program' => 'bachelor']))
            ->assertSessionHasErrors(['postgraduate_program' => 'Elige un programa de la lista.']);
    }

    /**
     * "Ambos programas" es una sola elección dentro de Postgrado: no suma un tercer tipo.
     */
    public function test_both_programs_count_as_a_single_type(): void
    {
        $this->submit($this->validData(['types' => ['postgraduate', 'seminar'], 'postgraduate_program' => 'both']))
            ->assertRedirect()->assertSessionHasNoErrors();
    }

    /**
     * Sin JavaScript el programa se ve siempre y un botón de opción no se puede desmarcar: si
     * alguien elige un programa y luego no marca Postgrado, el programa se descarta en vez de
     * bloquear el formulario.
     */
    public function test_a_program_without_postgraduate_is_ignored(): void
    {
        $this->submit($this->validData(['types' => ['seminar'], 'postgraduate_program' => 'master']))
            ->assertRedirect()->assertSessionHasNoErrors();
    }

    /**
     * Los textos caben en sus columnas; el objetivo admite hasta 2000 caracteres y el correo
     * 254, el máximo que permite la norma de los correos.
     */
    #[DataProvider('lengthLimits')]
    public function test_texts_have_a_maximum_length(string $field, int $max): void
    {
        $value = fn (int $length) => $field === 'visitor_email' ? $this->emailOfLength($length) : Str::repeat('a', $length);

        $this->submit($this->validData([$field => $value($max)]))->assertRedirect()->assertSessionHasNoErrors();
        $this->submit($this->validData([$field => $value($max + 1)]))->assertSessionHasErrors($field);
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function lengthLimits(): array
    {
        return [
            'nombre' => ['visitor_name', 255],
            'correo' => ['visitor_email', 254],
            'institución' => ['origin_institution', 255],
            'objetivo' => ['purpose', 2000],
            'observación' => ['additional_note', 2000],
            'país' => ['country', 255],
            'lugar' => ['location', 255],
        ];
    }

    /**
     * RF-03: el responsable debe ser alguien que quien registra puede asignar, según
     * VisitPolicy@assign. Sin elegir a nadie, la visita queda a nombre de quien registra.
     */
    #[DataProvider('allowedResponsibles')]
    public function test_allowed_responsibles_are_accepted(string $author, ?string $responsible): void
    {
        $people = $this->people();
        $data = $responsible === null ? $this->validData() : $this->validData(['responsible_id' => $people[$responsible]->id]);

        $this->submit($data, $people[$author])->assertRedirect()->assertSessionHasNoErrors();
    }

    /**
     * @return array<string, array{string, ?string}>
     */
    public static function allowedResponsibles(): array
    {
        return [
            'docente, sin elegir' => ['ana', null],
            'docente a sí misma' => ['ana', 'ana'],
            'autoridad a sí misma' => ['dean', 'dean'],
            'autoridad a un docente' => ['dean', 'beto'],
            'administrador a un docente' => ['admin', 'ana'],
            'administrador a una autoridad' => ['admin', 'vice'],
        ];
    }

    #[DataProvider('forbiddenResponsibles')]
    public function test_other_responsibles_are_rejected(string $author, string $responsible, string $message): void
    {
        $people = $this->people();
        $id = $people[$responsible]->id ?? $responsible;

        $this->submit($this->validData(['responsible_id' => $id]), $people[$author])
            ->assertSessionHasErrors(['responsible_id' => $message]);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function forbiddenResponsibles(): array
    {
        $notAllowed = 'Elige a la persona responsable de la lista.';

        return [
            'docente a otro docente' => ['ana', 'beto', $notAllowed],
            'docente a una autoridad' => ['ana', 'dean', $notAllowed],
            'autoridad a la otra autoridad' => ['dean', 'vice', $notAllowed],
            'autoridad al administrador' => ['dean', 'admin', $notAllowed],
            'administrador a sí mismo' => ['admin', 'admin', $notAllowed],
            'cuenta desactivada' => ['admin', 'carla', $notAllowed],
            'cuenta que no existe' => ['admin', '999999', $notAllowed],
            'valor que no es una cuenta' => ['admin', 'beto; DROP TABLE users', $notAllowed],
        ];
    }

    /**
     * El administrador nunca es responsable: si no elige a nadie, se le pide hacerlo.
     */
    public function test_an_administrator_must_choose_a_responsible(): void
    {
        $this->submit($this->validData(['responsible_id' => '']), User::factory()->admin()->create())
            ->assertSessionHasErrors(['responsible_id' => 'Elige a la persona responsable.']);
    }

    /**
     * RNF-03: tras un error, el formulario vuelve con un resumen al inicio que enlaza a cada
     * campo con problemas, en el orden del formulario, y cada campo muestra su mensaje.
     */
    public function test_errors_are_summarized_and_shown_next_to_each_field(): void
    {
        $data = Arr::except($this->validData([
            'visitor_name' => '',
            'starts_on' => '2026-12-16',
            'ends_on' => '2026-12-15',
            'types' => ['postgraduate'],
            'postgraduate_program' => 'bachelor',
        ]), ['visitor_sex', 'visitor_position']);

        $this->submit($data)->assertRedirect('/visitas/registrar');
        $form = $this->html($this->get('/visitas/registrar')->getContent());

        $summary = $form->querySelector('main [data-error-summary]');
        $this->assertNotNull($summary, 'Falta el resumen de errores.');
        $this->assertSame('-1', $summary->getAttribute('tabindex'), 'El resumen recibe el foco al cargar.');
        $this->assertSame('Revisa estos 5 datos', $this->text($summary->querySelector('h2')));

        $links = [];
        foreach ($summary->querySelectorAll('a') as $link) {
            $links[$link->getAttribute('href')] = $this->text($link);
        }

        $this->assertSame([
            '#visitor_name' => 'El campo nombre de la persona visitante es obligatorio.',
            '#visitor_sex' => 'Indica si la persona visitante es hombre o mujer.',
            '#ends_on' => 'Hasta no puede ser anterior a Desde.',
            '#postgraduate-program' => 'Elige un programa de la lista.',
            '#visitor_position' => 'Indica el cargo de la persona visitante en su institución de origen.',
        ], $links);

        // Cada enlace lleva a un elemento que existe y que anuncia su propio error.
        foreach (array_keys($links) as $href) {
            $target = $form->getElementById(substr($href, 1));
            $this->assertNotNull($target, "El enlace {$href} no lleva a ningún campo.");
            $this->assertStringContainsString('-error', (string) $target->getAttribute('aria-describedby'), "{$href} no anuncia su error.");
        }

        $this->assertSame('true', $form->getElementById('visitor_name')->getAttribute('aria-invalid'));
        $this->assertSame('true', $form->getElementById('ends_on')->getAttribute('aria-invalid'));
    }

    /**
     * Los errores del convenio también se enlazan desde el resumen y se anuncian junto a su pregunta.
     *
     * @param  array<string, string>  $answers
     */
    #[DataProvider('incompleteAgreements')]
    public function test_an_incomplete_agreement_is_explained_next_to_its_question(array $answers, string $id): void
    {
        $this->submit([...Arr::except($this->validData(), 'has_agreement'), ...$answers]);
        $form = $this->html($this->get('/visitas/registrar')->getContent());

        $links = $form->querySelectorAll('main [data-error-summary] a');
        $this->assertCount(1, $links);
        $this->assertSame("#{$id}", $links[0]->getAttribute('href'));

        $error = $form->getElementById("{$id}-error");
        $this->assertSame($this->text($links[0]), $this->text($error));
        $this->assertStringContainsString("{$id}-error", (string) $form->getElementById($id)->getAttribute('aria-describedby'));
        $this->assertTrue($form->getElementById('has_agreement')->contains($error));
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function incompleteAgreements(): array
    {
        return [
            'sin responder' => [[], 'has_agreement'],
            'sin decir con quién' => [['has_agreement' => 'yes'], 'agreement_with'],
            'sin escribir cuál' => [['has_agreement' => 'yes', 'agreement_with' => 'other'], 'agreement_institution'],
        ];
    }

    public function test_there_is_no_summary_without_errors(): void
    {
        $form = $this->html($this->actingAs(User::factory()->teacher()->create())->get('/visitas/registrar')->getContent());

        $this->assertNull($form->querySelector('[data-error-summary]'));
    }

    /**
     * Tras un error no se pierde lo escrito: textos, opciones, casillas, programa y responsable.
     */
    public function test_the_entered_data_is_kept_after_an_error(): void
    {
        $people = $this->people();

        $this->submit($this->validData([
            'visitor_email' => 'rosa.contreras@',
            'visitor_sex' => 'female',
            'types' => ['postgraduate', 'seminar'],
            'postgraduate_program' => 'doctorate',
            'visitor_position' => 'other',
            'visitor_position_other' => 'Consultora independiente',
            'has_agreement' => 'yes',
            'agreement_with' => 'other',
            'agreement_institution' => 'CONAF',
            'additional_note' => 'Viene con su equipo.',
            'responsible_id' => $people['beto']->id,
        ]), $people['dean'])->assertSessionHasErrors('visitor_email');

        $form = $this->html($this->get('/visitas/registrar')->getContent());

        $this->assertSame('Rosa Contreras', $form->getElementById('visitor_name')->getAttribute('value'));
        $this->assertSame('rosa.contreras@', $form->getElementById('visitor_email')->getAttribute('value'));
        $this->assertSame('2026-12-16', $form->getElementById('ends_on')->getAttribute('value'));
        $this->assertSame('Seminario sobre manejo de bosque nativo.', $this->text($form->getElementById('purpose')));
        $this->assertSame(['female'], $this->checked($form, 'visitor_sex'));
        $this->assertSame(['postgraduate', 'seminar'], $this->checked($form, 'types[]'));
        $this->assertSame(['doctorate'], $this->checked($form, 'postgraduate_program'));
        $this->assertSame(['other'], $this->checked($form, 'visitor_position'));
        $this->assertSame('Consultora independiente', $form->getElementById('visitor_position_other')->getAttribute('value'));
        $this->assertSame(['yes'], $this->checked($form, 'has_agreement'));
        $this->assertSame(['other'], $this->checked($form, 'agreement_with'));
        $this->assertSame('CONAF', $form->getElementById('agreement_institution')->getAttribute('value'));
        $this->assertSame('Viene con su equipo.', $this->text($form->getElementById('additional_note')));
        $this->assertSame(
            (string) $people['beto']->id,
            $form->querySelector('select[name="responsible_id"] option[selected]')?->getAttribute('value'),
        );
    }

    /**
     * Correo válido del largo pedido. La parte antes de la @ admite solo 64 caracteres, así que
     * se alarga el dominio, con partes de hasta 50 letras.
     */
    private function emailOfLength(int $length): string
    {
        $email = 'rosa@example.cl';

        while (strlen($email) < $length) {
            $missing = $length - strlen($email);
            $email = str_replace('@', '@'.Str::repeat('a', min(50, $missing - 1)).'.', $email);
        }

        $this->assertSame($length, strlen($email));

        return $email;
    }

    /**
     * Una persona de cada rol, más una cuenta desactivada.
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

    /**
     * Valores marcados de un grupo de botones de opción o casillas.
     *
     * @return list<string>
     */
    private function checked(HTMLDocument $form, string $name): array
    {
        $values = [];

        foreach ($form->querySelectorAll("input[name=\"{$name}\"][checked]") as $input) {
            $values[] = $input->getAttribute('value');
        }

        return $values;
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
}
