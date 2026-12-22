<?php

namespace App\Http\Requests;

use App\Domain\VisitData;
use App\Enums\PostgraduateProgram;
use App\Enums\VisitorPosition;
use App\Enums\VisitorSex;
use App\Models\VisitType;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Datos de una visita, los mismos al registrarla y al editarla (RF-05, RF-08).
 *
 * Los permisos ya los revisó la ruta (VisitPolicy). Las reglas siguen el orden del formulario,
 * que es también el orden del resumen de errores. Los mensajes y los nombres de los campos están
 * en lang/es/validation.php.
 */
abstract class VisitRequest extends FormRequest
{
    /**
     * Las fechas llegan del calendario del navegador con este formato.
     */
    private const DATE_FORMAT = 'Y-m-d';

    protected function prepareForValidation(): void
    {
        // Un tipo repetido (solo posible fuera del formulario) cuenta una vez.
        if (is_array($this->input('types'))) {
            $this->merge(['types' => array_values(array_unique($this->input('types')))]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'visitor_name' => ['required', 'string', 'max:255'],
            // Rule::in y no Rule::enum: así el mensaje propio de lang/es/validation.php se aplica.
            'visitor_sex' => ['required', Rule::in(VisitorSex::cases())],
            'visitor_email' => ['required', 'string', 'email', 'max:255'],
            'starts_on' => ['required', 'date_format:'.self::DATE_FORMAT],
            'ends_on' => [
                'required',
                'date_format:'.self::DATE_FORMAT,
                // Si Desde falta o no es válida, ese es el error: no se acusa a Hasta.
                Rule::when($this->isDate('starts_on'), 'after_or_equal:starts_on'),
            ],
            // Con "array", "in" revisa cada tipo marcado y el error queda en "types".
            'types' => ['required', 'array', 'max:'.VisitData::MAX_TYPES, Rule::in(VisitType::query()->pluck('code'))],
            // Sin Postgrado, el programa se descarta: sin JavaScript se ve siempre y un botón de
            // opción no se puede desmarcar, así que rechazarlo dejaría el formulario sin salida.
            'postgraduate_program' => [
                Rule::excludeIf(! $this->choosesPostgraduate()),
                'required',
                Rule::in(PostgraduateProgram::cases()),
            ],
            'origin_institution' => ['required', 'string', 'max:255'],
            // También al editar una visita registrada antes de pedirlo (17-12-2026).
            'visitor_position' => ['required', Rule::in(VisitorPosition::cases())],
            // Solo con "Otro" (pedido el 18-12-2026); si no, se descarta, como el programa sin
            // Postgrado: sin JavaScript el campo se ve siempre.
            'visitor_position_other' => [
                Rule::excludeIf($this->input('visitor_position') !== VisitorPosition::Other->value),
                'required',
                'string',
                'max:100',
            ],
            'purpose' => ['required', 'string', 'max:2000'],
            'country' => ['required', 'string', 'max:255'],
            'location' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * Los datos ya validados. Los que rules() descarta (el programa sin Postgrado, el cargo escrito
     * sin "Otro") quedan vacíos.
     */
    public function visitData(): VisitData
    {
        $data = $this->validated();
        $program = $data['postgraduate_program'] ?? null;

        return new VisitData(
            visitorName: $data['visitor_name'],
            visitorSex: VisitorSex::from($data['visitor_sex']),
            visitorEmail: $data['visitor_email'],
            startsOn: CarbonImmutable::parse($data['starts_on']),
            endsOn: CarbonImmutable::parse($data['ends_on']),
            types: $data['types'],
            postgraduateProgram: $program === null ? null : PostgraduateProgram::from($program),
            originInstitution: $data['origin_institution'],
            visitorPosition: VisitorPosition::from($data['visitor_position']),
            visitorPositionOther: $data['visitor_position_other'] ?? null,
            purpose: $data['purpose'],
            country: $data['country'],
            location: $data['location'],
        );
    }

    private function choosesPostgraduate(): bool
    {
        return in_array(VisitData::POSTGRADUATE, (array) $this->input('types', []), true);
    }

    private function isDate(string $field): bool
    {
        $value = $this->input($field);
        $date = is_string($value) ? DateTimeImmutable::createFromFormat('!'.self::DATE_FORMAT, $value) : false;

        return $date !== false && $date->format(self::DATE_FORMAT) === $value;
    }
}
