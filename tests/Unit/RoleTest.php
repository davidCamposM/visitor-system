<?php

namespace Tests\Unit;

use App\Enums\Role;
use PHPUnit\Framework\TestCase;

class RoleTest extends TestCase
{
    /**
     * Los tres roles del sistema y su nombre en español.
     */
    public function test_each_role_has_a_spanish_label(): void
    {
        $this->assertSame('Administrador', Role::Admin->label());
        $this->assertSame('Autoridad', Role::Authority->label());
        $this->assertSame('Docente', Role::Teacher->label());
    }

    /**
     * Al crear una cuenta, cada rol se explica con lo que permite hacer (ARQUITECTURA.md §6).
     */
    public function test_each_role_describes_what_it_allows(): void
    {
        $this->assertSame('Gestiona las cuentas y todas las visitas.', Role::Admin->description());
        $this->assertSame('Registra y consulta sus visitas y las de los docentes.', Role::Authority->description());
        $this->assertSame('Registra y consulta solo sus propias visitas.', Role::Teacher->description());
    }

    /**
     * A qué rol puede pasar una cuenta al editarla (decidido el 21-12-2026): docente y autoridad se
     * intercambian; el administrador es otro perfil, al que no se pasa y del que no se sale.
     */
    public function test_teacher_and_authority_switch_but_the_administrator_is_apart(): void
    {
        $this->assertSame([Role::Teacher, Role::Authority], Role::Teacher->changeableTo());
        $this->assertSame([Role::Teacher, Role::Authority], Role::Authority->changeableTo());
        $this->assertSame([], Role::Admin->changeableTo());
    }

    /**
     * Solo docentes y autoridades tienen visitas a su cargo (decidido el 14-12-2026).
     */
    public function test_only_teachers_and_authorities_have_visits(): void
    {
        $this->assertTrue(Role::Teacher->canHaveVisits());
        $this->assertTrue(Role::Authority->canHaveVisits());
        $this->assertFalse(Role::Admin->canHaveVisits());
    }

    /**
     * El valor guardado en la base de datos no cambia aunque cambie la etiqueta.
     */
    public function test_each_role_is_stored_with_its_english_code(): void
    {
        $this->assertSame(
            ['admin', 'authority', 'teacher'],
            array_column(Role::cases(), 'value'),
        );
    }
}
