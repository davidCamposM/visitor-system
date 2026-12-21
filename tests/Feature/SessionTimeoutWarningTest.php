<?php

namespace Tests\Feature;

use App\Models\User;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Aviso antes de que venza la sesión (RNF-03, WCAG 2.2.1; paso 8.5). La sesión se cierra tras dos
 * horas sin usar el sistema, y lo que alguien escribía sin enviar se perdía. Cinco minutos antes,
 * las páginas con sesión muestran un aviso con el botón "Seguir conectado", que renueva la sesión
 * sin salir de la página. Si nadie responde, la sesión se cierra igual (computadores compartidos) y
 * el aviso lo dice.
 *
 * El aviso lo abre resources/js/app.js con los datos que entrega la página; aquí se prueba que
 * cada página los entregue y que renovar la sesión funcione. El recorrido en el navegador (paso
 * 8.5) prueba el comportamiento con el reloj adelantado.
 */
class SessionTimeoutWarningTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Una página con sesión de cada rol.
     *
     * @return array<string, array{string, string}>
     */
    public static function pagesWithSession(): array
    {
        return [
            'docente' => ['teacher', '/mis-visitas'],
            'autoridad' => ['authority', '/visitas-de-docentes'],
            'administrador' => ['admin', '/admin/visitas'],
            'formulario de visita' => ['teacher', '/visitas/registrar'],
        ];
    }

    /**
     * El aviso está en la página, cerrado, con el plazo de la sesión, cuándo avisar y dónde
     * renovarla. Es un diálogo de alerta con su título y su explicación.
     */
    #[DataProvider('pagesWithSession')]
    public function test_pages_with_a_session_carry_the_warning(string $role, string $page): void
    {
        $warning = $this->warningIn($this->actingAs(User::factory()->{$role}()->create())->get($page)->assertOk());

        $this->assertNotNull($warning, 'Falta el aviso de sesión.');
        $this->assertFalse($warning->hasAttribute('open'), 'El aviso empieza cerrado.');
        $this->assertSame('alertdialog', $warning->getAttribute('role'));
        $this->assertSame('7200', $warning->getAttribute('data-lifetime'));
        $this->assertSame('300', $warning->getAttribute('data-warn-before'));
        $this->assertSame(route('session.extend'), $warning->getAttribute('data-extend-url'));
        $this->assertNotSame('', $warning->getAttribute('data-csrf'));

        $title = $warning->ownerDocument->getElementById($warning->getAttribute('aria-labelledby'));
        $this->assertSame('Tu sesión está por cerrarse', trim($title->textContent));
        $this->assertStringContainsString(
            'Hace casi 2 horas que no usas el sistema. Por seguridad, tu sesión se cerrará en 5 minutos y lo que no hayas enviado se perderá.',
            $this->text($warning->ownerDocument->getElementById($warning->getAttribute('aria-describedby'))),
        );
        $this->assertSame('Seguir conectado', trim($warning->querySelector('[data-session-extend]')->textContent));
    }

    /**
     * Lo que dice si la sesión ya se cerró: qué pasó, que copie lo escrito, y cómo volver a
     * ingresar o cerrar el aviso para copiarlo. Empieza oculto.
     */
    public function test_the_warning_also_says_when_the_session_already_closed(): void
    {
        $warning = $this->warningIn($this->actingAs(User::factory()->teacher()->create())->get('/visitas/registrar'));

        $expired = $warning->querySelector('[data-session-expired]');
        $this->assertTrue($expired->hasAttribute('hidden'));
        $this->assertStringContainsString('Tu sesión se cerró', $this->text($expired));
        $this->assertStringContainsString('Si escribiste algo en esta página, cópialo antes de seguir: no se guardó.', $this->text($expired));
        $this->assertSame(route('login'), $expired->querySelector('a')->getAttribute('href'));
        $this->assertSame('Ingresar de nuevo', trim($expired->querySelector('a')->textContent));
        $this->assertSame('Cerrar este aviso', trim($expired->querySelector('[data-session-dismiss]')->textContent));
    }

    /**
     * El plazo y los textos siguen a la configuración (SESSION_LIFETIME), no a un número fijo.
     */
    public function test_the_warning_follows_the_configured_session_lifetime(): void
    {
        config(['session.lifetime' => 30]);

        $warning = $this->warningIn($this->actingAs(User::factory()->teacher()->create())->get('/mis-visitas'));

        $this->assertSame('1800', $warning->getAttribute('data-lifetime'));
        $this->assertStringContainsString('Hace casi 30 minutos que no usas el sistema.', $this->text($warning));
    }

    /**
     * Sin sesión no hay nada que avisar: ni en la entrada ni en las páginas de error.
     */
    public function test_pages_without_a_session_have_no_warning(): void
    {
        $this->assertNull($this->warningIn($this->get('/login')));
        $this->assertNull($this->warningIn($this->get('/no-existe')));
    }

    /**
     * "Seguir conectado" renueva la sesión: cualquier cuenta, sin cambiar nada más.
     */
    public function test_staying_signed_in_renews_the_session(): void
    {
        $this->actingAs(User::factory()->teacher()->create())
            ->postJson('/sesion/extender')
            ->assertNoContent();

        $this->assertAuthenticated();
    }

    /**
     * Si la sesión ya se cerró, la respuesta lo dice (401) y el aviso cambia a "Tu sesión se cerró".
     */
    public function test_without_a_session_staying_signed_in_answers_that_it_closed(): void
    {
        $this->postJson('/sesion/extender')->assertUnauthorized();
    }

    private function warningIn(TestResponse $response): ?Element
    {
        return HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR)
            ->querySelector('dialog[data-session-timeout]');
    }

    private function text(?Element $element): string
    {
        return preg_replace('/\s+/', ' ', (string) $element?->textContent);
    }
}
