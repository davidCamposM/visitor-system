<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Datos iniciales del sistema.
     *
     * No crea cuentas: ninguna contraseña debe quedar escrita en el código. El
     * administrador se crea con `php artisan users:create-admin`.
     */
    public function run(): void
    {
        //
    }
}
