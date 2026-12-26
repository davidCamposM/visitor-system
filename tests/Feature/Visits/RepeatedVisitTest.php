<?php

namespace Tests\Feature\Visits;

use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Dom\HTMLDocument;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Visits\Concerns\ReadsPages;
use Tests\TestCase;

/**
 * RF-04: una visita no se registra dos veces.
 *
 *  - Un formulario registra a lo más una visita, aunque se envíe varias veces.
 *  - Una visita idéntica a otra no se registra: se muestra la que ya está.
 *  - Si solo se parece (mismo correo y fechas que se cruzan), se pregunta antes de registrarla.
 */
class RepeatedVisitTest extends TestCase
{
    use ReadsPages, RefreshDatabase;

    private const array ROSA = [
        'visitor_name' => 'Rosa Contreras',
        'visitor_sex' => 'female',
        'visitor_email' => 'rosa@example.com',
        'starts_on' => '2026-12-14',
        'ends_on' => '2026-12-16',
        'types' => ['postgraduate', 'seminar'],
        'postgraduate_program' => 'master',
        'origin_institution' => 'Universidad Austral de Chile',
        'visitor_position' => 'other',
        'visitor_position_other' => 'Asesora',
        'has_agreement' => 'yes',
        'agreement_with' => 'other',
        'agreement_institution' => 'CONAF',
        'additional_note' => 'Viene con su equipo.',
        'purpose' => 'Seminario sobre manejo de bosque nativo.',
        'country' => 'Chile',
        'location' => 'Auditorio',
    ];

    private const string REGISTERED = 'Visita registrada: Rosa Contreras (En curso).';

    private const string SIMILAR = 'Ya existe una visita de esta persona en esas fechas';

    private const string USED_FORM = 'Con este formulario ya registraste una visita';

    private User $ana;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00'));
        $this->ana = User::factory()->teacher()->create(['name' => 'Ana Pérez']);
    }

    // ------------------------------------------------------------------ el mismo formulario, dos veces

    public function test_each_form_has_its_own_key(): void
    {
        $keys = [$this->openForm($this->ana), $this->openForm($this->ana)];

        $this->assertTrue(Str::isUuid($keys[0]));
        $this->assertTrue(Str::isUuid($keys[1]));
        $this->assertNotSame($keys[0], $keys[1]);
    }

    /**
     * Un doble clic, o enviarlo de nuevo porque la respuesta no llegó: la segunda vez confirma lo mismo.
     */
    public function test_a_form_sent_twice_registers_one_visit(): void
    {
        $key = $this->openForm($this->ana);

        foreach (['primera', 'segunda'] as $time) {
            $this->register($this->ana, key: $key)
                ->assertRedirect('/mis-visitas')
                ->assertSessionHas('status', self::REGISTERED);
            $this->assertSame(1, Visit::count(), $time);
        }

        $this->assertSame($key, Visit::sole()->form_key);
        $this->assertSame(2, DB::table('visit_visit_type')->count());
    }

    /**
     * Quien vuelve "Atrás" y cambia los datos puede querer corregir la visita o registrar otra: se pregunta,
     * y no se pierde lo escrito.
     */
    public function test_a_used_form_with_other_data_asks_first(): void
    {
        $key = $this->openForm($this->ana);
        $this->register($this->ana, key: $key);
        $registered = Visit::sole();

        $page = $this->pageAfter($this->register($this->ana, ['visitor_name' => 'Pedro Soto', 'visitor_email' => 'pedro@example.com'], $key));

        $this->assertSame(1, Visit::count());
        $this->assertSame(self::USED_FORM, $this->warningTitle($page));
        $this->assertStringContainsString('Si querías corregirla, ábrela y elige «Editar visita».', $this->warning($page));
        $this->assertSame([url("/visitas/{$registered->id}")], $this->warningLinks($page));
        $this->assertSame('Pedro Soto', $page->getElementById('visitor_name')->getAttribute('value'));

        // Si es otra, se registra con una clave nueva: la anterior ya es de la primera visita.
        $this->assertNotSame($key, $this->keyOf($page));
        $this->registerAnyway($page, $this->ana, ['visitor_name' => 'Pedro Soto', 'visitor_email' => 'pedro@example.com'])
            ->assertRedirect('/mis-visitas')
            ->assertSessionHas('status', 'Visita registrada: Pedro Soto (En curso).');
        $this->assertSame(['Rosa Contreras', 'Pedro Soto'], Visit::query()->orderBy('id')->pluck('visitor_name')->all());
    }

    /**
     * La visita que registró ese formulario se eliminó, o pasó a otra persona: no se muestra, pero se explica.
     */
    #[DataProvider('visitsOutOfReach')]
    public function test_a_used_form_does_not_show_a_visit_out_of_reach(string $what): void
    {
        $key = $this->openForm($this->ana);
        $this->register($this->ana, key: $key);
        $visit = Visit::sole();
        $what === 'eliminada'
            ? $visit->delete()
            : $visit->assignTo(User::factory()->teacher()->create())->save();

        $page = $this->pageAfter($this->register($this->ana, key: $key));

        $this->assertSame(self::USED_FORM, $this->warningTitle($page));
        $this->assertStringContainsString('Esa visita ya no está en tus listados.', $this->warning($page));
        $this->assertStringNotContainsString('Editar visita', $this->warning($page));
        $this->assertSame([], $this->warningLinks($page));

        $this->registerAnyway($page, $this->ana)->assertSessionHas('status', self::REGISTERED);
        $this->assertSame(2, Visit::withTrashed()->count());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function visitsOutOfReach(): array
    {
        return ['eliminada' => ['eliminada'], 'de otra persona' => ['de otra persona']];
    }

    /**
     * La clave vale para la cuenta que abrió el formulario: con la de otra no se llega a sus visitas.
     */
    public function test_the_key_of_another_account_reveals_nothing(): void
    {
        $key = $this->openForm($this->ana);
        $this->register($this->ana, key: $key);

        $this->register(User::factory()->teacher()->create(), key: $key)
            ->assertRedirect('/mis-visitas')
            ->assertSessionHas('status', self::REGISTERED);

        $this->assertSame([$key, $key], Visit::query()->pluck('form_key')->all());
    }

    /**
     * Solo pasa con un formulario alterado, o abierto antes de instalar esta versión: basta con enviarlo de
     * nuevo.
     */
    #[DataProvider('invalidKeys')]
    public function test_a_form_without_a_valid_key_is_sent_again(mixed $key): void
    {
        $page = $this->pageAfter($this->register($this->ana, key: $key));

        $this->assertSame(0, Visit::count());
        $error = $page->querySelector('[data-error-summary] a');
        $this->assertSame('No se pudo comprobar si la visita ya estaba registrada. Vuelve a enviar el formulario.', $this->text($error));
        $this->assertSame('#visitor_name', $error->getAttribute('href'));
        $this->assertTrue(Str::isUuid($this->keyOf($page)));

        $this->register($this->ana, key: $this->keyOf($page))->assertSessionHas('status', self::REGISTERED);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidKeys(): array
    {
        return ['sin clave' => [null], 'otro texto' => ['abc'], 'una lista' => [['a', 'b']]];
    }

    /**
     * Con errores en los datos no se registró nada, así que el formulario sigue siendo el mismo.
     */
    public function test_a_form_with_errors_keeps_its_key(): void
    {
        $key = $this->openForm($this->ana);

        $page = $this->pageAfter($this->register($this->ana, ['country' => ''], $key));

        $this->assertSame('#country', $page->querySelector('[data-error-summary] a')->getAttribute('href'));
        $this->assertSame($key, $this->keyOf($page));
        $this->assertNull($page->querySelector('[data-repeat-warning]'));
    }

    // ------------------------------------------------------------------ una visita idéntica

    /**
     * Aunque llegue desde otro formulario, otro día o de otra persona: se muestra la que ya está.
     */
    #[DataProvider('peopleWhoRepeatTheVisit')]
    public function test_an_identical_visit_is_not_registered(string $who): void
    {
        $this->register($this->ana);
        $visit = Visit::sole();
        $user = $who === 'ana' ? $this->ana : User::factory()->{$who}()->create();
        $this->travel(3)->days();

        $response = $this->register($user, ['types' => ['seminar', 'postgraduate'], 'responsible_id' => $this->ana->id]);

        $this->assertSame(1, Visit::count());
        $page = $this->pageAfter($response->assertRedirect("/visitas/{$visit->id}"));
        $this->assertSame(
            'Esta visita ya estaba registrada con los mismos datos. No se registró otra vez.',
            $this->text($page->querySelector('main [role="status"]')),
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function peopleWhoRepeatTheVisit(): array
    {
        return ['la misma docente' => ['ana'], 'una autoridad' => ['authority'], 'el administrador' => ['admin']];
    }

    /**
     * "Registrar de todas formas" es para otra visita, no para repetir la misma.
     */
    public function test_an_identical_visit_is_never_registered_anyway(): void
    {
        $this->register($this->ana);

        $this->register($this->ana, ['known_visits' => (string) Visit::sole()->id])->assertRedirect('/visitas/'.Visit::sole()->id);

        $this->assertSame(1, Visit::count());
    }

    /**
     * Una visita idéntica se encuentra aunque la persona tenga otras más recientes en esas fechas.
     */
    public function test_an_identical_visit_is_found_among_similar_ones(): void
    {
        $this->register($this->ana);
        $first = Visit::sole();
        $this->register($this->ana, ['purpose' => 'Otro', 'starts_on' => '2026-12-15', 'known_visits' => (string) $first->id]);
        $this->assertSame(2, Visit::count());

        $this->register($this->ana)->assertRedirect("/visitas/{$first->id}");

        $this->assertSame(2, Visit::count());
    }

    // ------------------------------------------------------------------ una visita parecida

    /**
     * Con cualquier dato distinto ya no es idéntica, pero es la misma persona en las mismas fechas.
     *
     * @param  array<string, mixed>  $change
     */
    #[DataProvider('similarVisits')]
    public function test_a_similar_visit_asks_first(array $change): void
    {
        $this->register($this->ana);
        $visit = Visit::sole();
        $key = $this->openForm($this->ana);

        $page = $this->pageAfter($this->register($this->ana, $change, $key)->assertRedirect('/visitas/registrar#visita-repetida'));

        $this->assertSame(1, Visit::count());
        $this->assertSame(self::SIMILAR, $this->warningTitle($page));
        $this->assertStringContainsString('No se registró lo que escribiste, pero sigue en el formulario.', $this->warning($page));
        $this->assertStringContainsString('Rosa Contreras 14 al 16 dic. 2026. Postgrado (Magíster) y Seminario. A cargo de Ana Pérez.', $this->warning($page));
        $this->assertStringNotContainsString('Editar visita', $this->warning($page));
        $this->assertSame([url("/visitas/{$visit->id}")], $this->warningLinks($page));

        // Con esta clave no se registró nada: sigue sirviendo.
        $this->assertSame($key, $this->keyOf($page));
        $this->registerAnyway($page, $this->ana, $change)->assertRedirect('/mis-visitas')->assertSessionHasNoErrors();
        $this->assertSame(2, Visit::count());
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function similarVisits(): array
    {
        return [
            'otro nombre' => [['visitor_name' => 'Rosa Contreras Pérez']],
            'otro sexo' => [['visitor_sex' => 'male']],
            'el correo en mayúsculas' => [['visitor_email' => 'ROSA@example.com']],
            'termina el día en que empieza la otra' => [['starts_on' => '2026-12-10', 'ends_on' => '2026-12-14']],
            'empieza el día en que termina la otra' => [['starts_on' => '2026-12-16', 'ends_on' => '2026-12-20']],
            'un tipo menos' => [['types' => ['postgraduate']]],
            'otro programa' => [['postgraduate_program' => 'doctorate']],
            'sin programa' => [['postgraduate_program' => '']],
            'otra institución' => [['origin_institution' => 'Universidad de Concepción']],
            'otro cargo' => [['visitor_position' => 'professor']],
            'otro cargo escrito' => [['visitor_position_other' => 'Consultora']],
            'sin convenio' => [['has_agreement' => 'no']],
            'convenio con la de origen' => [['agreement_with' => 'origin']],
            'convenio con otra institución' => [['agreement_institution' => 'INFOR']],
            'otra observación' => [['additional_note' => 'Viene sola.']],
            'sin observación' => [['additional_note' => '']],
            'otro objetivo' => [['purpose' => 'Codirigir una tesis.']],
            'otro país' => [['country' => 'Perú']],
            'otro lugar' => [['location' => 'Laboratorio']],
        ];
    }

    /**
     * Otra persona, u otras fechas: no hay nada que preguntar.
     *
     * @param  array<string, mixed>  $change
     */
    #[DataProvider('differentVisits')]
    public function test_a_different_visit_is_registered_without_asking(array $change): void
    {
        $this->register($this->ana);

        $this->register($this->ana, $change)->assertRedirect('/mis-visitas')->assertSessionHasNoErrors();

        $this->assertSame(2, Visit::count());
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function differentVisits(): array
    {
        return [
            'otro correo' => [['visitor_email' => 'rosa.contreras@example.com']],
            'termina el día antes' => [['starts_on' => '2026-12-10', 'ends_on' => '2026-12-13']],
            'empieza el día después' => [['starts_on' => '2026-12-17', 'ends_on' => '2026-12-20']],
        ];
    }

    /**
     * Los mismos datos a cargo de otra persona: puede ser un error al elegirla, o una visita compartida.
     */
    public function test_the_same_data_for_another_responsible_asks_first(): void
    {
        $dean = User::factory()->authority()->create();
        $this->register($this->ana);

        $page = $this->pageAfter($this->register($dean, ['responsible_id' => $dean->id]));

        $this->assertSame(1, Visit::count());
        $this->assertSame(self::SIMILAR, $this->warningTitle($page));
    }

    /**
     * La respuesta vale para las visitas que se mostraron. Si aparece otra después, se pregunta de nuevo.
     */
    public function test_a_similar_visit_that_was_not_shown_asks_again(): void
    {
        $this->register($this->ana);
        $page = $this->pageAfter($this->register($this->ana, ['purpose' => 'Codirigir una tesis.']));
        $this->similarVisit(['purpose' => 'Registrada mientras tanto']);

        $page = $this->pageAfter($this->registerAnyway($page, $this->ana, ['purpose' => 'Codirigir una tesis.']));

        $this->assertSame(2, Visit::count());
        $this->assertSame('Ya existen 2 visitas de esta persona en esas fechas', $this->warningTitle($page));
        $this->assertCount(2, $this->warningLinks($page));

        $this->registerAnyway($page, $this->ana, ['purpose' => 'Codirigir una tesis.'])->assertRedirect('/mis-visitas');
        $this->assertSame(3, Visit::count());
    }

    /**
     * Con un correo que se repite mucho, el aviso no llena la página, y la respuesta vale para todas.
     */
    public function test_the_warning_shows_at_most_five_visits(): void
    {
        foreach (range(10, 16) as $day) {
            $this->similarVisit(['starts_on' => "2026-12-{$day}", 'ends_on' => '2026-12-16']);
        }

        $page = $this->pageAfter($this->register($this->ana));

        $this->assertSame('Ya existen 7 visitas de esta persona en esas fechas', $this->warningTitle($page));
        // Las más recientes primero, como en los listados.
        $this->assertSame(
            Visit::query()->orderByDesc('starts_on')->limit(5)->get()->map(fn (Visit $visit) => url("/visitas/{$visit->id}"))->all(),
            $this->warningLinks($page),
        );
        $this->assertStringContainsString('Y 2 más.', $this->warning($page));

        $this->registerAnyway($page, $this->ana)->assertRedirect('/mis-visitas');
        $this->assertSame(8, Visit::count());
    }

    public function test_the_warning_only_counts_the_rest_when_there_is_one(): void
    {
        foreach (range(1, 5) as $i) {
            $this->similarVisit();
        }

        $warning = $this->warning($this->pageAfter($this->register($this->ana)));

        $this->assertStringNotContainsString('más.', $warning);
    }

    /**
     * No se pregunta por visitas que la cuenta no puede ver: revelaría que existen. Las eliminadas tampoco
     * cuentan.
     */
    public function test_it_does_not_reveal_visits_out_of_reach(): void
    {
        $beto = User::factory()->teacher()->create();
        $this->register($beto);
        $this->similarVisit()->delete();

        $this->register($this->ana)->assertRedirect('/mis-visitas')->assertSessionHas('status', self::REGISTERED);

        $this->assertSame(2, Visit::count());
    }

    /**
     * Si una de las visitas del aviso deja de estar a su alcance antes de verlo, no se muestra.
     */
    public function test_the_warning_only_shows_visits_within_reach(): void
    {
        $kept = $this->similarVisit();
        $gone = $this->similarVisit();
        $response = $this->register($this->ana);
        $gone->assignTo(User::factory()->teacher()->create())->save();

        $page = $this->pageAfter($response);

        $this->assertSame([url("/visitas/{$kept->id}")], $this->warningLinks($page));
        $this->assertSame(self::SIMILAR, $this->warningTitle($page));
    }

    /**
     * Una respuesta alterada a mano no cuenta como respuesta.
     */
    #[DataProvider('invalidAnswers')]
    public function test_an_invalid_answer_asks_again(mixed $answer): void
    {
        $this->similarVisit();

        $page = $this->pageAfter($this->register($this->ana, ['known_visits' => $answer]));

        $this->assertSame(1, Visit::count());
        $this->assertSame(self::SIMILAR, $this->warningTitle($page));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidAnswers(): array
    {
        return ['vacía' => [''], 'otro texto' => ['todas'], 'una lista' => [['1', '2']], 'otra visita' => ['999999']];
    }

    // ------------------------------------------------------------------ la página

    /**
     * El aviso va junto al botón, recibe el foco y, sin JavaScript, la dirección lleva a él.
     */
    public function test_the_warning_is_next_to_the_only_button(): void
    {
        $visit = $this->similarVisit();
        $page = $this->pageAfter($this->register($this->ana));
        $form = $page->querySelector('main form');

        $warning = $form->querySelector('section#visita-repetida[data-focus-on-load][tabindex="-1"]');
        $this->assertNotNull($warning);
        $this->assertSame($this->text($warning->querySelector('h2')), $this->text($page->getElementById($warning->getAttribute('aria-labelledby'))));

        $buttons = $form->querySelectorAll('button');
        $this->assertCount(1, $buttons);
        $this->assertSame('Registrar de todas formas', $this->text($buttons[0]));
        $this->assertSame(['known_visits', (string) $visit->id], [$buttons[0]->getAttribute('name'), $buttons[0]->getAttribute('value')]);

        $link = $warning->querySelector('a');
        $this->assertSame('_blank', $link->getAttribute('target'));
        $this->assertSame('Ver la visita del 14 al 16 dic. 2026 (se abre en otra pestaña)', $this->text($link));
    }

    public function test_the_form_has_no_warning_at_first(): void
    {
        $page = $this->html($this->actingAs($this->ana)->get('/visitas/registrar')->getContent());

        $this->assertNull($page->querySelector('[data-repeat-warning]'));
        $this->assertSame(['Registrar visita'], array_map($this->text(...), iterator_to_array($page->querySelectorAll('main form button'))));
    }

    // ------------------------------------------------------------------ la base de datos

    /**
     * La última barrera: la base no acepta dos visitas del mismo formulario. Las que no lo tienen (las
     * registradas antes) no se estorban entre sí.
     */
    public function test_the_database_accepts_one_visit_per_form(): void
    {
        $key = Str::uuid()->toString();
        Visit::factory()->count(2)->for($this->ana, 'creator')->create();
        Visit::factory()->for($this->ana, 'creator')->create(['form_key' => $key]);
        Visit::factory()->create(['form_key' => $key]);

        $this->expectException(UniqueConstraintViolationException::class);
        Visit::factory()->for($this->ana, 'creator')->create(['form_key' => $key]);
    }

    /**
     * Lo primero es apartar las dos cuentas, en orden: así dos envíos en el mismo instante se revisan uno
     * después del otro, y ninguno espera al otro para siempre.
     */
    public function test_two_registrations_at_once_take_turns(): void
    {
        $dean = User::factory()->authority()->create();
        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries) {
            $queries[] = $query;
        });

        $this->register($dean, ['responsible_id' => $this->ana->id]);

        $locks = array_values(array_filter($queries, fn (QueryExecuted $query) => str_ends_with($query->sql, 'for update')));
        $this->assertCount(1, $locks);
        $this->assertStringContainsString('from `users`', $locks[0]->sql);
        $this->assertStringContainsString('order by `id` asc', $locks[0]->sql);
        $this->assertStringContainsString("in ({$dean->id}, {$this->ana->id})", $locks[0]->toRawSql());

        $firstRead = array_find_key($queries, fn (QueryExecuted $query) => str_contains($query->sql, 'from `visits`'));
        $this->assertLessThan($firstRead, array_search($locks[0], $queries, true));
    }

    // ------------------------------------------------------------------ ayudas

    /**
     * Abre "Registrar visita" y devuelve la clave del formulario.
     */
    private function openForm(User $user): string
    {
        return $this->keyOf($this->html($this->actingAs($user)->get('/visitas/registrar')->assertOk()->getContent()));
    }

    /**
     * Envía el formulario con los datos de Rosa y estos cambios. Sin $key, es un formulario recién abierto.
     *
     * @param  array<string, mixed>  $changes
     */
    private function register(User $user, array $changes = [], mixed $key = 'nueva'): TestResponse
    {
        return $this->actingAs($user)->from('/visitas/registrar')->post('/visitas', [
            ...self::ROSA,
            'form_key' => $key === 'nueva' ? Str::uuid()->toString() : $key,
            ...$changes,
        ]);
    }

    /**
     * Aprieta "Registrar de todas formas" en la página del aviso.
     *
     * @param  array<string, mixed>  $changes
     */
    private function registerAnyway(HTMLDocument $page, User $user, array $changes = []): TestResponse
    {
        $button = $page->querySelector('main form button');
        $this->assertSame('Registrar de todas formas', $this->text($button));

        return $this->register($user, [...$changes, $button->getAttribute('name') => $button->getAttribute('value')], $this->keyOf($page));
    }

    private function pageAfter(TestResponse $response): HTMLDocument
    {
        return $this->html($this->get($response->assertRedirect()->headers->get('Location'))->assertOk()->getContent());
    }

    private function keyOf(HTMLDocument $page): string
    {
        return $page->querySelector('main form input[type="hidden"][name="form_key"]')->getAttribute('value');
    }

    private function warningTitle(HTMLDocument $page): string
    {
        return $this->text($page->querySelector('[data-repeat-warning] h2'));
    }

    private function warning(HTMLDocument $page): string
    {
        return $this->text($page->querySelector('[data-repeat-warning]'));
    }

    /**
     * @return list<string>
     */
    private function warningLinks(HTMLDocument $page): array
    {
        return array_map(
            fn ($link) => $link->getAttribute('href'),
            iterator_to_array($page->querySelectorAll('[data-repeat-warning] a'), false),
        );
    }

    /**
     * Otra visita de Rosa, a cargo de Ana y en las mismas fechas.
     *
     * @param  array<string, mixed>  $changes
     */
    private function similarVisit(array $changes = []): Visit
    {
        return Visit::factory()->for($this->ana, 'responsible')->for($this->ana, 'creator')->ofTypes('seminar')->create([
            'visitor_email' => 'rosa@example.com',
            'starts_on' => '2026-12-14',
            'ends_on' => '2026-12-16',
            ...$changes,
        ]);
    }
}
