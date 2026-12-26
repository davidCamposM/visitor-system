<?php

namespace Tests\Feature\Visits;

use App\Actions\CreateVisit;
use App\Domain\BrokenRule;
use App\Enums\Role;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\BuildsVisitData;
use Tests\TestCase;

/**
 * El caso de uso CreateVisit guarda la visita y sus tipos en una sola transacción. Protege las reglas
 * por sí mismo, aunque lo llame algo distinto del formulario. Las visitas repetidas las prueba
 * RepeatedVisitTest.
 */
class CreateVisitTest extends TestCase
{
    use BuildsVisitData, RefreshDatabase;

    private const string FORM_KEY = '0d4f6b1e-6c4e-4b2c-9a55-3f1f5c3a7b10';

    public function test_it_saves_the_visit_with_its_types(): void
    {
        $authority = User::factory()->authority()->create();
        $teacher = User::factory()->teacher()->create();

        $visit = app(CreateVisit::class)->handle($authority, $teacher, $this->visitData(), self::FORM_KEY);

        $this->assertTrue($visit->is(Visit::sole()));
        $this->assertDatabaseHas('visits', [
            'id' => $visit->id,
            'visitor_name' => 'Rosa Contreras',
            'visitor_sex' => 'female',
            'visitor_email' => 'rosa.contreras@example.com',
            'starts_on' => '2026-12-14',
            'ends_on' => '2026-12-16',
            'postgraduate_program' => 'master',
            'origin_institution' => 'Universidad Austral de Chile',
            'visitor_position' => 'researcher',
            'visitor_position_other' => null,
            'agreement' => 'none',
            'agreement_institution' => null,
            'additional_note' => null,
            'purpose' => 'Seminario sobre manejo de bosque nativo.',
            'country' => 'Chile',
            'location' => 'Laboratorio de Dendrología',
            'responsible_id' => $teacher->id,
            'created_by' => $authority->id,
            'form_key' => self::FORM_KEY,
            'deleted_by' => null,
        ]);
        $this->assertEqualsCanonicalizing(['postgraduate', 'seminar'], $visit->types()->pluck('code')->all());
    }

    /**
     * Si algo falla a mitad de camino (aquí, al guardar los tipos), no queda una visita sin tipos.
     */
    public function test_nothing_is_saved_if_saving_the_types_fails(): void
    {
        $teacher = User::factory()->teacher()->create();

        DB::listen(function (QueryExecuted $query) {
            if (str_starts_with($query->sql, 'insert into `visit_visit_type`')) {
                throw new RuntimeException('Falla simulada al guardar los tipos.');
            }
        });

        $this->assertNothingIsSaved(new RuntimeException('Falla simulada al guardar los tipos.'), $teacher);
    }

    /**
     * Un tipo que no está en el catálogo es un error: no se guarda la visita con un tipo de menos.
     */
    public function test_an_unknown_type_is_an_error(): void
    {
        $this->assertNothingIsSaved(
            new BrokenRule('No existe este tipo de visita: tour.'),
            User::factory()->teacher()->create(),
            ['types' => ['postgraduate', 'tour']],
        );
    }

    #[DataProvider('accountsThatReceiveNoVisits')]
    public function test_the_visit_is_only_for_an_active_teacher_or_authority(Role $role, bool $active): void
    {
        $account = User::factory()->create(['role' => $role, 'is_active' => $active]);

        $this->assertNothingIsSaved(new BrokenRule("La cuenta {$account->id} no puede recibir visitas."), $account);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function assertNothingIsSaved(RuntimeException|BrokenRule $expected, User $responsible, array $changes = []): void
    {
        try {
            app(CreateVisit::class)->handle(User::factory()->admin()->create(), $responsible, $this->visitData($changes), self::FORM_KEY);
            $this->fail('No debía registrarse la visita.');
        } catch (RuntimeException|BrokenRule $error) {
            $this->assertEquals([$expected::class, $expected->getMessage()], [$error::class, $error->getMessage()]);
        }

        $this->assertSame(0, Visit::withTrashed()->count());
        $this->assertSame(0, DB::table('visit_visit_type')->count());
    }
}
