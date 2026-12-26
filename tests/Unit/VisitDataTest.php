<?php

namespace Tests\Unit;

use App\Domain\BrokenRule;
use App\Enums\Agreement;
use App\Enums\PostgraduateProgram;
use App\Enums\VisitorPosition;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\BuildsVisitData;

/**
 * Las reglas de una visita (RF-05, RF-08), sin formulario ni base de datos: unos datos que rompen una
 * no se pueden crear, vengan de donde vengan.
 */
class VisitDataTest extends TestCase
{
    use BuildsVisitData;

    /**
     * @param  array<string, mixed>  $changes
     */
    #[DataProvider('dataWithinTheRules')]
    public function test_data_within_the_rules_is_kept_as_given(array $changes): void
    {
        $data = $this->visitData($changes);

        foreach ($changes as $property => $value) {
            $this->assertSame($value, $data->{$property});
        }
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function dataWithinTheRules(): array
    {
        return [
            'un solo día' => [['endsOn' => CarbonImmutable::parse('2026-12-14')]],
            'el mismo día, aunque la hora de Hasta sea anterior' => [[
                'startsOn' => CarbonImmutable::parse('2026-12-14 15:00'),
                'endsOn' => CarbonImmutable::parse('2026-12-14 09:00'),
            ]],
            'un tipo' => [['types' => ['seminar'], 'postgraduateProgram' => null]],
            'dos tipos' => [['types' => ['undergraduate', 'seminar'], 'postgraduateProgram' => null]],
            'Postgrado con ambos programas' => [['types' => ['postgraduate'], 'postgraduateProgram' => PostgraduateProgram::Both]],
            'Postgrado sin programa' => [['types' => ['postgraduate'], 'postgraduateProgram' => null]],
            'un cargo de la lista' => [['visitorPosition' => VisitorPosition::Professor, 'visitorPositionOther' => null]],
            '"Otro" con el cargo escrito' => [['visitorPosition' => VisitorPosition::Other, 'visitorPositionOther' => 'Guardaparques']],
            'sin convenio' => [['agreement' => Agreement::None, 'agreementInstitution' => null]],
            'convenio con su institución de origen' => [['agreement' => Agreement::Origin, 'agreementInstitution' => null]],
            'con una observación' => [['additionalNote' => 'Viene con su equipo.']],
            'convenio con otra institución, escrita' => [['agreement' => Agreement::Other, 'agreementInstitution' => 'CONAF']],
        ];
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    #[DataProvider('dataThatBreaksARule')]
    public function test_data_that_breaks_a_rule_cannot_be_created(array $changes, string $rule): void
    {
        $this->expectExceptionObject(new BrokenRule($rule));

        $this->visitData($changes);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function dataThatBreaksARule(): array
    {
        $texts = 'Ningún texto queda en blanco.';
        $dates = 'Hasta es igual o posterior a Desde.';
        $types = 'Una visita tiene uno o dos tipos distintos.';
        $program = 'El programa va solo con Postgrado.';
        $position = 'El cargo se escribe siempre con "Otro", y solo con él.';
        $agreement = 'La institución del convenio se escribe siempre que es otra, y solo entonces.';

        return [
            'sin nombre' => [['visitorName' => ''], $texts],
            'sin correo' => [['visitorEmail' => ''], $texts],
            'sin institución' => [['originInstitution' => ''], $texts],
            'sin objetivo' => [['purpose' => ''], $texts],
            'sin país' => [['country' => ''], $texts],
            'lugar con solo espacios' => [['location' => '   '], $texts],
            '"Otro" con el cargo en blanco' => [['visitorPosition' => VisitorPosition::Other, 'visitorPositionOther' => ' '], $texts],
            'Hasta anterior a Desde' => [['endsOn' => CarbonImmutable::parse('2026-12-13')], $dates],
            'sin tipos' => [['types' => [], 'postgraduateProgram' => null], $types],
            'tres tipos' => [['types' => ['undergraduate', 'postgraduate', 'seminar']], $types],
            'un tipo repetido' => [['types' => ['postgraduate', 'postgraduate']], $types],
            'programa sin Postgrado' => [['types' => ['seminar']], $program],
            '"Otro" sin escribir el cargo' => [['visitorPosition' => VisitorPosition::Other], $position],
            'cargo escrito sin "Otro"' => [['visitorPositionOther' => 'Guardaparques'], $position],
            'observación con solo espacios' => [['additionalNote' => ' '], $texts],
            'convenio con otra institución, en blanco' => [['agreement' => Agreement::Other, 'agreementInstitution' => ' '], $texts],
            'convenio con otra institución, sin escribirla' => [['agreement' => Agreement::Other], $agreement],
            'convenio con la de origen, y otra escrita' => [['agreement' => Agreement::Origin, 'agreementInstitution' => 'CONAF'], $agreement],
            'sin convenio, y una institución escrita' => [['agreementInstitution' => 'CONAF'], $agreement],
        ];
    }
}
