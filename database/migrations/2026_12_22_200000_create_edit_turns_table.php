<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Quién está editando cada visita (RF-06): a lo más un turno por visita, así que su clave es la visita.
     */
    public function up(): void
    {
        Schema::create('edit_turns', function (Blueprint $table) {
            $table->foreignId('visit_id')->primary()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // El formulario abierto: al salir de una página ya cerrada no se suelta el turno de la nueva.
            $table->uuid('form_key');

            // dateTime y no timestamp: MariaDB 10.6 cambia sola la primera columna timestamp en cada
            // actualización, y "desde las" dejaría de decir cuándo empezó.
            $table->dateTime('started_at');
            $table->dateTime('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('edit_turns');
    }
};
