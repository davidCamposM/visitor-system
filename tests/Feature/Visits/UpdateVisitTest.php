<?php

namespace Tests\Feature\Visits;

use App\Actions\UpdateVisit;
use App\Enums\PostgraduateProgram;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * La acción UpdateVisit cambia la visita y sus tipos en una sola transacción, y nunca cambia al
 * responsable ni a quien la registró, aunque lleguen en los datos.
 */
class UpdateVisitTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Datos como los entrega UpdateVisitRequest ya validados.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validated(array $overrides = []): array
    {
        return array_merge([
            'visitor_name' => 'Rosa Contreras Pérez',
            'visitor_sex' => 'female',
            'visitor_email' => 'rosa.contreras@example.com',
            'starts_on' => '2027-01-11',
            'ends_on' => '2027-01-15',
            'types' => ['undergraduate', 'other'],
            'origin_institution' => 'Universidad de Concepción',
            'visitor_position' => 'postdoc',
            'purpose' => 'Codirigir una tesis.',
            'country' => 'Perú',
            'location' => 'Laboratorio',
        ], $overrides);
    }

    private function storedVisit(): Visit
    {
        return Visit::factory()
            ->ofTypes('postgraduate', 'seminar')
            ->create(['visitor_name' => 'Rosa Contreras', 'postgraduate_program' => PostgraduateProgram::Master]);
    }

    public function test_it_saves_the_changes_and_replaces_the_types(): void
    {
        $visit = $this->storedVisit();

        $updated = app(UpdateVisit::class)->handle($visit, $this->validated());

        $this->assertTrue($updated->is($visit));
        $visit->refresh();
        $this->assertSame('Rosa Contreras Pérez', $visit->visitor_name);
        $this->assertNull($visit->postgraduate_program);
        $this->assertSame(['other', 'undergraduate'], $visit->types()->pluck('code')->sort()->values()->all());
    }

    /**
     * Si algo falla a mitad de camino (aquí, al guardar los tipos nuevos), la visita queda como
     * estaba: ni sus datos ni sus tipos cambian a medias.
     */
    public function test_nothing_changes_if_saving_the_types_fails(): void
    {
        $visit = $this->storedVisit();
        $before = DB::table('visits')->find($visit->id);

        DB::listen(function (QueryExecuted $query) {
            if (str_starts_with($query->sql, 'insert into `visit_visit_type`')) {
                throw new RuntimeException('Falla simulada al guardar los tipos.');
            }
        });

        try {
            app(UpdateVisit::class)->handle($visit, $this->validated());
            $this->fail('La falla simulada debía interrumpir el cambio.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Falla simulada al guardar los tipos.', $exception->getMessage());
        }

        $this->assertEquals($before, DB::table('visits')->find($visit->id));
        $this->assertSame(['postgraduate', 'seminar'], $visit->types()->pluck('code')->sort()->values()->all());
    }

    /**
     * El responsable no cambia al editar (solo el administrador lo reasigna, módulo 6), y quien
     * la registró o eliminó lo fija el sistema: aunque lleguen en los datos, se ignoran.
     */
    public function test_the_responsible_and_the_creator_never_change(): void
    {
        $visit = $this->storedVisit();
        [$responsible, $creator] = [$visit->responsible, $visit->creator];
        $intruder = User::factory()->authority()->create();

        app(UpdateVisit::class)->handle($visit, $this->validated([
            'responsible_id' => $intruder->id,
            'created_by' => $intruder->id,
            'deleted_by' => $intruder->id,
        ]));

        $visit->refresh();
        $this->assertSame('Rosa Contreras Pérez', $visit->visitor_name);
        $this->assertTrue($visit->responsible->is($responsible));
        $this->assertTrue($visit->creator->is($creator));
        $this->assertNull($visit->deleted_by);
    }
}
