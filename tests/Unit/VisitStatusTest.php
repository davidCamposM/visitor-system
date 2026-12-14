<?php

namespace Tests\Unit;

use App\Enums\VisitStatus;
use PHPUnit\Framework\TestCase;

class VisitStatusTest extends TestCase
{
    /**
     * RF-07: los tres estados que se eligen a mano en el formulario, con su nombre en español.
     */
    public function test_each_status_has_a_spanish_label(): void
    {
        $this->assertSame('Próxima', VisitStatus::Upcoming->label());
        $this->assertSame('En curso', VisitStatus::InProgress->label());
        $this->assertSame('Finalizada', VisitStatus::Finished->label());
    }

    /**
     * El valor guardado en la base de datos no cambia aunque cambie la etiqueta, y el orden
     * de los casos es el orden en que el formulario muestra las opciones.
     */
    public function test_each_status_is_stored_with_its_english_code_in_form_order(): void
    {
        $this->assertSame(
            ['upcoming', 'in_progress', 'finished'],
            array_column(VisitStatus::cases(), 'value'),
        );
    }
}
