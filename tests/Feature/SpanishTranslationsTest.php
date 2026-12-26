<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class SpanishTranslationsTest extends TestCase
{
    /**
     * El idioma del sistema es el español.
     */
    public function test_application_locale_is_spanish(): void
    {
        $this->assertSame('es', app()->getLocale());
    }

    /**
     * Los errores de validación salen en español y con el nombre del campo traducido.
     */
    public function test_validation_messages_are_in_spanish(): void
    {
        $errors = Validator::make(
            ['email' => '', 'password' => 'abc'],
            ['email' => 'required', 'password' => 'min:8'],
        )->errors();

        $this->assertSame('El campo correo electrónico es obligatorio.', $errors->first('email'));
        $this->assertSame('El campo contraseña debe tener al menos 8 caracteres.', $errors->first('password'));
    }

    /**
     * Los mensajes del inicio de sesión salen en español.
     */
    public function test_authentication_messages_are_in_spanish(): void
    {
        $this->assertSame('Estas credenciales no coinciden con nuestros registros.', __('auth.failed'));
        $this->assertSame(
            'Demasiados intentos fallidos desde tu red. Vuelve a intentarlo en 1 minuto.',
            __('auth.throttle_address', ['wait' => trans_choice('auth.wait.minutes', 1)]),
        );
    }

    /**
     * Los enlaces de la paginación salen en español.
     */
    public function test_pagination_links_are_in_spanish(): void
    {
        $this->assertSame('Siguiente &raquo;', __('pagination.next'));
        $this->assertSame('&laquo; Anterior', __('pagination.previous'));
    }
}
