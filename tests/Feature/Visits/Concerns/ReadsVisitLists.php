<?php

namespace Tests\Feature\Visits\Concerns;

use App\Models\User;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\DB;

/**
 * Ayudas para leer los listados de visitas ("Mis visitas", "Visitas de docentes" y "Todas las
 * visitas") como los ve una persona: filas, columnas y textos.
 */
trait ReadsVisitLists
{
    /**
     * La página en $url, como la ve $user.
     */
    private function listPage(User $user, string $url): HTMLDocument
    {
        return HTMLDocument::createFromString($this->actingAs($user)->get($url)->assertOk()->getContent(), LIBXML_NOERROR);
    }

    /**
     * @return list<Element>
     */
    private function rows(HTMLDocument $page): array
    {
        return iterator_to_array($page->querySelectorAll('main tbody tr'), false);
    }

    /**
     * Nombre de la persona visitante de cada fila, en el orden de la página.
     *
     * @return list<string>
     */
    private function visitorNames(HTMLDocument $page): array
    {
        return array_map(fn (Element $row) => $this->text($row->querySelector('th > span')), $this->rows($page));
    }

    /**
     * @return list<string>
     */
    private function headers(HTMLDocument $page): array
    {
        return array_map(fn (Element $th) => $this->text($th), iterator_to_array($page->querySelectorAll('main thead th'), false));
    }

    /**
     * Texto de la celda de una fila en la columna con ese encabezado.
     */
    private function cell(HTMLDocument $page, Element $row, string $header): string
    {
        $index = array_search($header, $this->headers($page), true);
        $this->assertNotFalse($index, "Falta la columna {$header}.");

        return $this->text($row->children->item($index));
    }

    /**
     * Texto visible de un elemento, con los espacios normalizados.
     */
    private function text(?Element $element): string
    {
        return trim(preg_replace('/\s+/u', ' ', $element?->textContent ?? ''));
    }

    /**
     * Cuántas consultas a la base de datos hace $callback.
     */
    private function countQueries(callable $callback): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $callback();

        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}
