<?php

namespace App\Enums;

/**
 * Si la visita está amparada por un proyecto de colaboración con la UdeC, y con qué institución es el
 * convenio. Es un solo dato, para que no se contradiga: "No" nunca lleva institución. Con otra se escribe
 * cuál (`visits.agreement_institution`). El formulario lo exige, pero las visitas más antiguas no lo tienen
 * ("Sin informar").
 */
enum Agreement: string
{
    case None = 'none';
    case Origin = 'origin';
    case Other = 'other';

    /**
     * Con quién puede ser, en el orden del formulario.
     */
    public const PARTNERS = [self::Origin, self::Other];

    public function label(): string
    {
        return match ($this) {
            self::None => 'No',
            self::Origin => 'Con su institución de origen',
            self::Other => 'Con otra institución',
        };
    }
}
