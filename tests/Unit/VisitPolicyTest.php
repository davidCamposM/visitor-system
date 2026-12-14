<?php

namespace Tests\Unit;

use App\Enums\Role;
use App\Models\User;
use App\Policies\VisitPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * RF-03: quién registra visitas y a quién puede asignarlas cada rol, probado sin pasar por HTTP.
 *
 * Fase 2, "Registrar y asignar": el docente, para sí mismo; la autoridad, para sí misma o para
 * cualquier docente; el administrador, para quien elija. El administrador nunca es responsable y
 * una autoridad no asigna a la otra (decisiones del 14-12-2026).
 */
class VisitPolicyTest extends TestCase
{
    #[DataProvider('roles')]
    public function test_every_role_can_register_visits(Role $role): void
    {
        $this->assertTrue((new VisitPolicy)->create($this->account($role, id: 1)));
    }

    #[DataProvider('assignments')]
    public function test_each_role_assigns_visits_only_to_the_allowed_responsibles(
        Role $role,
        string $candidate,
        bool $allowed,
    ): void {
        $user = $this->account($role, id: 1);

        $responsible = match ($candidate) {
            'self' => $user,
            'teacher' => $this->account(Role::Teacher, id: 2),
            'authority' => $this->account(Role::Authority, id: 3),
            'admin' => $this->account(Role::Admin, id: 4),
            'inactive teacher' => $this->account(Role::Teacher, id: 5, active: false),
            'inactive authority' => $this->account(Role::Authority, id: 6, active: false),
        };

        $this->assertSame($allowed, (new VisitPolicy)->assign($user, $responsible));
    }

    /**
     * @return array<string, array{Role}>
     */
    public static function roles(): array
    {
        return [
            'docente' => [Role::Teacher],
            'autoridad' => [Role::Authority],
            'administrador' => [Role::Admin],
        ];
    }

    /**
     * Matriz rol × responsable posible.
     *
     * @return array<string, array{Role, string, bool}>
     */
    public static function assignments(): array
    {
        return [
            'docente → sí mismo' => [Role::Teacher, 'self', true],
            'docente → otro docente' => [Role::Teacher, 'teacher', false],
            'docente → autoridad' => [Role::Teacher, 'authority', false],
            'docente → administrador' => [Role::Teacher, 'admin', false],

            'autoridad → sí misma' => [Role::Authority, 'self', true],
            'autoridad → docente' => [Role::Authority, 'teacher', true],
            'autoridad → la otra autoridad' => [Role::Authority, 'authority', false],
            'autoridad → administrador' => [Role::Authority, 'admin', false],
            'autoridad → docente desactivado' => [Role::Authority, 'inactive teacher', false],

            'administrador → sí mismo' => [Role::Admin, 'self', false],
            'administrador → docente' => [Role::Admin, 'teacher', true],
            'administrador → autoridad' => [Role::Admin, 'authority', true],
            'administrador → otro administrador' => [Role::Admin, 'admin', false],
            'administrador → docente desactivado' => [Role::Admin, 'inactive teacher', false],
            'administrador → autoridad desactivada' => [Role::Admin, 'inactive authority', false],
        ];
    }

    /**
     * Cuenta sin guardar en la base de datos; el id permite distinguirla de las demás.
     */
    private function account(Role $role, int $id, bool $active = true): User
    {
        return (new User(['role' => $role, 'is_active' => $active]))->forceFill(['id' => $id]);
    }
}
