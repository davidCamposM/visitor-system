<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tipos de cada visita (RF-08): una fila por tipo marcado. El máximo de dos tipos lo valida
     * el formulario; la clave primaria impide repetir un tipo en la misma visita.
     */
    public function up(): void
    {
        Schema::create('visit_visit_type', function (Blueprint $table) {
            // Si una visita se borra definitivamente, sus tipos se borran con ella.
            $table->foreignId('visit_id')->constrained()->cascadeOnDelete();

            // Un tipo en uso no se puede quitar del catálogo.
            $table->foreignId('visit_type_id')->constrained()->restrictOnDelete();

            $table->primary(['visit_id', 'visit_type_id']);
        });
    }

    /**
     * Elimina los tipos de cada visita.
     */
    public function down(): void
    {
        Schema::dropIfExists('visit_visit_type');
    }
};
