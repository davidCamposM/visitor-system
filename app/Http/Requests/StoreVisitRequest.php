<?php

namespace App\Http\Requests;

use App\Enums\PostgraduateProgram;
use App\Enums\VisitorSex;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use Closure;
use DateTimeImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Datos de "Registrar visita" (RF-03, RF-05, RF-08).
 *
 * El permiso para registrar ya lo revisó la ruta (VisitPolicy@create). A quién se puede asignar
 * la visita lo decide VisitPolicy@assign: aquí solo se le pregunta. Las reglas siguen el orden
 * del formulario, que es también el orden del resumen de errores. Los mensajes y los nombres de
 * los campos están en lang/es/validation.php.
 */
class StoreVisitRequest extends FormRequest
{
    /**
     * Tipo que exige elegir un programa (RF-08).
     */
    private const POSTGRADUATE = 'postgraduate';

    /**
     * Las fechas llegan del calendario del navegador con este formato.
     */
    private const DATE_FORMAT = 'Y-m-d';

    protected function prepareForValidation(): void
    {
        // Sin nada que elegir (el docente, o una autoridad sin docentes), la visita queda a
        // nombre de quien la registra. Si alguien elige, se valida lo que eligió.
        $this->mergeIfMissing(['responsible_id' => $this->user()->id]);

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
            'types' => ['required', 'array', 'max:2', Rule::in(VisitType::query()->pluck('code'))],
            // Sin Postgrado, el programa se descarta: sin JavaScript se ve siempre y un botón de
            // opción no se puede desmarcar, así que rechazarlo dejaría el formulario sin salida.
            'postgraduate_program' => [
                Rule::excludeIf(! $this->choosesPostgraduate()),
                'required',
                Rule::in(PostgraduateProgram::cases()),
            ],
            'origin_institution' => ['required', 'string', 'max:255'],
            'purpose' => ['required', 'string', 'max:2000'],
            'country' => ['required', 'string', 'max:255'],
            'location' => ['required', 'string', 'max:255'],
            'responsible_id' => ['required', $this->assignableResponsible(...)],
        ];
    }

    /**
     * RF-03: solo una cuenta que quien registra puede asignar (VisitPolicy@assign).
     */
    private function assignableResponsible(string $attribute, mixed $value, Closure $fail): void
    {
        $responsible = filter_var($value, FILTER_VALIDATE_INT) === false ? null : User::find($value);

        if ($responsible === null || $this->user()->cannot('assign', [Visit::class, $responsible])) {
            $fail('validation.custom.responsible_id.assignable')->translate();
        }
    }

    private function choosesPostgraduate(): bool
    {
        return in_array(self::POSTGRADUATE, (array) $this->input('types', []), true);
    }

    private function isDate(string $field): bool
    {
        $value = $this->input($field);
        $date = is_string($value) ? DateTimeImmutable::createFromFormat('!'.self::DATE_FORMAT, $value) : false;

        return $date !== false && $date->format(self::DATE_FORMAT) === $value;
    }
}
