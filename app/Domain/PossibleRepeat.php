<?php

namespace App\Domain;

use RuntimeException;

/**
 * La visita puede estar repetida, así que no se registró: primero la persona dice si es otra. Es parte del
 * uso normal, no una falla.
 */
final class PossibleRepeat extends RuntimeException
{
    /**
     * @param  list<int>  $visitIds  las que ya están y se parecen
     * @param  bool  $formWasUsed  con ese formulario ya se registró una visita
     */
    public function __construct(public readonly array $visitIds, public readonly bool $formWasUsed = false)
    {
        parent::__construct('La visita puede estar repetida.');
    }
}
