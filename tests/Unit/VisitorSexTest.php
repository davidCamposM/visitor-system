<?php

namespace Tests\Unit;

use App\Enums\VisitorSex;
use PHPUnit\Framework\TestCase;

class VisitorSexTest extends TestCase
{
    /**
     * Sexo de la persona visitante, con su nombre en español (pedido el 14-12-2026).
     */
    public function test_each_option_has_a_spanish_label(): void
    {
        $this->assertSame('Hombre', VisitorSex::Male->label());
        $this->assertSame('Mujer', VisitorSex::Female->label());
    }

    /**
     * El valor guardado en la base de datos no cambia aunque cambie la etiqueta, y el orden
     * de los casos es el orden en que el formulario muestra las opciones.
     */
    public function test_each_option_is_stored_with_its_english_code_in_form_order(): void
    {
        $this->assertSame(['male', 'female'], array_column(VisitorSex::cases(), 'value'));
    }
}
