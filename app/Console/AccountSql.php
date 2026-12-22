<?php

namespace App\Console;

use App\Domain\AccountData;
use Illuminate\Support\Facades\Hash;
use SensitiveParameter;

/**
 * El SQL que crea una cuenta activa al importarlo en phpMyAdmin. El servidor de la Facultad no tiene
 * consola, así que la primera cuenta de administrador llega así (paso 9.4).
 */
final class AccountSql
{
    /**
     * El INSERT de la cuenta, con la contraseña ya cifrada. El nombre y el correo van en
     * hexadecimal: así ningún carácter (un apóstrofo, una tilde) cambia el sentido del SQL, sea
     * cual sea la configuración del servidor. El comentario los muestra legibles.
     */
    public static function insert(AccountData $account, #[SensitiveParameter] string $password): string
    {
        $text = fn (string $value) => "CONVERT(X'".bin2hex($value)."' USING utf8mb4)";
        $now = now();
        $role = mb_strtolower($account->role->label());

        return implode("\n", [
            "-- Cuenta de {$role} del Sistema de Visitas: {$account->name} <{$account->email}>.",
            "-- Generada el {$now->format('d-m-Y H:i')}. La contraseña va cifrada: no se puede leer.",
            '-- En phpMyAdmin: elegir la base del sistema -> Importar. Una sola vez; después, borrar',
            '-- este archivo. Si ya existe una cuenta con este correo, se detiene sin cambiar nada.',
            'INSERT INTO `users` (`name`, `email`, `role`, `is_active`, `password`, `created_at`, `updated_at`)',
            "VALUES ({$text($account->name)}, {$text($account->email)}, '{$account->role->value}', 1, '".Hash::make($password)."', '{$now->toDateTimeString()}', '{$now->toDateTimeString()}');",
            '',
        ]);
    }
}
