<?php

namespace Tests\Feature\Visits\Concerns;

use Dom\Element;
use Dom\HTMLDocument;

/**
 * Ayudas para leer una página como la ve una persona: el texto visible, los enlaces y la lista de
 * datos de una visita.
 */
trait ReadsPages
{
    private function html(string $html): HTMLDocument
    {
        return HTMLDocument::createFromString($html, LIBXML_NOERROR);
    }

    /**
     * Texto visible de un elemento, con los espacios normalizados.
     */
    private function text(?Element $element): string
    {
        return trim(preg_replace('/\s+/u', ' ', $element?->textContent ?? ''));
    }

    /**
     * Lo mismo, sin las partes que la página trae ocultas.
     */
    private function visibleText(Element $element): string
    {
        $copy = $element->cloneNode(true);

        foreach (iterator_to_array($copy->querySelectorAll('[hidden]'), false) as $hidden) {
            $hidden->remove();
        }

        return $this->text($copy);
    }

    /**
     * El enlace del contenido de la página con ese texto.
     */
    private function link(HTMLDocument $page, string $text): Element
    {
        foreach ($page->querySelectorAll('main a') as $link) {
            if ($this->text($link) === $text) {
                return $link;
            }
        }

        $this->fail("No hay un enlace «{$text}».");
    }

    /**
     * Cada dato de la lista de datos de la página (<dl>): nombre del dato => valor.
     *
     * @return array<string, string>
     */
    private function details(HTMLDocument $page): array
    {
        $details = [];

        foreach ($page->querySelectorAll('main dl dt') as $term) {
            $details[$this->text($term)] = $this->text($term->nextElementSibling);
        }

        return $details;
    }
}
