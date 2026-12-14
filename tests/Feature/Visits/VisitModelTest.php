<?php

namespace Tests\Feature\Visits;

use App\Enums\PostgraduateProgram;
use App\Enums\Role;
use App\Enums\VisitStatus;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

        $this->assertSame([$assigned->id], $teacher->visits()->pluck('id')->all());
        $this->assertSame([$own->id], $authority->visits()->pluck('id')->all());
    }

    /**
     * Reasignación (Fase 2): la cuenta que registró la visita no cambia nunca, y la que la
     * eliminó no se puede indicar desde los datos de un formulario.
     */
    public function test_creator_and_deleter_cannot_be_set_through_form_data(): void
    {
        $visit = Visit::factory()->create();
        $creatorId = $visit->created_by;
        $other = User::factory()->create();

        $visit->update(['created_by' => $other->id, 'deleted_by' => $other->id]);

        $this->assertSame($creatorId, $visit->fresh()->created_by);
        $this->assertNull($visit->fresh()->deleted_by);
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
        $this->assertTrue(VisitType::where('code', 'seminar')->first()->visits->contains($visit));
    }

    /**
     * RF-05 y RF-07: las fechas se leen como días, y el estado y el programa como sus valores
     * del sistema; en la base de datos quedan los códigos estables.
     */
    public function test_dates_status_and_program_are_read_as_days_and_enums(): void
    {
        $visit = Visit::factory()->ofTypes('postgraduate')->create([
            'starts_on' => '2026-11-28',
            'ends_on' => '2026-12-03',
            'status' => VisitStatus::InProgress,
            'postgraduate_program' => PostgraduateProgram::Doctorate,
        ])->fresh();

        $this->assertSame('2026-11-28', $visit->starts_on->toDateString());
        $this->assertSame('2026-12-03', $visit->ends_on->toDateString());
        $this->assertSame(VisitStatus::InProgress, $visit->status);
        $this->assertSame(PostgraduateProgram::Doctorate, $visit->postgraduate_program);
        $this->assertDatabaseHas('visits', [
            'id' => $visit->id,
            'status' => 'in_progress',
            'postgraduate_program' => 'doctorate',
        ]);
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
     * Si una prueba fija solo Desde, Hasta y el estado se ajustan a esa fecha.
     */
    public function test_factory_keeps_end_date_and_status_consistent_with_a_given_start(): void
    {
        $past = Visit::factory()->create(['starts_on' => now()->subYear()->toDateString()]);
        $future = Visit::factory()->create(['starts_on' => now()->addYear()->toDateString()]);

        $this->assertTrue($past->ends_on->greaterThanOrEqualTo($past->starts_on));
        $this->assertSame(VisitStatus::Finished, $past->status);

        $this->assertTrue($future->ends_on->greaterThanOrEqualTo($future->starts_on));
        $this->assertSame(VisitStatus::Upcoming, $future->status);
    }
}
