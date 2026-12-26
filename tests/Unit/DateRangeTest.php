<?php

namespace Tests\Unit;

use App\Domain\BrokenRule;
use App\Domain\DateRange;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * El período de los filtros Desde y Hasta (RF-09): su regla y sus textos, sin formulario ni base de datos.
 */
class DateRangeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // El idioma del sistema, que en la aplicación pone Laravel.
        CarbonImmutable::setLocale('es');
    }

    /**
     * El resumen del listado y el nombre del archivo Excel dicen el período.
     */
    #[DataProvider('ranges')]
    public function test_a_range_says_its_period(?string $from, ?string $to, string $label, string $fileLabel): void
    {
        $range = $this->range($from, $to);

        $this->assertFalse($range->isEmpty());
        $this->assertSame($label, $range->label());
        $this->assertSame($fileLabel, $range->fileLabel());
    }

    /**
     * @return array<string, array{?string, ?string, string, string}>
     */
    public static function ranges(): array
    {
        return [
            'Desde y Hasta' => ['2026-12-01', '2026-12-31', 'entre el 1 dic. 2026 y el 31 dic. 2026', '2026-12-01-al-2026-12-31'],
            'un solo día' => ['2026-12-03', '2026-12-03', 'el 3 dic. 2026', '2026-12-03-al-2026-12-03'],
            'solo Desde' => ['2026-12-01', null, 'desde el 1 dic. 2026', 'desde-2026-12-01'],
            'solo Hasta' => [null, '2026-11-30', 'hasta el 30 nov. 2026', 'hasta-2026-11-30'],
        ];
    }

    public function test_a_range_without_dates_is_empty_and_has_nothing_to_say(): void
    {
        $range = new DateRange;

        $this->assertTrue($range->isEmpty());
        $this->assertNull($range->label());
        $this->assertNull($range->fileLabel());
    }

    public function test_a_range_never_ends_before_it_starts(): void
    {
        $this->expectExceptionObject(new BrokenRule('Hasta es igual o posterior a Desde.'));

        $this->range('2026-12-31', '2026-12-30');
    }

    /**
     * Cuentan los días, no las horas: Hasta a las 8:00 no es anterior a Desde a las 20:00 del mismo día.
     */
    public function test_a_range_compares_days_and_not_hours(): void
    {
        $this->assertSame('el 3 dic. 2026', $this->range('2026-12-03 20:00', '2026-12-03 08:00')->label());
    }

    private function range(?string $from, ?string $to): DateRange
    {
        return new DateRange(
            $from === null ? null : CarbonImmutable::parse($from),
            $to === null ? null : CarbonImmutable::parse($to),
        );
    }
}
