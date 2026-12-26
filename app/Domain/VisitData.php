<?php

namespace App\Domain;

use App\Enums\Agreement;
use App\Enums\PostgraduateProgram;
use App\Enums\VisitorPosition;
use App\Enums\VisitorSex;
use Carbon\CarbonImmutable;

/**
 * Los datos de una visita (RF-05, RF-08), en el orden del formulario. Si rompen una regla no se pueden
 * crear: quien recibe un VisitData no necesita revisarlo.
 *
 * Aquí van solo las reglas entre los datos. El formato de lo escrito (largo, correo) lo revisa el
 * formulario, y que los tipos existan, el catálogo (VisitType).
 */
final readonly class VisitData
{
    public const MAX_TYPES = 2;

    /**
     * Código del único tipo que puede llevar además un programa.
     */
    public const POSTGRADUATE = 'postgraduate';

    /**
     * @param  list<string>  $types  códigos del catálogo
     */
    public function __construct(
        public string $visitorName,
        public VisitorSex $visitorSex,
        public string $visitorEmail,
        public CarbonImmutable $startsOn,
        public CarbonImmutable $endsOn,
        public array $types,
        public ?PostgraduateProgram $postgraduateProgram,
        public string $originInstitution,
        public VisitorPosition $visitorPosition,
        public ?string $visitorPositionOther,
        public Agreement $agreement,
        public ?string $agreementInstitution,
        public ?string $additionalNote,
        public string $purpose,
        public string $country,
        public string $location,
    ) {
        $texts = [$visitorName, $visitorEmail, $originInstitution, $visitorPositionOther, $agreementInstitution, $additionalNote, $purpose, $country, $location];
        $typeCount = count(array_unique($types));

        BrokenRule::check([
            'Ningún texto queda en blanco.' => ! array_any($texts, fn (?string $text) => $text !== null && trim($text) === ''),
            'Hasta es igual o posterior a Desde.' => $endsOn->toDateString() >= $startsOn->toDateString(),
            'Una visita tiene uno o dos tipos distintos.' => $typeCount === count($types) && $typeCount >= 1 && $typeCount <= self::MAX_TYPES,
            'El programa va solo con Postgrado.' => $postgraduateProgram === null || in_array(self::POSTGRADUATE, $types, true),
            'El cargo se escribe siempre con "Otro", y solo con él.' => ($visitorPosition === VisitorPosition::Other) === ($visitorPositionOther !== null),
            'La institución del convenio se escribe siempre que es otra, y solo entonces.' => ($agreement === Agreement::Other) === ($agreementInstitution !== null),
        ]);
    }
}
