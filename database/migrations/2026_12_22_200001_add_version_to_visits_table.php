<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Un número que sube cada vez que se edita la visita (RF-06), con quién y cuándo la editó por última
     * vez. Así, quien guarda desde un formulario abierto antes no borra ese cambio sin saberlo.
     */
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->unsignedInteger('version')->default(1)->after('location');
            $table->foreignId('edited_by')->nullable()->after('created_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('edited_at')->nullable()->after('edited_by');
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('edited_by');
            $table->dropColumn(['version', 'edited_at']);
        });
    }
};
