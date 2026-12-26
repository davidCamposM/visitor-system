<?php

namespace App\Domain;

use App\Enums\Role;

/**
 * Los datos de una cuenta (RF-02). Si rompen una regla no se pueden crear, como en VisitData.
 *
 * La contraseña va aparte: crear y editar una cuenta son pasos distintos de cambiarla. Su largo y sus
 * caracteres, y el formato del correo, los revisa quien la pide (el formulario o el comando).
 */
final readonly class AccountData
{
    public function __construct(
        public string $name,
        public string $email,
        public Role $role,
    ) {
        BrokenRule::check([
            'Ningún texto queda en blanco.' => trim($name) !== '' && trim($email) !== '',
            'El correo va en minúsculas.' => $email === mb_strtolower($email),
        ]);
    }
}
