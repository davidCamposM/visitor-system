<?php

namespace Tests\Unit;

use App\Domain\AccountData;
use App\Domain\BrokenRule;
use App\Enums\Role;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Las reglas de los datos de una cuenta (RF-02), sin formulario ni base de datos.
 */
class AccountDataTest extends TestCase
{
    #[DataProvider('roles')]
    public function test_data_within_the_rules_is_kept_as_given(Role $role): void
    {
        $data = new AccountData('Íñigo Muñoz', 'inigo.munoz@example.com', $role);

        $this->assertSame(['Íñigo Muñoz', 'inigo.munoz@example.com', $role], [$data->name, $data->email, $data->role]);
    }

    /**
     * @return array<string, array{Role}>
     */
    public static function roles(): array
    {
        return [
            'administrador' => [Role::Admin],
            'autoridad' => [Role::Authority],
            'docente' => [Role::Teacher],
        ];
    }

    #[DataProvider('dataThatBreaksARule')]
    public function test_data_that_breaks_a_rule_cannot_be_created(string $name, string $email, string $rule): void
    {
        $this->expectExceptionObject(new BrokenRule($rule));

        new AccountData($name, $email, Role::Teacher);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function dataThatBreaksARule(): array
    {
        return [
            'nombre vacío' => ['', 'ana@example.com', 'Ningún texto queda en blanco.'],
            'nombre solo con espacios' => ['  ', 'ana@example.com', 'Ningún texto queda en blanco.'],
            'correo vacío' => ['Ana Rojas', '', 'Ningún texto queda en blanco.'],
            'correo solo con espacios' => ['Ana Rojas', '  ', 'Ningún texto queda en blanco.'],
            'correo con mayúsculas' => ['Ana Rojas', 'Ana@example.com', 'El correo va en minúsculas.'],
            'correo con una mayúscula con tilde' => ['Ana Rojas', 'Ágata@example.com', 'El correo va en minúsculas.'],
        ];
    }
}
