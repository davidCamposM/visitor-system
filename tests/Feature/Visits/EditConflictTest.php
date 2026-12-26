<?php

namespace Tests\Feature\Visits;

use App\Models\User;
use App\Models\Visit;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Visits\Concerns\ReadsPages;
use Tests\TestCase;

/**
 * RF-06: nadie borra sin querer los cambios de otra persona. El formulario lleva la versión de la visita con
 * que se abrió; si mientras tanto cambió, no se guarda encima: se dice quién la cambió y qué hay guardado, y
 * se conserva lo escrito. Cubre lo que el turno no evita (EditTurnTest): el que venció y las dos pestañas.
 */
class EditConflictTest extends TestCase
{
    use ReadsPages, RefreshDatabase;

    /**
     * Los datos de la visita del formulario, como están guardados al abrirlo.
     */
    private const OPENED = [
        'visitor_name' => 'Rosa Contreras',
        'visitor_sex' => 'female',
        'visitor_email' => 'rosa@example.com',
        'starts_on' => '2026-12-16',
        'ends_on' => '2026-12-18',
        'types' => ['postgraduate', 'seminar'],
        'postgraduate_program' => 'doctorate',
        'origin_institution' => 'Universidad Austral de Chile',
        'visitor_position' => 'other',
        'visitor_position_other' => 'Gerente',
        'has_agreement' => 'yes',
        'agreement_with' => 'other',
        'agreement_institution' => 'CONAF',
        'additional_note' => 'Viene con su equipo.',
        'purpose' => 'Dictar un seminario.',
        'country' => 'Chile',
        'location' => 'Auditorio',
    ];

    private User $ana;

    private User $dean;

    private Visit $visit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-22 10:00', 'America/Santiago'));
        $this->ana = User::factory()->teacher()->create(['name' => 'Ana Docente']);
        $this->dean = User::factory()->authority()->create(['name' => 'Diego Decano']);
        $this->visit = Visit::factory()->for($this->ana, 'responsible')
            ->ofTypes(...self::OPENED['types'])
            ->create(['agreement' => 'other', ...Arr::except(self::OPENED, ['types', 'has_agreement', 'agreement_with'])]);
    }

    /**
     * Ana abrió el formulario, su turno venció y el Decano cambió la visita. Al guardar, Ana no borra ese
     * cambio: lo ve, y su formulario conserva lo que escribió.
     */
    public function test_saving_over_a_newer_version_shows_it_and_keeps_what_was_typed(): void
    {
        $this->save($this->dean, ['purpose' => 'Dictar dos seminarios.'], version: 1);
        $saved = $this->savedVisit();
        $this->travel(5)->minutes();

        $this->save($this->ana, ['location' => 'Invernadero'], version: 1)->assertRedirect($this->path('/editar'));

        $this->assertSame($saved, $this->savedVisit());
        $form = $this->form($this->ana);
        $this->assertSame('Invernadero', $form->getElementById('location')?->getAttribute('value'));
        $this->assertSame('Dictar un seminario.', $form->getElementById('purpose')?->textContent);

        $conflict = $form->querySelector('[data-edit-conflict]');
        $this->assertSame('Diego Decano cambió esta visita', $this->text($conflict?->querySelector('h2')));
        $this->assertStringContainsString('Fue el 22 dic. 2026 a las 10:00. No se guardó lo que escribiste, pero sigue en el formulario.', $this->text($conflict));
        $this->assertSame(
            ['Objetivo de la visita' => 'Dictar dos seminarios.', 'Lugar en la Facultad' => 'Auditorio'],
            $this->details($form),
        );
        $this->assertSame('-1', $conflict->getAttribute('tabindex'), 'Recibe el foco al cargar la página.');
    }

    /**
     * Después de verlo, guardar de nuevo sí reemplaza lo guardado: la decisión es de quien lo leyó.
     */
    public function test_after_seeing_the_conflict_saving_again_replaces_it(): void
    {
        $this->save($this->dean, ['purpose' => 'Dictar dos seminarios.'], version: 1);
        $this->save($this->ana, ['location' => 'Invernadero'], version: 1);
        $version = (int) $this->form($this->ana)->querySelector('input[name="version"]')->getAttribute('value');

        $this->assertSame(2, $version);
        $this->save($this->ana, ['location' => 'Invernadero'], $version)->assertSessionMissing('conflict')->assertRedirect($this->path());

        $this->assertSame(['Dictar un seminario.', 'Invernadero', 3, $this->ana->id], [
            $this->savedVisit()['purpose'], $this->savedVisit()['location'], $this->savedVisit()['version'], $this->savedVisit()['edited_by'],
        ]);
    }

    /**
     * Si la visita vuelve a cambiar mientras se lee el aviso, tampoco se guarda encima.
     */
    public function test_a_second_change_is_shown_too(): void
    {
        $this->save($this->dean, ['purpose' => 'Dictar dos seminarios.'], version: 1);
        $this->save($this->ana, ['location' => 'Invernadero'], version: 1);
        $this->form($this->ana);
        $this->travel(15)->minutes();
        $this->save($this->dean, ['purpose' => 'Dictar tres seminarios.'], version: 2)->assertRedirect($this->path());

        $this->save($this->ana, ['location' => 'Invernadero'], version: 2)->assertRedirect($this->path('/editar'));

        $this->assertSame('Dictar tres seminarios.', $this->details($this->form($this->ana))['Objetivo de la visita']);
    }

    /**
     * Un error en los datos no hace olvidar con qué versión se abrió el formulario: si no, al corregirlo se
     * guardaría encima sin aviso.
     */
    public function test_an_error_in_the_form_does_not_hide_the_conflict(): void
    {
        $this->save($this->dean, ['purpose' => 'Dictar dos seminarios.'], version: 1);

        $this->save($this->ana, ['visitor_email' => 'rosa'], version: 1)->assertSessionHasErrors('visitor_email');
        $form = $this->form($this->ana);
        $this->assertNull($form->querySelector('[data-edit-conflict]'));
        $this->assertSame('1', $form->querySelector('input[name="version"]')->getAttribute('value'));

        $this->save($this->ana, version: 1)->assertRedirect($this->path('/editar'));
        $this->assertNotNull($this->form($this->ana)->querySelector('[data-edit-conflict]'));
    }

    /**
     * Quien edita en dos ventanas también se entera: no fue otra persona.
     */
    public function test_a_change_from_another_window_of_the_same_person_says_so(): void
    {
        $this->save($this->ana, ['location' => 'Invernadero'], version: 1);
        $this->save($this->ana, ['country' => 'Perú'], version: 1);

        $form = $this->form($this->ana);
        $this->assertSame('Ya guardaste otros cambios en esta visita', $this->text($form->querySelector('[data-edit-conflict] h2')));
        $this->assertSame(['País' => 'Chile', 'Lugar en la Facultad' => 'Invernadero'], $this->details($form));
    }

    /**
     * Doble clic en "Guardar cambios": lo segundo ya está guardado, así que no hay nada que avisar.
     */
    public function test_saving_the_same_twice_is_not_a_conflict(): void
    {
        $this->save($this->ana, ['location' => 'Invernadero'], version: 1)->assertRedirect($this->path());
        $saved = $this->savedVisit();
        $this->travel(1)->minutes();

        $this->save($this->ana, ['location' => 'Invernadero'], version: 1)
            ->assertRedirect($this->path())
            ->assertSessionHas('status', 'Visita actualizada: Rosa Contreras (Finalizada).');

        $this->assertSame($saved, $this->savedVisit());
    }

    /**
     * Guardar sin cambiar nada, aunque los tipos lleguen en otro orden, no cuenta como un cambio: no le avisa
     * nada a nadie.
     */
    public function test_saving_without_changes_leaves_the_visit_as_it_was(): void
    {
        $before = $this->savedVisit();
        $this->travel(5)->minutes();

        $this->save($this->ana, ['types' => array_reverse(self::OPENED['types'])], version: 1)->assertRedirect($this->path());

        $this->assertSame($before, $this->savedVisit());
        $this->assertSame([1, null, null], [$before['version'], $before['edited_by'], $before['edited_at']]);
    }

    /**
     * Cada dato del formulario se compara y se muestra como se lee en el detalle. Los que van juntos (las
     * fechas, el tipo con su programa, el cargo, el convenio), en una sola línea.
     *
     * @param  array<string, mixed>  $change
     * @param  array<string, string>  $shown
     */
    #[DataProvider('changesOfEachField')]
    public function test_each_changed_field_is_shown_as_it_is_saved(array $change, array $shown): void
    {
        $this->save($this->dean, $change, version: 1)->assertRedirect($this->path());

        $this->save($this->ana, version: 1)->assertRedirect($this->path('/editar'));

        $this->assertSame($shown, $this->details($this->form($this->ana)));
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, string>}>
     */
    public static function changesOfEachField(): array
    {
        return [
            'nombre' => [['visitor_name' => 'Rosa Pérez'], ['Nombre de la persona visitante' => 'Rosa Pérez']],
            'sexo' => [['visitor_sex' => 'male'], ['Sexo' => 'Hombre']],
            'correo' => [['visitor_email' => 'rp@example.com'], ['Correo electrónico' => 'rp@example.com']],
            'Desde' => [['starts_on' => '2026-12-17'], ['Fechas' => '17 al 18 dic. 2026']],
            'Desde y Hasta' => [['starts_on' => '2026-12-20', 'ends_on' => '2026-12-20'], ['Fechas' => '20 dic. 2026']],
            'un tipo menos' => [['types' => ['postgraduate']], ['Tipo' => 'Postgrado (Doctorado)']],
            'otro tipo' => [['types' => ['undergraduate', 'postgraduate']], ['Tipo' => 'Pregrado y Postgrado (Doctorado)']],
            'programa' => [['postgraduate_program' => ''], ['Tipo' => 'Postgrado y Seminario']],
            'institución' => [['origin_institution' => 'INFOR'], ['Institución de origen' => 'INFOR']],
            'cargo' => [['visitor_position' => 'researcher'], ['Cargo en la institución de origen' => 'Investigador/a']],
            'cargo escrito' => [['visitor_position_other' => 'Gerenta'], ['Cargo en la institución de origen' => 'Gerenta']],
            'sin convenio' => [['has_agreement' => 'no'], ['Convenio con la UdeC' => 'No']],
            'convenio con la de origen' => [['agreement_with' => 'origin'], ['Convenio con la UdeC' => 'Sí, con su institución de origen']],
            'convenio con otra institución' => [['agreement_institution' => 'INFOR'], ['Convenio con la UdeC' => 'Sí, con INFOR']],
            'observación' => [['additional_note' => 'Viene sola.'], ['Observación adicional' => 'Viene sola.']],
            'observación borrada' => [['additional_note' => ''], ['Observación adicional' => 'Sin observación']],
            'objetivo' => [['purpose' => 'Otro.'], ['Objetivo de la visita' => 'Otro.']],
            'país' => [['country' => 'Perú'], ['País' => 'Perú']],
            'lugar' => [['location' => 'Vivero'], ['Lugar en la Facultad' => 'Vivero']],
        ];
    }

    /**
     * Sin la versión no se sabe si la visita cambió: no se guarda, y el intento siguiente muestra lo que es
     * distinto.
     */
    #[DataProvider('badVersions')]
    public function test_without_a_version_nothing_is_saved(mixed $version): void
    {
        $before = $this->savedVisit();

        $this->save($this->ana, ['location' => 'Invernadero'], $version)
            ->assertRedirect($this->path('/editar'))
            ->assertSessionHasErrors(['version' => 'No se pudo comprobar si la visita cambió. Vuelve a guardar para ver qué es distinto de lo guardado.']);

        $form = $this->form($this->ana);
        $this->assertSame('Invernadero', $form->getElementById('location')?->getAttribute('value'));
        $this->assertSame('0', $form->querySelector('input[name="version"]')->getAttribute('value'));

        $this->save($this->ana, ['location' => 'Invernadero'], version: '0');
        $this->assertSame(['Lugar en la Facultad' => 'Auditorio'], $this->details($this->form($this->ana)));
        $this->assertSame($before, $this->savedVisit());
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function badVersions(): array
    {
        return ['no llega' => [null], 'no es un número' => ['abc'], 'es una lista vacía' => [[]]];
    }

    /**
     * Una versión inventada no se toma por buena, y el aviso no nombra a nadie.
     */
    public function test_a_version_that_never_existed_is_a_conflict(): void
    {
        $this->save($this->ana, ['location' => 'Invernadero'], version: 7)->assertRedirect($this->path('/editar'));

        $this->assertSame('Auditorio', $this->savedVisit()['location']);
        $this->assertSame('La visita cambió', $this->text($this->form($this->ana)->querySelector('[data-edit-conflict] h2')));
    }

    /**
     * Al volver con "Atrás", algunos navegadores ponen lo que se escribió antes sobre los datos recién
     * cargados. Aquí borraría sin aviso el cambio de otra persona, porque la versión sí es la nueva.
     */
    public function test_the_browser_does_not_put_back_what_was_written_before(): void
    {
        $form = $this->form($this->ana)->querySelector('main form');

        $this->assertSame('off', $form->getAttribute('autocomplete'));
        $this->assertCount(0, $form->querySelectorAll('[autocomplete]:not([autocomplete="off"])'));
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function save(User $user, array $changes = [], mixed $version = null): TestResponse
    {
        return $this->actingAs($user)->from($this->path('/editar'))
            ->put($this->path(), array_filter([...self::OPENED, ...$changes, 'version' => $version], fn (mixed $value) => $value !== null));
    }

    private function form(User $user): HTMLDocument
    {
        return $this->html($this->actingAs($user)->get($this->path('/editar'))->assertOk()->getContent());
    }

    private function path(string $page = ''): string
    {
        return "/visitas/{$this->visit->id}{$page}";
    }

    /**
     * @return array<string, mixed>
     */
    private function savedVisit(): array
    {
        return (array) DB::table('visits')->find($this->visit->id);
    }
}
