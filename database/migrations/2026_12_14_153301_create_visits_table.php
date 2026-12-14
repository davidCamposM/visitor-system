<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Visitas registradas. Cada registro corresponde a una persona (RF-04); las columnas siguen
     * el orden del formulario (RF-05).
     */
    public function up(): void
    {
        Schema::create('visits', function (Blueprint $table) {
            $table->id();

            $table->string('visitor_name');
            $table->string('visitor_email');

            // Desde y Hasta. Que Hasta sea igual o posterior a Desde lo valida el formulario.
            $table->date('starts_on');
            $table->date('ends_on');

            // Valor de App\Enums\VisitStatus, elegido a mano (RF-07).
            $table->string('status', 20);

            // Valor de App\Enums\PostgraduateProgram; solo cuando uno de los tipos es Postgrado (RF-08).
            // Los tipos están en la tabla `visit_visit_type`.
            $table->string('postgraduate_program', 20)->nullable();

            $table->string('origin_institution');
            $table->text('purpose');

            // País y lugar en la Facultad: texto libre (decisión del 14-12-2026).
            $table->string('country');
            $table->string('location');

            // Responsable de la visita y cuenta que la registró. Las cuentas se desactivan en vez de
            // borrarse, así que la base de datos impide borrar una cuenta que tenga visitas.
            $table->foreignId('responsible_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();

            $table->timestamps();

            // Eliminación recuperable: la visita se conserva con la fecha y la cuenta que la eliminó.
            $table->softDeletes();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->restrictOnDelete();

            // Filtros por fecha (RF-09, RNF-05). El de responsable lo crea su clave foránea.
            $table->index(['starts_on', 'ends_on']);
        });
    }

    /**
     * Elimina las visitas.
     */
    public function down(): void
    {
        Schema::dropIfExists('visits');
    }
};
