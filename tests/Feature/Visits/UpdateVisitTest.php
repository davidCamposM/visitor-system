<?php

namespace Tests\Feature\Visits;

use App\Actions\UpdateVisit;
use App\Domain\BrokenRule;
use App\Enums\PostgraduateProgram;
use App\Models\Visit;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\BuildsVisitData;
use Tests\TestCase;

/**
 * El caso de uso UpdateVisit cambia los datos de la visita y sus tipos en una sola transacción. No
 * cambia a la persona responsable ni a quien la registró.
 */
class UpdateVisitTest extends TestCase
{
    use BuildsVisitData, RefreshDatabase;

    private Visit $visit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->visit = Visit::factory()
            ->ofTypes('postgraduate', 'seminar')
            ->create(['visitor_name' => 'Rosa Contreras', 'postgraduate_program' => PostgraduateProgram::Master]);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(): array
    {
        return (array) DB::table('visits')->find($this->visit->id);
    }

    /**
     * @return list<string>
     */
    private function savedTypes(): array
    {
        return $this->visit->types()->orderBy('code')->pluck('code')->all();
    }

    public function test_it_saves_the_changes_and_replaces_the_types(): void
    {
        $before = $this->row();
        $this->travel(1)->hours();

        $updated = app(UpdateVisit::class)->handle($this->visit, $this->visitData([
            'visitorName' => 'Rosa Contreras Pérez',
            'types' => ['undergraduate', 'seminar'],
            'postgraduateProgram' => null,
        ]));

        $this->assertTrue($updated->is($this->visit));
        $after = $this->row();
        $this->assertSame('Rosa Contreras Pérez', $after['visitor_name']);
        $this->assertSame('2026-12-14', $after['starts_on']);
        $this->assertNull($after['postgraduate_program'], 'Sin Postgrado, el programa que tenía se borra.');
        $this->assertSame(['seminar', 'undergraduate'], $this->savedTypes());

        foreach (['responsible_id', 'created_by', 'created_at', 'deleted_at', 'deleted_by'] as $column) {
            $this->assertSame($before[$column], $after[$column], $column);
        }
    }

    /**
     * Si algo falla a mitad de camino (aquí, al guardar los tipos nuevos), la visita queda como
     * estaba: ni sus datos ni sus tipos cambian a medias.
     */
    public function test_nothing_changes_if_saving_the_types_fails(): void
    {
        DB::listen(function (QueryExecuted $query) {
            if (str_starts_with($query->sql, 'insert into `visit_visit_type`')) {
                throw new RuntimeException('Falla simulada al guardar los tipos.');
            }
        });

        $this->assertNothingChanges(new RuntimeException('Falla simulada al guardar los tipos.'), ['types' => ['postgraduate', 'undergraduate']]);
    }

    /**
     * Un tipo que no está en el catálogo es un error: la visita no pierde el que tenía.
     */
    public function test_an_unknown_type_is_an_error(): void
    {
        $this->assertNothingChanges(new BrokenRule('No existe este tipo de visita: tour.'), ['types' => ['postgraduate', 'tour']]);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function assertNothingChanges(RuntimeException|BrokenRule $expected, array $changes): void
    {
        $before = $this->row();

        try {
            app(UpdateVisit::class)->handle($this->visit, $this->visitData(['visitorName' => 'Otro nombre', ...$changes]));
            $this->fail('No debía cambiar la visita.');
        } catch (RuntimeException|BrokenRule $error) {
            $this->assertEquals([$expected::class, $expected->getMessage()], [$error::class, $error->getMessage()]);
        }

        $this->assertSame($before, $this->row());
        $this->assertSame(['postgraduate', 'seminar'], $this->savedTypes());
    }
}
