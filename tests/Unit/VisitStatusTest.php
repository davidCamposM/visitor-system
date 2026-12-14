<?php

namespace Tests\Unit;

use App\Enums\VisitStatus;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class VisitStatusTest extends TestCase
{
    /**
     * RF-07: los tres estados, con su nombre en español.
     */
    public function test_each_status_has_a_spanish_label(): void
    {
        $this->assertSame('Próxima', VisitStatus::Upcoming->label());
        $this->assertSame('En curso', VisitStatus::InProgress->label());
        $this->assertSame('Finalizada', VisitStatus::Finished->label());
    }

    /**
     * Códigos estables (sirven, por ejemplo, para un filtro en la dirección de la página), en
     * el orden en que avanza una visita.
     */
    public function test_each_status_has_a_stable_english_code_in_order(): void
    {
        $this->assertSame(
            ['upcoming', 'in_progress', 'finished'],
            array_column(VisitStatus::cases(), 'value'),
        );
    }

    /**
     * RF-07 (cambiado el 14-12-2026): el estado se calcula con las fechas. Hoy es 14-12-2026;
     * Desde y Hasta cuentan como días de la visita.
     */
    #[DataProvider('dates')]
    public function test_status_is_calculated_from_the_dates(string $startsOn, string $endsOn, VisitStatus $expected): void
    {
        $this->assertSame(
            $expected,
            VisitStatus::forDates(
                CarbonImmutable::parse($startsOn),
                CarbonImmutable::parse($endsOn),
                today: CarbonImmutable::parse('2026-12-14 09:30'),
            ),
        );
    }

    /**
     * @return array<string, array{string, string, VisitStatus}>
     */
    public static function dates(): array
    {
        return [
            'empieza mañana' => ['2026-12-15', '2026-12-20', VisitStatus::Upcoming],
            'empieza hoy' => ['2026-12-14', '2026-12-20', VisitStatus::InProgress],
            'de un solo día, hoy' => ['2026-12-14', '2026-12-14', VisitStatus::InProgress],
            'hoy está entre Desde y Hasta' => ['2026-12-10', '2026-12-20', VisitStatus::InProgress],
            'termina hoy' => ['2026-12-10', '2026-12-14', VisitStatus::InProgress],
            'terminó ayer' => ['2026-12-10', '2026-12-13', VisitStatus::Finished],
        ];
    }
}
