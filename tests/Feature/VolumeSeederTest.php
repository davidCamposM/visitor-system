<?php

namespace Tests\Feature;

use App\Enums\Agreement;
use App\Enums\Role;
use App\Enums\VisitorPosition;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\VolumeSeeder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * RNF-05: el volumen de prueba con el que se mide el rendimiento. Aquí se revisa con pocas visitas cómo es,
 * que cargarlo de nuevo lo reemplaza y que quitarlo no toca nada más; ListPerformanceTest lo carga completo
 * (20.000 visitas) y mide los listados.
 */
class VolumeSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-15 10:00');
    }

    private function load(int $visits = 600): void
    {
        $this->app->make(VolumeSeeder::class)->run($visits);
    }

    /**
     * @return Builder<User>
     */
    private function volumeAccounts(): Builder
    {
        return User::query()->where('email', 'like', 'volumen-%@example.com');
    }

    /**
     * Lo que identifica a cada visita, para comparar dos cargas.
     *
     * @return list<string>
     */
    private function fingerprint(): array
    {
        return Visit::withTrashed()
            ->join('users', 'users.id', '=', 'visits.responsible_id')
            ->orderBy('visits.id')
            ->get(['visitor_name', 'starts_on', 'ends_on', 'users.email'])
            ->map(fn (Visit $visit) => "{$visit->visitor_name}|{$visit->starts_on->toDateString()}|{$visit->ends_on->toDateString()}|{$visit->email}")
            ->all();
    }

    /**
     * Mensaje con el que $action se negó. Si no se negó, la prueba falla. (No se usa fail()
     * dentro de un try: su excepción también es RuntimeException y se atraparía a sí misma.)
     */
    private function refusal(callable $action): string
    {
        try {
            $action();
        } catch (RuntimeException $exception) {
            return $exception->getMessage();
        }

        $this->fail('Debió negarse.');
    }

    public function test_rnf05_the_volume_has_its_own_accounts_that_nobody_can_use_to_sign_in(): void
    {
        $this->load();

        $accounts = $this->volumeAccounts()->get();

        $this->assertCount(50, $accounts);
        $this->assertSame(48, $accounts->where('role', Role::Teacher)->count());
        $this->assertSame(2, $accounts->where('role', Role::Authority)->count());
        $this->assertSame(3, $accounts->where('is_active', false)->count(), 'Hay docentes con la cuenta desactivada.');

        $teacher = $accounts->firstWhere('is_active', true);
        $this->post('/login', ['email' => $teacher->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_rnf05_the_volume_looks_like_ten_years_of_visits(): void
    {
        $this->load(2000);

        $visits = Visit::withTrashed()->with(['types', 'responsible', 'creator'])->get();
        $accounts = $this->volumeAccounts()->pluck('id');

        $this->assertCount(2000, $visits);

        // De hace 10 años a 6 meses adelante: finalizadas, en curso y próximas.
        $this->assertTrue($visits->min('starts_on')->gte(today()->subYears(10)));
        $this->assertTrue($visits->max('starts_on')->lte(today()->addMonths(6)));
        $this->assertTrue($visits->every(fn (Visit $visit) => $visit->ends_on->gte($visit->starts_on)));
        $this->assertTrue($visits->contains(fn (Visit $visit) => $visit->ends_on->lt(today())));
        $this->assertTrue($visits->contains(fn (Visit $visit) => $visit->starts_on->lte(today()) && $visit->ends_on->gte(today())));
        $this->assertTrue($visits->contains(fn (Visit $visit) => $visit->starts_on->gt(today())));

        // La mayoría dura pocos días, pero hay estadías largas, que son las que más coinciden con
        // cualquier período.
        $long = $visits->filter(fn (Visit $visit) => $visit->starts_on->diffInDays($visit->ends_on) > 30)->count();
        $this->assertGreaterThan(20, $long);
        $this->assertLessThan(200, $long);

        // Uno o dos tipos; el programa, solo con Postgrado.
        $this->assertTrue($visits->every(fn (Visit $visit) => in_array($visit->types->count(), [1, 2], true)));
        $this->assertTrue($visits->contains(fn (Visit $visit) => $visit->types->count() === 2));
        $this->assertTrue($visits->every(fn (Visit $visit) => $visit->types->contains('code', 'postgraduate') === ($visit->postgraduate_program !== null)));

        // Cada persona visitante tiene un cargo de la lista, y hay de todos.
        $this->assertTrue($visits->every(fn (Visit $visit) => $visit->visitor_position !== null));
        $this->assertCount(count(VisitorPosition::cases()), $visits->pluck('visitor_position')->unique());
        $this->assertTrue($visits->every(fn (Visit $visit) => ($visit->visitor_position === VisitorPosition::Other) === ($visit->visitor_position_other !== null)));

        // Cada una dice si tiene convenio, y las hay de todos los casos.
        $this->assertTrue($visits->every(fn (Visit $visit) => $visit->agreement !== null));
        $this->assertCount(count(Agreement::cases()), $visits->pluck('agreement')->unique());
        $this->assertTrue($visits->every(fn (Visit $visit) => ($visit->agreement === Agreement::Other) === ($visit->agreement_institution !== null)));

        // Algunas tienen una observación.
        $this->assertCount(2, $visits->countBy(fn (Visit $visit) => $visit->additional_note === null ? 'sin' : 'con'));

        // Responsables y creadores del volumen; algunas las registró una autoridad para un docente.
        $this->assertTrue($visits->every(fn (Visit $visit) => $accounts->contains($visit->responsible_id) && $accounts->contains($visit->created_by)));
        $this->assertTrue($visits->contains(fn (Visit $visit) => $visit->creator->role === Role::Authority && $visit->responsible->role === Role::Teacher));

        // Unas pocas eliminadas, cada una con quién la eliminó.
        $deleted = $visits->filter->trashed();
        $this->assertGreaterThan(10, $deleted->count());
        $this->assertLessThan(100, $deleted->count());
        $this->assertTrue($deleted->every(fn (Visit $visit) => $accounts->contains($visit->deleted_by)));

        // El reparto es desigual, como en la realidad: alguien concentra muchas más visitas.
        $perAccount = $visits->countBy('responsible_id');
        $this->assertGreaterThan(4 * $perAccount->median(), $perAccount->max());
    }

    public function test_rnf05_the_volume_is_the_same_every_time(): void
    {
        $this->load(300);
        $first = $this->fingerprint();

        $this->load(300);

        $this->assertSame($first, $this->fingerprint(), 'Cada carga da los mismos datos, para que las mediciones se puedan repetir.');
    }

    public function test_rnf05_loading_again_replaces_the_volume_and_keeps_everything_else(): void
    {
        $other = Visit::factory()->create(['visitor_name' => 'Visita que no es del volumen']);

        $this->load(300);
        $this->load(300);

        $this->assertSame(50, $this->volumeAccounts()->count());
        $this->assertSame(301, Visit::withTrashed()->count());
        $this->assertTrue($other->fresh()->responsible->is($other->responsible));
        $this->assertSame(1, DB::table('visit_visit_type')->where('visit_id', $other->id)->count());
    }

    public function test_rnf05_remove_deletes_only_the_volume(): void
    {
        $other = Visit::factory()->create(['visitor_name' => 'Visita que no es del volumen']);
        $this->load(300);

        $sessions = fn (?int $user) => DB::table('sessions')->insert([
            'id' => fake()->uuid(), 'user_id' => $user, 'ip_address' => '127.0.0.1', 'user_agent' => 'prueba',
            'payload' => '', 'last_activity' => now()->timestamp,
        ]);
        $sessions($this->volumeAccounts()->value('id'));
        $sessions($other->responsible_id);
        $sessions(null);

        VolumeSeeder::remove();

        $this->assertSame(0, $this->volumeAccounts()->count());
        $this->assertSame([$other->id], Visit::withTrashed()->pluck('id')->all());
        $this->assertSame([$other->id], DB::table('visit_visit_type')->pluck('visit_id')->unique()->values()->all());
        $this->assertEqualsCanonicalizing([$other->responsible_id, null], DB::table('sessions')->pluck('user_id')->all());
    }

    public function test_rnf05_remove_changes_nothing_if_someone_else_registered_a_visit_for_a_volume_account(): void
    {
        $this->load(300);
        $teacher = $this->volumeAccounts()->where('role', Role::Teacher)->first();
        $admin = User::factory()->admin()->create();
        Visit::factory()->for($teacher, 'responsible')->for($admin, 'creator')->create();

        $refusal = $this->refusal(fn () => VolumeSeeder::remove());

        $this->assertStringContainsString('reasígnalas o elimínalas', $refusal);

        $this->assertSame(50, $this->volumeAccounts()->count());
        $this->assertSame(301, Visit::withTrashed()->count());
    }

    public function test_rnf05_the_volume_is_never_loaded_or_removed_in_production(): void
    {
        $this->app['env'] = 'production';

        foreach (['cargar' => fn () => $this->load(10), 'quitar' => fn () => VolumeSeeder::remove()] as $action => $run) {
            $this->assertStringContainsString('producción', $this->refusal($run), "Debió negarse a {$action} el volumen en producción.");
        }

        $this->assertSame(0, User::count());
        $this->assertSame(0, Visit::withTrashed()->count());
    }
}
