<?php

namespace App\Domain;

use RuntimeException;

/**
 * La visita cambió después de abrir el formulario, así que no se guardó encima. Es parte del uso normal, no
 * una falla: quien guarda ve primero qué cambió.
 */
final class OutdatedVisit extends RuntimeException {}
