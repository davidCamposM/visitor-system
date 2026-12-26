<?php

namespace Tests\Feature\Visits;

use App\Actions\TakeEditTurn;
use App\Actions\UpdateVisit;
use App\Domain\BrokenRule;
use App\Domain\OutdatedVisit;
use App\Domain\VisitBeingEdited;
use App\Enums\PostgraduateProgram;
use App\Models\User;
use App\Models\Visit;
use Exception;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->editor = User::factory()->admin()->create();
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

        $updated = app(UpdateVisit::class)->handle($this->editor, $this->visit, $this->visitData([
            'visitorName' => 'Rosa Contreras Pérez',
            'types' => ['undergraduate', 'seminar'],
            'postgraduateProgram' => null,
        ]), version: 1);

        $this->assertTrue($updated->is($this->visit));
        $after = $this->row();
        $this->assertSame('Rosa Contreras Pérez', $after['visitor_name']);
        $this->assertSame('2026-12-14', $after['starts_on']);
        $this->assertNull($after['postgraduate_program'], 'Sin Postgrado, el programa que tenía se borra.');
        $this->assertSame(['seminar', 'undergraduate'], $this->savedTypes());
        $this->assertSame([2, $this->editor->id, (string) now()], [$after['version'], $after['edited_by'], $after['edited_at']], 'Queda quién la editó y cuándo.');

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
     * Sin pasar por el formulario tampoco se guarda sobre una versión más nueva.
     */
    public function test_it_does_not_save_over_a_newer_version(): void
    {
        $this->visit->markAsEditedBy($this->editor)->save();

        $this->assertNothingChanges(new OutdatedVisit, []);
    }

    /**
     * Ni mientras otra persona la edita, aunque la versión sea la misma.
     */
    public function test_it_does_not_save_while_someone_else_is_editing(): void
    {
        $this->travelTo(Carbon::parse('2026-12-22 10:32', 'America/Santiago'));
        $ana = User::factory()->teacher()->create(['name' => 'Ana Docente']);
        app(TakeEditTurn::class)->handle($ana, $this->visit, Str::uuid()->toString());

        $this->assertNothingChanges(new VisitBeingEdited('Ana Docente está editando esta visita desde las 10:32.'), []);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function assertNothingChanges(Exception $expected, array $changes): void
    {
        $before = $this->row();

        $error = null;

        try {
            app(UpdateVisit::class)->handle($this->editor, $this->visit, $this->visitData(['visitorName' => 'Otro nombre', ...$changes]), version: 1);
        } catch (Exception $error) {
            // Se compara abajo.
        }

        $this->assertEquals([$expected::class, $expected->getMessage()], $error === null ? 'Cambió la visita.' : [$error::class, $error->getMessage()]);

        $this->assertSame($before, $this->row());
        $this->assertSame(['postgraduate', 'seminar'], $this->savedTypes());
    }
}
