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
        $user = $this->account($role);

        $this->assertSame($allowed, (new UserPolicy)->viewAny($user));
    }

    #[DataProvider('roles')]
    public function test_only_administrators_can_create_accounts(Role $role, bool $allowed): void
    {
        $user = $this->account($role);

        $this->assertSame($allowed, (new UserPolicy)->create($user));
    }

    #[DataProvider('roles')]
    public function test_only_administrators_can_edit_accounts(Role $role, bool $allowed): void
    {
        $user = $this->account($role);
        $account = $this->account(Role::Teacher);

        $this->assertSame($allowed, (new UserPolicy)->update($user, $account));
    }

    #[DataProvider('roles')]
    public function test_only_administrators_can_change_the_status_of_other_accounts(Role $role, bool $allowed): void
    {
        $user = $this->account($role, 1);
        $account = $this->account(Role::Teacher, 2);

        $this->assertSame($allowed, (new UserPolicy)->deactivate($user, $account)->allowed());
        $this->assertSame($allowed, (new UserPolicy)->activate($user, $account)->allowed());
    }

    #[DataProvider('roles')]
    public function test_only_administrators_can_reset_the_password_of_other_accounts(Role $role, bool $allowed): void
    {
        $user = $this->account($role, 1);
        $account = $this->account(Role::Teacher, 2);

        $this->assertSame($allowed, (new UserPolicy)->resetPassword($user, $account)->allowed());
    }

    public function test_nobody_resets_their_own_password_without_the_current_one(): void
    {
        $admin = $this->account(Role::Admin, 1);

        $response = (new UserPolicy)->resetPassword($admin, $admin);

        $this->assertTrue($response->denied());
        $this->assertSame('Para tu propia cuenta usa «Mi contraseña».', $response->message());
    }

    public function test_nobody_can_deactivate_their_own_account(): void
    {
        $admin = $this->account(Role::Admin, 1);

        $response = (new UserPolicy)->deactivate($admin, $admin);

        $this->assertTrue($response->denied());
        $this->assertSame('No puedes desactivar tu propia cuenta.', $response->message());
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

    /**
     * Cuenta sin guardar en la base de datos; el id permite distinguirla de las demás.
     */
    private function account(Role $role, int $id = 1): User
    {
        return (new User)->forceFill(['id' => $id, 'role' => $role]);
    }
}
