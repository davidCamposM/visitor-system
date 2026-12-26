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
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Visits\Concerns\BuildsVisitWorld;
use Tests\Feature\Visits\Concerns\ReadsPages;
use Tests\TestCase;

/**
 * RF-06: el detalle de una visita (/visitas/{id}), con todos sus datos. Cada cuenta abre solo las
 * visitas de su entorno (Visit::visibleTo): fuera de él recibe 403, aunque adivine la dirección.
 */
class VisitDetailTest extends TestCase
{
    use BuildsVisitWorld, ReadsPages, RefreshDatabase;

    public function test_guests_are_sent_to_the_login_screen(): void
    {
        $visit = Visit::factory()->create();

        $this->get("/visitas/{$visit->id}")->assertRedirect('/login');
    }

    /**
     * @param  list<string>  $scope
     */
    #[DataProvider('scopesOfActiveAccounts')]
    public function test_each_account_opens_only_the_visits_in_its_scope(string $who, array $scope): void
    {
        $this->actingAs($this->world()[$who]);
        $expected = $actual = [];

        foreach (Visit::all() as $visit) {
            $expected[$visit->visitor_name] = in_array($visit->visitor_name, $scope, true) ? 200 : 403;
            $actual[$visit->visitor_name] = $this->get("/visitas/{$visit->id}")->status();
        }

        $this->assertSame($expected, $actual);
    }

    /**
     * Una visita eliminada no se abre por su dirección, ni siquiera el administrador; tampoco una
     * que no existe.
     */
    public function test_deleted_and_unknown_visits_are_not_found(): void
    {
        $people = $this->world();
        $deleted = $this->visitNamed('de Ana, eliminada');

        $this->actingAs($people['ana'])->get("/visitas/{$deleted->id}")->assertNotFound();
        $this->actingAs($people['admin'])->get("/visitas/{$deleted->id}")->assertNotFound();
        $this->actingAs($people['admin'])->get('/visitas/999999')->assertNotFound();
    }

    /**
     * La dirección del formulario no se confunde con la de una visita.
     */
    public function test_the_registration_form_keeps_its_address(): void
    {
        $page = $this->html($this->actingAs(User::factory()->teacher()->create())->get('/visitas/registrar')->assertOk()->getContent());

        $this->assertSame('Registrar visita', $this->text($page->querySelector('h1')));
    }

    /**
     * Todos los datos, en el orden del formulario (RF-05), más quién la registró y cuándo.
     */
    public function test_the_page_shows_every_field_of_the_visit(): void
    {
        $this->travelTo(Carbon::parse('2026-12-15 10:00', 'America/Santiago'));
        $ana = User::factory()->teacher()->create(['name' => 'Ana Muñoz']);
        $dean = User::factory()->authority()->create(['name' => 'Diego Soto']);

        $visit = Visit::factory()
            ->for($ana, 'responsible')
            ->for($dean, 'creator')
            ->ofTypes('postgraduate', 'seminar')
            ->create([
                'visitor_name' => 'Rosa Contreras',
                'visitor_sex' => VisitorSex::Female,
                'visitor_email' => 'rosa@example.com',
                'starts_on' => '2026-12-16',
                'ends_on' => '2026-12-18',
                'postgraduate_program' => PostgraduateProgram::Doctorate,
                'origin_institution' => 'Universidad Austral de Chile',
                'visitor_position' => VisitorPosition::Postdoc,
                'agreement' => Agreement::Origin,
                'additional_note' => 'Viene con su equipo.',
                'purpose' => "Dictar un seminario.\nReunirse con el grupo de investigación.",
                'country' => 'Chile',
                'location' => 'Auditorio',
            ]);

        $page = $this->page($ana, $visit);

        $this->assertSame('Rosa Contreras', $this->text($page->querySelector('h1')));
        $this->assertStringStartsWith('Rosa Contreras | ', $page->title);
        $this->assertSame([
            'Sexo' => 'Mujer',
            'Correo electrónico' => 'rosa@example.com',
            'Fechas' => '16 al 18 dic. 2026',
            'Estado' => 'Próxima',
            'Tipo' => 'Postgrado (Doctorado) Seminario',
            'Institución de origen' => 'Universidad Austral de Chile',
            'Cargo en la institución de origen' => 'Postdoctorante',
            'Convenio con la UdeC' => 'Sí, con su institución de origen',
            'Observación adicional' => 'Viene con su equipo.',
            'Objetivo de la visita' => 'Dictar un seminario. Reunirse con el grupo de investigación.',
            'País' => 'Chile',
            'Lugar en la Facultad' => 'Auditorio',
            'Responsable' => 'Ana Muñoz (Docente)',
            'Registrada por' => 'Diego Soto, el 15 dic. 2026',
        ], $this->details($page));
    }

    /**
     * Las visitas registradas antes de que se pidiera el cargo no tienen uno: la página dice "Sin
     * informar".
     */
    public function test_the_page_tells_when_the_position_was_not_given(): void
    {
        $ana = User::factory()->teacher()->create();
        $visit = Visit::factory()->for($ana, 'responsible')->create(['visitor_position' => null]);

        $this->assertSame('Sin informar', $this->details($this->page($ana, $visit))['Cargo en la institución de origen']);
    }

    /**
     * Con "Otro", la página muestra el cargo que se escribió.
     */
    public function test_the_page_shows_the_written_position_for_other(): void
    {
        $ana = User::factory()->teacher()->create();
        $visit = Visit::factory()->for($ana, 'responsible')->create([
            'visitor_position' => VisitorPosition::Other,
            'visitor_position_other' => 'Gerente de operaciones',
        ]);

        $this->assertSame('Gerente de operaciones', $this->details($this->page($ana, $visit))['Cargo en la institución de origen']);
    }

    /**
     * El convenio se lee en una frase, con la institución si es otra. Las visitas registradas antes de
     * preguntarlo dicen "Sin informar", no "No".
     */
    public function test_the_page_tells_if_the_visit_has_an_agreement(): void
    {
        $ana = User::factory()->teacher()->create();

        foreach ([
            'No' => ['agreement' => Agreement::None],
            'Sí, con CONAF' => ['agreement' => Agreement::Other, 'agreement_institution' => 'CONAF'],
            'Sin informar' => ['agreement' => null],
        ] as $shown => $answer) {
            $visit = Visit::factory()->for($ana, 'responsible')->create($answer);

            $this->assertSame($shown, $this->details($this->page($ana, $visit))['Convenio con la UdeC']);
        }
    }

    /**
     * El objetivo y la observación conservan los saltos de línea que se escribieron, y solo esos: ninguna
     * línea en blanco de más.
     */
    public function test_long_texts_keep_their_line_breaks_and_no_others(): void
    {
        $ana = User::factory()->teacher()->create();
        $purpose = "Dictar un seminario.\nReunirse con el grupo de investigación.";
        $visit = Visit::factory()->for($ana, 'responsible')->create(['purpose' => $purpose, 'additional_note' => "Uno.\n\nDos."]);

        $this->assertSame(["Uno.\n\nDos.", $purpose], array_map(
            fn (Element $text) => $text->textContent,
            iterator_to_array($this->page($ana, $visit)->querySelectorAll('dd.whitespace-pre-line'), false),
        ));
    }

    /**
     * La observación es opcional: si no hay, la página no la nombra. "Sin informar" diría que falta algo.
     */
    public function test_the_page_does_not_mention_an_additional_note_that_was_not_written(): void
    {
        $ana = User::factory()->teacher()->create();
        $visit = Visit::factory()->for($ana, 'responsible')->create(['additional_note' => null]);

        $this->assertArrayNotHasKey('Observación adicional', $this->details($this->page($ana, $visit)));
    }

    /**
     * Si la cuenta responsable está desactivada, la página lo dice.
     */
    public function test_the_page_tells_when_the_responsible_account_is_deactivated(): void
    {
        $people = $this->world();

        $details = $this->details($this->page($people['dean'], $this->visitNamed('de Carla')));

        $this->assertSame('Carla Desactivada (Docente, cuenta desactivada)', $details['Responsable']);
    }

    /**
     * "Volver" lleva al listado donde esa persona ve la visita.
     */
    #[DataProvider('listsShowingTheVisit')]
    public function test_the_page_links_back_to_the_list_where_the_visit_appears(string $who, string $visitName, string $list, string $text): void
    {
        $people = $this->world();

        $back = $this->link($this->page($people[$who], $this->visitNamed($visitName)), $text);

        $this->assertSame(url($list), $back->getAttribute('href'));
    }

    /**
     * Quién mira, qué visita, y el listado (con el texto del enlace) donde la ve.
     *
     * @return array<string, array{string, string, string, string}>
     */
    public static function listsShowingTheVisit(): array
    {
        return [
            'docente, su visita' => ['ana', 'de Ana, registrada por el Decano', '/mis-visitas', 'Volver a Mis visitas'],
            'autoridad, su visita' => ['dean', 'del Decano', '/mis-visitas', 'Volver a Mis visitas'],
            'autoridad, visita de un docente' => ['dean', 'de Beto', '/visitas-de-docentes', 'Volver a Visitas de docentes'],
            'administrador' => ['admin', 'del Decano', '/admin/visitas', 'Volver a Todas las visitas'],
        ];
    }

    public function test_the_page_links_to_the_edit_form(): void
    {
        $visit = Visit::factory()->create();

        $edit = $this->link($this->page($visit->responsible, $visit), 'Editar visita');

        $this->assertSame(url("/visitas/{$visit->id}/editar"), $edit->getAttribute('href'));
    }

    /**
     * En los tres listados, el nombre de cada persona visitante lleva al detalle de su visita.
     */
    #[DataProvider('listPages')]
    public function test_each_list_links_its_visits_to_their_detail(string $who, string $list): void
    {
        $people = $this->world();
        $page = $this->html($this->actingAs($people[$who])->get($list)->assertOk()->getContent());

        $rows = iterator_to_array($page->querySelectorAll('main tbody tr'), false);
        $this->assertNotEmpty($rows);

        foreach ($rows as $row) {
            $link = $row->querySelector('th a');
            $this->assertNotNull($link, 'Cada fila enlaza a su visita.');
            $this->assertSame(url('/visitas/'.$this->visitNamed($this->text($link))->id), $link->getAttribute('href'));
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function listPages(): array
    {
        return [
            'Mis visitas' => ['ana', '/mis-visitas'],
            'Visitas de docentes' => ['dean', '/visitas-de-docentes'],
            'Todas las visitas' => ['admin', '/admin/visitas'],
        ];
    }

    private function page(User $user, Visit $visit): HTMLDocument
    {
        return $this->html($this->actingAs($user)->get("/visitas/{$visit->id}")->assertOk()->getContent());
    }
}
