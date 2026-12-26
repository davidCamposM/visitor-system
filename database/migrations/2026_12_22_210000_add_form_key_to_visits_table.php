<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * El formulario con que se registró la visita (RF-04): cada cuenta registra una sola visita por
     * formulario, aunque lo envíe dos veces. Queda vacío en las registradas antes, que no lo tienen.
     *
     * El índice del correo sirve para buscar si la persona ya tiene una visita en esas fechas.
     */
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->uuid('form_key')->nullable()->after('created_by');
            $table->unique(['created_by', 'form_key']);
            $table->index('visitor_email');
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            // La clave foránea de created_by necesita un índice: vuelve el suyo antes de quitar el nuevo.
            $table->index('created_by', 'visits_created_by_foreign');
            $table->dropUnique(['created_by', 'form_key']);
            $table->dropIndex(['visitor_email']);
            $table->dropColumn('form_key');
        });
    }
};
