<?php

namespace Tests\Feature\Visits;

use App\Actions\CreateVisit;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * La acción CreateVisit guarda la visita y sus tipos en una sola transacción, y toma al creador
 * de la cuenta que registra, nunca de los datos.
 */
class CreateVisitTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Datos como los entrega StoreVisitRequest ya validados.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validated(User $responsible, array $overrides = []): array
    {
        return array_merge([
            'visitor_name' => 'Rosa Contreras',
            'visitor_sex' => 'female',
            'visitor_email' => 'rosa.contreras@example.com',
            'starts_on' => '2026-12-14',
            'ends_on' => '2026-12-16',
            'types' => ['postgraduate', 'seminar'],
            'postgraduate_program' => 'master',
            'origin_institution' => 'Universidad Austral de Chile',
            'visitor_position' => 'researcher',
            'purpose' => 'Seminario sobre manejo de bosque nativo.',
            'country' => 'Chile',
            'location' => 'Laboratorio de Dendrología',
            'responsible_id' => $responsible->id,
        ], $overrides);
    }

    public function test_it_returns_the_saved_visit_with_its_types(): void
    {
        $teacher = User::factory()->teacher()->create();

        $visit = app(CreateVisit::class)->handle($teacher, $this->validated($teacher));

        $this->assertTrue($visit->exists);
        $this->assertTrue($visit->is(Visit::sole()));
        $this->assertSame(['postgraduate', 'seminar'], $visit->types()->pluck('code')->sort()->values()->all());
    }

    /**
     * Si algo falla a mitad de camino (aquí, al guardar los tipos), no queda una visita sin
     * tipos: se deshace todo.
     */
    public function test_nothing_is_saved_if_saving_the_types_fails(): void
    {
        $teacher = User::factory()->teacher()->create();

        DB::listen(function (QueryExecuted $query) {
            if (str_starts_with($query->sql, 'insert into `visit_visit_type`')) {
                throw new RuntimeException('Falla simulada al guardar los tipos.');
            }
        });

        try {
            app(CreateVisit::class)->handle($teacher, $this->validated($teacher));
            $this->fail('La falla simulada debía interrumpir el registro.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Falla simulada al guardar los tipos.', $exception->getMessage());
        }

        $this->assertSame(0, Visit::withTrashed()->count());
        $this->assertSame(0, DB::table('visit_visit_type')->count());
    }

    /**
     * El creador y quién eliminó los fija el sistema: aunque lleguen en los datos, se ignoran.
     */
    public function test_the_creator_is_always_the_author(): void
    {
        $author = User::factory()->authority()->create();
        $teacher = User::factory()->teacher()->create();
        $intruder = User::factory()->admin()->create();

        $visit = app(CreateVisit::class)->handle($author, $this->validated($teacher, [
            'created_by' => $intruder->id,
            'deleted_by' => $intruder->id,
        ]));

        $visit->refresh();
        $this->assertTrue($visit->creator->is($author));
        $this->assertTrue($visit->responsible->is($teacher));
        $this->assertNull($visit->deleted_by);
    }
}
