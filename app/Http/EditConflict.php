<?php

namespace App\Http;

use App\Models\User;
use App\Models\Visit;

/**
 * Lo que se guardó en una visita mientras alguien la editaba, para mostrarlo junto a su formulario (RF-06):
 * quién fue, y los datos guardados que no coinciden con los del formulario, como se leen en el detalle.
 */
final readonly class EditConflict
{
    /**
     * @param  array<string, string>  $saved  nombre del dato => lo que está guardado
     */
    private function __construct(public string $title, public ?string $when, public array $saved) {}

    /**
     * @param  list<string>  $fields  los datos que no coinciden (Visit::differencesFrom)
     */
    public static function between(Visit $visit, array $fields, User $reader): self
    {
        $when = $visit->edited_at === null
            ? null
            : "Fue el {$visit->edited_at->translatedFormat('j M Y')} a las {$visit->edited_at->format('H:i')}.";

        return new self(self::headline($visit, $reader), $when, self::savedValues($visit, $fields));
    }

    /**
     * Quién hizo el último cambio, dicho a $reader. Sin nadie, si la versión del formulario no existió.
     */
    public static function headline(Visit $visit, User $reader): string
    {
        return match (true) {
            $visit->editor === null => 'La visita cambió',
            $visit->editor->is($reader) => 'Ya guardaste otros cambios en esta visita',
            default => "{$visit->editor->name} cambió esta visita",
        };
    }

    /**
     * Los datos que van juntos (las fechas, el tipo y su programa, el cargo, el convenio) son una sola línea.
     *
     * @param  list<string>  $fields
     * @return array<string, string>
     */
    private static function savedValues(Visit $visit, array $fields): array
    {
        $rows = [
            'Nombre de la persona visitante' => [$visit->visitor_name, ['visitor_name']],
            'Sexo' => [$visit->visitor_sex->label(), ['visitor_sex']],
            'Correo electrónico' => [$visit->visitor_email, ['visitor_email']],
            'Fechas' => [$visit->period_label, ['starts_on', 'ends_on']],
            'Tipo' => [implode(' y ', $visit->type_labels), ['types', 'postgraduate_program']],
            'Institución de origen' => [$visit->origin_institution, ['origin_institution']],
            'Cargo en la institución de origen' => [$visit->position_label ?? 'Sin informar', ['visitor_position', 'visitor_position_other']],
            'Convenio con la UdeC' => [$visit->agreement_label ?? 'Sin informar', ['agreement', 'agreement_institution']],
            'Observación adicional' => [$visit->additional_note ?? 'Sin observación', ['additional_note']],
            'Objetivo de la visita' => [$visit->purpose, ['purpose']],
            'País' => [$visit->country, ['country']],
            'Lugar en la Facultad' => [$visit->location, ['location']],
        ];

        return array_map(
            fn (array $row) => $row[0],
            array_filter($rows, fn (array $row) => array_intersect($row[1], $fields) !== []),
        );
    }
}
