<?php

namespace Tests\Support;

use App\Domain\VisitData;
use App\Enums\Agreement;
use App\Enums\PostgraduateProgram;
use App\Enums\Role;
use App\Enums\VisitorPosition;
use App\Enums\VisitorSex;
use Carbon\CarbonImmutable;

/**
 * Lo necesario para probar las reglas de una visita sin pasar por el formulario.
 */
trait BuildsVisitData
{
    /**
     * Datos que cumplen todas las reglas, con los cambios que pida la prueba.
     *
     * @param  array<string, mixed>  $changes
     */
    private function visitData(array $changes = []): VisitData
    {
        return new VisitData(...[
            'visitorName' => 'Rosa Contreras',
            'visitorSex' => VisitorSex::Female,
            'visitorEmail' => 'rosa.contreras@example.com',
            'startsOn' => CarbonImmutable::parse('2026-12-14'),
            'endsOn' => CarbonImmutable::parse('2026-12-16'),
            'types' => ['postgraduate', 'seminar'],
            'postgraduateProgram' => PostgraduateProgram::Master,
            'originInstitution' => 'Universidad Austral de Chile',
            'visitorPosition' => VisitorPosition::Researcher,
            'visitorPositionOther' => null,
            'agreement' => Agreement::None,
            'agreementInstitution' => null,
            'additionalNote' => null,
            'purpose' => 'Seminario sobre manejo de bosque nativo.',
            'country' => 'Chile',
            'location' => 'Laboratorio de Dendrología',
            ...$changes,
        ]);
    }

    /**
     * @return array<string, array{Role, bool}> rol y si la cuenta está activa
     */
    public static function accountsThatReceiveNoVisits(): array
    {
        return [
            'administrador' => [Role::Admin, true],
            'docente con la cuenta desactivada' => [Role::Teacher, false],
            'autoridad con la cuenta desactivada' => [Role::Authority, false],
        ];
    }
}
