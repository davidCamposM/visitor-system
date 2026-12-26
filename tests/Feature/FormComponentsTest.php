<?php

namespace Tests\Feature;

use Illuminate\Support\MessageBag;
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
     * Una nota compartida por varios campos (p. ej. bajo dos fechas) también se anuncia.
     */
    public function test_input_can_announce_an_extra_note(): void
    {
        $this->withViewErrors([]);

        $view = $this->blade('<x-form.input name="starts_on" label="Desde" hint="Primer día." described-by="dates-note" />');

        $view->assertSee('aria-describedby="starts_on-hint dates-note"', false);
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
     * Los filtros de un listado traen sus propios errores: el campo muestra esos, y no los de la página.
     */
    public function test_input_can_receive_its_own_errors(): void
    {
        $this->withViewErrors(['desde' => 'Error de la página.', 'hasta' => 'Error de la página.']);
        $errors = new MessageBag(['desde' => 'Escribe una fecha válida.']);

        $wrong = $this->blade('<x-form.input name="desde" label="Desde" :errors="$own" />', ['own' => $errors]);
        $wrong->assertSee('aria-invalid="true"', false)
            ->assertSee('Escribe una fecha válida.')
            ->assertDontSee('Error de la página.')
            ->assertDontSee(' errors=', false);

        $this->blade('<x-form.input name="hasta" label="Hasta" :errors="$own" />', ['own' => $errors])
            ->assertDontSee('aria-invalid', false)
            ->assertDontSee('Error de la página.');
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
     * El área de texto sigue las mismas reglas que el campo: etiqueta, ayuda y error enlazados.
     */
    public function test_textarea_links_its_label_hint_and_error(): void
    {
        $this->withViewErrors(['purpose' => 'El campo objetivo es obligatorio.']);

        $view = $this->blade('<x-form.textarea name="purpose" label="Objetivo" hint="Para qué viene." />');

        $view->assertSee('<label for="purpose"', false)
            ->assertSee('<textarea', false)
            ->assertSee('id="purpose"', false)
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('aria-describedby="purpose-hint purpose-error"', false)
            ->assertSee('El campo objetivo es obligatorio.');
    }

    /**
     * El selector enlaza su etiqueta y su error, y muestra las opciones que recibe.
     */
    public function test_select_links_its_label_and_error_and_shows_its_options(): void
    {
        $this->withViewErrors(['responsible_id' => 'Elige a la persona responsable.']);

        $view = $this->blade(
            '<x-form.select name="responsible_id" label="Responsable"><option value="7">Ana</option></x-form.select>',
        );

        $view->assertSee('<label for="responsible_id"', false)
            ->assertSee('<select', false)
            ->assertSee('id="responsible_id"', false)
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('aria-describedby="responsible_id-error"', false)
            ->assertSee('<option value="7">Ana</option>', false)
            ->assertSee('Elige a la persona responsable.');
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
