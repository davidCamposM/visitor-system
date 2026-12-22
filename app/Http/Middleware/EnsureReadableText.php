<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\TransformsRequest;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * El texto que llega, en los formularios y en la dirección, se puede leer, guardar y mostrar. Lo asegura aquí,
 * antes que nadie lo use, y no en cada campo:
 *  - un carácter nulo se quita, también de las contraseñas: no se ve, puede venir en un texto pegado (por
 *    ejemplo, desde un PDF), y ni las fechas ni las contraseñas lo aceptan;
 *  - un texto que no está en UTF-8 se rechaza con la petición completa (400): ningún navegador lo envía, y
 *    guardarlo a medias escondería que se perdió algo.
 */
class EnsureReadableText extends TransformsRequest
{
    /**
     * @param  string  $key  el nombre del campo, con el de las listas que lo contienen
     */
    protected function transform($key, $value): mixed
    {
        if (! mb_check_encoding($key, 'UTF-8') || (is_string($value) && ! mb_check_encoding($value, 'UTF-8'))) {
            throw new BadRequestHttpException('Llegó un texto que no está en UTF-8.');
        }

        return is_string($value) ? str_replace("\0", '', $value) : $value;
    }
}
