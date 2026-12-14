<?php

namespace Tests\Unit;

use App\Enums\Role;
use App\Models\User;
use App\Policies\UserPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * RF-02: la regla de quién administra cuentas, probada sin pasar por HTTP.
 */
class UserPolicyTest extends TestCase
{
    #[DataProvider('roles')]
    public function test_only_administrators_can_view_the_accounts(Role $role, bool $allowed): void
    {
        $user = new User(['role' => $role]);

        $this->assertSame($allowed, (new UserPolicy)->viewAny($user));
    }

    #[DataProvider('roles')]
    public function test_only_administrators_can_create_accounts(Role $role, bool $allowed): void
    {
        $user = new User(['role' => $role]);

        $this->assertSame($allowed, (new UserPolicy)->create($user));
    }

    #[DataProvider('roles')]
    public function test_only_administrators_can_edit_accounts(Role $role, bool $allowed): void
    {
        $user = new User(['role' => $role]);
        $account = new User(['role' => Role::Teacher]);

        $this->assertSame($allowed, (new UserPolicy)->update($user, $account));
    }

    /**
     * @return array<string, array{Role, bool}>
     */
    public static function roles(): array
    {
        return [
            'administrador' => [Role::Admin, true],
            'autoridad' => [Role::Authority, false],
            'docente' => [Role::Teacher, false],
        ];
    }
}
