<?php

namespace Tests\Feature;

use Tests\TestCase;

class FormComponentsTest extends TestCase
{
    /**
     * La etiqueta apunta al campo y el error queda junto al campo, anunciado a los
     * lectores de pantalla.
     */
    public function test_input_links_its_label_and_announces_its_error(): void
    {
        $this->withViewErrors(['email' => 'El campo correo electrónico es obligatorio.']);

        $view = $this->blade('<x-form.input name="email" label="Correo electrónico" type="email" />');

        $view->assertSee('<label for="email"', false)
            ->assertSee('id="email"', false)
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('aria-describedby="email-error"', false)
            ->assertSee('id="email-error"', false)
            ->assertSee('El campo correo electrónico es obligatorio.');
    }

    /**
     * Sin errores, el campo no se marca como inválido.
     */
    public function test_input_without_errors_is_not_marked_invalid(): void
    {
        $this->withViewErrors([]);

        $view = $this->blade('<x-form.input name="email" label="Correo electrónico" />');

        $view->assertDontSee('aria-invalid', false);
    }

    /**
     * Una contraseña nunca se vuelve a escribir en la página.
     */
    public function test_password_input_never_shows_its_value(): void
    {
        $this->withViewErrors([]);

        $view = $this->blade('<x-form.input name="password" label="Contraseña" type="password" value="clave-secreta" />');

        $view->assertDontSee('clave-secreta');
    }

    /**
     * El botón envía el formulario salvo que se indique otro tipo.
     */
    public function test_button_submits_by_default(): void
    {
        $this->blade('<x-button>Guardar</x-button>')
            ->assertSee('type="submit"', false)
            ->assertSee('Guardar');
    }
}
