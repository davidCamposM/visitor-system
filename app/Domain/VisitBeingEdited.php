<?php

namespace App\Domain;

use RuntimeException;

/**
 * Otra persona está editando la visita, así que no se cambió. Es parte del uso normal, no una falla: el
 * mensaje dice quién y desde cuándo, y se le muestra a la persona.
 */
final class VisitBeingEdited extends RuntimeException {}
