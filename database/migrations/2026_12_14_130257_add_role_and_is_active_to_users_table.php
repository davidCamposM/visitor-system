<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agrega el rol y el estado de la cuenta a los usuarios.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Valor de App\Enums\Role. Por defecto, el rol con menos permisos.
            $table->string('role', 20)->default('teacher')->after('email');

            // Una cuenta desactivada no puede iniciar sesión.
            $table->boolean('is_active')->default(true)->after('role');
        });
    }

    /**
     * Quita las columnas agregadas.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'is_active']);
        });
    }
};
