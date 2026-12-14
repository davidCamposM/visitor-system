<?php

namespace Tests\Unit;

use App\Enums\PostgraduateProgram;
use PHPUnit\Framework\TestCase;

class PostgraduateProgramTest extends TestCase
{
    /**
     * RF-08: al marcar Postgrado se indica Magíster, Doctorado o Ambos programas.
     */
    public function test_each_program_has_a_spanish_label(): void
    {
        $this->assertSame('Magíster', PostgraduateProgram::Master->label());
        $this->assertSame('Doctorado', PostgraduateProgram::Doctorate->label());
        $this->assertSame('Ambos programas', PostgraduateProgram::Both->label());
    }

    /**
     * El valor guardado en la base de datos no cambia aunque cambie la etiqueta, y el orden
     * de los casos es el orden en que el formulario muestra las opciones.
     */
    public function test_each_program_is_stored_with_its_english_code_in_form_order(): void
    {
        $this->assertSame(
            ['master', 'doctorate', 'both'],
            array_column(PostgraduateProgram::cases(), 'value'),
        );
    }
}
