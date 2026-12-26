<?php

namespace Database\Factories;

use App\Enums\Agreement;
use App\Enums\PostgraduateProgram;
use App\Enums\VisitorPosition;
use App\Enums\VisitorSex;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use BackedEnum;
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
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        // Hasta se calcula con el Desde final, incluido el que fije una prueba.
        return [
            'visitor_name' => fake()->name(),
            'visitor_sex' => fake()->randomElement(VisitorSex::cases()),
            'visitor_email' => fake()->safeEmail(),
            'starts_on' => CarbonImmutable::instance(fake()->dateTimeBetween('-2 months', '+2 months'))->startOfDay(),
            'ends_on' => fn (array $attributes) => CarbonImmutable::parse($attributes['starts_on'])
                ->addDays(fake()->numberBetween(0, 10)),
            'postgraduate_program' => null,
            'origin_institution' => 'Universidad de '.fake()->city(),
            'visitor_position' => fake()->randomElement(VisitorPosition::cases()),
            // Con "Otro" se escribe el cargo; con uno de la lista, no.
            'visitor_position_other' => fn (array $attributes) => self::isOther($attributes['visitor_position'])
                ? fake()->randomElement(['Gerente de operaciones', 'Consultora independiente', 'Funcionario público'])
                : null,
            'agreement' => fake()->randomElement(Agreement::cases()),
            // Lo mismo con la institución del convenio.
            'agreement_institution' => fn (array $attributes) => self::isOther($attributes['agreement'])
                ? fake()->randomElement(['CONAF', 'Instituto Forestal', 'Universidad de Freiburg'])
                : null,
            'purpose' => fake()->sentence(),
            'country' => fake()->country(),
            'location' => fake()->randomElement(['Auditorio', 'Sala de reuniones', 'Laboratorio', 'Vivero']),
            'responsible_id' => User::factory()->teacher(),
            'created_by' => fn (array $attributes) => $attributes['responsible_id'],
        ];
    }

    /**
     * Si el cargo o el convenio, como enum o como texto, es el que se escribe.
     */
    private static function isOther(BackedEnum|string|null $choice): bool
    {
        return ($choice instanceof BackedEnum ? $choice->value : $choice) === 'other';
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
}
