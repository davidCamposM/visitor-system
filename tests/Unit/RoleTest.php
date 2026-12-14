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
