<?php

namespace App\Http\Requests;

use App\Domain\VisitData;
use App\Enums\Agreement;
use App\Enums\PostgraduateProgram;
use App\Enums\VisitorPosition;
use App\Enums\VisitorSex;
use App\Http\Requests\Concerns\ValidatesPeriod;
use App\Models\VisitType;
use Carbon\CarbonImmutable;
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
    use ValidatesPeriod;

    protected function prepareForValidation(): void
    {
        // Un tipo repetido (solo posible fuera del formulario) cuenta una vez. SORT_REGULAR también compara lo que
        // no es texto, que después rechaza la regla.
        if (is_array($this->input('types'))) {
            $this->merge(['types' => array_values(array_unique($this->input('types'), SORT_REGULAR))]);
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
            ...$this->periodRules('starts_on', 'ends_on', 'required'),
            // Con "array", "in" revisa cada tipo marcado y el error queda en "types".
            'types' => ['required', 'array', 'max:'.VisitData::MAX_TYPES, Rule::in(VisitType::query()->pluck('code'))],
            // Sin Postgrado se descarta en vez de rechazarlo: sin JavaScript el campo se ve siempre.
            'postgraduate_program' => [
                Rule::excludeIf(! $this->choosesPostgraduate()),
                'nullable',
                Rule::in(PostgraduateProgram::cases()),
            ],
            'origin_institution' => ['required', 'string', 'max:255'],
            'visitor_position' => ['required', Rule::in(VisitorPosition::cases())],
            // Sin "Otro" se descarta, por lo mismo.
            'visitor_position_other' => [
                Rule::excludeIf($this->input('visitor_position') !== VisitorPosition::Other->value),
                'required',
                'string',
                'max:100',
            ],
            // Convenio: cada pregunta depende de la anterior, y la que no corresponde se descarta también.
            'has_agreement' => ['required', Rule::in(['yes', 'no'])],
            'agreement_with' => [
                Rule::excludeIf(! $this->hasAgreement()),
                'required',
                Rule::in(Agreement::PARTNERS),
            ],
            'agreement_institution' => [
                Rule::excludeIf(! $this->hasAgreement() || $this->input('agreement_with') !== Agreement::Other->value),
                'required',
                'string',
                'max:255',
            ],
            'additional_note' => ['nullable', 'string', 'max:2000'],
            'purpose' => ['required', 'string', 'max:2000'],
            'country' => ['required', 'string', 'max:255'],
            'location' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * Quedan vacíos el programa que no se eligió, la observación que no se escribió y lo que rules() descarta.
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
            agreement: $this->hasAgreement() ? Agreement::from($data['agreement_with']) : Agreement::None,
            agreementInstitution: $data['agreement_institution'] ?? null,
            additionalNote: $data['additional_note'] ?? null,
            purpose: $data['purpose'],
            country: $data['country'],
            location: $data['location'],
        );
    }

    private function choosesPostgraduate(): bool
    {
        return in_array(VisitData::POSTGRADUATE, (array) $this->input('types', []), true);
    }

    private function hasAgreement(): bool
    {
        return $this->input('has_agreement') === 'yes';
    }
}
