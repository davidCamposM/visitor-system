<?php

namespace Tests\Feature;

use Tests\TestCase;

class LayoutTest extends TestCase
{
    /**
     * RF-11: todas las páginas muestran la versión del sistema, leída de la configuración.
     */
    public function test_pages_show_the_system_version(): void
    {
        config(['app.version' => '9.8.7']);

        $this->get('/')
            ->assertOk()
            ->assertSee('Versión 9.8.7');
    }

    /**
     * La página se declara en español y ofrece un enlace para saltar al contenido
     * a quienes navegan con teclado o lector de pantalla.
     */
    public function test_pages_are_in_spanish_and_offer_a_skip_link(): void
    {
        $this->get('/')
            ->assertSee('<html lang="es">', false)
            ->assertSee('href="#contenido"', false)
            ->assertSee('id="contenido"', false);
    }
}
