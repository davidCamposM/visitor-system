<?php

namespace Database\Factories;

use App\Enums\PostgraduateProgram;
use App\Enums\VisitStatus;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Visitas para las pruebas. Por defecto: a cargo de un docente nuevo, registrada por él mismo y
 * con un tipo al azar distinto de Postgrado. Para elegir responsable o creador usa
 * `for($cuenta, 'responsible')` y `for($cuenta, 'creator')`; para los tipos, `ofTypes()`.
 *
 * @extends Factory<Visit>
 */
class VisitFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        // Hasta y el estado se calculan con las fechas finales, incluidas las que fije una prueba.
        return [
            'visitor_name' => fake()->name(),
            'visitor_email' => fake()->safeEmail(),
            'starts_on' => CarbonImmutable::instance(fake()->dateTimeBetween('-2 months', '+2 months'))->startOfDay(),
            'ends_on' => fn (array $attributes) => CarbonImmutable::parse($attributes['starts_on'])
                ->addDays(fake()->numberBetween(0, 10)),
            'status' => fn (array $attributes) => $this->statusFor(
                CarbonImmutable::parse($attributes['starts_on']),
                CarbonImmutable::parse($attributes['ends_on']),
            ),
            'postgraduate_program' => null,
            'origin_institution' => 'Universidad de '.fake()->city(),
            'purpose' => fake()->sentence(),
            'country' => fake()->country(),
            'location' => fake()->randomElement(['Auditorio', 'Sala de reuniones', 'Laboratorio', 'Vivero']),
            'responsible_id' => User::factory()->teacher(),
            'created_by' => fn (array $attributes) => $attributes['responsible_id'],
        ];
    }

    /**
     * Toda visita guardada tiene un tipo; `ofTypes()` lo reemplaza.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Visit $visit) {
            $visit->types()->attach(
                VisitType::where('code', '!=', 'postgraduate')->inRandomOrder()->value('id'),
            );
        });
    }

    /**
     * Visita con estos tipos del catálogo, por código (p. ej. `ofTypes('postgraduate', 'seminar')`).
     * Si incluyen Postgrado y no se indicó el programa, usa Magíster.
     */
    public function ofTypes(string ...$codes): static
    {
        return $this
            ->state(fn (array $attributes) => in_array('postgraduate', $codes, true)
                ? ['postgraduate_program' => $attributes['postgraduate_program'] ?? PostgraduateProgram::Master]
                : [])
            ->afterCreating(function (Visit $visit) use ($codes) {
                $visit->types()->sync(VisitType::whereIn('code', $codes)->pluck('id'));
            });
    }

    /**
     * En el sistema el estado se elige a mano (RF-07); aquí se deduce de las fechas solo para
     * que los datos de prueba sean verosímiles.
     */
    private function statusFor(CarbonImmutable $startsOn, CarbonImmutable $endsOn): VisitStatus
    {
        $today = CarbonImmutable::today();

        return match (true) {
            $startsOn->isAfter($today) => VisitStatus::Upcoming,
            $endsOn->isBefore($today) => VisitStatus::Finished,
            default => VisitStatus::InProgress,
        };
    }
}
