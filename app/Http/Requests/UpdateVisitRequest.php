<?php

namespace App\Http\Requests;

/**
 * Datos de "Editar visita" (RF-05, RF-06, RF-08): los mismos que al registrarla, sin el responsable, que no
 * cambia al editar. Si llega uno, queda fuera de los datos validados y no se guarda.
 *
 * El permiso para editar ya lo revisó la ruta (VisitPolicy@update).
 */
class UpdateVisitRequest extends VisitRequest {}
