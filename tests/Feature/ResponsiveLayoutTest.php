<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Visit;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * RNF-04: el sistema se usa en el computador y en el teléfono (paso 8.2). La revisión en el
 * navegador, pantalla por pantalla y de 320 a 1280 px de ancho, encontró que algunos textos
 * largos (un correo, una palabra sin espacios) o tablas con varias columnas no cabían en un
 * teléfono angosto y hacían que la página se moviera de lado. Estas pruebas cuidan las
 * protecciones que lo evitan.
 */
class ResponsiveLayoutTest extends TestCase
{
    use RefreshDatabase;

    private const LONG_EMAIL = 'maria.de.los.angeles.fernandez.villavicencio@universidad-internacional.example.com';

    /**
     * Las páginas se dibujan al ancho del teléfono, sin achicarse como en un computador.
     */
    public function test_pages_use_the_width_of_the_device(): void
    {
        foreach ($this->pagesOfEachLayout() as $page) {
            $viewport = $page->querySelector('meta[name="viewport"]');

            $this->assertNotNull($viewport);
            $this->assertSame('width=device-width, initial-scale=1', $viewport->getAttribute('content'));
        }
    }

    /**
     * Una palabra más larga que la pantalla (un correo, una dirección web) se corta en dos líneas
     * en vez de salirse de la página.
     */
    public function test_long_words_wrap_instead_of_widening_the_page(): void
    {
        foreach ($this->pagesOfEachLayout() as $page) {
            $this->assertContains('wrap-break-word', $this->classes($page->body));
        }
    }

    /**
     * En el detalle de una visita, cada dato ocupa el ancho de la tarjeta y no más: un valor largo
     * se corta dentro de ella. Antes, un correo largo ensanchaba la columna y se salía de la
     * tarjeta en el teléfono.
     */
    public function test_the_visit_detail_keeps_long_values_inside_the_card(): void
    {
        $teacher = User::factory()->teacher()->create();
        $visit = Visit::factory()->create(['responsible_id' => $teacher->id, 'visitor_email' => self::LONG_EMAIL]);

        $page = $this->page($this->actingAs($teacher)->get("/visitas/{$visit->id}"));

        $rows = $page->querySelectorAll('main dl > div');
        $this->assertGreaterThan(10, $rows->length);
        foreach ($rows as $row) {
            $this->assertContains('grid-cols-1', $this->classes($row), 'En el teléfono, una sola columna del ancho de la tarjeta.');
            $this->assertContains('sm:grid-cols-3', $this->classes($row), 'Desde la tableta, el nombre al lado del valor.');
        }
        $this->assertStringContainsString(self::LONG_EMAIL, $page->querySelector('main dl')->textContent);
    }

    /**
     * Cada tabla se desplaza dentro de su marco si no cabe, y el texto oculto para los lectores de
     * pantalla se queda dentro del marco: antes, el de "Editar" ensanchaba la página.
     */
    #[DataProvider('tables')]
    public function test_tables_scroll_inside_their_frame(string $role, string $url): void
    {
        $page = $this->tablePage($role, $url);

        $frame = $page->querySelector('main table')->parentElement;
        $this->assertContains('overflow-x-auto', $this->classes($frame));
        $this->assertContains('relative', $this->classes($frame));
    }

    /**
     * La primera columna de cada tabla (la persona visitante o la cuenta) puede cortar una palabra
     * larga, para que las demás columnas (el estado, "Editar", "Restaurar") quepan en la pantalla.
     */
    #[DataProvider('tables')]
    public function test_the_first_column_lets_long_words_wrap(string $role, string $url): void
    {
        $page = $this->tablePage($role, $url);

        $rowHeaders = $page->querySelectorAll('main tbody th[scope="row"]');
        $this->assertGreaterThan(0, $rowHeaders->length);
        foreach ($rowHeaders as $rowHeader) {
            $this->assertContains('wrap-anywhere', $this->classes($rowHeader));
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function tables(): array
    {
        return [
            'Mis visitas' => ['teacher', '/mis-visitas'],
            'Visitas de docentes' => ['authority', '/visitas-de-docentes'],
            'Todas las visitas' => ['admin', '/admin/visitas'],
            'Visitas eliminadas' => ['admin', '/admin/visitas-eliminadas'],
            'Cuentas' => ['admin', '/admin/usuarios'],
        ];
    }

    /**
     * En "Cuentas", en el teléfono el estado va bajo el nombre, como el rol: la tabla queda con
     * dos columnas (la cuenta y "Editar") y "Editar" no se corta. Desde la tableta, el estado
     * tiene su columna.
     */
    public function test_on_phones_the_account_status_goes_under_the_name(): void
    {
        $page = $this->tablePage('admin', '/admin/usuarios');

        $statusHeader = $page->querySelectorAll('main thead th')->item(2);
        $this->assertSame('Estado', trim($statusHeader->textContent));
        $this->assertContains('hidden', $this->classes($statusHeader));
        $this->assertContains('sm:table-cell', $this->classes($statusHeader));

        foreach ($page->querySelectorAll('main tbody tr') as $row) {
            $underName = $row->querySelector('th[scope="row"] .sm\:hidden:last-child');
            $statusCell = $row->querySelectorAll('td')->item(1);

            $this->assertNotNull($underName, 'El estado bajo el nombre, solo en el teléfono.');
            $this->assertSame('Activa', trim($underName->textContent));
            $this->assertSame('Activa', trim($statusCell->textContent));
            $this->assertContains('hidden', $this->classes($statusCell));
            $this->assertContains('sm:table-cell', $this->classes($statusCell));
        }
    }

    /**
     * La pantalla de entrada y una página con sesión iniciada: así se cubren los dos diseños.
     *
     * @return list<HTMLDocument>
     */
    private function pagesOfEachLayout(): array
    {
        $guest = $this->page($this->get('/login'));
        $app = $this->page($this->actingAs(User::factory()->teacher()->create())->get('/mis-visitas'));

        return [$guest, $app];
    }

    /**
     * Una pantalla con tabla, con al menos una fila (una visita o, en "Visitas eliminadas", una
     * eliminada).
     */
    private function tablePage(string $role, string $url): HTMLDocument
    {
        $admin = User::factory()->admin()->create();
        $teacher = User::factory()->teacher()->create();
        $user = match ($role) {
            'teacher' => $teacher,
            'authority' => User::factory()->authority()->create(),
            'admin' => $admin,
        };

        Visit::factory()->create(['responsible_id' => $teacher->id]);
        $deleted = Visit::factory()->create(['responsible_id' => $teacher->id]);
        $deleted->forceFill(['deleted_by' => $admin->id])->save();
        $deleted->delete();

        return $this->page($this->actingAs($user)->get($url));
    }

    private function page($response): HTMLDocument
    {
        $response->assertOk();

        return HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
    }

    /**
     * @return list<string>
     */
    private function classes(Element $element): array
    {
        return preg_split('/\s+/', trim($element->getAttribute('class') ?? ''), flags: PREG_SPLIT_NO_EMPTY);
    }
}
