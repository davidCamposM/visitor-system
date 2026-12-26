<?php

namespace Tests\Feature\Visits;

use App\Enums\Agreement;
use App\Enums\PostgraduateProgram;
use App\Enums\Role;
use App\Enums\VisitorPosition;
use App\Enums\VisitorSex;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * RF-03, RF-04 y RF-08: una visita enviada desde "Registrar visita" queda guardada completa,
 * con sus tipos, a nombre del responsable elegido y con quien la registró como creador.
 */
class RegisterVisitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Hoy es 15 de diciembre: una visita del 14 al 16 está "En curso".
        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00'));
    }

    /**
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
     * @param  array<string, mixed>  $data
     */
    private function submit(User $user, array $data): TestResponse
    {
        return $this->actingAs($user)->from('/visitas/registrar')->post('/visitas', ['form_key' => Str::uuid()->toString(), ...$data]);
    }

    public function test_a_teacher_registers_a_visit_with_every_field(): void
    {
        $teacher = User::factory()->teacher()->create();

        $this->submit($teacher, $this->validData())
            ->assertSessionHasNoErrors()
            ->assertRedirect('/mis-visitas')
            ->assertSessionHas('status', 'Visita registrada: Rosa Contreras (En curso).');

        $this->assertSame(1, Visit::count());
        $visit = Visit::first();

        $this->assertSame('Rosa Contreras', $visit->visitor_name);
        $this->assertSame(VisitorSex::Female, $visit->visitor_sex);
        $this->assertSame('rosa.contreras@example.com', $visit->visitor_email);
        $this->assertSame('2026-12-14', $visit->starts_on->toDateString());
        $this->assertSame('2026-12-16', $visit->ends_on->toDateString());
        $this->assertSame('Universidad Austral de Chile', $visit->origin_institution);
        $this->assertSame(VisitorPosition::Researcher, $visit->visitor_position);
        $this->assertNull($visit->visitor_position_other);
        $this->assertSame(Agreement::None, $visit->agreement);
        $this->assertNull($visit->agreement_institution);
        $this->assertNull($visit->additional_note);
        $this->assertSame('Seminario sobre manejo de bosque nativo.', $visit->purpose);
        $this->assertSame('Chile', $visit->country);
        $this->assertSame('Laboratorio de Dendrología', $visit->location);
        $this->assertNull($visit->postgraduate_program);
        $this->assertSame(['seminar'], $visit->types->pluck('code')->all());

        // RF-03: el docente registra a su nombre, y queda como creador.
        $this->assertTrue($visit->responsible->is($teacher));
        $this->assertTrue($visit->creator->is($teacher));
        $this->assertNull($visit->deleted_at);
        $this->assertNull($visit->deleted_by);
    }

    /**
     * Con "Otro" se guarda también el cargo escrito, sin espacios sobrantes.
     */
    public function test_other_position_is_saved_with_what_was_written(): void
    {
        $this->submit(User::factory()->teacher()->create(), $this->validData([
            'visitor_position' => 'other',
            'visitor_position_other' => '  Gerente de operaciones ',
        ]))->assertSessionHasNoErrors();

        $visit = Visit::sole();
        $this->assertSame(VisitorPosition::Other, $visit->visitor_position);
        $this->assertSame('Gerente de operaciones', $visit->visitor_position_other);
    }

    /**
     * El convenio se guarda con su institución: si es la de origen, ya está en la visita; si es otra, la
     * que se escribió, sin espacios sobrantes.
     */
    public function test_an_agreement_is_saved_with_its_institution(): void
    {
        $teacher = User::factory()->teacher()->create();

        $this->submit($teacher, $this->validData(['has_agreement' => 'yes', 'agreement_with' => 'origin']))->assertSessionHasNoErrors();
        $visit = Visit::sole();
        $this->assertSame([Agreement::Origin, null], [$visit->agreement, $visit->agreement_institution]);

        $this->submit($teacher, $this->validData([
            'visitor_email' => 'otra@example.com', 'has_agreement' => 'yes', 'agreement_with' => 'other', 'agreement_institution' => '  CONAF ',
        ]))->assertSessionHasNoErrors();
        $visit = Visit::firstWhere('visitor_email', 'otra@example.com');
        $this->assertSame([Agreement::Other, 'CONAF'], [$visit->agreement, $visit->agreement_institution]);
    }

    /**
     * La observación se guarda como se escribió, también sin convenio, sin espacios sobrantes en las puntas.
     */
    public function test_the_additional_note_is_saved(): void
    {
        $this->submit(User::factory()->teacher()->create(), $this->validData(['additional_note' => " Viene con su equipo.\nNecesita proyector. "]))
            ->assertSessionHasNoErrors();

        $this->assertSame("Viene con su equipo.\nNecesita proyector.", Visit::sole()->additional_note);
    }

    /**
     * El responsable es quien se eligió; el creador, quien registró. Así la autoridad o el
     * administrador pueden registrar en el entorno de otra persona.
     */
    public function test_an_authority_registers_a_visit_for_a_teacher(): void
    {
        $authority = User::factory()->authority()->create();
        $teacher = User::factory()->teacher()->create();

        $this->submit($authority, $this->validData(['responsible_id' => $teacher->id]))->assertRedirect('/visitas-de-docentes');

        $visit = Visit::sole();
        $this->assertTrue($visit->responsible->is($teacher));
        $this->assertTrue($visit->creator->is($authority));
    }

    public function test_an_administrator_registers_a_visit_for_an_authority(): void
    {
        $admin = User::factory()->admin()->create();
        $authority = User::factory()->authority()->create();

        $this->submit($admin, $this->validData(['responsible_id' => $authority->id]))->assertRedirect('/admin/visitas');

        $visit = Visit::sole();
        $this->assertTrue($visit->responsible->is($authority));
        $this->assertTrue($visit->creator->is($admin));
    }

    /**
     * RF-08: dos tipos, uno de ellos Postgrado con su programa.
     */
    public function test_two_types_and_the_program_are_saved(): void
    {
        $this->submit(User::factory()->teacher()->create(), $this->validData([
            'types' => ['postgraduate', 'seminar'],
            'postgraduate_program' => 'doctorate',
        ]))->assertRedirect('/mis-visitas');

        $visit = Visit::sole();
        $this->assertSame(['postgraduate', 'seminar'], $visit->types->pluck('code')->sort()->values()->all());
        $this->assertSame(PostgraduateProgram::Doctorate, $visit->postgraduate_program);
    }

    /**
     * Un programa sin Postgrado no se guarda.
     */
    public function test_a_program_without_postgraduate_is_not_saved(): void
    {
        $this->submit(User::factory()->teacher()->create(), $this->validData([
            'types' => ['seminar'],
            'postgraduate_program' => 'master',
        ]))->assertRedirect('/mis-visitas');

        $this->assertNull(Visit::sole()->postgraduate_program);
    }

    /**
     * Un tipo repetido se guarda una vez (la tabla de tipos no admite duplicados).
     */
    public function test_a_repeated_type_is_saved_once(): void
    {
        $this->submit(User::factory()->teacher()->create(), $this->validData(['types' => ['seminar', 'seminar']]))
            ->assertRedirect('/mis-visitas');

        $this->assertSame(['seminar'], Visit::sole()->types->pluck('code')->all());
    }

    /**
     * Con un error de validación no se guarda nada; tampoco si el responsable no está
     * permitido (RF-03), aunque el resto de los datos sea correcto.
     */
    public function test_nothing_is_saved_when_the_data_is_rejected(): void
    {
        $ana = User::factory()->teacher()->create();
        $beto = User::factory()->teacher()->create();

        $this->submit($ana, $this->validData(['ends_on' => '2026-12-13']))->assertSessionHasErrors('ends_on');
        $this->submit($ana, $this->validData(['responsible_id' => $beto->id]))->assertSessionHasErrors('responsible_id');

        $this->assertSame(0, Visit::withTrashed()->count());
        $this->assertSame(0, DB::table('visit_visit_type')->count());
    }

    /**
     * Tras registrar, se vuelve al listado donde aparece la visita: ahí se ve la visita nueva y se
     * confirma el registro una sola vez, con un aviso que anuncia el lector de pantalla.
     */
    #[DataProvider('registrations')]
    public function test_the_list_that_shows_the_visit_confirms_the_registration_once(
        Role $role,
        ?Role $responsibleRole,
        string $list,
    ): void {
        $user = User::factory()->create(['role' => $role]);
        $responsible = $responsibleRole ? User::factory()->create(['role' => $responsibleRole]) : $user;

        $this->submit($user, $this->validData(['responsible_id' => $responsible->id]))->assertRedirect($list);

        $page = $this->page($list);
        $this->assertSame('Visita registrada: Rosa Contreras (En curso).', $this->confirmation($page));
        $this->assertStringContainsString('Rosa Contreras', $page->querySelector('main tbody')?->textContent ?? '');

        $this->assertNull($this->confirmation($this->page($list)), 'La confirmación se muestra una sola vez.');
    }

    /**
     * Quién registra, para quién (null: para sí) y el listado donde aparece la visita.
     *
     * @return array<string, array{Role, ?Role, string}>
     */
    public static function registrations(): array
    {
        return [
            'docente, para sí' => [Role::Teacher, null, '/mis-visitas'],
            'autoridad, para sí' => [Role::Authority, null, '/mis-visitas'],
            'autoridad, para un docente' => [Role::Authority, Role::Teacher, '/visitas-de-docentes'],
            'administrador, para un docente' => [Role::Admin, Role::Teacher, '/admin/visitas'],
            'administrador, para una autoridad' => [Role::Admin, Role::Authority, '/admin/visitas'],
        ];
    }

    private function page(string $url): HTMLDocument
    {
        return HTMLDocument::createFromString($this->get($url)->assertOk()->getContent(), LIBXML_NOERROR);
    }

    /**
     * Texto del aviso de confirmación de la página, o null si no hay aviso.
     */
    private function confirmation(HTMLDocument $page): ?string
    {
        $status = $page->querySelector('main [role="status"]');

        return $status ? trim($status->textContent) : null;
    }
}
