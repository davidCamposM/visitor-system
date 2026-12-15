<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Catálogo de tipos de visita (RF-08): Pregrado, Postgrado, Seminario y Otros.
     */
    public function up(): void
    {
        Schema::create('visit_types', function (Blueprint $table) {
            $table->id();

            // Código estable que usa el sistema (p. ej. `postgraduate`); el nombre es lo que ve el usuario.
            $table->string('code', 20)->unique();
            $table->string('name', 50);
        });
    }

    /**
     * Elimina el catálogo.
     */
    public function down(): void
    {
        Schema::dropIfExists('visit_types');
    }
};
