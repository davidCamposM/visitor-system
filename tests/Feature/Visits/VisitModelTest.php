<?php

namespace Tests\Feature\Visits;

use App\Enums\Agreement;
use App\Enums\PostgraduateProgram;
use App\Enums\Role;
use App\Enums\VisitorPosition;
use App\Enums\VisitorSex;
use App\Enums\VisitStatus;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VisitModelTest extends TestCase
{
    use RefreshDatabase;

    /**
     * RF-04: cada visita se asocia a un responsable y guarda la cuenta que la registró.
     */
    public function test_visit_belongs_to_its_responsible_and_to_whoever_registered_it(): void
    {
        $teacher = User::factory()->teacher()->create();
        $authority = User::factory()->authority()->create();

        $visit = Visit::factory()->for($teacher, 'responsible')->for($authority, 'creator')->create();

        $this->assertTrue($visit->responsible->is($teacher));
        $this->assertTrue($visit->creator->is($authority));
    }

    /**
     * Fase 2: el entorno propio de una cuenta son las visitas en que figura como responsable,
     * aunque las haya registrado otra cuenta.
     */
    public function test_account_visits_are_those_it_is_responsible_for(): void
    {
        $teacher = User::factory()->teacher()->create();
        $authority = User::factory()->authority()->create();

        $assigned = Visit::factory()->for($teacher, 'responsible')->for($authority, 'creator')->create();
        $own = Visit::factory()->for($authority, 'responsible')->for($authority, 'creator')->create();

        $this->assertSame([$assigned->id], Visit::query()->ownedBy($teacher)->pluck('id')->all());
        $this->assertSame([$own->id], Visit::query()->ownedBy($authority)->pluck('id')->all());
    }

    /**
     * Una visita no se llena con datos sueltos: solo con los que ya cumplen las reglas (fillFrom) y con
     * un responsable permitido (assignTo). Quién la registró o eliminó nunca viene de un formulario.
     *
     * @param  array<string, mixed>  $looseData
     */
    #[DataProvider('looseData')]
    public function test_a_visit_is_never_filled_with_loose_data(array $looseData): void
    {
        $visit = Visit::factory()->create();

        $this->expectException(MassAssignmentException::class);

        $visit->update($looseData);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function looseData(): array
    {
        return [
            'un dato del formulario' => [['ends_on' => '2020-01-01']],
            'el responsable' => [['responsible_id' => 1]],
            'quién la registró' => [['created_by' => 1]],
            'quién la eliminó' => [['deleted_by' => 1]],
        ];
    }

    /**
     * RF-08: los tipos vienen del catálogo; una visita de Postgrado guarda además su programa.
     */
    public function test_visit_has_its_types_from_the_catalog(): void
    {
        $visit = Visit::factory()
            ->ofTypes('postgraduate', 'seminar')
            ->state(['postgraduate_program' => PostgraduateProgram::Both])
            ->create();

        $this->assertEqualsCanonicalizing(['postgraduate', 'seminar'], $visit->types->pluck('code')->all());
        $this->assertSame(PostgraduateProgram::Both, $visit->fresh()->postgraduate_program);
    }

    /**
     * RF-05 y RF-08: las fechas se leen como días y el programa como su valor del sistema; en
     * la base de datos queda el código estable.
     */
    public function test_dates_and_program_are_read_as_days_and_enums(): void
    {
        $visit = Visit::factory()->ofTypes('postgraduate')->create([
            'starts_on' => '2026-11-28',
            'ends_on' => '2026-12-03',
            'postgraduate_program' => PostgraduateProgram::Doctorate,
        ])->fresh();

        $this->assertSame('2026-11-28', $visit->starts_on->toDateString());
        $this->assertSame('2026-12-03', $visit->ends_on->toDateString());
        $this->assertSame(PostgraduateProgram::Doctorate, $visit->postgraduate_program);
        $this->assertDatabaseHas('visits', ['id' => $visit->id, 'postgraduate_program' => 'doctorate']);
    }

    /**
     * RF-07: el estado no se guarda; se calcula con las fechas y el día de hoy, así que una visita avanza
     * sola de Próxima a En curso y a Finalizada.
     */
    public function test_status_follows_the_calendar_without_editing_the_visit(): void
    {
        $visit = Visit::factory()->create(['starts_on' => '2026-11-28', 'ends_on' => '2026-12-03']);

        $this->travelTo('2026-11-27 23:59');
        $this->assertSame(VisitStatus::Upcoming, $visit->fresh()->status);

        $this->travelTo('2026-11-28 00:00');
        $this->assertSame(VisitStatus::InProgress, $visit->fresh()->status);

        $this->travelTo('2026-12-03 23:59');
        $this->assertSame(VisitStatus::InProgress, $visit->fresh()->status);

        $this->travelTo('2026-12-04 00:00');
        $this->assertSame(VisitStatus::Finished, $visit->fresh()->status);
    }

    /**
     * "Hoy" es el día en Chile (America/Santiago), no en la hora universal del servidor.
     */
    public function test_today_is_the_day_in_chile(): void
    {
        $visit = Visit::factory()->create(['starts_on' => '2026-12-15', 'ends_on' => '2026-12-15']);

        // 02:00 UTC del 15 de diciembre son las 23:00 del 14 en Santiago (horario de verano).
        $this->travelTo(CarbonImmutable::parse('2026-12-15 02:00', 'UTC'));

        $this->assertSame(VisitStatus::Upcoming, $visit->fresh()->status);
    }

    /**
     * Las fechas en palabras, como se leen en los listados: el mes y el año no se repiten cuando
     * Desde y Hasta los comparten. El tercer caso es el ejemplo del diseño (RF-09).
     */
    #[DataProvider('periods')]
    public function test_dates_are_written_for_reading(string $startsOn, string $endsOn, string $expected): void
    {
        $this->assertSame($expected, (new Visit)->forceFill(['starts_on' => $startsOn, 'ends_on' => $endsOn])->period_label);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function periods(): array
    {
        return [
            'un solo día' => ['2026-12-16', '2026-12-16', '16 dic. 2026'],
            'días del mismo mes' => ['2026-12-16', '2026-12-18', '16 al 18 dic. 2026'],
            'meses distintos' => ['2026-11-28', '2026-12-03', '28 nov. al 3 dic. 2026'],
            'años distintos' => ['2026-12-28', '2027-01-03', '28 dic. 2026 al 3 ene. 2027'],
            'el mismo mes de años distintos' => ['2026-12-28', '2027-12-03', '28 dic. 2026 al 3 dic. 2027'],
        ];
    }

    /**
     * RF-08: los tipos en el orden del catálogo, con el programa junto a Postgrado si se eligió uno.
     */
    public function test_types_are_written_in_catalog_order_with_the_program(): void
    {
        $postgraduate = Visit::factory()
            ->ofTypes('seminar', 'postgraduate')
            ->create(['postgraduate_program' => PostgraduateProgram::Both]);
        $withoutProgram = Visit::factory()->ofTypes('postgraduate', 'undergraduate')->create(['postgraduate_program' => null]);

        $this->assertSame(['Postgrado (Ambos programas)', 'Seminario'], $postgraduate->type_labels);
        $this->assertSame(['Pregrado', 'Postgrado'], $withoutProgram->type_labels);
    }

    /**
     * El sexo de la persona visitante se lee como Hombre o Mujer; en la base queda su código.
     */
    public function test_visitor_sex_is_read_as_its_enum(): void
    {
        $visit = Visit::factory()->create(['visitor_sex' => VisitorSex::Female])->fresh();

        $this->assertSame(VisitorSex::Female, $visit->visitor_sex);
        $this->assertSame('Mujer', $visit->visitor_sex->label());
        $this->assertDatabaseHas('visits', ['id' => $visit->id, 'visitor_sex' => 'female']);
    }

    /**
     * El cargo de la persona visitante se lee con su nombre (Empresario/a…); en la base queda su código.
     * Las visitas registradas antes de que se pidiera no tienen cargo.
     */
    public function test_visitor_position_is_read_as_its_enum(): void
    {
        $visit = Visit::factory()->create(['visitor_position' => VisitorPosition::Businessperson])->fresh();

        $this->assertSame(VisitorPosition::Businessperson, $visit->visitor_position);
        $this->assertSame('Empresario/a', $visit->visitor_position->label());
        $this->assertDatabaseHas('visits', ['id' => $visit->id, 'visitor_position' => 'businessperson']);

        $this->assertNull(Visit::factory()->create(['visitor_position' => null])->fresh()->visitor_position);
    }

    /**
     * Cargo para leer: el de la lista o, con "Otro", el que se escribió; vacío si no se informó.
     * Lo usan el detalle y la exportación.
     */
    public function test_position_label_shows_the_written_position_for_other(): void
    {
        $label = fn (array $attributes) => Visit::factory()->make($attributes)->position_label;

        $this->assertSame('Postdoctorante', $label(['visitor_position' => VisitorPosition::Postdoc, 'visitor_position_other' => null]));
        $this->assertSame('Gerente', $label(['visitor_position' => VisitorPosition::Other, 'visitor_position_other' => 'Gerente']));
        $this->assertSame('Otro', $label(['visitor_position' => VisitorPosition::Other, 'visitor_position_other' => null]));
        $this->assertNull($label(['visitor_position' => null, 'visitor_position_other' => null]));
    }

    /**
     * El convenio se lee con su nombre; en la base queda su código. Las visitas registradas antes de
     * preguntarlo no tienen respuesta.
     */
    public function test_the_agreement_is_read_as_its_enum(): void
    {
        $visit = Visit::factory()->create(['agreement' => Agreement::Origin])->fresh();

        $this->assertSame(Agreement::Origin, $visit->agreement);
        $this->assertDatabaseHas('visits', ['id' => $visit->id, 'agreement' => 'origin']);
        $this->assertNull(Visit::factory()->create(['agreement' => null])->fresh()->agreement);
    }

    /**
     * Convenio para leer, y la institución con que es: la de origen o la que se escribió. Los usan el
     * detalle y la exportación.
     */
    public function test_the_agreement_label_says_with_which_institution(): void
    {
        $read = function (?Agreement $agreement, ?string $institution = null) {
            $visit = Visit::factory()->make(['origin_institution' => 'INFOR', 'agreement' => $agreement, 'agreement_institution' => $institution]);

            return [$visit->agreement_label, $visit->agreement_partner];
        };

        $this->assertSame(['No', null], $read(Agreement::None));
        $this->assertSame(['Sí, con su institución de origen', 'INFOR'], $read(Agreement::Origin));
        $this->assertSame(['Sí, con CONAF', 'CONAF'], $read(Agreement::Other, 'CONAF'));
        $this->assertSame([null, null], $read(null));
    }

    /**
     * Eliminación recuperable: la visita sale de las consultas habituales, pero se conserva
     * con la fecha y la cuenta que la eliminó.
     */
    public function test_deleted_visit_is_kept_with_who_deleted_it(): void
    {
        $admin = User::factory()->admin()->create();
        $visit = Visit::factory()->create();

        $visit->deleter()->associate($admin)->save();
        $visit->delete();

        $this->assertSame(0, Visit::count());

        $deleted = Visit::onlyTrashed()->findOrFail($visit->id);
        $this->assertNotNull($deleted->deleted_at);
        $this->assertTrue($deleted->deleter->is($admin));
    }

    /**
     * Las visitas de prueba cumplen las reglas del diseño: Hasta no es anterior a Desde, tienen
     * un tipo, y el programa solo aparece con Postgrado.
     */
    public function test_factory_makes_valid_visits(): void
    {
        $visit = Visit::factory()->create();

        $this->assertTrue($visit->ends_on->greaterThanOrEqualTo($visit->starts_on));
        $this->assertInstanceOf(VisitorSex::class, $visit->visitor_sex);
        $this->assertInstanceOf(VisitorPosition::class, $visit->visitor_position);
        // Con "Otro" (como enum o como texto) trae un cargo escrito; con uno de la lista, no.
        $this->assertNull(Visit::factory()->create(['visitor_position' => VisitorPosition::Professor])->visitor_position_other);
        $this->assertNotNull(Visit::factory()->create(['visitor_position' => VisitorPosition::Other])->visitor_position_other);
        $this->assertNotNull(Visit::factory()->create(['visitor_position' => 'other'])->visitor_position_other);
        // Lo mismo con el convenio: solo con otra institución trae una escrita.
        $this->assertInstanceOf(Agreement::class, $visit->agreement);
        $this->assertNull(Visit::factory()->create(['agreement' => Agreement::Origin])->agreement_institution);
        $this->assertNotNull(Visit::factory()->create(['agreement' => 'other'])->agreement_institution);
        $this->assertCount(1, $visit->types);
        $this->assertNotSame('postgraduate', $visit->types->first()->code);
        $this->assertNull($visit->postgraduate_program);
        $this->assertSame(Role::Teacher, $visit->responsible->role);
        $this->assertSame($visit->responsible_id, $visit->created_by);

        $postgraduate = Visit::factory()->ofTypes('postgraduate')->create();

        $this->assertSame(['postgraduate'], $postgraduate->types->pluck('code')->all());
        $this->assertSame(PostgraduateProgram::Master, $postgraduate->postgraduate_program);
    }

    /**
     * Si una prueba fija solo Desde, Hasta se ajusta a esa fecha.
     */
    public function test_factory_keeps_end_date_after_a_given_start(): void
    {
        $past = Visit::factory()->create(['starts_on' => now()->subYear()->toDateString()]);
        $future = Visit::factory()->create(['starts_on' => now()->addYear()->toDateString()]);

        $this->assertTrue($past->ends_on->greaterThanOrEqualTo($past->starts_on));
        $this->assertTrue($future->ends_on->greaterThanOrEqualTo($future->starts_on));
    }
}
