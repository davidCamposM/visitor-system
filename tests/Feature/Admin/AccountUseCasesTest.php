<?php

namespace Tests\Feature\Admin;

use App\Actions\ActivateAccount;
use App\Actions\CreateAccount;
use App\Actions\DeactivateAccount;
use App\Actions\SetPassword;
use App\Actions\UpdateAccount;
use App\Domain\AccountData;
use App\Domain\BrokenRule;
use App\Enums\Role;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Los casos de uso de las cuentas (RF-02) protegen las reglas por sí mismos, aunque los llame algo
 * distinto de los formularios.
 */
class AccountUseCasesTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'bosque-nativo-2026';

    #[DataProvider('roles')]
    public function test_an_account_is_created_active_with_its_role_and_an_encrypted_password(Role $role): void
    {
        $account = app(CreateAccount::class)->handle($this->data($role), self::PASSWORD);

        $this->assertTrue($account->is_active, 'Se puede usar de inmediato, sin volver a leerla.');
        $this->assertDatabaseHas('users', [
            'id' => $account->id,
            'name' => 'Rosa Contreras',
            'email' => 'rosa.contreras@example.com',
            'role' => $role->value,
            'is_active' => true,
        ]);
        $this->assertTrue(Hash::check(self::PASSWORD, DB::table('users')->value('password')));
    }

    #[DataProvider('changesWithinTheProfile')]
    public function test_editing_changes_only_name_email_and_role(Role $from, Role $to): void
    {
        $account = User::factory()->inactive()->create(['role' => $from]);

        $changed = $this->changedColumns($account, fn () => app(UpdateAccount::class)->handle($account, $this->data($to)));

        $this->assertSame([
            'name' => 'Rosa Contreras',
            'email' => 'rosa.contreras@example.com',
            ...($from === $to ? [] : ['role' => $to->value]),
        ], $changed);
    }

    /**
     * @return array<string, array{Role, Role}>
     */
    public static function changesWithinTheProfile(): array
    {
        return [
            'docente a autoridad' => [Role::Teacher, Role::Authority],
            'autoridad a docente' => [Role::Authority, Role::Teacher],
            'docente sigue docente' => [Role::Teacher, Role::Teacher],
            'administrador sigue administrador' => [Role::Admin, Role::Admin],
        ];
    }

    /**
     * El administrador es otro perfil (decidido el 21-12-2026). Si no, las visitas de un docente
     * quedarían a cargo de un administrador, o el sistema sin administradores.
     */
    #[DataProvider('changesOfProfile')]
    public function test_an_account_never_changes_to_another_profile(Role $from, Role $to): void
    {
        $account = User::factory()->create(['role' => $from]);

        $this->assertNothingChanges(
            new BrokenRule("La cuenta {$account->id} no puede pasar a otro perfil: {$to->label()}."),
            fn () => app(UpdateAccount::class)->handle($account, $this->data($to)),
        );
    }

    /**
     * @return array<string, array{Role, Role}>
     */
    public static function changesOfProfile(): array
    {
        return [
            'docente a administrador' => [Role::Teacher, Role::Admin],
            'autoridad a administrador' => [Role::Authority, Role::Admin],
            'administrador a docente' => [Role::Admin, Role::Teacher],
            'administrador a autoridad' => [Role::Admin, Role::Authority],
        ];
    }

    #[DataProvider('roles')]
    public function test_activating_and_deactivating_change_only_the_status(Role $role): void
    {
        $account = User::factory()->create(['role' => $role]);

        // Solo para desactivar a un administrador tiene que haber otro activo.
        if ($role === Role::Admin) {
            User::factory()->admin()->create();
        }

        $this->assertSame(['is_active' => 0], $this->changedColumns($account, fn () => app(DeactivateAccount::class)->handle($account)));
        $this->assertSame(['is_active' => 1], $this->changedColumns($account, fn () => app(ActivateAccount::class)->handle($account)));
    }

    /**
     * Sin un administrador activo nadie podría volver a administrar el sistema: el servidor no tiene
     * consola para crear otro. Los docentes, las autoridades y los administradores desactivados no lo
     * reemplazan.
     */
    public function test_the_last_active_administrator_cannot_be_deactivated(): void
    {
        $last = User::factory()->admin()->create();
        User::factory()->admin()->inactive()->create();
        User::factory()->teacher()->create();
        User::factory()->authority()->create();

        $this->assertNothingChanges(
            new BrokenRule('Siempre queda al menos un administrador activo.'),
            fn () => app(DeactivateAccount::class)->handle($last),
        );
    }

    /**
     * Dos administradores que se desactivan entre sí en el mismo momento: la segunda petición espera a
     * la primera y cuenta con lo que esta dejó. Para eso, la lectura bloquea a los administradores
     * activos, todos, y es la primera consulta de la transacción.
     */
    public function test_two_administrators_cannot_deactivate_each_other_at_the_same_time(): void
    {
        [$ana, $beto] = User::factory()->admin()->count(2)->create()->all();
        $outside = DB::transactionLevel();
        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries) {
            $queries[] = [$query->toRawSql(), DB::transactionLevel()];
        });

        app(DeactivateAccount::class)->handle($beto);

        $this->assertSame([
            ["select `id` from `users` where `role` = 'admin' and `is_active` = 1 for update", $outside + 1],
            ["update `users` set `is_active` = 0, `users`.`updated_at` = '{$beto->updated_at}' where `id` = {$beto->id}", $outside + 1],
        ], $queries);

        $this->assertNothingChanges(
            new BrokenRule('Siempre queda al menos un administrador activo.'),
            fn () => app(DeactivateAccount::class)->handle($ana),
        );
    }

    /**
     * Lo que ve quien pierde esa carrera: su cuenta ya está desactivada, así que se cierra su sesión y
     * se le dice por qué. No ve una página de error.
     */
    public function test_whoever_was_deactivated_first_is_taken_to_the_login_screen(): void
    {
        Exceptions::fake();
        [$ana, $beto] = User::factory()->admin()->count(2)->create()->all();
        $this->actingAs($beto);
        User::whereKey($beto->id)->update(['is_active' => false]);

        $this->patch("/admin/usuarios/{$ana->id}/desactivar")
            ->assertRedirect('/admin/usuarios')
            ->assertSessionMissing('status');
        $this->assertTrue($ana->fresh()->is_active);
        Exceptions::assertReported(BrokenRule::class);

        // Como en una visita real, la cuenta se vuelve a leer de la base de datos.
        $this->app['auth']->forgetGuards();
        $this->actingAs($beto->fresh())
            ->get('/admin/usuarios')
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => __('auth.inactive')]);
    }

    public function test_a_new_password_changes_only_the_password(): void
    {
        $account = User::factory()->authority()->inactive()->create();

        $changed = $this->changedColumns($account, fn () => app(SetPassword::class)->handle($account, self::PASSWORD));

        $this->assertSame(['password'], array_keys($changed));
        $this->assertTrue(Hash::check(self::PASSWORD, $changed['password']));
    }

    /**
     * Una falla queda en el registro con lo que recibió cada función: la contraseña no debe estar ahí.
     */
    public function test_an_error_never_shows_the_password(): void
    {
        $before = ini_set('zend.exception_ignore_args', '0');
        User::factory()->create(['email' => 'rosa.contreras@example.com']);

        try {
            app(CreateAccount::class)->handle($this->data(), self::PASSWORD);
            $this->fail('El correo repetido debía dar un error.');
        } catch (UniqueConstraintViolationException $error) {
            $this->assertStringContainsString('SensitiveParameterValue', $error->getTraceAsString());
            $this->assertStringNotContainsString(substr(self::PASSWORD, 0, 10), $error->getTraceAsString());
        } finally {
            ini_set('zend.exception_ignore_args', $before);
        }
    }

    /**
     * Así ningún código cambia un rol o un estado sin pasar por las reglas.
     */
    public function test_an_account_is_not_filled_with_loose_data(): void
    {
        $this->expectException(MassAssignmentException::class);

        User::factory()->create()->update(['role' => Role::Admin]);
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

    private function data(Role $role = Role::Teacher): AccountData
    {
        return new AccountData('Rosa Contreras', 'rosa.contreras@example.com', $role);
    }

    /**
     * Las columnas de la cuenta que cambian con $change, aparte de la fecha del cambio.
     *
     * @return array<string, mixed>
     */
    private function changedColumns(User $account, Closure $change): array
    {
        $before = (array) DB::table('users')->find($account->id);
        $this->travelTo(Carbon::now()->addHour());

        $change();

        $after = (array) DB::table('users')->find($account->id);
        $changed = array_diff_assoc($after, $before);
        $this->assertArrayHasKey('updated_at', $changed);
        unset($changed['updated_at']);

        return $changed;
    }

    private function assertNothingChanges(BrokenRule $expected, Closure $action): void
    {
        $before = DB::table('users')->orderBy('id')->get()->all();

        try {
            $action();
            $this->fail('No debía cambiar la cuenta.');
        } catch (BrokenRule $error) {
            $this->assertSame($expected->getMessage(), $error->getMessage());
        }

        $this->assertEquals($before, DB::table('users')->orderBy('id')->get()->all());
    }
}
