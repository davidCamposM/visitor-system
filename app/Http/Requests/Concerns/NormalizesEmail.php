<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Support\Str;

/**
 * El correo se compara y se guarda en minúsculas, igual que en el comando del
 * administrador. Los espacios ya los quita Laravel en todos los campos.
 */
trait NormalizesEmail
{
    protected function prepareForValidation(): void
    {
        if ($this->filled('email')) {
            $this->merge(['email' => Str::lower($this->string('email'))]);
        }
    }
}
