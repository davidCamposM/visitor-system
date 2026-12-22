<?php

namespace App\Domain;

use RuntimeException;

/**
 * Ya hay una visita idéntica, así que no se registró otra. Es parte del uso normal, no una falla: quien
 * registra ve la que ya está.
 */
final class VisitAlreadyRegistered extends RuntimeException
{
    public function __construct(public readonly int $visitId)
    {
        parent::__construct("La visita {$visitId} tiene los mismos datos.");
    }
}
