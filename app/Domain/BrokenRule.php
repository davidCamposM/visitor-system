<?php

namespace App\Domain;

use DomainException;

/**
 * Se pidió algo que rompe una regla del sistema, y no se hizo. Los formularios revisan lo mismo antes y
 * se lo explican a la persona, así que esto solo aparece si falla el código que lo pidió.
 */
final class BrokenRule extends DomainException
{
    /**
     * @param  array<string, bool>  $rules  cada regla, y si se cumple
     */
    public static function check(array $rules): void
    {
        foreach ($rules as $rule => $isFollowed) {
            if (! $isFollowed) {
                throw new self($rule);
            }
        }
    }
}
