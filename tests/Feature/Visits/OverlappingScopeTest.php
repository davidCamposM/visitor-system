<?php

namespace Tests\Feature\Visits;

use App\Domain\DateRange;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * RF-09: el filtro de fechas muestra las visitas que se solapan total o parcialmente con el
 * período elegido, con los días límite incluidos. Se define una sola vez, en el scope
 * Visit::overlapping(), que usarán el listado y la exportación (así nunca difieren).
 */
class OverlappingScopeTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Visitas alrededor de diciembre de 2026, con nombres que dicen sus fechas.
     */
    private function visits(): void
    {
        $visit = fn (string $name, string $from, string $to) => Visit::factory()->create([
            'visitor_name' => $name,
            'starts_on' => $from,
            'ends_on' => $to,
        ]);

        $visit('termina el 30-nov', '2026-11-25', '2026-11-30');
        $visit('28-nov al 3-dic', '2026-11-28', '2026-12-03');
        $visit('solo el 1-dic', '2026-12-01', '2026-12-01');
        $visit('10 al 12-dic', '2026-12-10', '2026-12-12');
        $visit('solo el 31-dic', '2026-12-31', '2026-12-31');
        $visit('29-dic al 4-ene', '2026-12-29', '2027-01-04');
        $visit('octubre a enero', '2026-10-15', '2027-01-15');
        $visit('empieza el 1-ene', '2027-01-01', '2027-01-03');
    }

    /**
     * @return list<string>
     */
    private function filtered(?string $from, ?string $to): array
    {
        return Visit::overlapping(new DateRange(
            $from === null ? null : CarbonImmutable::parse($from),
            $to === null ? null : CarbonImmutable::parse($to),
        ))->orderBy('starts_on')->pluck('visitor_name')->all();
    }

    /**
     * El ejemplo del diseño: la visita del 28 de noviembre al 3 de diciembre aparece al filtrar
     * diciembre, porque 28-nov <= 31-dic y 3-dic >= 1-dic. También aparece en noviembre.
     */
    public function test_rf09_a_visit_crossing_the_month_appears_in_both_months(): void
    {
        $this->visits();

        $this->assertContains('28-nov al 3-dic', $this->filtered('2026-12-01', '2026-12-31'));
        $this->assertContains('28-nov al 3-dic', $this->filtered('2026-11-01', '2026-11-30'));
    }

    /**
     * Cada combinación de filtros, con los días límite incluidos.
     *
     * @param  list<string>  $expected
     */
    #[DataProvider('periods')]
    public function test_rf09_shows_the_visits_that_overlap_the_period(?string $from, ?string $to, array $expected): void
    {
        $this->visits();

        $this->assertSame($expected, $this->filtered($from, $to));
    }

    /**
     * @return array<string, array{?string, ?string, list<string>}>
     */
    public static function periods(): array
    {
        return [
            'diciembre: parciales, días límite y la que lo cubre entero' => ['2026-12-01', '2026-12-31', [
                'octubre a enero', '28-nov al 3-dic', 'solo el 1-dic', '10 al 12-dic', '29-dic al 4-ene', 'solo el 31-dic',
            ]],
            'un solo día: el 1-dic' => ['2026-12-01', '2026-12-01', ['octubre a enero', '28-nov al 3-dic', 'solo el 1-dic']],
            'entre visitas: ninguna se solapa' => ['2026-12-05', '2026-12-09', ['octubre a enero']],
            'solo Desde: las que terminan ese día o después' => ['2026-12-31', null, [
                'octubre a enero', '29-dic al 4-ene', 'solo el 31-dic', 'empieza el 1-ene',
            ]],
            'solo Hasta: las que empiezan ese día o antes' => [null, '2026-11-28', [
                'octubre a enero', 'termina el 30-nov', '28-nov al 3-dic',
            ]],
            'sin fechas: todas' => [null, null, [
                'octubre a enero', 'termina el 30-nov', '28-nov al 3-dic', 'solo el 1-dic', '10 al 12-dic',
                '29-dic al 4-ene', 'solo el 31-dic', 'empieza el 1-ene',
            ]],
        ];
    }

    /**
     * Combinado con el alcance de la cuenta, el filtro solo achica el resultado: nunca muestra
     * visitas de fuera del entorno, en ningún orden de los scopes.
     */
    public function test_rf09_the_filter_never_widens_the_scope_of_the_account(): void
    {
        $ana = User::factory()->teacher()->create();
        $beto = User::factory()->teacher()->create();
        $dean = User::factory()->authority()->create();
        $vice = User::factory()->authority()->create();

        foreach (['de Ana' => $ana, 'de Beto' => $beto, 'del Decano' => $dean, 'de la Vicedecana' => $vice] as $name => $responsible) {
            Visit::factory()->for($responsible, 'responsible')->create([
                'visitor_name' => $name, 'starts_on' => '2026-12-10', 'ends_on' => '2026-12-12',
            ]);
        }

        $december = new DateRange(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'));

        $this->assertSame(['de Ana'], Visit::visibleTo($ana)->overlapping($december)->pluck('visitor_name')->all());
        $this->assertSame(['de Ana'], Visit::overlapping($december)->visibleTo($ana)->pluck('visitor_name')->all());
        $this->assertEqualsCanonicalizing(
            ['de Ana', 'de Beto', 'del Decano'],
            Visit::overlapping($december)->visibleTo($dean)->pluck('visitor_name')->all(),
        );
    }

    /**
     * Las visitas eliminadas no aparecen, filtre quien filtre.
     */
    public function test_rf09_deleted_visits_do_not_appear(): void
    {
        Visit::factory()->create(['visitor_name' => 'eliminada', 'starts_on' => '2026-12-10', 'ends_on' => '2026-12-12'])->delete();

        $this->assertSame([], $this->filtered('2026-12-01', '2026-12-31'));
    }
}
